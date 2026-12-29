use laravel::inertia;
use laravel::prelude::*;

use crate::actions::stock_counts;
use crate::models::{Branch, StockCount};

pub async fn store(count: StockCount) -> laravel::Result<Redirect> {
    if count.branch_id != Branch::current_id() {
        laravel::abort!(404);
    }

    stock_counts::submit(&count).await?;
    inertia::flash(
        "success",
        "Hasil hitung dikirim. Admin akan memeriksa dan menyetujuinya.",
    )?;

    Ok(Redirect::to(format!("/stock-counts/{}", count.id)))
}
