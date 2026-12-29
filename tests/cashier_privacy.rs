//! Kasir hanya mengasir: data pengelolaan toko (HPP, angka laci saat shift buka) tidak dikirim ke kasir.

use app::models::{Product, User};
use laravel::model::create;
use laravel::testing::prelude::*;
use serde_json::{Value, json};

async fn product() -> laravel::Result<Product> {
    create!(Product {
        name: "Kopi",
        sku: "KOPI",
        price: 10_000,
        cost: 5_000,
        stock: 50,
        is_active: true,
    })
    .await
}

#[laravel::test]
async fn kasir_does_not_receive_product_costs(app: Application) -> laravel::Result<()> {
    product().await?;
    let kasir = User::factory().create().await?;
    let admin = User::factory().admin().create().await?;

    app.get("/products")
        .acting_as(&kasir)
        .await
        .assert_inertia()
        .satisfies("products", |page: Value| {
            page["data"][0].get("cost").is_none() && page["data"][0]["price"] == 10_000
        });
    app.get("/products")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .satisfies("products", |page: Value| page["data"][0]["cost"] == 5_000);

    Ok(())
}

#[laravel::test]
async fn kasir_closes_a_shift_without_seeing_the_expected_cash(app: Application) -> laravel::Result<()> {
    let coffee = product().await?;
    let kasir = User::factory().create().await?;
    let admin = User::factory().admin().create().await?;

    app.post("/shifts")
        .acting_as(&kasir)
        .json(json!({ "opening_cash": 100_000 }))
        .await;
    app.post("/kasir")
        .acting_as(&kasir)
        .json(json!({ "items": [{ "product_id": coffee.id, "qty": 1 }], "cash": 10_000, "payment_method": "cash" }))
        .await
        .assert_ok();
    let shift = app::models::CashierShift::query().first_or_fail().await?;
    let page = format!("/shifts/{}", shift.id);

    app.get(&page)
        .acting_as(&kasir)
        .await
        .assert_inertia()
        .satisfies("shift.totals", |totals: Value| totals.is_null());
    app.get(&page)
        .acting_as(&admin)
        .await
        .assert_inertia()
        .equals("shift.totals.expected_cash", 110_000);

    app.post(format!("{page}/close"))
        .acting_as(&kasir)
        .json(json!({ "counted_cash": 110_000 }))
        .await;
    app.get(&page)
        .acting_as(&kasir)
        .await
        .assert_inertia()
        .equals("shift.totals.expected_cash", 110_000);

    Ok(())
}
