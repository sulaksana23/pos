use app::models::{Product, StockAdjustment, StockAdjustmentReason, StockCount, StockCountStatus, User};
use laravel::model::create;
use laravel::testing::prelude::*;
use serde_json::{Value, json};

async fn product(sku: &str, stock: i64) -> laravel::Result<Product> {
    create!(Product {
        sku,
        name: format!("Barang {sku}"),
        price: 10_000,
        cost: 4_000,
        stock,
        is_active: true,
    })
    .await
}

async fn start(app: &Application, user: &User) -> laravel::Result<StockCount> {
    app.post("/stock-counts").acting_as(user).json(json!({})).await;

    StockCount::query()
        .order_by(StockCount::id.desc())
        .first_or_fail()
        .await
}

#[laravel::test]
async fn a_cashier_counts_blind_and_an_admin_approves_the_difference(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let admin = User::factory().admin().create().await?;
    let tea = product("TEH", 20).await?;
    let count = start(&app, &cashier).await?;
    let page = format!("/stock-counts/{}", count.id);

    app.post(format!("{page}/items"))
        .acting_as(&cashier)
        .json(json!({ "product_id": tea.id, "counted": 17 }))
        .await
        .assert_redirect_to(&page);

    app.get(&page)
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .satisfies("items", |items: Vec<Value>| {
            items[0]["counted"] == 17 && items[0].get("expected").is_none()
        });

    // Two sold while counting: the 3 missing are taken from what is left, not reset to 17.
    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({ "items": [{ "product_id": tea.id, "qty": 2 }], "cash": 20_000, "payment_method": "cash" }))
        .await
        .assert_ok();

    app.post(format!("{page}/submission"))
        .acting_as(&cashier)
        .await
        .assert_redirect_to(&page);
    app.post(format!("{page}/approval"))
        .acting_as(&cashier)
        .await
        .assert_forbidden();

    app.get(&page)
        .acting_as(&admin)
        .await
        .assert_inertia()
        .satisfies("items", |items: Vec<Value>| {
            items[0]["expected"] == 20 && items[0]["difference"] == -3 && items[0]["value"] == -12_000
        });
    app.post(format!("{page}/approval"))
        .acting_as(&admin)
        .await
        .assert_redirect_to(&page);

    assert_eq!(Product::find_or_fail(tea.id).await?.stock, 20 - 2 - 3);
    assert_eq!(
        StockCount::find_or_fail(count.id).await?.status,
        StockCountStatus::Approved
    );
    let adjustment = StockAdjustment::query().first_or_fail().await?;
    assert_eq!(adjustment.reason, StockAdjustmentReason::StockOpname);
    assert_eq!(adjustment.qty_change, -3);

    Ok(())
}

#[laravel::test]
async fn a_branch_runs_one_count_at_a_time_and_a_submitted_count_is_locked(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let admin = User::factory().admin().create().await?;
    let tea = product("TEH", 5).await?;
    let count = start(&app, &cashier).await?;
    let page = format!("/stock-counts/{}", count.id);

    app.post("/stock-counts")
        .acting_as(&admin)
        .json(json!({}))
        .await
        .assert_invalid(&["note"]);
    app.post(format!("{page}/submission"))
        .acting_as(&cashier)
        .await
        .assert_invalid(&["count"]);

    app.post(format!("{page}/items"))
        .acting_as(&cashier)
        .json(json!({ "product_id": tea.id, "counted": 5 }))
        .await;
    app.post(format!("{page}/submission")).acting_as(&cashier).await;
    app.post(format!("{page}/items"))
        .acting_as(&cashier)
        .json(json!({ "product_id": tea.id, "counted": 1 }))
        .await
        .assert_invalid(&["counted"]);

    app.delete(&page)
        .acting_as(&admin)
        .await
        .assert_redirect_to("/stock-counts");
    assert_eq!(
        StockCount::find_or_fail(count.id).await?.status,
        StockCountStatus::Cancelled
    );
    assert_eq!(Product::find_or_fail(tea.id).await?.stock, 5);
    start(&app, &cashier).await?;

    Ok(())
}

#[laravel::test]
async fn the_database_refuses_a_second_unfinished_count(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let count = start(&app, &cashier).await?;

    let second = create!(StockCount {
        branch_id: count.branch_id,
        user_id: cashier.id,
        status: StockCountStatus::Submitted,
    })
    .await;
    assert!(second.is_err_and(|error| laravel::db::is_unique_violation(&error)));

    Ok(())
}
