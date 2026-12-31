use laravel::prelude::*;
use serde_json::{Value, json};

use crate::actions::drawer;
use crate::http::handlers::kasir;
use crate::http::handlers::tables::active_tables;
use crate::models::{Branch, Setting, User};

/// Everything the app keeps on the phone so it can sell without the server.
pub async fn show(Authenticated(cashier): Authenticated<User>) -> laravel::Result<Json<Value>> {
    let tables: Vec<String> = active_tables().await?.into_iter().map(|table| table.number).collect();

    Ok(Json(json!({
        "session_key": kasir::session_key(&cashier),
        "user": { "id": cashier.id, "name": cashier.name, "role": cashier.role },
        "store": {
            "name": Setting::store_name().await?,
            "branch": Branch::current().await?.name,
            "address": Branch::current_address().await?,
            "phone": Branch::current_phone().await?,
            "serves_tables": Branch::serves_tables().await?,
        },
        "tables": tables,
        "tax_rate": kasir::default_tax_rate().await,
        "cash_rounding": Setting::cash_rounding().await?,
        "max_discount": kasir::max_discount_for(&cashier).await?,
        "needs_shift": Setting::require_shift().await? && drawer::open_shift_of(cashier.id).await?.is_none(),
        "promotions": kasir::running_promotions().await?,
        "products": kasir::menu().await?,
    })))
}
