use app::models::{Product, User};
use laravel::model::create;
use laravel::testing::prelude::*;
use serde_json::{Value, json};

#[laravel::test]
async fn a_sale_prints_one_numbered_label_per_cup(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let other = User::factory().create().await?;
    let tea = create!(Product {
        sku: "TEH",
        name: "Es Teh",
        price: 5_000,
        stock: 10,
        is_active: true,
    })
    .await?;
    let coffee = create!(Product {
        sku: "KOPI",
        name: "Kopi Susu",
        price: 18_000,
        stock: 10,
        is_active: true,
    })
    .await?;

    let sold = app
        .post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [
                { "product_id": tea.id, "qty": 2, "note": "Less sugar" },
                { "product_id": coffee.id, "qty": 1 },
            ],
            "cash": 50_000,
            "payment_method": "cash",
        }))
        .await;
    sold.assert_ok();
    let labels = format!("/transactions/{}/labels", sold.json()["id"]);

    app.get(&labels)
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .component("OrderLabels")
        .satisfies("labels", |labels: Vec<Value>| {
            labels.len() == 3
                && labels[0]["name"] == "Es Teh"
                && labels[0]["note"] == "Less sugar"
                && labels[1]["number"] == 2
                && labels[2]["name"] == "Kopi Susu"
                && labels[2]["total"] == 3
        });
    app.get(&labels).acting_as(&other).await.assert_forbidden();

    Ok(())
}
