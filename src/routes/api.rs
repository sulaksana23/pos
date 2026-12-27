use laravel::prelude::*;
use serde_json::json;

use crate::http::handlers::qris_charges;

pub fn routes(route: &mut Router) {
    route.get("/version", async || Json(json!({ "laravel": laravel::VERSION })));
    route.post("/midtrans/notification", qris_charges::notify);
}
