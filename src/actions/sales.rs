use std::collections::{BTreeMap, HashMap};
use std::time::Duration;

use laravel::db::{self, Builder};
use laravel::model::{create, update};
use laravel::numeric::Decimal;
use laravel::time::Timestamp;
use laravel::validation::invalid;

use crate::actions::{modifiers, promotions, recipes, stock};
use crate::models::{
    ActivityLog, Branch, Customer, ModifierSnapshot, OrderType, PaymentMethod, Product, ProductUnit, QrisCharge,
    QrisStatus, Setting, Transaction, TransactionPayment, User, Voucher,
};
use crate::support::clock::StoreClock;
use crate::support::money;

const RECEIPT_ATTEMPTS: u32 = 5;

/// One cart line as the cashier sent it, after duplicate lines have been merged.
#[derive(Clone, Debug, PartialEq, Eq)]
pub struct SaleLine {
    pub product_id: u64,
    pub qty: i64,
    pub discount: i64,
    pub note: Option<String>,
    pub modifier_ids: Vec<u64>,
    /// A pack size of the product, like a box, instead of a single unit.
    pub unit_id: Option<u64>,
    /// Required modifier groups are enforced unless a line opts out (exchange replacements).
    pub enforce_required_modifiers: bool,
}

impl Default for SaleLine {
    fn default() -> Self {
        Self::new(0, 0, 0)
    }
}

impl SaleLine {
    pub fn new(product_id: u64, qty: i64, discount: i64) -> Self {
        Self {
            product_id,
            qty,
            discount,
            note: None,
            modifier_ids: Vec::new(),
            unit_id: None,
            enforce_required_modifiers: true,
        }
    }
}

#[derive(Clone, Copy, Debug, PartialEq, Eq)]
pub struct Payment {
    pub method: PaymentMethod,
    pub amount: i64,
    /// A QRIS code Midtrans says is paid, which this payment uses up.
    pub qris_charge_id: Option<u64>,
}

/// A checkout from the cashier screen.
#[derive(Clone, Debug)]
pub struct Sale {
    pub lines: Vec<SaleLine>,
    pub cash: i64,
    pub payment_method: PaymentMethod,
    pub discount: i64,
    pub tax_rate: Decimal,
    pub payments: Option<Vec<Payment>>,
    pub order_type: OrderType,
    pub table_number: Option<String>,
    pub customer_name: Option<String>,
    pub order_note: Option<String>,
    pub customer_id: Option<u64>,
    pub redeem_points: i64,
    pub voucher_code: Option<String>,
    pub exchange_of_transaction_id: Option<u64>,
    /// The name the cashier's device gave this sale; sending it again finds the saved one.
    pub client_id: Option<String>,
    /// When it was sold, for a sale made while the server was out of reach.
    pub sold_at: Option<Timestamp>,
    /// The total already printed on the customer's receipt, which must still hold.
    pub expected_total: Option<i64>,
}

impl Sale {
    pub fn new(lines: Vec<SaleLine>, cash: i64, payment_method: PaymentMethod) -> Self {
        Self {
            lines,
            cash,
            payment_method,
            discount: 0,
            tax_rate: Decimal::from(0),
            payments: None,
            order_type: OrderType::DineIn,
            table_number: None,
            customer_name: None,
            order_note: None,
            customer_id: None,
            redeem_points: 0,
            voucher_code: None,
            exchange_of_transaction_id: None,
            client_id: None,
            sold_at: None,
            expected_total: None,
        }
    }
}

/// Records a sale and takes its items out of stock in a fresh database transaction, retrying
/// when a concurrent sale claims the same receipt number first. A sale that was already saved under
/// its `client_id` is returned as it is.
pub async fn create(sale: &Sale, cashier: &User) -> laravel::Result<Transaction> {
    let mut attempt = 1;

    loop {
        match db::transaction(async |_| record(sale, cashier).await).await {
            Err(error) if db::is_unique_violation(&error) && attempt < RECEIPT_ATTEMPTS => {
                tokio::time::sleep(Duration::from_millis(10 * u64::from(attempt))).await;
                attempt += 1;
            }
            result => return result,
        }
    }
}

