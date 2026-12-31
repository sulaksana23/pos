use std::collections::{HashMap, HashSet};

use laravel::inertia::{self, Page, props};
use laravel::numeric::Decimal;
use laravel::prelude::*;
use laravel::time::Timestamp;
use laravel::validation::invalid;
use serde::Serialize;

use crate::actions::open_bills as open_bill_actions;
use crate::actions::sales::{self, Payment, Sale, SaleLine};
use crate::actions::{drawer, expiry, kitchen, promotions, recipes, restock, stock, table_payments};
use crate::config::pos::Pos;
use crate::http::handlers::open_bills::bill_payload;
use crate::http::handlers::tables::active_tables;
use crate::http::handlers::transactions;
use crate::models::{
    Branch, Modifier, ModifierGroup, OpenBill, OrderType, PaymentMethod, Product, ProductUnit, Setting, Transaction,
    User,
};
use crate::support::clock::StoreClock;

/// How far back a sale made offline may be dated.
const OFFLINE_DAYS: i64 = 7;

/// How many best sellers the cashier screen shows first on phones.
const POPULAR_PRODUCTS: u64 = 8;

/// After this long an offline order has been served, so the kitchen needn't hear of it.
const KITCHEN_MINUTES: i64 = 15;

pub fn session_key(cashier: &User) -> String {
    format!("{}-{}", cashier.id, Branch::current_id())
}

#[laravel::input]
#[validate(authenticated)]
pub struct NewSale {
    #[validate(required, min_items(1))]
    pub items: Vec<NewSaleItem>,
    #[validate(min_value(0), required_without(payments))]
    pub cash: Option<i64>,
    #[validate(min_items(1), required_without(cash))]
    pub payments: Option<Vec<NewSalePayment>>,
    #[validate(min_value(0))]
    pub discount: Option<i64>,
    #[validate(min_value(0), max_value(100))]
    pub tax_rate: Option<Decimal>,
    #[validate(one_of([PaymentMethod::Cash, PaymentMethod::Qris, PaymentMethod::Transfer, PaymentMethod::Card, PaymentMethod::Credit]))]
    pub payment_method: Option<PaymentMethod>,
    pub order_type: Option<OrderType>,
    #[validate(max_length(20))]
    pub table_number: Option<String>,
    #[validate(max_length(100))]
    pub customer_name: Option<String>,
    #[validate(max_length(255))]
    pub order_note: Option<String>,
    pub customer_id: Option<u64>,
    #[validate(min_value(0), max_value(100_000_000))]
    pub redeem_points: Option<i64>,
    #[validate(max_length(32))]
    pub voucher_code: Option<String>,
    pub open_bill_id: Option<u64>,
    /// The device's own name for this sale, so sending it again never records it twice.
    #[validate(max_length(64))]
    pub client_id: Option<String>,
    /// The user and branch the cashier screen was opened with; a sale must not land in another branch.
    pub session_key: Option<String>,
    /// Set for a sale made while the server was out of reach.
    pub sold_at: Option<Timestamp>,
    #[validate(min_value(0))]
    pub expected_total: Option<i64>,
}

#[laravel::input]
pub struct NewSaleItem {
    #[validate(required, exists(Product::id))]
    pub product_id: u64,
    #[validate(required, min_value(1), max_value(999))]
    pub qty: i64,
    #[validate(min_value(0))]
    pub discount: Option<i64>,
    #[validate(max_length(255))]
    pub note: Option<String>,
    #[validate(max_items(20))]
    pub modifier_ids: Option<Vec<u64>>,
    pub unit_id: Option<u64>,
}

#[laravel::input]
pub struct NewSalePayment {
    #[validate(required, one_of([PaymentMethod::Cash, PaymentMethod::Qris, PaymentMethod::Transfer, PaymentMethod::Card, PaymentMethod::Credit]))]
    pub method: PaymentMethod,
    #[validate(required, min_value(1), max_value(1_000_000_000))]
    pub amount: i64,
    pub qris_charge_id: Option<u64>,
}

