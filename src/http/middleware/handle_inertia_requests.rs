use laravel::inertia::{self, Props, props};
use laravel::prelude::*;
use serde_json::json;

use crate::models::{Branch, Setting, StockTransfer, User};
use crate::support::clock::StoreClock;

pub struct HandleInertiaRequests;

impl inertia::Middleware for HandleInertiaRequests {
    async fn share(&self, request: &Request) -> laravel::Result<Props> {
        let user: Option<User> = request.user().await?;

        let branch = Branch::current().await?;
        let branches: Vec<_> = if user.is_some() {
            Branch::query()
                .filter(Branch::active())
                .order_by(Branch::id)
                .get()
                .await?
                .iter()
                .map(|branch| json!({ "id": branch.id, "name": branch.name, "business_type": branch.business_type }))
                .collect()
        } else {
            Vec::new()
        };

        // Kiriman stok yang menunggu diterima cabang ini; tampil sebagai badge di menu.
        let incoming_transfers = if user.is_some() {
            StockTransfer::query()
                .filter(StockTransfer::on_the_way() & StockTransfer::to_branch_id.eq(branch.id))
                .count()
                .await?
        } else {
            0
        };

        Ok(props! {
            incomingTransfers => incoming_transfers,
            version => env!("CARGO_PKG_VERSION"),
            today => StoreClock::load().await?.today().to_string(),
            branch => json!({ "id": branch.id, "name": branch.name, "business_type": branch.business_type }),
            branches,
            storeName => Setting::store_name().await?,
            servesTables => Branch::serves_tables().await?,
            name => laravel::config().app.name.clone(),
            auth => json!({
                "user": user.map(|user| json!({
                    "id": user.id,
                    "name": user.name,
                    "email": user.email,
                    "role": user.role,
                    "is_admin": user.is_admin(),
                    "is_superadmin": user.is_superadmin(),
                })),
            }),
            status => request.session().ok().and_then(|session| session.get::<String>("status")),
        })
    }

    fn error_page(&self) -> Option<&str> {
        Some("Error")
    }
}
