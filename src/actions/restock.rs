use std::collections::HashMap;

use laravel::db::{self, col};
use laravel::prelude::*;

use crate::actions::{recipes, stock};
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

    // Products made from a recipe use up their ingredients, which are what gets bought.
    let recipe_book = recipes::all().await?;
    let made: Vec<(u64, i64)> = sold
        .iter()
        .filter(|(id, _)| recipe_book.contains_key(id))
        .map(|(id, qty)| (*id, *qty))
        .collect();
    for (product_id, qty) in made {
        for item in &recipe_book[&product_id] {
            *sold.entry(item.ingredient_id).or_default() += qty * item.qty;
        }
    }

    let levels = stock::levels().await?;

    Ok(Product::query()
        .filter(Product::active())
        .order_by(Product::name)
        .get()
        .await?
        .into_iter()
        .filter(|product| !recipe_book.contains_key(&product.id))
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

/// The products this branch sold most in the last month, best seller first.
pub async fn best_sellers(limit: u64) -> laravel::Result<Vec<u64>> {
    let clock = StoreClock::load().await?;
    let today = clock.today();
    let (since, _) = clock.days(today.minus((PACE_DAYS - 1).days()), today)?;
    let sold = || (col("transaction_items.qty") * col("transaction_items.unit_qty")).sum();

    db::table("transaction_items")
        .join(
            "transactions",
            col("transactions.id").eq(col("transaction_items.transaction_id")),
        )
        .filter(
            col("transactions.branch_id").eq(Branch::current_id())
                & col("transactions.created_at").ge(since)
                & col("transactions.voided_at").is_null(),
        )
        .group_by(["transaction_items.product_id"])
        .order_by(sold().desc())
        .order_by("transaction_items.product_id")
        .limit(limit)
        .pluck("transaction_items.product_id")
        .await
}
