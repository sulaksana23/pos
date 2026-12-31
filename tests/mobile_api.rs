use app::models::{Product, Setting, Transaction, User};
use laravel::model::{create, update};
use laravel::testing::prelude::*;
use serde_json::{Value, json};

async fn sign_in(app: &Application, user: &User) -> String {
    let response = app
        .post("/api/tokens")
        .json(json!({ "email": user.email, "password": "password", "device_name": "HP Kasir" }))
        .await;
    response.assert_ok();

    response.json()["token"].as_str().unwrap().to_owned()
}

async fn coffee() -> laravel::Result<Product> {
    create!(Product {
        sku: "KP-1",
        name: "Kopi",
        price: 10_000,
        cost: 4_000,
        stock: 2,
    })
    .await
}

fn sale(cashier: &User, product: &Product) -> Value {
    json!({
        "client_id": "hp-1",
        "session_key": format!("{}-1", cashier.id),
        "expected_total": 20_000,
        "sold_at": laravel::now().timestamp().to_string(),
        "items": [{ "product_id": product.id, "qty": 2 }],
        "payments": [{ "method": "cash", "amount": 50_000 }],
    })
}

#[laravel::test]
async fn a_phone_signs_in_reads_the_catalog_and_signs_out(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    coffee().await?;

    app.get("/api/catalog")
        .header("accept", "application/json")
        .await
        .assert_status(401);

    let token = sign_in(&app, &cashier).await;
    app.get("/api/catalog")
        .token(&token)
        .await
        .assert_ok()
        .assert_json_path("session_key", format!("{}-1", cashier.id))
        .assert_json_path("products.0.name", "Kopi")
        .assert_json_path("products.0.stock", 2);

    app.delete("/api/tokens/current").token(&token).await.assert_status(204);
    app.get("/api/catalog").token(&token).await.assert_status(401);

    Ok(())
}

#[laravel::test]
async fn the_catalog_is_only_sent_again_after_a_change(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = coffee().await?;
    let token = sign_in(&app, &cashier).await;
    let etag = app
        .get("/api/catalog")
        .token(&token)
        .await
        .header("etag")
        .unwrap()
        .to_owned();

    app.get("/api/catalog")
        .token(&token)
        .header("if-none-match", &etag)
        .await
        .assert_status(304);

    app.post("/api/sales")
        .token(&token)
        .json(sale(&cashier, &coffee))
        .await
        .assert_ok();
    app.get("/api/catalog")
        .token(&token)
        .header("if-none-match", &etag)
        .await
        .assert_ok()
        .assert_json_path("products.0.stock", 0);

    Ok(())
}

#[laravel::test]
async fn a_wrong_password_or_inactive_account_gets_no_token(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let gone = User::factory().inactive().create().await?;

    for (email, password) in [(&cashier.email, "salah"), (&gone.email, "password")] {
        app.post("/api/tokens")
            .json(json!({ "email": email, "password": password, "device_name": "HP" }))
            .await
            .assert_invalid(&["email"]);
    }

    Ok(())
}

#[laravel::test]
async fn guessing_a_password_is_stopped_even_when_the_last_guess_is_right(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;

    for password in ["salah-1", "salah-2", "salah-3", "salah-4", "salah-5", "password"] {
        app.post("/api/tokens")
            .json(json!({ "email": cashier.email, "password": password, "device_name": "HP" }))
            .await
            .assert_invalid(&["email"]);
    }

    Ok(())
}

#[laravel::test]
async fn a_token_stops_working_once_the_account_is_deactivated(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let token = sign_in(&app, &cashier).await;
    update!(User::query().filter(User::id.eq(cashier.id)) { active: false }).await?;

    app.get("/api/catalog").token(&token).await.assert_status(401);

    Ok(())
}

#[laravel::test]
async fn changing_a_password_signs_every_phone_out(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let cashier = User::factory().create().await?;
    let token = sign_in(&app, &cashier).await;

    app.put(format!("/users/{}", cashier.id))
        .acting_as(&admin)
        .json(json!({
            "name": cashier.name,
            "email": cashier.email,
            "role": "kasir",
            "password": "password-baru",
            "password_confirmation": "password-baru",
        }))
        .await;

    app.get("/api/catalog").token(&token).await.assert_status(401);

    Ok(())
}

#[laravel::test]
async fn a_queued_sale_sent_twice_is_saved_once(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = coffee().await?;
    let token = sign_in(&app, &cashier).await;
    let sale = sale(&cashier, &coffee);

    let first = app.post("/api/sales").token(&token).json(sale.clone()).await;
    first.assert_ok().assert_json_path("change", 30_000);
    app.post("/api/sales")
        .token(&token)
        .json(sale)
        .await
        .assert_ok()
        .assert_json_path("receipt_no", first.json()["receipt_no"].clone());

    assert_eq!(Transaction::query().count().await?, 1);
    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 0);

    Ok(())
}

#[laravel::test]
async fn a_shift_is_opened_and_closed_from_the_phone(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = coffee().await?;
    Setting::set("require_shift", "1").await?;
    let token = sign_in(&app, &cashier).await;

    app.post("/api/sales")
        .token(&token)
        .json(sale(&cashier, &coffee))
        .await
        .assert_invalid(&["shift"]);

    let opened = app
        .post("/api/shifts")
        .token(&token)
        .json(json!({ "opening_cash": 100_000 }))
        .await;
    opened.assert_ok();
    let id = opened.json()["shift"]["id"].as_u64().unwrap();

    app.post("/api/sales")
        .token(&token)
        .json(sale(&cashier, &coffee))
        .await
        .assert_ok();
    app.post(format!("/api/shifts/{id}/close"))
        .token(&token)
        .json(json!({ "counted_cash": 119_000 }))
        .await
        .assert_ok()
        .assert_json_path("difference", -1_000);
    app.get("/api/shifts/current")
        .token(&token)
        .await
        .assert_ok()
        .assert_json_path("shift", Value::Null);

    Ok(())
}

/// The app rounds half a rupiah up; the server must agree or the printed total is refused.
#[test]
fn tax_rounds_half_a_rupiah_up() {
    for (amount, expected) in [(50, 1), (150, 2), (250, 3), (249, 2)] {
        assert_eq!(app::actions::sales::tax_for(amount, &1.into()), expected, "{amount}");
    }
}

#[laravel::test]
async fn a_free_sale_is_accepted(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let coffee = coffee().await?;
    let token = sign_in(&app, &admin).await;

    app.post("/api/sales")
        .token(&token)
        .json(json!({
            "client_id": "gratis",
            "expected_total": 0,
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "discount": 10_000,
            "payment_method": "cash",
            "cash": 0,
        }))
        .await
        .assert_ok()
        .assert_json_path("total", 0);

    Ok(())
}