impl NewSale {
    fn into_sale(self) -> Sale {
        let lines = self.items.into_iter().map(|item| SaleLine {
            product_id: item.product_id,
            qty: item.qty,
            discount: item.discount.unwrap_or(0),
            note: item.note,
            modifier_ids: item.modifier_ids.unwrap_or_default(),
            unit_id: item.unit_id,
            enforce_required_modifiers: true,
        });

        Sale {
            lines: sales::merge_lines(lines),
            cash: self.cash.unwrap_or(0),
            payment_method: self.payment_method.unwrap_or(PaymentMethod::Cash),
            discount: self.discount.unwrap_or(0),
            tax_rate: self.tax_rate.unwrap_or_default().round(2),
            payments: self.payments.map(|payments| {
                payments
                    .into_iter()
                    .map(|payment| Payment {
                        method: payment.method,
                        amount: payment.amount,
                        qris_charge_id: payment.qris_charge_id,
                    })
                    .collect()
            }),
            order_type: self.order_type.unwrap_or(OrderType::DineIn),
            table_number: self.table_number,
            customer_name: self.customer_name,
            order_note: self.order_note,
            customer_id: self.customer_id,
            redeem_points: self.redeem_points.unwrap_or(0),
            voucher_code: self.voucher_code,
            exchange_of_transaction_id: None,
            client_id: self.client_id.filter(|id| !id.is_empty()),
            // The receipt of a sale made offline is already with the customer.
            expected_total: self.expected_total.filter(|_| self.sold_at.is_some()),
            sold_at: self.sold_at.map(|sold_at| {
                let now = laravel::now().timestamp();

                sold_at.min(now).max(now.minus((OFFLINE_DAYS * 24).hours()))
            }),
        }
    }
}

#[derive(Serialize)]
pub struct KasirProduct {
    id: u64,
    sku: String,
    name: String,
    category: Option<String>,
    image: Option<String>,
    barcode: Option<String>,
    price: i64,
    wholesale_min_qty: Option<i64>,
    wholesale_price: Option<i64>,
    stock: i64,
    has_expired: bool,
    modifier_groups: Vec<ModifierGroupPayload>,
    units: Vec<ProductUnit>,
}

#[derive(Serialize)]
pub struct ModifierGroupPayload {
    id: u64,
    name: String,
    is_multiple: bool,
    is_required: bool,
    options: Vec<ModifierOptionPayload>,
}

#[derive(Serialize)]
struct ModifierOptionPayload {
    id: u64,
    name: String,
    price: i64,
}

#[derive(Serialize)]
struct OrderTypePayload {
    value: OrderType,
    label: &'static str,
}

#[laravel::query]
pub struct KasirFilters {
    table: Option<String>,
    customer: Option<String>,
}

#[laravel::auth::page(home)]
pub async fn index(
    Authenticated(cashier): Authenticated<User>,
    Query(filters): Query<KasirFilters>,
) -> laravel::Result<Page> {
    let products = menu().await?;
    let default_tax_rate = default_tax_rate().await;
    let order_types: Vec<OrderTypePayload> = OrderType::CHOICES
        .into_iter()
        .map(|order_type| OrderTypePayload {
            value: order_type,
            label: order_type.label(),
        })
        .collect();

    let clock = StoreClock::load().await?;
    let open_bills: Vec<serde_json::Value> = OpenBill::query()
        .filter(OpenBill::branch_id.eq(Branch::current_id()))
        .with((OpenBill::items, OpenBill::customer, OpenBill::qris_charges))
        .order_by(OpenBill::updated_at.desc())
        .get()
        .await?
        .iter()
        .map(|bill| bill_payload(bill, &clock))
        .collect();

    let tables: Vec<serde_json::Value> = active_tables()
        .await?
        .into_iter()
        .map(|table| {
            serde_json::json!({
                "number": table.number,
                "capacity": table.capacity,
            })
        })
        .collect();

    let prefill_table = filters
        .table
        .as_deref()
        .filter(|number| tables.iter().any(|table| table["number"] == *number))
        .map(str::to_owned);
    let prefill_customer = filters
        .customer
        .as_deref()
        .map(str::trim)
        .filter(|name| !name.is_empty())
        .map(|name| name.chars().take(100).collect::<String>());

    Ok(inertia::render(
        "Kasir",
        props! {
            products,
            defaultTaxRate => default_tax_rate,
            orderTypes => order_types,
            openBills => open_bills,
            tables,
            needsShift => Setting::require_shift().await? && drawer::open_shift_of(cashier.id).await?.is_none(),
            sessionKey => session_key(&cashier),
            popularIds => restock::best_sellers(POPULAR_PRODUCTS).await?,
            cashRounding => Setting::cash_rounding().await?,
            maxDiscount => max_discount_for(&cashier).await?,
            qrisEnabled => crate::actions::qris::enabled(),
            promotions => running_promotions().await?,
            prefill => serde_json::json!({
                "table_number": prefill_table,
                "customer_name": prefill_customer,
            }),
            loyalty => serde_json::json!({
                "earn_per": Setting::loyalty_earn_per().await?,
                "point_value": Setting::loyalty_point_value().await?,
            }),
        },
    ))
}