/// Merges cart lines that share a product, note, and modifier selection.
pub fn merge_lines(lines: impl IntoIterator<Item = SaleLine>) -> Vec<SaleLine> {
    let mut merged: Vec<SaleLine> = Vec::new();

    for mut line in lines {
        line.note = line
            .note
            .map(|note| note.trim().to_owned())
            .filter(|note| !note.is_empty());
        line.modifier_ids = modifiers::normalize(&line.modifier_ids);

        match merged.iter_mut().find(|existing| {
            existing.product_id == line.product_id
                && existing.note == line.note
                && existing.modifier_ids == line.modifier_ids
                && existing.unit_id == line.unit_id
        }) {
            Some(existing) => {
                existing.qty += line.qty;
                existing.discount += line.discount;
            }
            None => merged.push(line),
        }
    }

    merged
}

struct ItemRow {
    product: Product,
    price: i64,
    modifiers: Option<Vec<ModifierSnapshot>>,
    qty: i64,
    subtotal: i64,
    discount: i64,
    note: Option<String>,
    promotion: Option<String>,
    name: String,
    cost: i64,
    unit_qty: i64,
}

/// Records the sale; callers run it inside a database transaction.
async fn record(sale: &Sale, cashier: &User) -> laravel::Result<Transaction> {
    if let Some(client_id) = &sale.client_id
        && let Some(saved) = find_sent(client_id).await?
    {
        return Ok(saved);
    }

    // A sale made offline has already left the shop, so a shortfall or a changed price is
    // recorded for review instead of refused.
    let offline = sale.sold_at.is_some();
    let sold_at = sale.sold_at.unwrap_or_else(|| laravel::now().timestamp());
    let units = units_of(sale.lines.iter().map(|line| (line.product_id, line.unit_id))).await?;
    let (products, recipe_book, oversold) = lock_products(&sale.lines, &units, offline).await?;
    let requested = requested_quantities(&sale.lines, &units);

    let mut subtotal = 0;
    let mut item_discount = 0;
    let mut rows: Vec<ItemRow> = Vec::new();
    let running = promotions::running(sold_at).await?;

    for line in &sale.lines {
        let product = &products[&line.product_id];
        // A sealed pack has no options to choose, so required groups don't apply to it.
        let enforce_required = line.enforce_required_modifiers && line.unit_id.is_none();
        let resolved = modifiers::resolve(product, &line.modifier_ids, enforce_required).await?;
        let unit = line.unit_id.map(|id| &units[&id]);
        let unit_price = match unit {
            Some(unit) => unit.price,
            None => product.price_for(requested[&product.id]),
        } + resolved.extra;
        let line_subtotal = unit_price * line.qty;
        let unit_qty = unit.map_or(1, |unit| unit.qty);

        if line.discount > line_subtotal {
            invalid!(items => format!("Diskon item {} melebihi subtotal baris.", product.name));
        }

        let promotion = promotions::best(&running, product, unit_price, line.qty, line_subtotal - line.discount);
        let discount = line.discount + promotion.map_or(0, |(_, amount)| amount);

        subtotal += line_subtotal;
        item_discount += discount;
        rows.push(ItemRow {
            product: product.clone(),
            price: unit_price,
            modifiers: resolved.snapshot,
            qty: line.qty,
            subtotal: line_subtotal,
            discount,
            note: line.note.clone().filter(|note| !note.trim().is_empty()),
            promotion: promotion.map(|(promotion, _)| promotion.name.clone()),
            name: match unit {
                Some(unit) => unit.name_on(&product.name),
                None => product.name.clone(),
            },
            cost: recipes::unit_cost(product, &recipe_book) * unit_qty,
            unit_qty,
        });
    }

    if sale.discount > subtotal - item_discount {
        invalid!(discount => "Diskon transaksi tidak boleh melebihi subtotal setelah diskon item.");
    }

    let manual_discount = sale.lines.iter().map(|line| line.discount).sum::<i64>() + sale.discount;

    let mut discount_over_limit = None;

    if manual_discount > 0 && !cashier.is_admin() {
        let limit = Setting::max_cashier_discount().await?;

        // The device says when a sale was made offline, so an excess is flagged for the admin.
        if manual_discount * 100 > subtotal * limit && offline {
            discount_over_limit = Some(format!(
                "diskon manual {} melewati batas {limit}% ({})",
                money::rupiah(manual_discount),
                money::rupiah(subtotal * limit / 100),
            ));
        } else if manual_discount * 100 > subtotal * limit {
            invalid!(discount => format!(
                "Diskon manual kasir paling banyak {limit}% dari subtotal ({}). Minta admin untuk diskon lebih besar.",
                money::rupiah(subtotal * limit / 100),
            ));
        }
    }

    // A promo voucher is priced on the spend left after item and transaction discounts.
    let voucher_base = subtotal - item_discount - sale.discount;
    let voucher = match sale
        .voucher_code
        .as_deref()
        .map(str::trim)
        .filter(|code| !code.is_empty())
    {
        Some(code) => {
            let voucher = Voucher::query()
                .filter(Voucher::code.eq(Voucher::normalize_code(code)))
                .lock_for_update()
                .first()
                .await?;

            let Some(voucher) = voucher else {
                invalid!(voucher_code => "Kode voucher tidak ditemukan.");
            };

            if let Some(reason) = voucher.unavailable_reason(voucher_base, StoreClock::load().await?.today()) {
                invalid!(voucher_code => reason);
            }

            Some(voucher)
        }
        None => None,
    };
    let voucher_discount = voucher
        .as_ref()
        .map(|voucher| voucher.discount_for(voucher_base))
        .unwrap_or(0);

    let customer = match sale.customer_id {
        Some(customer_id) => {
            let customer = Customer::query()
                .filter(Customer::id.eq(customer_id))
                .lock_for_update()
                .first()
                .await?;

            let Some(customer) = customer else {
                invalid!(customer_id => "Pelanggan tidak ditemukan.");
            };

            Some(customer)
        }
        None => None,
    };

    // Redeeming loyalty points turns them into a rupiah discount.
    let points_redeemed = sale.redeem_points.max(0);
    let mut points_discount = 0;

    if points_redeemed > 0 {
        let point_value = Setting::loyalty_point_value().await?;

        let Some(customer) = &customer else {
            invalid!(redeem_points => "Pilih pelanggan untuk menukar poin.");
        };

        if point_value == 0 {
            invalid!(redeem_points => "Penukaran poin sedang tidak aktif.");
        }

        if points_redeemed > customer.points {
            invalid!(redeem_points => format!("Poin {} tidak cukup (tersisa {}).", customer.name, customer.points));
        }

        points_discount = points_redeemed * point_value;

        if points_discount > voucher_base - voucher_discount {
            invalid!(redeem_points => "Potongan poin melebihi sisa belanja. Kurangi jumlah poin yang ditukar.");
        }
    }

    // The discount column keeps every discount so that total = subtotal - discount + tax holds.
    let discount = item_discount + sale.discount + voucher_discount + points_discount;
    let tax = tax_for(subtotal - discount, &sale.tax_rate);
    let rounding = cash_rounding(sale, subtotal - discount + tax).await?;
    let mut adjustment = rounding;
    let mut receipt_gap = 0;

    if let Some(expected) = sale.expected_total {
        let computed = subtotal - discount + tax - rounding;

        if expected != computed && !(offline && discount + rounding + computed - expected >= 0) {
            invalid!(items => format!(
                "Harga atau promo sudah berubah: totalnya sekarang {}, di struk {}. Muat ulang kasir, lalu tekan Perbaiki.",
                money::rupiah(computed),
                money::rupiah(expected),
            ));
        }

        receipt_gap = computed - expected;
        adjustment += receipt_gap;
    }

    let discount = discount + adjustment;
    let total = subtotal - discount + tax;

    let settlement = settle(sale, total)?;
    let credit: i64 = settlement
        .payments
        .iter()
        .filter(|payment| payment.method == PaymentMethod::Credit)
        .map(|payment| payment.amount)
        .sum();

    if credit > 0 && customer.is_none() {
        invalid!(customer_id => "Pilih pelanggan dulu untuk mencatat kasbon.");
    }

    if let Some(customer) = customer.as_ref().filter(|_| credit > 0)
        && let Some(limit) = customer.credit_limit
        && customer.debt + credit > limit
    {
        invalid!(payments => format!(
            "Kasbon {} melewati batas {} (utang sekarang {}).",
            customer.name,
            money::rupiah(limit),
            money::rupiah(customer.debt),
        ));
    }

    let points_earned = points_earned(customer.as_ref(), total - tax).await?;

    let mut transaction = create!(Transaction {
        branch_id: Branch::current_id(),
        receipt_no: next_receipt_no(sold_at).await?,
        client_id: sale.client_id.clone(),
        created_at: sold_at,
        user: cashier,
        subtotal,
        discount,
        tax_rate: &sale.tax_rate,
        tax,
        total,
        cash: settlement.cash,
        change: settlement.change,
        payment_method: settlement.method,
        exchange_of_transaction_id: sale.exchange_of_transaction_id,
        order_type: sale.order_type,
        table_number: some_trimmed(&sale.table_number),
        customer_name: some_trimmed(&sale.customer_name)
            .or_else(|| customer.as_ref().map(|customer| customer.name.clone())),
        order_note: some_trimmed(&sale.order_note),
        customer_id: customer.as_ref().map(|customer| customer.id),
        voucher_id: voucher.as_ref().map(|voucher| voucher.id),
        voucher_code: voucher.as_ref().map(|voucher| voucher.code.clone()),
        voucher_discount,
        points_earned,
        points_redeemed,
        points_discount,
        adjustment,
    })
    .await?;
    transaction.customer_id = customer.as_ref().map(|customer| customer.id);
    transaction.voucher_id = voucher.as_ref().map(|voucher| voucher.id);

    if let Some(customer) = customer
        && (points_earned > 0 || points_redeemed > 0 || credit > 0)
    {
        update!(Customer::query().filter(Customer::id.eq(customer.id)) {
            points: customer.points - points_redeemed + points_earned,
            debt: customer.debt + credit,
        })
        .await?;
    }

    if let Some(voucher) = voucher {
        update!(Voucher::query().filter(Voucher::id.eq(voucher.id)) {
            used_count += 1,
        })
        .await?;
    }

    for payment in &settlement.payments {
        if let Some(charge_id) = payment.qris_charge_id {
            use_qris_charge(charge_id, payment, transaction.id).await?;
        }

        create!(TransactionPayment {
            transaction_id: transaction.id,
            method: payment.method,
            amount: payment.amount,
        })
        .await?;
    }

    for row in &rows {
        create!(transaction.items() {
            product_id: row.product.id,
            product_name: &row.name,
            product_category: row.product.category.clone(),
            price: row.price,
            cost: row.cost,
            qty: row.qty,
            subtotal: row.subtotal,
            discount: row.discount,
            note: row.note.clone(),
            promotion: row.promotion.clone(),
            unit_qty: row.unit_qty,
            modifiers: row.modifiers.clone(),
        })
        .await?;

        recipes::change_stock(row.product.id, -row.qty * row.unit_qty).await?;
    }

    log_for_review(
        &transaction,
        cashier,
        manual_discount,
        discount_over_limit,
        receipt_gap,
        &oversold,
    )
    .await?;

    with_details().find_or_fail(transaction.id).await
}

