use std::collections::HashSet;

use laravel::db;
use laravel::inertia::{self, Page, props};
use laravel::model::{create, update};
use laravel::prelude::*;
use laravel::time::civil::Date;
use laravel::validation::{Rule, Rules, invalid};
use serde::Serialize;
use serde_json::{Value, json};

use crate::actions::{purchasing, restock, stock};
use crate::models::{
    ActivityLog, Branch, PaymentMethod, Product, Purchase, PurchaseItem, PurchasePayment, PurchaseReceipt,
    PurchaseReturn, PurchaseStatus, Supplier, User, VendorReturnReason,
};
use crate::support::clock::StoreClock;
use crate::support::money;

#[laravel::query]
#[derive(Serialize)]
pub struct PurchaseFilters {
    pub status: Option<PurchaseStatus>,
    pub supplier_id: Option<u64>,
    pub unpaid: Option<String>,
}

#[laravel::input]
#[validate(authenticated, rules = Self::rules)]
pub struct PurchaseForm {
    #[validate(required, exists(Supplier::id))]
    pub supplier_id: u64,
    #[validate(required, today_or_before)]
    pub ordered_at: Date,
    #[validate(after_or_equal(ordered_at))]
    pub due_date: Option<Date>,
    #[validate(after_or_equal(ordered_at))]
    pub not_after: Option<Date>,
    #[validate(max_length(255))]
    pub note: Option<String>,
    #[validate(required, min_items(1), max_items(100))]
    pub items: Vec<PurchaseItemForm>,
    pub receive_now: Option<bool>,
}

impl PurchaseForm {
    async fn rules(&self, _request: &Request, rules: Rules) -> laravel::Result<Rules> {
        let supplier = Rule::exists(Supplier::id).filter(Supplier::is_active.eq(true));

        Ok(rules.field("supplier_id", [supplier]))
    }
}

#[laravel::input]
pub struct PurchaseItemForm {
    #[validate(required, exists(Product::id))]
    pub product_id: u64,
    #[validate(required, min_value(1), max_value(1_000_000))]
    pub qty: i64,
    #[validate(required, min_value(0), max_value(100_000_000))]
    pub cost: i64,
    pub expires_at: Option<Date>,
}

#[laravel::input]
#[validate(authenticated)]
pub struct PurchasePaymentForm {
    #[validate(required, min_value(1))]
    pub amount: i64,
    #[validate(required, today_or_before)]
    pub paid_at: Date,
    #[validate(required, one_of([PaymentMethod::Cash, PaymentMethod::Qris, PaymentMethod::Transfer, PaymentMethod::Card]))]
    pub payment_method: PaymentMethod,
    #[validate(max_length(255))]
    pub note: Option<String>,
}

fn is_truthy(value: Option<&str>) -> bool {
    matches!(value, Some("1" | "true" | "on" | "yes"))
}

fn cleaned(value: &Option<String>) -> Option<String> {
    value
        .as_deref()
        .map(str::trim)
        .filter(|text| !text.is_empty())
        .map(str::to_owned)
}

