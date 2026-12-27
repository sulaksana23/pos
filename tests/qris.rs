use app::actions::qris;
use app::models::{Product, QrisCharge, QrisStatus, User};
use laravel::http::client;
use laravel::model::{create, update};
use laravel::testing::prelude::*;
use serde_json::json;

fn app_with_midtrans() -> Application {
    app::testing::configure()
        .with_env("POS_MIDTRANS_SERVER_KEY", "SB-Mid-server-test")
        .create()
}

async fn coffee() -> laravel::Result<Product> {
    create!(Product {
        sku: "KP-001",
        name: "Kopi",
        price: 15_000,
        cost: 5_000,
        stock: 10,
    })
    .await
}

fn qris_payment(charge_id: u64, amount: i64, product_id: u64) -> serde_json::Value {
    json!({
        "items": [{ "product_id": product_id, "qty": 1 }],
        "payments": [{ "method": "qris", "amount": amount, "qris_charge_id": charge_id }],
    })
}

#[laravel::test(app = app_with_midtrans)]
async fn a_qris_code_is_generated_and_settled_before_the_sale(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = coffee().await?;
    let http = client::fake()
        .with(
            "*/v2/charge",
            json!({ "qr_string": "00020101021226…", "transaction_status": "pending" }),
        )
        .with("*/status", json!({ "transaction_status": "settlement" }));

    let response = app
        .post("/qris-charges")
        .acting_as(&cashier)
        .json(json!({ "amount": 15_000 }))
        .await;
    response.assert_ok().assert_json_path("status", "pending");
    let charge = QrisCharge::query().first_or_fail().await?;
    http.assert_sent(|request| {
        request.url() == "https://api.sandbox.midtrans.com/v2/charge"
            && request.data()["payment_type"] == "qris"
            && request.data()["transaction_details"]["gross_amount"] == 15_000
    });

    // Not paid yet: checkout refuses it.
    app.post("/kasir")
        .acting_as(&cashier)
        .json(qris_payment(charge.id, 15_000, coffee.id))
        .await
        .assert_invalid(&["payments"]);

    app.get(format!("/qris-charges/{}", charge.id))
        .acting_as(&cashier)
        .await
        .assert_ok()
        .assert_json_path("status", "paid");

    app.post("/kasir")
        .acting_as(&cashier)
        .json(qris_payment(charge.id, 15_000, coffee.id))
        .await
        .assert_ok();

    // A code pays for one sale only.
    app.post("/kasir")
        .acting_as(&cashier)
        .json(qris_payment(charge.id, 15_000, coffee.id))
        .await
        .assert_invalid(&["payments"]);

    Ok(())
}

#[laravel::test(app = app_with_midtrans)]
async fn a_code_for_another_amount_is_refused(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = coffee().await?;
    let charge = create!(QrisCharge {
        order_id: "POS-1",
        branch_id: 1,
        user_id: cashier.id,
        amount: 10_000,
        qr_string: "x",
    })
    .await?;
    update!(QrisCharge::query() { status: QrisStatus::Paid }).await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(qris_payment(charge.id, 15_000, coffee.id))
        .await
        .assert_invalid(&["payments"]);

    Ok(())
}

#[laravel::test(app = app_with_midtrans)]
async fn midtrans_notifications_need_a_valid_signature(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    create!(QrisCharge {
        order_id: "POS-1",
        branch_id: 1,
        user_id: cashier.id,
        amount: 15_000,
        qr_string: "x",
    })
    .await?;
    let notification = |signature: String| {
        json!({
            "order_id": "POS-1",
            "status_code": "200",
            "gross_amount": "15000.00",
            "transaction_status": "settlement",
            "signature_key": signature,
        })
    };

    app.post("/api/midtrans/notification")
        .json(notification("palsu".into()))
        .await
        .assert_forbidden();
    assert_eq!(QrisCharge::query().first_or_fail().await?.status, QrisStatus::Pending);

    let signature = qris::signature("POS-1", "200", "15000.00", "SB-Mid-server-test");
    app.post("/api/midtrans/notification")
        .json(notification(signature))
        .await
        .assert_ok();
    assert_eq!(QrisCharge::query().first_or_fail().await?.status, QrisStatus::Paid);

    Ok(())
}

#[laravel::test]
async fn qris_codes_need_a_midtrans_key(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;

    app.post("/qris-charges")
        .acting_as(&cashier)
        .json(json!({ "amount": 15_000 }))
        .await
        .assert_invalid(&["amount"]);

    Ok(())
}