/// How much a cash-only total drops to reach the shop's rounding step.
async fn cash_rounding(sale: &Sale, total: i64) -> laravel::Result<i64> {
    let cash_only = match &sale.payments {
        Some(payments) => payments.iter().all(|payment| payment.method == PaymentMethod::Cash),
        None => sale.payment_method == PaymentMethod::Cash,
    };
    let unit = Setting::cash_rounding().await?;

    Ok(if cash_only && unit > 0 && total > 0 {
        total % unit
    } else {
        0
    })
}

/// Leaves a trail in the activity log for discounts given by hand and offline sales that
/// didn't match the server, so an admin can check them later.
async fn log_for_review(
    transaction: &Transaction,
    cashier: &User,
    manual_discount: i64,
    discount_over_limit: Option<String>,
    receipt_gap: i64,
    oversold: &[String],
) -> laravel::Result<()> {
    let subject = Some(("transactions", transaction.id));

    if manual_discount > 0 {
        ActivityLog::record(
            Some(cashier.id),
            None,
            "transaction.discount",
            format!(
                "Diskon manual {} pada {}",
                money::rupiah(manual_discount),
                transaction.receipt_no
            ),
            subject,
            Some(serde_json::json!({ "discount": manual_discount, "subtotal": transaction.subtotal })),
        )
        .await?;
    }

    if receipt_gap != 0 || !oversold.is_empty() || discount_over_limit.is_some() {
        let mut notes: Vec<String> = discount_over_limit.into_iter().collect();

        if receipt_gap != 0 {
            notes.push(format!("selisih harga {} mengikuti struk", money::rupiah(receipt_gap)));
        }

        if !oversold.is_empty() {
            notes.push(format!("stok minus: {}", oversold.join(", ")));
        }

        ActivityLog::record(
            Some(cashier.id),
            None,
            "transaction.offline_review",
            format!("Penjualan offline {}: {}", transaction.receipt_no, notes.join("; ")),
            subject,
            Some(serde_json::json!({ "receipt_gap": receipt_gap, "oversold": oversold })),
        )
        .await?;
    }

    Ok(())
}

