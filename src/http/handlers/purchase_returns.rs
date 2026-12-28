use std::collections::HashMap;

use laravel::db;
use laravel::inertia;
use laravel::prelude::*;

use crate::actions::purchasing::{self, SentBack};
use crate::models::{ActivityLog, Purchase, User, VendorReturnReason};
use crate::support::money;

/// Goods going back to the supplier, by purchase item.
#[laravel::input]
#[validate(authenticated)]
pub struct VendorReturnForm {
    #[validate(required)]
    pub qty: HashMap<u64, i64>,
    #[validate(required)]
    pub reason: VendorReturnReason,
    #[validate(max_length(255))]
    pub note: Option<String>,
}

pub async fn store(
    Authenticated(user): Authenticated<User>,
    purchase: Purchase,
    Valid(form): Valid<VendorReturnForm>,
) -> laravel::Result<Redirect> {
    let note = form.note.as_deref().map(str::trim).filter(|note| !note.is_empty());
    let lines: Vec<SentBack> = form
        .qty
        .iter()
        .map(|(item_id, qty)| SentBack {
            item_id: *item_id,
            qty: *qty,
        })
        .collect();

    let sent_back =
        db::transaction(async |_| purchasing::return_to_vendor(purchase.id, user.id, form.reason, note, lines).await)
            .await?;

    ActivityLog::record(
        Some(user.id),
        None,
        "purchase.return",
        format!("Retur {} ke supplier dari {}", sent_back.code, purchase.code),
        Some(("purchases", purchase.id)),
        Some(serde_json::json!({ "total": sent_back.total, "reason": form.reason })),
    )
    .await?;

    inertia::flash(
        "success",
        format!(
            "Retur {} tercatat. Hutang ke supplier berkurang {}.",
            sent_back.code,
            money::rupiah(sent_back.total)
        ),
    )?;

    Ok(Redirect::to(format!("/purchases/{}", purchase.id)))
}
