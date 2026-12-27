use crate::models::{Product, Promotion};
use crate::support::clock::StoreClock;

/// Promotions running right now, by the shop's clock.
pub async fn running() -> laravel::Result<Vec<Promotion>> {
    let clock = StoreClock::load().await?;
    let now = laravel::now().timestamp();
    let (today, time) = (clock.date_of(now), clock.time(now));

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