/// Everything on sale in this branch, with its prices, options, packs and stock.
pub async fn menu() -> laravel::Result<Vec<KasirProduct>> {
    let today = StoreClock::load().await?.today();
    let expired: HashSet<u64> = expiry::remaining()
        .await?
        .iter()
        .filter(|(batch, _)| batch.expires_at < today)
        .map(|(batch, _)| batch.product_id)
        .collect();
    let levels = stock::levels().await?;
    let mut products: Vec<KasirProduct> = Vec::new();
    let mut units: HashMap<u64, Vec<ProductUnit>> = HashMap::new();

    for unit in ProductUnit::query().order_by(ProductUnit::qty).get().await? {
        units.entry(unit.product_id).or_default().push(unit);
    }

    let menu = Product::query()
        .filter(Product::active() & Product::is_ingredient.eq(false))
        .order_by(Product::name)
        .get()
        .await?;
    let recipe_book = recipes::of(&menu.iter().map(|product| product.id).collect::<Vec<_>>()).await?;

    let mut modifier_groups = active_modifier_groups(&menu).await?;

    for product in menu {
        let modifier_groups = modifier_groups.remove(&product.id).unwrap_or_default();
        let product = levels.apply(product);
        let stock = recipes::available(&product, &recipe_book, &levels);

        products.push(KasirProduct {
            id: product.id,
            sku: product.sku,
            name: product.name,
            category: product.category,
            image: product.image,
            barcode: product.barcode,
            price: product.price,
            wholesale_min_qty: product.wholesale_min_qty,
            wholesale_price: product.wholesale_price,
            stock,
            has_expired: expired.contains(&product.id),
            modifier_groups,
            units: units.remove(&product.id).unwrap_or_default(),
        });
    }

    Ok(products)
}

pub async fn default_tax_rate() -> f64 {
    let configured = laravel::config().section::<Pos>().tax_rate.clone();

    Setting::default_tax_rate()
        .await
        .unwrap_or(configured)
        .to_f64()
        .unwrap_or(0.0)
}

/// The most a cashier may take off by hand, in percent of the subtotal; admins aren't limited.
pub async fn max_discount_for(cashier: &User) -> laravel::Result<i64> {
    if cashier.is_admin() {
        return Ok(100);
    }

    Setting::max_cashier_discount().await
}

pub async fn running_promotions() -> laravel::Result<Vec<serde_json::Value>> {
    Ok(promotions::running(laravel::now().timestamp())
        .await?
        .iter()
        .map(|promotion| {
            serde_json::json!({
                "name": promotion.name,
                "kind": promotion.kind,
                "product_id": promotion.product_id,
                "category": promotion.category,
                "buy_qty": promotion.buy_qty,
                "free_qty": promotion.free_qty,
                "percent": promotion.percent,
            })
        })
        .collect())
}

