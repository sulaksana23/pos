use app::models::{Product, Promotion, PromotionKind, TransactionItem, User};
use laravel::model::create;
use laravel::testing::prelude::*;
use serde_json::json;

async fn coffee() -> laravel::Result<Product> {
    create!(Product {
        sku: "KP-001",
        name: "Kopi",
        category: Some("Minuman"),
        price: 10_000,
        cost: 4_000,
        stock: 50,
    })
    .await
}

#[laravel::test]
async fn buy_two_get_one_takes_the_free_cups_off_at_checkout(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = coffee().await?;
    create!(Promotion {
        name: "Beli 2 gratis 1",
        kind: PromotionKind::FreeItems,
        product_id: Some(coffee.id),
        buy_qty: 2,
        free_qty: 1,
    })
    .await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({ "items": [{ "product_id": coffee.id, "qty": 7 }], "cash": 100_000 }))
        .await
        .assert_ok()
        .assert_json_path("total", 50_000);

    let item = TransactionItem::query().first_or_fail().await?;
    assert_eq!(item.discount, 20_000);
    assert_eq!(item.promotion.as_deref(), Some("Beli 2 gratis 1"));

    Ok(())
}

#[laravel::test]
async fn the_biggest_running_promotion_wins_and_expired_ones_are_ignored(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = coffee().await?;
    create!(Promotion {
        name: "Minuman 10%",
        kind: PromotionKind::Percent,
        category: Some("Minuman"),
        percent: 10,
    })
    .await?;
    create!(Promotion {
        name: "Semua 50% (sudah lewat)",
        kind: PromotionKind::Percent,
        percent: 50,
        ends_on: Some("2020-01-01".parse::<laravel::time::civil::Date>()?),
    })
    .await?;
    create!(Promotion {
        name: "Nonaktif",
        kind: PromotionKind::Percent,
        percent: 90,
        is_active: false,
    })
    .await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({ "items": [{ "product_id": coffee.id, "qty": 2 }], "cash": 50_000 }))
        .await
        .assert_ok()
        .assert_json_path("total", 18_000);

    Ok(())
}

#[laravel::test]
async fn admins_manage_promotions_and_cashiers_see_the_running_ones(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let cashier = User::factory().create().await?;
    let coffee = coffee().await?;

    app.post("/promotions")
        .acting_as(&cashier)
        .json(json!({ "name": "X", "kind": "percent", "percent": 10 }))
        .await
        .assert_forbidden();

    app.post("/promotions")
        .acting_as(&admin)
        .json(json!({ "name": "Happy hour", "kind": "percent", "start_time": "15:00" }))
        .await
        .assert_invalid(&["percent"]);

    app.post("/promotions")
        .acting_as(&admin)
        .json(json!({ "name": "Happy hour", "kind": "percent", "percent": 20, "start_time": "15:00" }))
        .await
        .assert_invalid(&["start_time"]);

    app.post("/promotions")
        .acting_as(&admin)
        .json(json!({ "name": "Kopi 2+1", "kind": "free_items", "product_id": coffee.id, "buy_qty": 2, "free_qty": 1 }))
        .await
        .assert_redirect_to("/promotions");

    app.get("/kasir")
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .equals("promotions.0.name", "Kopi 2+1")
        .equals("promotions.0.product_id", coffee.id);

    let promotion = Promotion::query().first_or_fail().await?;
    app.delete(format!("/promotions/{}", promotion.id))
        .acting_as(&admin)
        .await
        .assert_redirect_to("/promotions");
    assert_eq!(Promotion::query().count().await?, 0);

    Ok(())
}
