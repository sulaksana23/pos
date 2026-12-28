use laravel::http::client;
use laravel::model::{create, update};
use serde_json::{Value, json};
use sha2::{Digest, Sha512};

use crate::config::pos::Pos;
use crate::models::{Branch, QrisCharge, QrisStatus, User};

fn server_key() -> Option<String> {
    laravel::config()
        .section::<Pos>()
        .midtrans_server_key
        .clone()
        .filter(|key| !key.trim().is_empty())
}

pub fn enabled() -> bool {
    server_key().is_some()
}

fn base_url() -> &'static str {
    if laravel::config().section::<Pos>().midtrans_production {
        "https://api.midtrans.com"
    } else {
        "https://api.sandbox.midtrans.com"
    }
}

fn key() -> laravel::Result<String> {
    server_key().ok_or_else(|| laravel::Error::msg("POS_MIDTRANS_SERVER_KEY belum diisi."))
}

/// Asks Midtrans for a QRIS code for `amount`.
pub async fn charge(amount: i64, user: &User) -> laravel::Result<QrisCharge> {
    let order_id = format!("POS-{}", laravel::str::uuid7());
    let response: Value = client::post(format!("{}/v2/charge", base_url()))
        .basic_auth(key()?, "")
        .json(json!({
            "payment_type": "qris",
            "transaction_details": { "order_id": order_id, "gross_amount": amount },
        }))
        .ensure_successful()
        .await?
        .json()?;

    let Some(qr_string) = response["qr_string"].as_str() else {
        let message = response["status_message"].as_str().unwrap_or("tanpa keterangan");
        return Err(laravel::Error::msg(format!("Midtrans menolak QRIS: {message}")));
    };

    create!(QrisCharge {
        order_id: &order_id,
        branch_id: Branch::current_id(),
        user_id: user.id,
        amount,
        qr_string,
    })
    .await
}

/// Reads the latest status from Midtrans while the code is still waiting.
pub async fn refresh(charge: QrisCharge) -> laravel::Result<QrisCharge> {
    if charge.status != QrisStatus::Pending {
        return Ok(charge);
    }

    let answer = client::get(format!("{}/v2/{}/status", base_url(), charge.order_id))
        .basic_auth(key()?, "")
        .await;
    // Out of reach: the code keeps waiting, and the next check or the notification settles it.
    let Ok(response) = answer.and_then(|answer| answer.json::<Value>()) else {
        return Ok(charge);
    };
    let status = QrisStatus::from_midtrans(response["transaction_status"].as_str().unwrap_or_default());

    record(&charge.order_id, status).await?;

    Ok(QrisCharge { status, ..charge })
}

/// Switches off a code nobody paid. When it turns out to be paid, its status becomes paid instead.
pub async fn expire(charge: QrisCharge) -> laravel::Result<QrisCharge> {
    // Whatever this answers, the status asked next decides; an unreachable Midtrans expires codes by itself.
    let _ = client::post(format!("{}/v2/{}/expire", base_url(), charge.order_id))
        .basic_auth(key()?, "")
        .await;
    let charge = refresh(charge).await?;

    if charge.status != QrisStatus::Pending {
        return Ok(charge);
    }

    record(&charge.order_id, QrisStatus::Failed).await?;

    Ok(QrisCharge {
        status: QrisStatus::Failed,
        ..charge
    })
}

/// Applies a Midtrans payment notification, trusting it only with a valid signature.
pub async fn notify(payload: &Value) -> laravel::Result<bool> {
    let text = |key: &str| payload[key].as_str().unwrap_or_default();
    let expected = signature(text("order_id"), text("status_code"), text("gross_amount"), &key()?);

    if expected != text("signature_key") {
        return Ok(false);
    }

    record(text("order_id"), QrisStatus::from_midtrans(text("transaction_status"))).await?;

    Ok(true)
}

pub fn signature(order_id: &str, status_code: &str, gross_amount: &str, server_key: &str) -> String {
    hex::encode(Sha512::digest(format!(
        "{order_id}{status_code}{gross_amount}{server_key}"
    )))
}

async fn record(order_id: &str, status: QrisStatus) -> laravel::Result<()> {
    if status == QrisStatus::Pending {
        return Ok(());
    }

    // A code we already closed can still turn out to be paid.
    let from: &[QrisStatus] = match status {
        QrisStatus::Paid => &[QrisStatus::Pending, QrisStatus::Failed],
        _ => &[QrisStatus::Pending],
    };

    update!(QrisCharge::query().filter(QrisCharge::order_id.eq(order_id) & QrisCharge::status.is_in(from)) {
        status,
    })
    .await?;

    Ok(())
}
