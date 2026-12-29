use app::models::{Product, RecipeItem, TransactionItem, User};
use laravel::model::create;
use laravel::testing::prelude::*;
use serde_json::json;

async fn ingredient(sku: &str, name: &str, cost: i64, stock: i64) -> laravel::Result<Product> {
    create!(Product {
        sku,
        name,
        price: 0,
        cost,
        stock,
        is_active: true,
        is_ingredient: true,
        unit_name: Some("gram".to_owned()),
    })
    .await
}

/// Kopi Susu: 18 g coffee (Rp100/g) and 150 ml milk (Rp20/ml), so Rp4.800 a cup.
async fn kopi_susu() -> laravel::Result<(Product, Product, Product)> {
    let coffee = ingredient("BHN-KOPI", "Kopi bubuk", 100, 1_000).await?;
    let milk = ingredient("BHN-SUSU", "Susu", 20, 400).await?;
    let latte = create!(Product {
        sku: "KS-1",
        name: "Kopi Susu",
        price: 18_000,
        stock: 0,
        is_active: true,
    })
    .await?;

    for (item, qty) in [(&coffee, 18), (&milk, 150)] {
        create!(RecipeItem {
            product_id: latte.id,
            ingredient_id: item.id,
            qty,
        })
        .await?;
    }

    Ok((latte, coffee, milk))
}

fn sale(product: &Product, qty: i64) -> serde_json::Value {
    json!({ "items": [{ "product_id": product.id, "qty": qty }], "cash": 100_000, "payment_method": "cash" })
}

#[laravel::test]
async fn selling_a_recipe_uses_its_ingredients_and_costs_what_they_cost(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let (latte, coffee, milk) = kopi_susu().await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(sale(&latte, 2))
        .await
        .assert_ok();

    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 1_000 - 36);
    assert_eq!(Product::find_or_fail(milk.id).await?.stock, 400 - 300);
    assert_eq!(Product::find_or_fail(latte.id).await?.stock, 0);
    assert_eq!(TransactionItem::query().first_or_fail().await?.cost, 4_800);

    Ok(())
}

#[laravel::test]
async fn a_sale_needing_more_than_the_ingredients_left_is_refused(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let (latte, coffee, _) = kopi_susu().await?;

    // 400 ml of milk makes two cups, not three.
    app.post("/kasir")
        .acting_as(&cashier)
        .json(sale(&latte, 3))
        .await
        .assert_invalid(&["items"]);
    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 1_000);

    Ok(())
}

#[laravel::test]
async fn the_cashier_sees_portions_left_and_never_the_ingredients(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let (latte, coffee, _) = kopi_susu().await?;

    app.get("/kasir")
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .has_count("products", 1)
        .first("products", |product| {
            product.equals("name", "Kopi Susu").equals("stock", 2).etc()
        });
    app.post("/kasir")
        .acting_as(&cashier)
        .json(sale(&coffee, 1))
        .await
        .assert_invalid(&["items"]);
    assert_eq!(latte.stock, 0);

    Ok(())
}

#[laravel::test]
async fn voiding_a_recipe_sale_puts_the_ingredients_back(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let (latte, coffee, milk) = kopi_susu().await?;

    let sold = app.post("/kasir").acting_as(&admin).json(sale(&latte, 1)).await;
    sold.assert_ok();
    let id = sold.json()["id"].as_u64().unwrap();

    app.post(format!("/transactions/{id}/void"))
        .acting_as(&admin)
        .json(json!({ "reason": "Salah input" }))
        .await
        .assert_redirect_to(format!("/transactions/{id}"));

    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 1_000);
    assert_eq!(Product::find_or_fail(milk.id).await?.stock, 400);

    Ok(())
}

#[laravel::test]
async fn admins_build_a_recipe_from_ingredients_only(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let cashier = User::factory().create().await?;
    let coffee = ingredient("BHN-KOPI", "Kopi bubuk", 100, 1_000).await?;
    let tea = create!(Product {
        sku: "TEH",
        name: "Teh",
        price: 5_000,
        stock: 10,
        is_active: true,
    })
    .await?;
    let latte = create!(Product {
        sku: "KS-1",
        name: "Kopi Susu",
        price: 18_000,
        is_active: true,
    })
    .await?;
    let path = format!("/products/{}/recipe-items", latte.id);

    app.post(&path)
        .acting_as(&cashier)
        .json(json!({ "ingredient_id": coffee.id, "qty": 18 }))
        .await
        .assert_forbidden();
    app.post(&path)
        .acting_as(&admin)
        .json(json!({ "ingredient_id": tea.id, "qty": 1 }))
        .await
        .assert_invalid(&["ingredient_id"]);
    app.post(&path)
        .acting_as(&admin)
        .json(json!({ "ingredient_id": coffee.id, "qty": 18 }))
        .await
        .assert_redirect_to(format!("/products/{}/edit", latte.id));

    app.get(format!("/products/{}/edit", latte.id))
        .acting_as(&admin)
        .await
        .assert_inertia()
        .has_count("recipe", 1)
        .first("recipe", |row| row.equals("qty", 18).equals("cost", 1_800).etc());

    Ok(())
}
