use laravel::prelude::*;
use laravel::validation::invalid;
use serde_json::{Value, json};

use crate::actions::{qris, table_payments};
use crate::models::{Branch, QrisCharge, User};
use crate::support::qr;

#[laravel::input]
#[validate(authenticated)]
pub struct QrisChargeForm {
    #[validate(required, min_value(1), max_value(1_000_000_000))]
    pub amount: i64,
}

pub async fn store(
    Authenticated(user): Authenticated<User>,
    Valid(form): Valid<QrisChargeForm>,
) -> laravel::Result<Json<Value>> {
    if !qris::enabled() {
        invalid!(amount => "QRIS otomatis belum diatur. Isi POS_MIDTRANS_SERVER_KEY di .env.");
    }

    let charge = qris::charge(form.amount, &user).await?;

    payload(&charge)
}

pub async fn show(charge: QrisCharge) -> laravel::Result<Json<Value>> {
    if charge.branch_id != Branch::current_id() {
        laravel::abort!(404);
    }

    payload(&qris::refresh(charge).await?)
}

/// Midtrans calls this when a payment changes; the signature, not the session, proves it.
pub async fn notify(Json(notification): Json<Value>) -> laravel::Result<Json<Value>> {
    if !qris::notify(&notification).await? {
        laravel::abort!(403);
    }

    table_payments::settle_order(notification["order_id"].as_str().unwrap_or_default()).await?;

    Ok(Json(json!({ "ok": true })))
}

fn payload(charge: &QrisCharge) -> laravel::Result<Json<Value>> {
    Ok(Json(json!({
        "id": charge.id,
        "amount": charge.amount,
        "status": charge.status,
        "qr_svg": qr::svg(&charge.qr_string, 6, 2)?,
    })))
}