/// The sale this branch already saved under a device's name for it.
pub async fn find_sent(client_id: &str) -> laravel::Result<Option<Transaction>> {
    with_details()
        .filter(Transaction::client_id.eq(client_id) & Transaction::branch_id.eq(Branch::current_id()))
        .first()
        .await
}

fn with_details() -> Builder<Transaction> {
    Transaction::query().with((
        Transaction::user,
        Transaction::items,
        Transaction::payments,
        Transaction::customer,
    ))
}

/// Units per product across every line, so different options still add up to a wholesale price.
/// Base units each product is asked for, counting packs by their size.
fn requested_quantities(lines: &[SaleLine], units: &HashMap<u64, ProductUnit>) -> BTreeMap<u64, i64> {
    let mut requested: BTreeMap<u64, i64> = BTreeMap::new();

    for line in lines {
        let size = line.unit_id.map_or(1, |id| units[&id].qty);
        *requested.entry(line.product_id).or_default() += line.qty * size;
    }

    requested
}

/// The pack sizes named by `(product, unit)` lines, each checked to belong to its line's product.
pub async fn units_of(
    lines: impl IntoIterator<Item = (u64, Option<u64>)>,
) -> laravel::Result<HashMap<u64, ProductUnit>> {
    let picked: Vec<(u64, u64)> = lines
        .into_iter()
        .filter_map(|(product_id, unit_id)| unit_id.map(|id| (product_id, id)))
        .collect();
    let ids: Vec<u64> = picked.iter().map(|(_, id)| *id).collect();

    if ids.is_empty() {
        return Ok(HashMap::new());
    }

    let units: HashMap<u64, ProductUnit> = ProductUnit::query()
        .filter(ProductUnit::id.is_in(&ids))
        .get()
        .await?
        .into_iter()
        .map(|unit| (unit.id, unit))
        .collect();

    for (product_id, id) in &picked {
        if units.get(id).is_none_or(|unit| unit.product_id != *product_id) {
            invalid!(items => "Satuan produk tidak ditemukan. Muat ulang halaman lalu coba lagi.");
        }
    }

    Ok(units)
}

