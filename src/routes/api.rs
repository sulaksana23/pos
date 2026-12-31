use laravel::auth::Authenticate;
use laravel::http::middleware::CacheHeaders;
use laravel::prelude::*;
use serde_json::json;

use crate::http::handlers::{kasir, mobile, qris_charges};
use crate::http::middleware::{ensure_active_device, same_branch};

pub fn routes(route: &mut Router) {
    route.get("/version", async || Json(json!({ "laravel": laravel::VERSION })));
    route.post("/midtrans/notification", qris_charges::notify);

    route.post("/tokens", mobile::tokens::store);
    route
        .middleware((Authenticate, ensure_active_device, same_branch))
        .group(|route| {
            route.delete("/tokens/current", mobile::tokens::destroy);
            // Phones ask every half minute; an unchanged catalog is answered without its contents.
            route
                .get("/catalog", mobile::catalog::show)
                .middleware(CacheHeaders::new().private().no_cache().etag());
            route.post("/sales", kasir::store);
            route.get("/shifts/current", mobile::shifts::show);
            route.post("/shifts", mobile::shifts::store);
            route.post("/shifts/{cashier_shift}/close", mobile::shifts::close);
        });
}
