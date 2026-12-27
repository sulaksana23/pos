use app::models::{Product, ProductUnit, Transaction, TransactionItem, User};
use laravel::model::create;
use laravel::testing::prelude::*;
use serde_json::json;

async fn noodles() -> laravel::Result<Product> {
    create!(Product {
        sku: "MI-001",
        name: "Mi Instan",
        price: 3_500,
        cost: 2_800,
        stock: 100,
    })
    .await
}

#[laravel::test]
async fn admins_add_pack_sizes_that_cashiers_can_sell(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let cashier = User::factory().create().await?;
    let noodles = noodles().await?;

    app.post(format!("/products/{}/units", noodles.id))
        .acting_as(&cashier)
        .json(json!({ "name": "Dus", "qty": 40, "price": 130_000 }))
        .await
        .assert_forbidden();

    app.post(format!("/products/{}/units", noodles.id))
        .acting_as(&admin)
        .json(json!({ "name": "Dus", "qty": 40, "price": 130_000, "barcode": "8990001" }))
        .await
        .assert_redirect_to(format!("/products/{}/edit", noodles.id));

    app.post(format!("/products/{}/units", noodles.id))
        .acting_as(&admin)
        .json(json!({ "name": "Dus", "qty": 20, "price": 65_000 }))
        .await
        .assert_invalid(&["name"]);

    app.get("/kasir")
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .equals("products.0.units.0.name", "Dus")
        .equals("products.0.units.0.barcode", "8990001");

    Ok(())
}

#[laravel::test]
async fn a_box_sells_at_its_price_and_takes_its_size_from_stock(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let noodles = noodles().await?;
    let box_of_40 = create!(ProductUnit {
        product_id: noodles.id,
        name: "Dus",
        qty: 40,
        price: 130_000,
    })
    .await?;

    app.post("/kasir")
        .acting_as(&admin)
        .json(json!({
            "items": [
                { "product_id": noodles.id, "qty": 2, "unit_id": box_of_40.id },
                { "product_id": noodles.id, "qty": 3 },
            ],
            "cash": 300_000,
        }))
        .await
        .assert_ok()
        .assert_json_path("total", 270_500);

    assert_eq!(Product::query().first_or_fail().await?.stock, 17);

    let boxes = TransactionItem::query()
        .filter(TransactionItem::unit_qty.eq(40))
        .first_or_fail()
        .await?;
    assert_eq!(boxes.product_name, "Mi Instan (Dus)");
    assert_eq!(boxes.cost, 112_000);

    // Only 17 left: half a box short.
    app.post("/kasir")
        .acting_as(&admin)
        .json(json!({ "items": [{ "product_id": noodles.id, "qty": 1, "unit_id": box_of_40.id }], "cash": 200_000 }))
        .await
        .assert_invalid(&["items"]);

    let sale = Transaction::query().first_or_fail().await?;
    app.post(format!("/transactions/{}/returns", sale.id))
        .acting_as(&admin)
        .json(json!({ "reason": "Dus penyok", "items": { boxes.id.to_string(): 1 } }))
        .await
        .assert_redirect();

    assert_eq!(Product::query().first_or_fail().await?.stock, 57);

    Ok(())
}

#[laravel::test]
async fn a_unit_of_another_product_is_refused(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let noodles = noodles().await?;
    let other = create!(Product {
        sku: "GL-001",
        name: "Gula",
        price: 17_000,
        cost: 15_000,
        stock: 100,
    })
    .await?;
    let sack = create!(ProductUnit {
        product_id: other.id,
        name: "Karung",
        qty: 50,
        price: 800_000,
    })
    .await?;

    app.post("/kasir")
        .acting_as(&admin)
        .json(json!({ "items": [{ "product_id": noodles.id, "qty": 1, "unit_id": sack.id }], "cash": 900_000 }))
        .await
        .assert_invalid(&["items"]);

    Ok(())
}
