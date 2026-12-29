use laravel::inertia;
use laravel::prelude::*;

use crate::actions::stock_counts;
use crate::models::{Branch, StockCount, User};

pub async fn store(
    Authenticated(user): Authenticated<User>,
    count: StockCount,
    request: Request,
) -> laravel::Result<Redirect> {
    if count.branch_id != Branch::current_id() {
        laravel::abort!(404);
    }

    stock_counts::approve(&count, &user, &request.ip().to_string()).await?;
    inertia::flash(
        "success",
        format!("Stok opname #{} disetujui dan stok sudah disesuaikan.", count.id),
    )?;

    Ok(Redirect::to(format!("/stock-counts/{}", count.id)))
}
