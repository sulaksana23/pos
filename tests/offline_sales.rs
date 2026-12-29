use app::models::{KitchenTicket, Product, Promotion, PromotionKind, Transaction, User};
use laravel::model::create;
use laravel::testing::prelude::*;
use laravel::time::Timestamp;
use serde_json::{Value, json};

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

fn sale(cashier: &User, product: &Product, extra: Value) -> Value {
    let mut sale = json!({
        "client_id": "a1b2c3",
        "session_key": format!("{}-1", cashier.id),
        "expected_total": 20_000,
        "sold_at": "2027-03-01T05:00:00.000Z",
        "items": [{ "product_id": product.id, "qty": 2 }],
        "payments": [{ "method": "cash", "amount": 20_000 }],
    });
    sale.as_object_mut().unwrap().extend(extra.as_object().unwrap().clone());

    sale
}

fn at(time: &str) -> Timestamp {
    time.parse().unwrap()
}

#[laravel::test]
async fn a_sale_sent_twice_is_saved_once_with_its_own_time(app: Application) -> laravel::Result<()> {
    app.travel_to(at("2027-03-01T08:00:00Z"));
    let cashier = User::factory().create().await?;
    let coffee = coffee().await?;

    let first = app
        .post("/kasir")
        .acting_as(&cashier)
        .json(sale(&cashier, &coffee, json!({})))
        .await;
    first.assert_ok();
    // This very sale emptied the stock, yet sending it again still gets the receipt.
    app.post("/kasir")
        .acting_as(&cashier)
        .json(sale(&cashier, &coffee, json!({})))
        .await
        .assert_ok()
        .assert_json_path("receipt_no", first.json()["receipt_no"].clone());

    assert_eq!(Transaction::query().count().await?, 1);
    assert_eq!(
        Transaction::query().first_or_fail().await?.created_at,
        at("2027-03-01T05:00:00Z")
    );
    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 0);
    // Served long ago, so the kitchen isn't told.
    assert_eq!(KitchenTicket::query().count().await?, 0);

    app.post("/kasir")
        .acting_as(&cashier)
        .json(sale(&cashier, &coffee, json!({ "expected_total": 5_000 })))
        .await
        .assert_invalid(&["client_id"]);

    Ok(())
}

#[laravel::test]
async fn the_time_stays_within_a_week_and_never_in_the_future(app: Application) -> laravel::Result<()> {
    app.travel_to(at("2027-03-01T08:00:00Z"));
    let cashier = User::factory().create().await?;
    let coffee = coffee().await?;

    for (client_id, sold_at) in [("baru", "2027-03-02T08:00:00Z"), ("lama", "2027-01-01T08:00:00Z")] {
        app.post("/kasir")
            .acting_as(&cashier)
            .json(sale(
                &cashier,
                &coffee,
                json!({
                    "client_id": client_id,
                    "sold_at": sold_at,
                    "expected_total": 10_000,
                    "items": [{ "product_id": coffee.id, "qty": 1 }],
                }),
            ))
            .await
            .assert_ok();
    }

    let times = Transaction::query()
        .order_by(Transaction::id)
        .pluck(Transaction::created_at)
        .await?;
    assert_eq!(times, [at("2027-03-01T08:00:00Z"), at("2027-02-22T08:00:00Z")]);

    Ok(())
}

#[laravel::test]
async fn promotions_follow_the_time_of_sale_and_the_printed_total_is_kept(app: Application) -> laravel::Result<()> {
    app.travel_to(at("2027-03-01T08:00:00Z"));
    let cashier = User::factory().create().await?;
    let coffee = coffee().await?;
    create!(Promotion {
        name: "Pagi",
        kind: PromotionKind::Percent,
        percent: 50,
        is_active: true,
        ends_on: Some("2027-02-28".parse::<laravel::time::civil::Date>()?),
    })
    .await?;
    let yesterday = "2027-02-28T05:00:00Z";

    app.post("/kasir")
        .acting_as(&cashier)
        .json(sale(&cashier, &coffee, json!({ "sold_at": yesterday })))
        .await
        .assert_ok()
        .assert_json_path("total", 20_000);

    app.post("/kasir")
        .acting_as(&cashier)
        .json(sale(
            &cashier,
            &coffee,
            json!({ "client_id": "d4e5f6", "sold_at": yesterday, "expected_total": 10_000 }),
        ))
        .await
        .assert_ok()
        .assert_json_path("total", 10_000);

    Ok(())
}

#[laravel::test]
async fn a_sale_of_another_user_or_branch_is_refused(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = coffee().await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(sale(&cashier, &coffee, json!({ "session_key": "999-1" })))
        .await
        .assert_invalid(&["session_key"]);
    assert_eq!(Transaction::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn offline_sales_still_sync_while_yesterdays_shift_waits_for_closing(app: Application) -> laravel::Result<()> {
    let coffee = coffee().await?;
    let cashier = User::factory().create().await?;

    app.travel_to(at("2027-03-01T01:00:00Z"));
    app.post("/shifts")
        .acting_as(&cashier)
        .json(json!({ "opening_cash": 50_000 }))
        .await;

    app.travel_to(at("2027-03-02T01:00:00Z"));
    app.post("/kasir")
        .acting_as(&cashier)
        .json(sale(&cashier, &coffee, json!({})))
        .await
        .assert_ok();
    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({ "items": [{ "product_id": coffee.id, "qty": 1 }], "cash": 10_000, "payment_method": "cash" }))
        .await
        .assert_status(422);
    assert_eq!(Transaction::query().count().await?, 1);

    Ok(())
}
