use std::collections::HashMap;

use laravel::db;
use laravel::inertia;
use laravel::prelude::*;
use laravel::time::civil::Date;

use crate::actions::purchasing::{self, Delivered};
use crate::models::{Purchase, User};

/// One delivery: how many of each purchase item arrived, with expiry dates read off the goods.
/// Leaving `qty` out receives everything still owed.
#[laravel::input]
#[validate(authenticated)]
pub struct ReceiptForm {
    pub qty: Option<HashMap<u64, i64>>,
    pub expires: Option<HashMap<u64, Option<Date>>>,
    #[validate(max_length(255))]
    pub note: Option<String>,
}

pub async fn store(
    Authenticated(user): Authenticated<User>,
    purchase: Purchase,
    Valid(form): Valid<ReceiptForm>,
) -> laravel::Result<Redirect> {
    let expires = form.expires.unwrap_or_default();
    let note = form.note.as_deref().map(str::trim).filter(|note| !note.is_empty());

    let receipt = db::transaction(async |_| {
        let lines = match &form.qty {
            Some(quantities) => Some(
                quantities
                    .iter()
                    .map(|(item_id, qty)| Delivered {
                        item_id: *item_id,
                        qty: *qty,
                        expires_at: expires.get(item_id).copied().flatten(),
                    })
                    .collect(),
            ),
            None => {
                let items = purchase.items().get().await?;
                let mut lines = purchasing::everything_left(&items);

                for line in &mut lines {
                    if let Some(date) = expires.get(&line.item_id) {
                        line.expires_at = *date;
                    }
                }

                Some(lines)
            }
        };

        purchasing::receive(purchase.id, user.id, lines, note).await
    })
    .await?;

    inertia::flash(
        "success",
        format!(
            "Barang diterima ({}). Stok dan harga beli sudah diperbarui.",
            receipt.code
        ),
    )?;

    Ok(Redirect::to(format!("/purchases/{}", purchase.id)))
}