/// Locks the sale's product rows so concurrent sales can't oversell, and checks each product
/// can cover the total quantity the sale asks for. An offline sale may go below zero; the
/// products it does so for are returned by name.
async fn lock_products(
    lines: &[SaleLine],
    units: &HashMap<u64, ProductUnit>,
    offline: bool,
) -> laravel::Result<(HashMap<u64, Product>, recipes::Recipes, Vec<String>)> {
    let requested = requested_quantities(lines, units);
    let ids: Vec<u64> = requested.keys().copied().collect();
    let recipe_book = recipes::of(&ids).await?;
    let needs = recipes::needs(&requested, &recipe_book);
    // Ingredients are locked with the products, in id order, so concurrent sales don't deadlock.
    let mut locked_ids: Vec<u64> = ids.iter().chain(needs.keys()).copied().collect();
    locked_ids.sort_unstable();
    locked_ids.dedup();

    let locked = Product::query()
        .filter(Product::id.is_in(&locked_ids))
        .order_by(Product::id)
        .lock_for_update()
        .get()
        .await?;
    let levels = stock::levels().await?;
    let all: HashMap<u64, Product> = locked
        .into_iter()
        .map(|product| (product.id, levels.apply(product)))
        .collect();

    let mut oversold = Vec::new();

    for (product_id, qty) in &requested {
        let Some(product) = all.get(product_id) else {
            invalid!(items => "Produk tidak ditemukan.");
        };

        if !product.is_active {
            invalid!(items => format!("Produk {} tidak aktif.", product.name));
        }

        if product.is_ingredient {
            invalid!(items => format!("{} adalah bahan baku dan tidak dijual di kasir.", product.name));
        }

        if !recipe_book.contains_key(product_id) && product.stock < *qty {
            if !offline {
                invalid!(items => format!("Stok {} tidak cukup (tersisa {}).", product.name, product.stock));
            }

            oversold.push(product.name.clone());
        }
    }

    for (ingredient_id, qty) in &needs {
        let ingredient = &all[ingredient_id];

        if ingredient.stock < *qty {
            if !offline {
                invalid!(items => format!(
                    "Bahan {} tidak cukup (perlu {qty}, tersisa {}).",
                    ingredient.name, ingredient.stock
                ));
            }

            oversold.push(ingredient.name.clone());
        }
    }

    let products = all.into_iter().filter(|(id, _)| requested.contains_key(id)).collect();

    Ok((products, recipe_book, oversold))
}