pub async fn index(Query(filters): Query<PurchaseFilters>) -> laravel::Result<Page> {
    let unpaid = is_truthy(filters.unpaid.as_deref());

    let clock = StoreClock::load().await?;

    let query = || {
        let mut query = Purchase::query().filter(Purchase::branch_id.eq(Branch::current_id()));

        if let Some(status) = filters.status {
            query = query.filter(Purchase::status.eq(status));
        }

        if let Some(supplier_id) = filters.supplier_id {
            query = query.filter(Purchase::supplier_id.eq(supplier_id));
        }

        if unpaid {
            query = query.filter(Purchase::unpaid());
        }

        query
    };

    let purchases = query()
        .with(Purchase::supplier)
        .order_by(Purchase::ordered_at.desc())
        .order_by(Purchase::id.desc())
        .paginate(15)
        .await?
        .with_query_string()
        .map(|purchase| {
            json!({
                "id": purchase.id,
                "code": purchase.code,
                "ordered_at": purchase.ordered_at.to_string(),
                "supplier_name": purchase.supplier.name,
                "status": purchase.status,
                "status_label": purchase.status_label(),
                "total": purchase.total,
                "paid_amount": purchase.paid_amount,
                "outstanding": purchase.outstanding(),
                "due_date": purchase.due_date.map(|date| date.to_string()),
                "is_overdue": purchase.is_overdue(clock.today()),
                "not_after": purchase.not_after.map(|date| date.to_string()),
                "is_past_not_after": purchase.is_past_not_after(clock.today()),
            })
        });

    let unpaid_purchases: Vec<Purchase> = Purchase::query()
        .filter(Purchase::branch_id.eq(Branch::current_id()) & Purchase::unpaid())
        .get()
        .await?;
    let summary = json!({
        "ordered": Purchase::query().filter(Purchase::branch_id.eq(Branch::current_id()) & Purchase::status.is_in([PurchaseStatus::Ordered, PurchaseStatus::PartiallyReceived])).count().await?,
        "debt": unpaid_purchases.iter().map(Purchase::outstanding).sum::<i64>(),
        "overdue": unpaid_purchases.iter().filter(|purchase| purchase.is_overdue(clock.today())).count(),
    });

    let suppliers: Vec<Value> = Supplier::query()
        .order_by(Supplier::name)
        .get()
        .await?
        .iter()
        .map(|supplier| json!({ "id": supplier.id, "name": supplier.name }))
        .collect();

    Ok(inertia::render(
        "Purchases/Index",
        props! {
            purchases,
            summary,
            suppliers,
            filters => json!({
                "status": filters.status,
                "supplier_id": filters.supplier_id,
                "unpaid": unpaid,
            }),
        },
    ))
}

pub async fn create() -> laravel::Result<Page> {
    let suppliers: Vec<Value> = Supplier::query()
        .filter(Supplier::is_active.eq(true))
        .order_by(Supplier::name)
        .get()
        .await?
        .iter()
        .map(|supplier| json!({ "id": supplier.id, "name": supplier.name, "payment_terms": supplier.payment_terms }))
        .collect();

    let levels = stock::levels().await?;
    let products: Vec<Value> = Product::query()
        .order_by(Product::name)
        .get()
        .await?
        .iter()
        .map(|product| {
            json!({
                "id": product.id,
                "label": format!("{} ({})", product.name, product.sku),
                "cost": product.cost,
                "stock": levels.of(product),
            })
        })
        .collect();

    let suggestions: Vec<Value> = restock::suggestions()
        .await?
        .iter()
        .map(|suggestion| {
            json!({
                "product_id": suggestion.product.id,
                "qty": suggestion.qty,
                "cost": suggestion.product.cost,
            })
        })
        .collect();

    Ok(inertia::render(
        "Purchases/Create",
        props! {
            suppliers,
            products,
            suggestions,
        },
    ))
}

pub async fn store(
    Authenticated(user): Authenticated<User>,
    Valid(form): Valid<PurchaseForm>,
) -> laravel::Result<Redirect> {
    let mut seen: HashSet<u64> = HashSet::new();

    for item in &form.items {
        if !seen.insert(item.product_id) {
            invalid!(items => "Produk yang sama tidak boleh dimasukkan dua kali.");
        }
    }

    let product_ids: Vec<u64> = form.items.iter().map(|item| item.product_id).collect();
    let products: Vec<Product> = Product::query().filter(Product::id.is_in(&product_ids)).get().await?;

    // Without a date picked, the supplier's credit terms decide when the bill falls due.
    let terms = Supplier::find_or_fail(form.supplier_id).await?.payment_terms;
    let due_date = match form.due_date {
        Some(date) => Some(date),
        None if terms > 0 => Some(form.ordered_at.checked_add(terms.days())?),
        None => None,
    };

    let purchase = db::transaction(async |_| {
        let purchase = create!(Purchase {
            branch_id: Branch::current_id(),
            code: Purchase::next_code().await?,
            supplier_id: form.supplier_id,
            user_id: user.id,
            ordered_at: form.ordered_at,
            due_date,
            not_after: form.not_after,
            note: cleaned(&form.note).as_deref(),
        })
        .await?;

        let mut total = 0i64;

        for row in &form.items {
            let product = products
                .iter()
                .find(|product| product.id == row.product_id)
                .ok_or_else(|| laravel::Error::msg("Produk tidak ditemukan."))?;
            let subtotal = row.qty * row.cost;
            total += subtotal;

            create!(PurchaseItem {
                purchase_id: purchase.id,
                product_id: row.product_id,
                product_name: product.name.clone(),
                qty: row.qty,
                cost: row.cost,
                subtotal,
                expires_at: row.expires_at,
            })
            .await?;
        }

        update!(Purchase::query().filter(Purchase::id.eq(purchase.id)) { total }).await?;

        if form.receive_now.unwrap_or(false) {
            purchasing::receive(purchase.id, user.id, None, None).await?;
        }

        Ok(purchase)
    })
    .await?;

    inertia::flash("success", format!("Pembelian {} berhasil dibuat.", purchase.code))?;

    Ok(Redirect::to(format!("/purchases/{}", purchase.id)))
}