/// Active modifier groups with their active options for many products at once, in the shape the
/// cashier, exchange, and self-order screens need.
pub async fn active_modifier_groups(products: &[Product]) -> laravel::Result<HashMap<u64, Vec<ModifierGroupPayload>>> {
    let ids: Vec<u64> = products.iter().map(|product| product.id).collect();
    let loaded = Product::query()
        .filter(Product::id.is_in(&ids))
        .with(
            Product::modifier_groups
                .query(|groups| {
                    groups
                        .filter(ModifierGroup::is_active.eq(true))
                        .order_by(ModifierGroup::id)
                })
                .with(ModifierGroup::modifiers.query(|modifiers| {
                    modifiers
                        .filter(Modifier::is_active.eq(true))
                        .order_by(Modifier::sort_order)
                        .order_by(Modifier::id)
                })),
        )
        .get()
        .await?;

    Ok(loaded
        .iter()
        .map(|product| {
            let groups = product
                .modifier_groups
                .iter()
                .filter(|group| !group.modifiers.is_empty())
                .map(|group| ModifierGroupPayload {
                    id: group.id,
                    name: group.name.clone(),
                    is_multiple: group.is_multiple,
                    is_required: group.is_required,
                    options: group
                        .modifiers
                        .iter()
                        .map(|modifier| ModifierOptionPayload {
                            id: modifier.id,
                            name: modifier.name.clone(),
                            price: modifier.price,
                        })
                        .collect(),
                })
                .collect::<Vec<_>>();

            (product.id, groups)
        })
        .collect())
}

pub async fn store(
    Authenticated(cashier): Authenticated<User>,
    Valid(input): Valid<NewSale>,
) -> laravel::Result<Json<SaleReceipt>> {
    if input
        .session_key
        .as_ref()
        .is_some_and(|key| *key != session_key(&cashier))
    {
        invalid!(session_key => "Pengguna atau cabang yang dibuka sudah berganti. Muat ulang halaman kasir.");
    }

    // Already saved: stock and the open bill may look different now because of this very sale.
    if let Some(client_id) = input.client_id.as_deref().filter(|id| !id.is_empty())
        && let Some(saved) = sales::find_sent(client_id).await?
    {
        if input.expected_total.is_some_and(|expected| expected != saved.total) {
            invalid!(client_id => format!(
                "Penjualan sebelumnya ternyata sudah tersimpan sebagai {}. Periksa di riwayat, lalu mulai transaksi baru.",
                saved.receipt_no,
            ));
        }

        return Ok(Json(SaleReceipt::new(&saved, &StoreClock::load().await?)?));
    }

    // Sales made offline earlier are taken as they happened; only new sales wait for the closing.
    if input.sold_at.is_none() && drawer::stale_shift_of(cashier.id).await?.is_some() {
        invalid!(shift => "Shift sebelumnya belum ditutup. Tutup shift dulu sebelum mencatat penjualan.");
    }
    if Setting::require_shift().await? && drawer::open_shift_of(cashier.id).await?.is_none() {
        invalid!(shift => "Buka shift dulu sebelum mencatat penjualan.");
    }

    let clock = StoreClock::load().await?;
    let serves_tables = Branch::serves_tables().await?;
    let table_number = match serves_tables {
        true => open_bill_actions::ensure_table_number(input.table_number.as_deref(), false, "").await?,
        false => None,
    };
    let open_bill_id = input.open_bill_id.filter(|_| serves_tables);
    let mut sale = input.into_sale();
    sale.table_number = table_number;

    if !serves_tables {
        sale.order_type = OrderType::Takeaway;
    }

    let bill = match open_bill_id {
        Some(id) => {
            let bill = OpenBill::query()
                .filter(OpenBill::id.eq(id) & OpenBill::branch_id.eq(Branch::current_id()))
                .with(OpenBill::items)
                .first()
                .await?;

            let Some(bill) = bill else {
                invalid!(open_bill_id => "Pesanan ini sudah dibayar atau dihapus. Muat ulang halaman kasir.");
            };

            // The customer may be paying the same order from the table.
            let used: Vec<u64> = sale
                .payments
                .iter()
                .flatten()
                .filter_map(|payment| payment.qris_charge_id)
                .collect();
            Box::pin(table_payments::close_or_fail(&bill, &used)).await?;

            Some(bill)
        }
        None => None,
    };

    let transaction = sales::create(&sale, &cashier).await?;
    let still_cooking = sale
        .sold_at
        .is_none_or(|sold_at| sold_at > laravel::now().timestamp().minus(KITCHEN_MINUTES.minutes()));

    // Pesanan terbuka yang dilunasi dihapus setelah penjualan tersimpan, dan tiketnya ditautkan ke transaksi.
    match bill {
        Some(bill) => {
            kitchen::link_open_bill_ticket(&bill, &transaction).await?;
            open_bill_actions::delete(&bill).await?;
        }
        None if serves_tables && still_cooking => {
            kitchen::create_for_transaction(&transaction).await?;
        }
        None => {}
    }

    Ok(Json(SaleReceipt::new(&transaction, &clock)?))
}

