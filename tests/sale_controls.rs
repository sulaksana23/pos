use app::models::{ActivityLog, Customer, Product, Setting, Transaction, User};
use laravel::model::{create, update};
use laravel::testing::prelude::*;
use serde_json::json;

async fn coffee(price: i64, stock: i64) -> laravel::Result<Product> {
    create!(Product {
        sku: "KP-1",
        name: "Kopi",
        price,
        cost: 4_000,
        stock,
    })
    .await
}

async fn logged(action: &str) -> laravel::Result<u64> {
    ActivityLog::query()
        .filter(ActivityLog::action.eq(action))
        .count()
        .await
}

#[laravel::test]
async fn a_cashier_discount_is_capped_but_an_admin_one_is_not(app: Application) -> laravel::Result<()> {
    Setting::set("max_cashier_discount", "10").await?;
    let cashier = User::factory().create().await?;
    let admin = User::factory().admin().create().await?;
    let coffee = coffee(10_000, 10).await?;
    let sale = |discount: i64| {
        json!({
            "items": [{ "product_id": coffee.id, "qty": 2 }],
            "discount": discount,
            "cash": 20_000,
        })
    };

    app.post("/kasir")
        .acting_as(&cashier)
        .json(sale(2_001))
        .await
        .assert_invalid(&["discount"]);

    app.post("/kasir")
        .acting_as(&cashier)
        .json(sale(2_000))
        .await
        .assert_ok()
        .assert_json_path("total", 18_000);

    app.post("/kasir")
        .acting_as(&admin)
        .json(sale(5_000))
        .await
        .assert_ok()
        .assert_json_path("total", 15_000);

    assert_eq!(logged("transaction.discount").await?, 2);

    Ok(())
}

#[laravel::test]
async fn cash_totals_are_rounded_down_and_other_payments_are_not(app: Application) -> laravel::Result<()> {
    Setting::set("cash_rounding", "500").await?;
    let cashier = User::factory().create().await?;
    let coffee = coffee(18_150, 10).await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({ "items": [{ "product_id": coffee.id, "qty": 1 }], "cash": 20_000 }))
        .await
        .assert_ok()
        .assert_json_path("total", 18_000)
        .assert_json_path("adjustment", 150)
        .assert_json_path("change", 2_000);

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "payments": [{ "method": "transfer", "amount": 18_150 }],
        }))
        .await
        .assert_ok()
        .assert_json_path("total", 18_150)
        .assert_json_path("adjustment", 0);

    Ok(())
}

#[laravel::test]
async fn kasbon_stops_at_the_customers_limit(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = coffee(10_000, 10).await?;
    let customer = create!(Customer {
        name: "Sari",
        debt: 15_000,
        credit_limit: Some(20_000),
    })
    .await?;
    let sale = |qty: i64| {
        json!({
            "items": [{ "product_id": coffee.id, "qty": qty }],
            "customer_id": customer.id,
            "payments": [{ "method": "credit", "amount": qty * 10_000 }],
        })
    };

    app.post("/kasir")
        .acting_as(&cashier)
        .json(sale(1))
        .await
        .assert_invalid(&["payments"]);
    assert_eq!(Transaction::query().count().await?, 0);

    update!(Customer::query().filter(Customer::id.eq(customer.id)) { credit_limit: Some(25_000) }).await?;

    app.post("/kasir").acting_as(&cashier).json(sale(1)).await.assert_ok();
    assert_eq!(Customer::find_or_fail(customer.id).await?.debt, 25_000);

    Ok(())
}

#[laravel::test]
async fn an_offline_sale_keeps_its_receipt_and_day_even_when_stock_ran_out(app: Application) -> laravel::Result<()> {
    app.travel_to("2027-03-02T08:00:00Z".parse::<laravel::time::Timestamp>()?);
    let cashier = User::factory().create().await?;
    let coffee = coffee(10_000, 1).await?;

    let response = app
        .post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "client_id": "x1",
            "session_key": format!("{}-1", cashier.id),
            "sold_at": "2027-03-01T05:00:00Z",
            "expected_total": 18_000,
            "items": [{ "product_id": coffee.id, "qty": 2 }],
            "payments": [{ "method": "cash", "amount": 18_000 }],
        }))
        .await;

    response
        .assert_ok()
        .assert_json_path("total", 18_000)
        .assert_json_path("adjustment", 2_000);
    assert!(
        response.json()["receipt_no"]
            .as_str()
            .unwrap()
            .starts_with("TRX-20270301-")
    );
    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, -1);
    assert_eq!(logged("transaction.offline_review").await?, 1);

    Ok(())
}

#[laravel::test]
async fn an_offline_discount_over_the_cap_is_kept_and_flagged(app: Application) -> laravel::Result<()> {
    Setting::set("max_cashier_discount", "10").await?;
    let cashier = User::factory().create().await?;
    let coffee = coffee(10_000, 10).await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2 }],
            "discount": 5_000,
            "cash": 20_000,
            "sold_at": laravel::now().timestamp().to_string(),
        }))
        .await
        .assert_ok()
        .assert_json_path("total", 15_000);

    let review = ActivityLog::query()
        .filter(ActivityLog::action.eq("transaction.offline_review"))
        .first_or_fail()
        .await?;
    assert!(review.description.contains("diskon manual Rp 5.000 melewati batas 10%"));

    Ok(())
}