pub async fn show(purchase: Purchase) -> laravel::Result<Page> {
    let clock = StoreClock::load().await?;
    let purchase = Purchase::query()
        .filter(Purchase::id.eq(purchase.id))
        .with((
            Purchase::supplier,
            Purchase::user,
            Purchase::received_by_user,
            Purchase::items,
            Purchase::payments.with(PurchasePayment::user),
            Purchase::receipts.with((PurchaseReceipt::user, PurchaseReceipt::items)),
            Purchase::returns.with((PurchaseReturn::user, PurchaseReturn::items)),
        ))
        .first_or_fail()
        .await?;
    let name_of = |item_id: u64| {
        purchase
            .items
            .iter()
            .find(|item| item.id == item_id)
            .map(|item| item.product_name.clone())
            .unwrap_or_default()
    };

    let payment_methods: Vec<Value> = PaymentMethod::CHOICES
        .into_iter()
        .map(|method| json!({ "value": method, "label": method.label() }))
        .collect();
    let return_reasons: Vec<Value> = VendorReturnReason::CHOICES
        .into_iter()
        .map(|reason| json!({ "value": reason, "label": reason.label() }))
        .collect();

    let payload = json!({
        "id": purchase.id,
        "code": purchase.code,
        "status": purchase.status,
        "status_label": purchase.status_label(),
        "ordered_at": purchase.ordered_at.to_string(),
        "due_date": purchase.due_date.map(|date| date.to_string()),
        "not_after": purchase.not_after.map(|date| date.to_string()),
        "is_past_not_after": purchase.is_past_not_after(clock.today()),
        "note": purchase.note,
        "total": purchase.total,
        "returned_total": purchase.returned_total,
        "payable": purchase.payable(),
        "paid_amount": purchase.paid_amount,
        "outstanding": purchase.outstanding(),
        "overpaid": purchase.overpaid(),
        "is_overdue": purchase.is_overdue(clock.today()),
        "supplier": { "id": purchase.supplier.id, "name": purchase.supplier.name },
        "created_by": purchase.user.name,
        "received_by": purchase.received_by_user.as_ref().map(|user| user.name.clone()),
        "received_at": purchase.received_at.map(|at| clock.stamp(at)),
        "items": purchase.items.iter().map(|item| json!({
            "id": item.id,
            "product_name": item.product_name,
            "qty": item.qty,
            "received_qty": item.received_qty,
            "returned_qty": item.returned_qty,
            "outstanding_qty": item.outstanding_qty(),
            "returnable_qty": item.returnable_qty(),
            "cost": item.cost,
            "subtotal": item.subtotal,
            "expires_at": item.expires_at.map(|date| date.to_string()),
        })).collect::<Vec<_>>(),
        "receipts": purchase.receipts.iter().map(|receipt| json!({
            "id": receipt.id,
            "code": receipt.code,
            "received_at": clock.stamp(receipt.created_at),
            "user": receipt.user.name,
            "note": receipt.note,
            "items": receipt.items.iter().map(|line| json!({
                "product_name": name_of(line.purchase_item_id),
                "qty": line.qty,
                "expires_at": line.expires_at.map(|date| date.to_string()),
            })).collect::<Vec<_>>(),
        })).collect::<Vec<_>>(),
        "returns": purchase.returns.iter().map(|sent_back| json!({
            "id": sent_back.id,
            "code": sent_back.code,
            "returned_at": clock.stamp(sent_back.created_at),
            "user": sent_back.user.name,
            "reason_label": sent_back.reason.label(),
            "note": sent_back.note,
            "total": sent_back.total,
            "items": sent_back.items.iter().map(|line| json!({
                "product_name": line.product_name,
                "qty": line.qty,
                "subtotal": line.subtotal,
            })).collect::<Vec<_>>(),
        })).collect::<Vec<_>>(),
        "payments": purchase.payments.iter().map(|payment| json!({
            "paid_at": payment.paid_at.to_string(),
            "method_label": payment.method_label(),
            "amount": payment.amount,
            "cashier": payment.user.name,
            "note": payment.note,
        })).collect::<Vec<_>>(),
    });

    Ok(inertia::render(
        "Purchases/Show",
        props! {
            purchase => payload,
            paymentMethods => payment_methods,
            returnReasons => return_reasons,
        },
    ))
}

