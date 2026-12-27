use laravel::inertia::{self, Page, props};

use crate::models::Setting;

/// The customer-facing screen; the cashier's tab feeds it through the browser, not the server.
pub async fn show() -> laravel::Result<Page> {
    let store_name = Setting::store_name().await.unwrap_or_else(|_| "POS".into());

    Ok(inertia::render("CustomerDisplay", props! { storeName => store_name }))
}