/// The tax on an amount, rounded half away from zero to whole rupiah.
pub fn tax_for(amount: i64, rate: &Decimal) -> i64 {
    (Decimal::from(amount) * rate / Decimal::from(100))
        .round(0)
        .to_i64()
        .unwrap_or_default()
}

struct Settlement {
    method: PaymentMethod,
    cash: i64,
    change: i64,
    payments: Vec<Payment>,
}

/// Applies the payment rules: non-cash payments are always exact, and in a split payment only
/// cash can give change.
fn settle(sale: &Sale, total: i64) -> laravel::Result<Settlement> {
    if let Some(payments) = &sale.payments {
        let paid: i64 = payments.iter().map(|payment| payment.amount).sum();
        let non_cash: i64 = payments
            .iter()
            .filter(|payment| payment.method != PaymentMethod::Cash)
            .map(|payment| payment.amount)
            .sum();

        if non_cash > total {
            invalid!(payments => "Pembayaran non-tunai melebihi total belanja.");
        }

        if paid < total {
            invalid!(payments => "Total pembayaran kurang dari total belanja.");
        }

        let first = payments[0].method;
        let method = if payments.iter().all(|payment| payment.method == first) {
            first
        } else {
            PaymentMethod::Mixed
        };

        return Ok(Settlement {
            method,
            cash: paid,
            change: paid - total,
            payments: payments.clone(),
        });
    }

    if sale.payment_method != PaymentMethod::Cash {
        return Ok(Settlement {
            method: sale.payment_method,
            cash: total,
            change: 0,
            payments: vec![Payment {
                method: sale.payment_method,
                amount: total,
                qris_charge_id: None,
            }],
        });
    }

    if sale.cash < total {
        invalid!(cash => "Jumlah tunai kurang dari total belanja.");
    }

    Ok(Settlement {
        method: PaymentMethod::Cash,
        cash: sale.cash,
        change: sale.cash - total,
        payments: vec![Payment {
            method: PaymentMethod::Cash,
            amount: sale.cash,
            qris_charge_id: None,
        }],
    })
}