pub async fn cancel(
    Authenticated(user): Authenticated<User>,
    purchase: Purchase,
    request: Request,
) -> laravel::Result<Redirect> {
    if purchase.status == PurchaseStatus::PartiallyReceived {
        let dropped = purchasing::close_short(purchase.id).await?;
        ActivityLog::record(
            Some(user.id),
            Some(&request.ip().to_string()),
            "purchase.close",
            format!("Tutup sisa PO {}", purchase.code),
            Some(("purchases", purchase.id)),
            Some(json!({ "dropped": dropped })),
        )
        .await?;
        inertia::flash(
            "success",
            format!(
                "Sisa PO {} ditutup. Tagihan berkurang {}.",
                purchase.code,
                money::rupiah(dropped)
            ),
        )?;

        return Ok(Redirect::to(format!("/purchases/{}", purchase.id)));
    }

    if purchase.status != PurchaseStatus::Ordered {
        inertia::flash("error", "Hanya pesanan yang belum diterima yang bisa dibatalkan.")?;

        return Ok(Redirect::to(format!("/purchases/{}", purchase.id)));
    }

    let overpaid = purchasing::cancel(purchase.id).await?;

    let ip = request.ip().to_string();
    ActivityLog::record(
        Some(user.id),
        Some(&ip),
        "purchase.cancel",
        format!("Batalkan pembelian {}", purchase.code),
        Some(("purchases", purchase.id)),
        Some(json!({ "total": purchase.total })),
    )
    .await?;

    let message = if overpaid > 0 {
        format!(
            "Pembelian {} dibatalkan. Tagih kembali {} yang sudah dibayar ke supplier.",
            purchase.code,
            money::rupiah(overpaid)
        )
    } else {
        format!("Pembelian {} dibatalkan.", purchase.code)
    };
    inertia::flash("success", message)?;

    Ok(Redirect::to(format!("/purchases/{}", purchase.id)))
}

/// Records a supplier debt payment (installment or full).
pub async fn store_payment(
    Authenticated(user): Authenticated<User>,
    purchase: Purchase,
    Valid(form): Valid<PurchasePaymentForm>,
) -> laravel::Result<Redirect> {
    let note = cleaned(&form.note);

    db::transaction(async |_| {
        let locked = Purchase::query()
            .filter(Purchase::id.eq(purchase.id))
            .lock_for_update()
            .first_or_fail()
            .await?;

        if locked.status == PurchaseStatus::Cancelled {
            invalid!(amount => "Pembelian yang dibatalkan tidak bisa dibayar.");
        }

        let outstanding = locked.outstanding();

        if form.amount > outstanding {
            invalid!(amount => format!("Pembayaran melebihi sisa hutang ({}).", money::rupiah(outstanding)));
        }

        create!(PurchasePayment {
            branch_id: Branch::current_id(),
            purchase_id: locked.id,
            user_id: user.id,
            paid_at: form.paid_at,
            amount: form.amount,
            payment_method: form.payment_method,
            note: note.as_deref(),
        })
        .await?;

        update!(Purchase::query().filter(Purchase::id.eq(locked.id)) {
            paid_amount: locked.paid_amount + form.amount,
        })
        .await?;

        Ok(())
    })
    .await?;

    inertia::flash("success", "Pembayaran ke supplier tercatat.")?;

    Ok(Redirect::to(format!("/purchases/{}", purchase.id)))
}
