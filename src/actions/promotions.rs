use laravel::time::Timestamp;

use crate::models::{Product, Promotion};
use crate::support::clock::StoreClock;

/// Promotions running at that moment, by the shop's clock.
pub async fn running(at: Timestamp) -> laravel::Result<Vec<Promotion>> {
    let clock = StoreClock::load().await?;
    let (today, time) = (clock.date_of(at), clock.time(at));

    Ok(Promotion::query()
        .filter(Promotion::is_active.eq(true))
        .get()
        .await?
        .into_iter()
        .filter(|promotion| promotion.runs_at(today, &time))
        .collect())
}

/// The promotion that takes the most off this line, never more than what is left to pay.
pub fn best<'a>(
    running: &'a [Promotion],
    product: &Product,
    unit_price: i64,
    qty: i64,
    left: i64,
) -> Option<(&'a Promotion, i64)> {
    running
        .iter()
        .filter(|promotion| promotion.covers(product))
        .map(|promotion| (promotion, promotion.discount(unit_price, qty).min(left)))
        .filter(|(_, discount)| *discount > 0)
        .max_by_key(|(_, discount)| *discount)
}