/// Ties a paid QRIS code to this sale, once, for exactly what it was generated for.
async fn use_qris_charge(charge_id: u64, payment: &Payment, transaction_id: u64) -> laravel::Result<()> {
    let charge = QrisCharge::query()
        .filter(QrisCharge::id.eq(charge_id) & QrisCharge::branch_id.eq(Branch::current_id()))
        .lock_for_update()
        .first()
        .await?;

    let Some(charge) = charge else {
        invalid!(payments => "Kode QRIS tidak ditemukan.");
    };

    if payment.method != PaymentMethod::Qris || charge.amount != payment.amount {
        invalid!(payments => "Nominal QRIS tidak sama dengan pembayaran.");
    }

    if charge.status != QrisStatus::Paid {
        invalid!(payments => "QRIS belum dibayar pelanggan.");
    }

    if charge.transaction_id.is_some() {
        invalid!(payments => "QRIS ini sudah dipakai untuk transaksi lain.");
    }

    update!(QrisCharge::query().filter(QrisCharge::id.eq(charge.id)) {
        transaction_id: Some(transaction_id),
    })
    .await?;

    Ok(())
}

/// Points earned on net spend (after discounts, before tax).
async fn points_earned(customer: Option<&Customer>, net_spend: i64) -> laravel::Result<i64> {
    let earn_per = Setting::loyalty_earn_per().await?;

    if customer.is_none() || earn_per == 0 || net_spend <= 0 {
        return Ok(0);
    }

    Ok(net_spend / earn_per)
}

fn some_trimmed(value: &Option<String>) -> Option<String> {
    value
        .as_deref()
        .map(str::trim)
        .filter(|value| !value.is_empty())
        .map(str::to_owned)
}

/// The next receipt number for the day of sale, like `TRX-20261224-0001`. Branches other than
/// the first carry their number, like `TRX-2-20261224-0001`, so each counts on its own.
async fn next_receipt_no(sold_at: Timestamp) -> laravel::Result<String> {
    let clock = StoreClock::load().await?;
    let day = clock.date_of(sold_at).strftime("%Y%m%d");
    let prefix = match Branch::current_id() {
        Branch::MAIN => format!("TRX-{day}-"),
        branch => format!("TRX-{branch}-{day}-"),
    };

    let last = Transaction::query()
        .filter(Transaction::receipt_no.starts_with(&prefix))
        .pluck(Transaction::receipt_no)
        .await?
        .iter()
        .filter_map(|receipt_no| receipt_no[prefix.len()..].parse::<u32>().ok())
        .max()
        .unwrap_or(0);

    Ok(format!("{prefix}{:04}", last + 1))
}
