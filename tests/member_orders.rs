//! Members keep their points and their name through returns, open bills and exchanges.

use app::models::{Customer, Modifier, ModifierGroup, OpenBill, Product, Setting, Transaction, TransactionItem, User};
use laravel::model::{create, update};
use laravel::testing::prelude::*;
use serde_json::{Value, json};

async fn coffee(price: i64) -> laravel::Result<Product> {
    create!(Product {
        sku: "KP-1",
        name: "Kopi",
        price,
        cost: 4_000,
        stock: 50,
    })
    .await
}

async fn member(points: i64) -> laravel::Result<Customer> {
    create!(Customer {
        name: "Budi",
        phone: Some("0812999888"),
        points,
    })
    .await
}

async fn points(member: &Customer) -> laravel::Result<i64> {
    Ok(Customer::find_or_fail(member.id).await?.points)
}

async fn give_back(app: &Application, admin: &User, sale: u64, qty: i64) -> laravel::Result<()> {
    let item = TransactionItem::query()
        .filter(TransactionItem::transaction_id.eq(sale))
        .first_or_fail()
        .await?;
    app.post(format!("/transactions/{sale}/returns"))
        .acting_as(admin)
        .json(json!({ "reason": "Salah pesan", "items": { item.id.to_string(): qty } }))
        .await
        .assert_redirect_to(format!("/transactions/{sale}"));

    Ok(())
}

#[laravel::test]
async fn returns_settle_points_in_proportion(app: Application) -> laravel::Result<()> {
    Setting::set("loyalty_earn_per", "1000").await?;
    Setting::set("loyalty_point_value", "100").await?;
    let admin = User::factory().admin().create().await?;
    let coffee = coffee(10_000).await?;
    let member = member(50).await?;

    // 30.000 less 30 points worth 3.000 earns 27.
    let sold = app
        .post("/kasir")
        .acting_as(&admin)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 3 }],
            "customer_id": member.id,
            "redeem_points": 30,
            "cash": 50_000,
        }))
        .await;
    sold.assert_ok();
    let sale = sold.json()["id"].as_u64().unwrap();
    assert_eq!(points(&member).await?, 47);

    give_back(&app, &admin, sale, 1).await?;
    assert_eq!(points(&member).await?, 47 + 10 - 9);
    app.get(format!("/transactions/{sale}"))
        .acting_as(&admin)
        .await
        .assert_inertia()
        .equals("transaction.returns.0.points_deducted", 9)
        .equals("transaction.returns.0.points_restored", 10);

    // Everything back: as if the sale never happened.
    give_back(&app, &admin, sale, 2).await?;
    assert_eq!(points(&member).await?, 50);
    app.get(format!("/customers/{}", member.id))
        .acting_as(&admin)
        .await
        .assert_inertia()
        .equals("stats.points_earned", 0)
        .equals("stats.points_redeemed", 0);

    Ok(())
}

#[laravel::test]
async fn points_already_spent_are_not_claimed_back(app: Application) -> laravel::Result<()> {
    Setting::set("loyalty_earn_per", "1000").await?;
    let admin = User::factory().admin().create().await?;
    let coffee = coffee(10_000).await?;
    let member = member(0).await?;
    let sold = app
        .post("/kasir")
        .acting_as(&admin)
        .json(json!({ "items": [{ "product_id": coffee.id, "qty": 1 }], "customer_id": member.id, "cash": 10_000 }))
        .await;
    update!(Customer::query() { points: 4 }).await?;

    give_back(&app, &admin, sold.json()["id"].as_u64().unwrap(), 1).await?;
    assert_eq!(points(&member).await?, 0);

    Ok(())
}

#[laravel::test]
async fn an_open_bill_remembers_its_member(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = coffee(10_000).await?;
    let member = member(0).await?;
    let bill = |extra: Value| {
        let mut bill = json!({ "order_type": "takeaway", "items": [{ "product_id": coffee.id, "qty": 3 }] });
        bill.as_object_mut().unwrap().extend(extra.as_object().unwrap().clone());

        bill
    };

    let saved = app
        .post("/open-bills")
        .acting_as(&cashier)
        .json(bill(json!({ "customer_id": member.id })))
        .await;
    saved
        .assert_ok()
        .assert_json_path("open_bill.customer.id", member.id)
        .assert_json_path("open_bill.qris_paid", Value::Null);
    let id = saved.json()["open_bill"]["id"].as_u64().unwrap();
    let item = saved.json()["open_bill"]["items"][0]["id"].as_u64().unwrap();

    app.post(format!("/open-bills/{id}/split"))
        .acting_as(&cashier)
        .json(json!({ "items": [{ "open_bill_item_id": item, "qty": 1 }] }))
        .await
        .assert_ok()
        .assert_json_path("split_bill.customer.id", member.id);

    let nameless = app.post("/open-bills").acting_as(&cashier).json(bill(json!({}))).await;
    let target = nameless.json()["open_bill"]["id"].as_u64().unwrap();
    app.post(format!("/open-bills/{target}/merge"))
        .acting_as(&cashier)
        .json(json!({ "source_bill_id": id }))
        .await
        .assert_ok()
        .assert_json_path("open_bill.customer.id", member.id);

    // Saving it without the member lets go of them again.
    app.post("/open-bills")
        .acting_as(&cashier)
        .json(bill(json!({ "open_bill_id": target })))
        .await
        .assert_ok();
    assert_eq!(OpenBill::find_or_fail(target).await?.customer_id, None);

    Ok(())
}

#[laravel::test]
async fn an_exchange_picks_options_and_keeps_the_member(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let coffee = coffee(10_000).await?;
    let member = member(0).await?;
    let sold = app
        .post("/kasir")
        .acting_as(&admin)
        .json(json!({ "items": [{ "product_id": coffee.id, "qty": 1 }], "customer_id": member.id, "cash": 10_000 }))
        .await;
    let sale = sold.json()["id"].as_u64().unwrap();
    let item = TransactionItem::query().first_or_fail().await?;

    let size = create!(ModifierGroup {
        name: "Ukuran",
        is_required: true,
        is_active: true,
    })
    .await?;
    let large = create!(Modifier {
        modifier_group_id: size.id,
        name: "Besar",
        price: 5_000,
        is_active: true,
    })
    .await?;
    size.products().attach(&coffee).await?;

    let exchange = |modifier_ids: Value| {
        json!({
            "reason": "Ganti ukuran",
            "items": { item.id.to_string(): 1 },
            "replacement": [{ "product_id": coffee.id, "qty": 1, "modifier_ids": modifier_ids }],
            "payment_method": "cash",
            "cash": 15_000,
        })
    };
    let path = format!("/transactions/{sale}/exchange");
    app.post(&path)
        .acting_as(&admin)
        .json(exchange(json!([])))
        .await
        .assert_invalid(&["exchange"]);
    assert_eq!(Transaction::query().count().await?, 1);

    app.get(format!("/transactions/{sale}"))
        .acting_as(&admin)
        .await
        .assert_inertia()
        .equals("exchangeProducts.0.modifier_groups.0.options.0.id", large.id);
    app.post(&path)
        .acting_as(&admin)
        .json(exchange(json!([large.id])))
        .await;

    let replacement = Transaction::query()
        .filter(Transaction::exchange_of_transaction_id.eq(sale))
        .first_or_fail()
        .await?;
    assert_eq!((replacement.total, replacement.customer_id), (15_000, Some(member.id)));

    Ok(())
}
