pub mod receipt;

use laravel::db::Builder;
use laravel::inertia::{self, Page, props};
use laravel::prelude::*;
use laravel::time::civil::Date;
use laravel::time::tz::TimeZone;
use serde::Serialize;
use serde_json::json;

use crate::models::{Transaction, TransactionItem, TransactionPolicy, TransactionStatus, User};

#[laravel::query]
#[derive(Serialize)]
pub struct TransactionFilters {
    #[validate(max_length(64))]
    pub q: Option<String>,
    pub from: Option<Date>,
    pub to: Option<Date>,
}

#[derive(Serialize)]
struct TransactionRow {
    id: u64,
    receipt_no: String,
    created_at: String,
    cashier: String,
    items_count: u64,
    items_qty: i64,
    total: i64,
    payment_method_label: &'static str,
    order_label: String,
    status: TransactionStatus,
}

pub async fn index(
    Authenticated(user): Authenticated<User>,
    Query(filters): Query<TransactionFilters>,
) -> laravel::Result<Page> {
    let (from, to) = date_range(filters.from, filters.to);

    let transactions = matching(&user, &filters, from, to)?
        .with(Transaction::user)
        .with_count(Transaction::items)
        .with_sum(Transaction::items, TransactionItem::qty)
        .latest(Transaction::created_at)
        .order_by(Transaction::id.desc())
        .paginate(15)
        .await?
        .with_query_string()
        .map(|transaction| TransactionRow {
            id: transaction.id,
            receipt_no: transaction.receipt_no.clone(),
            created_at: transaction.created_at.format("%d/%m/%Y %H:%M").to_string(),
            cashier: transaction.user.name.clone(),
            items_count: transaction.items.count(),
            items_qty: transaction.items.sum(TransactionItem::qty),
            total: transaction.total,
            payment_method_label: transaction.payment_method.label(),
            order_label: transaction.order_label(),
            status: transaction.status,
        });

    let completed = || -> laravel::Result<Builder<Transaction>> {
        Ok(matching(&user, &filters, from, to)?.filter(Transaction::status.eq(TransactionStatus::Completed)))
    };

    let summary = json!({
        "count": matching(&user, &filters, from, to)?.count().await?,
        "total": completed()?.sum(Transaction::total).await?.unwrap_or(0),
        "items": TransactionItem::query()
            .filter(TransactionItem::transaction_id.is_in(completed()?.select_column(Transaction::id)))
            .sum(TransactionItem::qty)
            .await?
            .unwrap_or(0),
    });

    Ok(inertia::render(
        "Transactions/Index",
        props! {
            transactions,
            summary,
            filters => json!({
                "q": filters.q,
                "from": from.map(|date| date.to_string()),
                "to": to.map(|date| date.to_string()),
            }),
        },
    ))
}

pub async fn show(Authenticated(user): Authenticated<User>, transaction: Transaction) -> laravel::Result<Page> {
    user.authorize(TransactionPolicy::view, &transaction).await?;

    let mut transaction = transaction;
    transaction
        .load((Transaction::user, Transaction::items, Transaction::payments))
        .await?;

    let payments: Vec<_> = transaction
        .payments
        .iter()
        .map(|payment| json!({ "method_label": payment.method.label(), "amount": payment.amount }))
        .collect();

    Ok(inertia::render(
        "Transactions/Show",
        props! {
            transaction => json!({
                "id": transaction.id,
                "receipt_no": transaction.receipt_no,
                "created_at": transaction.created_at.format("%d/%m/%Y %H:%M").to_string(),
                "cashier": transaction.user.name,
                "subtotal": transaction.subtotal,
                "discount": transaction.discount,
                "tax_rate": transaction.tax_rate.to_f64().unwrap_or(0.0),
                "tax": transaction.tax,
                "total": transaction.total,
                "cash": transaction.cash,
                "change": transaction.change,
                "payment_method": transaction.payment_method,
                "payment_method_label": transaction.payment_method.label(),
                "order_type": transaction.order_type,
                "order_label": transaction.order_label(),
                "table_number": transaction.table_number,
                "customer_name": transaction.customer_name,
                "order_note": transaction.order_note,
                "points_earned": transaction.points_earned,
                "points_redeemed": transaction.points_redeemed,
                "points_discount": transaction.points_discount,
                "voucher_code": transaction.voucher_code,
                "voucher_discount": transaction.voucher_discount,
                "receipt_url": route!(receipt::show, &transaction)?,
                "status": transaction.status,
                "items": transaction.items.iter().map(|item| json!({
                    "id": item.id,
                    "product_id": item.product_id,
                    "product_name": item.product_name,
                    "product_category": item.product_category,
                    "price": item.price,
                    "qty": item.qty,
                    "subtotal": item.subtotal,
                    "discount": item.discount,
                    "note": item.note,
                    "modifiers": item.modifier_summary(),
                    "net_subtotal": item.net_subtotal(),
                })).collect::<Vec<_>>(),
                "payments": payments,
            }),
        },
    ))
}

/// Transactions the user may see that match the filters: cashiers see only their own sales.
fn matching(
    user: &User,
    filters: &TransactionFilters,
    from: Option<Date>,
    to: Option<Date>,
) -> laravel::Result<Builder<Transaction>> {
    let mut query = Transaction::query().filter(Transaction::receipt_no.contains_if_some(filters.q.clone()));

    if !user.is_admin() {
        query = query.filter(Transaction::user_id.eq(user.id));
    }

    if let Some(from) = from {
        query = query.filter(Transaction::created_at.ge(start_of(from)?));
    }

    if let Some(to) = to {
        query = query.filter(Transaction::created_at.lt(start_of(to.tomorrow()?)?));
    }

    Ok(query)
}

/// Swaps a reversed range so that "from" is never after "to".
fn date_range(from: Option<Date>, to: Option<Date>) -> (Option<Date>, Option<Date>) {
    match (from, to) {
        (Some(from), Some(to)) if from > to => (Some(to), Some(from)),
        range => range,
    }
}

fn start_of(date: Date) -> laravel::Result<laravel::time::Timestamp> {
    Ok(date.to_zoned_datetime(TimeZone::UTC)?.timestamp())
}
