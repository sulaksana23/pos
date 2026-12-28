use std::collections::HashMap;

use laravel::prelude::*;

use crate::actions::stock;
use crate::models::{Branch, Product, Transaction, TransactionItem};
use crate::support::clock::StoreClock;

/// Days of sales a restock should cover, and the window the sales pace is read from.
const COVER_DAYS: i64 = 14;
const PACE_DAYS: i64 = 30;

pub struct Suggestion {
    pub product: Product,
    pub qty: i64,
}

/// Products at or under their minimum here, with enough to reach twice the minimum or two
/// weeks of the last month's sales, whichever is more.
pub async fn suggestions() -> laravel::Result<Vec<Suggestion>> {
    let clock = StoreClock::load().await?;
    let today = clock.today();
    let (since, _) = clock.days(today.minus((PACE_DAYS - 1).days()), today)?;

    let sold_ids: Vec<u64> = Transaction::query()
        .filter(
            Transaction::branch_id.eq(Branch::current_id())
                & Transaction::created_at.ge(since)
                & Transaction::voided_at.is_null(),
        )
        .pluck(Transaction::id)
        .await?;
    let mut sold: HashMap<u64, i64> = HashMap::new();

    for item in TransactionItem::query()
        .filter(TransactionItem::transaction_id.is_in(&sold_ids))
        .get()
        .await?
    {
        *sold.entry(item.product_id).or_default() += item.qty * item.unit_qty;
    }

    let levels = stock::levels().await?;

    Ok(Product::query()
        .filter(Product::active())
        .order_by(Product::name)
        .get()
        .await?
        .into_iter()
        .map(|product| levels.apply(product))
        .filter(|product| product.stock <= product.stock_alert)
        .map(|product| {
            let pace = sold.get(&product.id).copied().unwrap_or(0);
            let target = (product.stock_alert * 2).max((pace * COVER_DAYS + PACE_DAYS - 1) / PACE_DAYS);
            let qty = (target - product.stock).max(1);

            Suggestion { product, qty }
        })
        .collect())
}
