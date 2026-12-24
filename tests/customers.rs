use app::models::{Customer, Product, Setting, Transaction, TransactionStatus, User};
use laravel::model::create;
use laravel::testing::prelude::*;
use serde_json::{Value, json};

async fn product(price: i64) -> laravel::Result<Product> {
    create!(Product {
        sku: "KP-001",
        name: "Kopi Susu",
        price,
        cost: 10_000,
        stock: 50,
        stock_alert: 2,
    })
    .await
}

async fn enable_loyalty(earn_per: i64, point_value: i64) -> laravel::Result<()> {
    Setting::set("loyalty_earn_per", &earn_per.to_string()).await?;
    Setting::set("loyalty_point_value", &point_value.to_string()).await?;

    Ok(())
}

#[laravel::test]
async fn a_cashier_can_quick_add_and_search_customers(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;

    app.post("/customers")
        .acting_as(&cashier)
        .json(json!({ "name": "Siti", "phone": "0812-3456-7890" }))
        .await
        .assert_created()
        .assert_json_path("customer.phone", "081234567890");

    app.post("/customers")
        .acting_as(&cashier)
        .json(json!({ "name": "Siti Lain", "phone": "081234567890" }))
        .await
        .assert_invalid(&["phone"]);

    app.get("/customers/search?q=0812")
        .acting_as(&cashier)
        .await
        .assert_ok()
        .assert_json_count_at("customers", 1)
        .assert_json_path("customers.0.name", "Siti");

    Ok(())
}

#[laravel::test]
async fn a_sale_earns_points_on_net_spend_before_tax(app: Application) -> laravel::Result<()> {
    enable_loyalty(10_000, 0).await?;
    let customer = Customer::factory().create().await?;
    let coffee = product(50_000).await?;
    let cashier = User::factory().create().await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "discount": 5_000,
            "tax_rate": 10,
            "cash": 100_000,
            "customer_id": customer.id,
        }))
        .await
        .assert_ok()
        .assert_json_path("points_earned", 4)
        .assert_json_path("customer.points", 4);

    let transaction = Transaction::query().first_or_fail().await?;
    assert_eq!(transaction.customer_id, Some(customer.id));
    assert_eq!(transaction.customer_name.as_deref(), Some(customer.name.as_str()));
    assert_eq!(Customer::find_or_fail(customer.id).await?.points, 4);

    Ok(())
}

#[laravel::test]
async fn redeeming_points_discounts_the_total(app: Application) -> laravel::Result<()> {
    enable_loyalty(10_000, 1_000).await?;
    let customer = Customer::factory()
        .state(|customer, _| customer.points(20))
        .create()
        .await?;
    let coffee = product(50_000).await?;
    let cashier = User::factory().create().await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "cash": 50_000,
            "customer_id": customer.id,
            "redeem_points": 15,
        }))
        .await
        .assert_ok()
        .assert_json(json!({
            "total": 35_000,
            "points_discount": 15_000,
            "discount": 15_000,
            "points_earned": 3,
        }));

    assert_eq!(Customer::find_or_fail(customer.id).await?.points, 20 - 15 + 3);

    Ok(())
}

#[laravel::test]
async fn points_cannot_be_redeemed_beyond_the_balance_or_without_a_customer(app: Application) -> laravel::Result<()> {
    enable_loyalty(10_000, 1_000).await?;
    let customer = Customer::factory()
        .state(|customer, _| customer.points(5))
        .create()
        .await?;
    let coffee = product(50_000).await?;
    let cashier = User::factory().create().await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "cash": 50_000,
            "customer_id": customer.id,
            "redeem_points": 6,
        }))
        .await
        .assert_invalid(&["redeem_points"]);

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "cash": 50_000,
            "redeem_points": 1,
        }))
        .await
        .assert_invalid(&["redeem_points"]);

    assert_eq!(Transaction::query().count().await?, 0);
    assert_eq!(Customer::find_or_fail(customer.id).await?.points, 5);

    Ok(())
}

#[laravel::test]
async fn redeeming_is_rejected_when_the_point_value_is_disabled(app: Application) -> laravel::Result<()> {
    enable_loyalty(10_000, 0).await?;
    let customer = Customer::factory()
        .state(|customer, _| customer.points(10))
        .create()
        .await?;
    let coffee = product(50_000).await?;
    let cashier = User::factory().create().await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "cash": 50_000,
            "customer_id": customer.id,
            "redeem_points": 5,
        }))
        .await
        .assert_invalid(&["redeem_points"]);

    Ok(())
}

#[laravel::test]
async fn the_customer_page_lists_members_and_the_detail_shows_history(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let customer = Customer::factory()
        .state(|customer, _| customer.name("Budi Member"))
        .create()
        .await?;
    let coffee = product(50_000).await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "cash": 50_000,
            "customer_id": customer.id,
        }))
        .await
        .assert_ok();

    app.get("/customers")
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .component("Customers/Index")
        .first("customers.data", |row| {
            row.equals("name", "Budi Member")
                .equals("transactions_count", 1)
                .equals("spent_total", 50_000)
                .etc()
        });

    app.get(format!("/customers/{}", customer.id))
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .component("Customers/Show")
        .equals("stats.total", 50_000)
        .equals("stats.count", 1)
        .has_count("transactions.data", 1);

    app.get(format!("/customers/{}/edit", customer.id))
        .acting_as(&cashier)
        .await
        .assert_forbidden();
    app.delete(format!("/customers/{}", customer.id))
        .acting_as(&cashier)
        .await
        .assert_forbidden();

    let admin = User::factory().admin().create().await?;

    app.put(format!("/customers/{}", customer.id))
        .acting_as(&admin)
        .form([("name", "Budi Santoso"), ("phone", "0899")])
        .await
        .assert_redirect_to(format!("/customers/{}", customer.id));

    assert_eq!(Customer::find_or_fail(customer.id).await?.name, "Budi Santoso");

    Ok(())
}

#[laravel::test]
async fn deleting_a_customer_keeps_their_transactions(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let customer = Customer::factory().create().await?;
    let coffee = product(50_000).await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "cash": 50_000,
            "customer_id": customer.id,
        }))
        .await
        .assert_ok();

    let admin = User::factory().admin().create().await?;

    app.delete(format!("/customers/{}", customer.id))
        .acting_as(&admin)
        .await
        .assert_redirect_to("/customers");

    assert!(
        Customer::query()
            .filter(Customer::id.eq(customer.id))
            .first()
            .await?
            .is_none()
    );

    let transaction = Transaction::query().first_or_fail().await?;
    assert_eq!(transaction.customer_id, None);
    assert_eq!(transaction.status, TransactionStatus::Completed);

    Ok(())
}

#[laravel::test]
async fn the_customer_list_can_be_searched(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    Customer::factory()
        .state(|customer, _| customer.name("Siti Aminah"))
        .create()
        .await?;
    Customer::factory()
        .state(|customer, _| customer.name("Budi"))
        .create()
        .await?;

    app.get("/customers?q=siti")
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .component("Customers/Index")
        .satisfies("customers.data", |rows: Vec<Value>| {
            rows.len() == 1 && rows[0]["name"] == "Siti Aminah"
        });

    Ok(())
}