/// The receipt summary the cashier screen shows once a sale is recorded.
#[derive(Serialize)]
pub struct SaleReceipt {
    id: u64,
    receipt_no: String,
    receipt_url: String,
    date: String,
    order_type: OrderType,
    order_label: String,
    table_number: Option<String>,
    customer_name: Option<String>,
    order_note: Option<String>,
    items: Vec<SaleReceiptItem>,
    subtotal: i64,
    discount: i64,
    tax_rate: f64,
    tax: i64,
    total: i64,
    cash: i64,
    change: i64,
    payment_method: PaymentMethod,
    payment_method_label: &'static str,
    customer: Option<CustomerPayload>,
    points_earned: i64,
    points_redeemed: i64,
    points_discount: i64,
    voucher_code: Option<String>,
    voucher_discount: i64,
    adjustment: i64,
    payments: Vec<SaleReceiptPayment>,
}

#[derive(Serialize)]
struct CustomerPayload {
    id: u64,
    name: String,
    phone: Option<String>,
    points: i64,
    debt: i64,
}

#[derive(Serialize)]
struct SaleReceiptItem {
    name: String,
    price: i64,
    qty: i64,
    subtotal: i64,
    discount: i64,
    note: Option<String>,
    modifiers: Option<String>,
    net_subtotal: i64,
}

#[derive(Serialize)]
struct SaleReceiptPayment {
    method: PaymentMethod,
    method_label: &'static str,
    amount: i64,
}

impl SaleReceipt {
    fn new(transaction: &Transaction, clock: &StoreClock) -> laravel::Result<Self> {
        Ok(Self {
            id: transaction.id,
            receipt_no: transaction.receipt_no.clone(),
            receipt_url: route!(transactions::receipt::show, transaction)?,
            date: clock.stamp(transaction.created_at),
            order_type: transaction.order_type,
            order_label: transaction.order_label(),
            table_number: transaction.table_number.clone(),
            customer_name: transaction.customer_name.clone(),
            order_note: transaction.order_note.clone(),
            items: transaction
                .items
                .iter()
                .map(|item| SaleReceiptItem {
                    name: item.product_name.clone(),
                    price: item.price,
                    qty: item.qty,
                    subtotal: item.subtotal,
                    discount: item.discount,
                    note: item.note.clone(),
                    modifiers: item.modifier_summary(),
                    net_subtotal: item.net_subtotal(),
                })
                .collect(),
            subtotal: transaction.subtotal,
            discount: transaction.discount,
            tax_rate: transaction.tax_rate.to_f64().unwrap_or(0.0),
            tax: transaction.tax,
            total: transaction.total,
            cash: transaction.cash,
            change: transaction.change,
            payment_method: transaction.payment_method,
            payment_method_label: transaction.payment_method.label(),
            customer: transaction.customer.as_ref().map(|customer| CustomerPayload {
                id: customer.id,
                name: customer.name.clone(),
                phone: customer.phone.clone(),
                points: customer.points,
                debt: customer.debt,
            }),
            points_earned: transaction.points_earned,
            points_redeemed: transaction.points_redeemed,
            points_discount: transaction.points_discount,
            voucher_code: transaction.voucher_code.clone(),
            voucher_discount: transaction.voucher_discount,
            adjustment: transaction.adjustment,
            payments: transaction
                .payments
                .iter()
                .map(|payment| SaleReceiptPayment {
                    method: payment.method,
                    method_label: payment.method.label(),
                    amount: payment.amount,
                })
                .collect(),
        })
    }
}
