use app::models::{Category, Product, User};
use laravel::model::create;
use laravel::testing::prelude::*;
use serde_json::{Value, json};

async fn product(sku: &str, category: Option<&str>) -> laravel::Result<Product> {
    create!(Product {
        sku,
        name: "Produk",
        category,
        price: 10_000,
        cost: 5_000,
        stock: 10,
        stock_alert: 2,
    })
    .await
}

#[laravel::test]
async fn a_cashier_cannot_manage_categories(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;

    app.get("/categories").acting_as(&cashier).await.assert_forbidden();
    app.post("/categories")
        .acting_as(&cashier)
        .form([("name", "Minuman")])
        .await
        .assert_forbidden();

    assert_eq!(Category::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn an_admin_can_create_categories_and_names_are_unique(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;

    app.post("/categories")
        .acting_as(&admin)
        .form([("name", "  Minuman "), ("is_active", "1")])
        .await
        .assert_redirect_to("/categories");

    let category = Category::query()
        .filter(Category::name.eq("Minuman"))
        .first_or_fail()
        .await?;
    assert!(category.is_active);

    app.post("/categories")
        .acting_as(&admin)
        .from("/categories")
        .form([("name", "Minuman")])
        .await
        .assert_redirect_back_with_errors(&["name"]);

    assert_eq!(Category::query().count().await?, 1);

    app.get("/categories")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Categories/Index")
        .equals(
            "categories",
            json!([{ "id": category.id, "name": "Minuman", "is_active": true, "products_count": 0 }]),
        )
        .equals("uncategorizedCount", 0);

    Ok(())
}

#[laravel::test]
async fn renaming_a_category_updates_its_products(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let category = create!(Category { name: "Minumn" }).await?;
    let coffee = product("KP-001", Some("Minumn")).await?;

    app.put(format!("/categories/{}", category.id))
        .acting_as(&admin)
        .form([("name", "Minuman"), ("is_active", "1")])
        .await
        .assert_redirect_to("/categories");

    assert_eq!(Category::find_or_fail(category.id).await?.name, "Minuman");
    assert_eq!(
        Product::find_or_fail(coffee.id).await?.category.as_deref(),
        Some("Minuman")
    );

    Ok(())
}

#[laravel::test]
async fn a_category_in_use_cannot_be_deleted(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let used = create!(Category { name: "Makanan" }).await?;
    let unused = create!(Category { name: "Kosong" }).await?;
    product("KP-001", Some("Makanan")).await?;

    let blocked = app.delete(format!("/categories/{}", used.id)).acting_as(&admin).await;
    blocked.assert_redirect_to("/categories");

    app.get("/categories")
        .acting_as(&admin)
        .with_cookies_from(&blocked)
        .await
        .assert_inertia()
        .has_flash("error");

    assert!(
        Category::query()
            .filter(Category::id.eq(used.id))
            .first()
            .await?
            .is_some()
    );

    let deleted = app.delete(format!("/categories/{}", unused.id)).acting_as(&admin).await;
    deleted.assert_redirect_to("/categories");

    app.get("/categories")
        .acting_as(&admin)
        .with_cookies_from(&deleted)
        .await
        .assert_inertia()
        .has_flash("success");

    assert!(
        Category::query()
            .filter(Category::id.eq(unused.id))
            .first()
            .await?
            .is_none()
    );

    Ok(())
}

#[laravel::test]
async fn the_category_page_counts_uncategorized_products(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    product("KP-001", None).await?;

    app.get("/categories")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Categories/Index")
        .equals("uncategorizedCount", 1)
        .satisfies("categories", |categories: Vec<Value>| categories.is_empty());

    Ok(())
}
