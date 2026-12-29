use laravel::prelude::*;

use crate::actions::stock_counts;
use crate::models::{Branch, StockCount};

#[laravel::input]
#[validate(authenticated)]
pub struct CountedForm {
    #[validate(required)]
    pub product_id: u64,
    #[validate(required, min_value(0), max_value(100_000_000))]
    pub counted: i64,
}

pub async fn store(count: StockCount, Valid(form): Valid<CountedForm>) -> laravel::Result<Redirect> {
    if count.branch_id != Branch::current_id() {
        laravel::abort!(404);
    }

    stock_counts::record(&count, form.product_id, form.counted).await?;

    Ok(Redirect::to(format!("/stock-counts/{}", count.id)))
}
