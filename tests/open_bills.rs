use app::models::{DiningTable, KitchenTicket, OpenBill, OpenBillItem, Product, User};
use laravel::model::create;
use laravel::testing::prelude::*;
use serde_json::{Value, json};

async fn product(sku: &str, name: &str, price: i64) -> laravel::Result<Product> {
    create!(Product {
        sku,
        name,
        price,
        cost: 5_000,
        stock: 50,
        stock_alert: 2,
    })
    .await
}

async fn table(number: &str, active: bool) -> laravel::Result<DiningTable> {
    create!(DiningTable {
        number,
        public_token: Some(DiningTable::new_token()),
        capacity: Some(4),
        is_active: active,
    })
    .await
}

async fn create_bill(app: &Application, cashier: &User, body: Value) -> laravel::Result<Value> {
    let response = app.post("/open-bills").acting_as(cashier).json(body).await;
    response.assert_ok();
    let data: Value = response.json();
    Ok(data["open_bill"].clone())
}

#[laravel::test]
async fn saving_an_open_bill_stores_items_and_creates_a_kitchen_ticket(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10_000).await?;
    table("5", true).await?;

    let response = app
        .post("/open-bills")
        .acting_as(&cashier)
        .json(json!({
            "order_type": "dine_in",
            "table_number": "5",
            "customer_name": "Budi",
            "note": "tanpa sambal",
            "items": [{ "product_id": coffee.id, "qty": 2, "discount": 1_000, "note": "less ice" }],
        }))
        .await;

    response
        .assert_ok()
        .assert_json_path("open_bill.label", "Dine-in · Meja 5 · Budi")
        .assert_json_path("open_bill.total", 19_000)
        .assert_json_path("open_bill.items_count", 2)
        .assert_json_path("open_bill.source", "kasir");

    let bill = OpenBill::query().with(OpenBill::items).first_or_fail().await?;
    assert!(bill.code.starts_with("OB-"));
    assert_eq!(bill.table_number.as_deref(), Some("5"));
    assert_eq!(bill.user_id, Some(cashier.id));
    assert_eq!(bill.items.len(), 1);

    let item = &bill.items[0];
    assert_eq!(item.product_name, "Kopi Susu");
    assert_eq!(item.qty, 2);
    assert_eq!(item.discount, 1_000);
    assert_eq!(item.note.as_deref(), Some("less ice"));

    let ticket = KitchenTicket::query()
        .filter(KitchenTicket::open_bill_id.eq(bill.id))
        .with(KitchenTicket::items)
        .first_or_fail()
        .await?;
    assert_eq!(ticket.table_number.as_deref(), Some("5"));
    assert_eq!(ticket.customer_name.as_deref(), Some("Budi"));
    assert_eq!(ticket.note.as_deref(), Some("tanpa sambal"));
    assert_eq!(ticket.items.len(), 1);
    assert_eq!(ticket.items[0].qty, 2);
    assert_eq!(ticket.items[0].note.as_deref(), Some("less ice"));

    Ok(())
}

#[laravel::test]
async fn saving_an_existing_bill_replaces_its_items_and_resyncs_the_ticket(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10_000).await?;
    let toast = product("RT-001", "Roti Bakar", 15_000).await?;
    table("5", true).await?;

    let bill = create_bill(
        &app,
        &cashier,
        json!({
            "order_type": "dine_in",
            "table_number": "5",
            "items": [{ "product_id": coffee.id, "qty": 1 }],
        }),
    )
    .await?;
    let bill_id = bill["id"].as_u64().unwrap();

    let ticket = KitchenTicket::query().first_or_fail().await?;

    app.patch(format!("/kitchen/{}/status", ticket.id))
        .acting_as(&cashier)
        .json(json!({ "status": "cooking" }))
        .await
        .assert_ok();

    let updated = create_bill(
        &app,
        &cashier,
        json!({
            "open_bill_id": bill_id,
            "order_type": "dine_in",
            "table_number": "5",
            "items": [
                { "product_id": coffee.id, "qty": 2 },
                { "product_id": toast.id, "qty": 1, "note": "garing" },
            ],
        }),
    )
    .await?;

    assert_eq!(updated["total"], 35_000);
    assert_eq!(updated["items_count"], 3);
    assert_eq!(updated["items"].as_array().unwrap().len(), 2);

    let bill = OpenBill::query().with(OpenBill::items).first_or_fail().await?;
    assert_eq!(bill.items.len(), 2);
    assert_eq!(bill.total(), 35_000);

    let tickets: Vec<KitchenTicket> = KitchenTicket::query().with(KitchenTicket::items).get().await?;
    assert_eq!(tickets.len(), 1);
    assert_eq!(tickets[0].id, ticket.id);
    assert_eq!(tickets[0].status, app::models::KitchenStatus::Pending);
    assert_eq!(tickets[0].items.len(), 2);
    assert_eq!(tickets[0].items.iter().map(|item| item.qty).sum::<i64>(), 3);

    // Saving the same items again leaves a cooking ticket alone.
    app.patch(format!("/kitchen/{}/status", ticket.id))
        .acting_as(&cashier)
        .json(json!({ "status": "cooking" }))
        .await
        .assert_ok();

    create_bill(
        &app,
        &cashier,
        json!({
            "open_bill_id": bill_id,
            "order_type": "dine_in",
            "table_number": "5",
            "items": [
                { "product_id": coffee.id, "qty": 2 },
                { "product_id": toast.id, "qty": 1, "note": "garing" },
            ],
        }),
    )
    .await?;

    assert_eq!(
        KitchenTicket::find_or_fail(ticket.id).await?.status,
        app::models::KitchenStatus::Cooking
    );
    assert_eq!(OpenBillItem::query().count().await?, 2);

    Ok(())
}

#[laravel::test]
async fn the_table_number_is_validated_against_configured_tables(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10_000).await?;

    // Without configured tables any table label is accepted.
    let free = create_bill(
        &app,
        &cashier,
        json!({
            "order_type": "dine_in",
            "table_number": "A1",
            "items": [{ "product_id": coffee.id, "qty": 1 }],
        }),
    )
    .await?;
    assert_eq!(free["table_number"], "A1");

    table("5", true).await?;
    table("9", false).await?;

    app.post("/open-bills")
        .acting_as(&cashier)
        .json(json!({
            "order_type": "dine_in",
            "items": [{ "product_id": coffee.id, "qty": 1 }],
        }))
        .await
        .assert_invalid(&["table_number"]);

    app.post("/open-bills")
        .acting_as(&cashier)
        .json(json!({
            "order_type": "dine_in",
            "table_number": "9",
            "items": [{ "product_id": coffee.id, "qty": 1 }],
        }))
        .await
        .assert_invalid(&["table_number"]);

    // Non dine-in bills don't need a table.
    create_bill(
        &app,
        &cashier,
        json!({
            "order_type": "takeaway",
            "items": [{ "product_id": coffee.id, "qty": 1 }],
        }),
    )
    .await?;

    Ok(())
}

#[laravel::test]
async fn an_open_bill_can_move_to_another_table(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10_000).await?;
    table("5", true).await?;
    table("6", true).await?;

    let bill = create_bill(
        &app,
        &cashier,
        json!({
            "order_type": "dine_in",
            "table_number": "5",
            "items": [{ "product_id": coffee.id, "qty": 1 }],
        }),
    )
    .await?;
    let bill_id = bill["id"].as_u64().unwrap();

    app.patch(format!("/open-bills/{bill_id}/move"))
        .acting_as(&cashier)
        .json(json!({ "table_number": "6" }))
        .await
        .assert_ok()
        .assert_json_path("open_bill.table_number", "6");

    let ticket = KitchenTicket::query().first_or_fail().await?;
    assert_eq!(ticket.table_number.as_deref(), Some("6"));

    let other = create_bill(
        &app,
        &cashier,
        json!({
            "order_type": "dine_in",
            "table_number": "5",
            "items": [{ "product_id": coffee.id, "qty": 1 }],
        }),
    )
    .await?;
    let _ = other;

    let _ = app
        .patch(format!("/open-bills/{bill_id}/move"))
        .acting_as(&cashier)
        .json(json!({ "table_number": "5" }))
        .await
        .assert_invalid(&["table_number"]);

    app.patch(format!("/open-bills/{bill_id}/move"))
        .acting_as(&cashier)
        .json(json!({ "table_number": "99" }))
        .await
        .assert_invalid(&["table_number"]);

    Ok(())
}

#[laravel::test]
async fn merging_bills_adds_matching_items_and_removes_the_source(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10_000).await?;
    let toast = product("RT-001", "Roti Bakar", 15_000).await?;
    let tea = product("TE-001", "Teh", 5_000).await?;
    table("5", true).await?;
    table("6", true).await?;

    let target = create_bill(
        &app,
        &cashier,
        json!({
            "order_type": "dine_in",
            "table_number": "5",
            "items": [
                { "product_id": coffee.id, "qty": 1 },
                { "product_id": toast.id, "qty": 2 },
            ],
        }),
    )
    .await?;
    let target_id = target["id"].as_u64().unwrap();

    let source = create_bill(
        &app,
        &cashier,
        json!({
            "order_type": "dine_in",
            "table_number": "6",
            "items": [
                { "product_id": coffee.id, "qty": 1 },
                { "product_id": tea.id, "qty": 1 },
            ],
        }),
    )
    .await?;
    let source_id = source["id"].as_u64().unwrap();

    app.post(format!("/open-bills/{target_id}/merge"))
        .acting_as(&cashier)
        .json(json!({ "source_bill_id": source_id }))
        .await
        .assert_ok()
        .assert_json_path("removed_bill_id", source_id)
        .assert_json_path("open_bill.items_count", 5)
        .assert_json_path("open_bill.total", 55_000)
        .assert_json_count_at("open_bill.items", 3)
        .assert_json_path("open_bill.items.0.qty", 2);

    assert!(
        OpenBill::query()
            .filter(OpenBill::id.eq(source_id))
            .first()
            .await?
            .is_none()
    );

    let tickets: Vec<KitchenTicket> = KitchenTicket::query().with(KitchenTicket::items).get().await?;
    assert_eq!(tickets.len(), 1);
    assert_eq!(tickets[0].open_bill_id, Some(target_id));
    assert_eq!(tickets[0].items.len(), 3);

    app.post(format!("/open-bills/{target_id}/merge"))
        .acting_as(&cashier)
        .json(json!({ "source_bill_id": target_id }))
        .await
        .assert_invalid(&["source_bill_id"]);

    Ok(())
}

#[laravel::test]
async fn splitting_items_creates_a_new_unprinted_bill(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10_000).await?;
    let toast = product("RT-001", "Roti Bakar", 15_000).await?;
    table("5", true).await?;

    let bill = create_bill(
        &app,
        &cashier,
        json!({
            "order_type": "dine_in",
            "table_number": "5",
            "items": [
                { "product_id": coffee.id, "qty": 2 },
                { "product_id": toast.id, "qty": 1 },
            ],
        }),
    )
    .await?;
    let bill_id = bill["id"].as_u64().unwrap();
    let coffee_item_id = bill["items"][0]["id"].as_u64().unwrap();

    app.post(format!("/open-bills/{bill_id}/split"))
        .acting_as(&cashier)
        .json(json!({ "items": [{ "open_bill_item_id": coffee_item_id, "qty": 1 }] }))
        .await
        .assert_ok()
        .assert_json_path("open_bill.items_count", 2)
        .assert_json_path("open_bill.total", 25_000)
        .assert_json_path("split_bill.items_count", 1)
        .assert_json_path("split_bill.total", 10_000)
        .assert_json_count_at("split_bill.items", 1)
        .assert_json_path("split_bill.items.0.qty", 1)
        .assert_json_path("split_bill.table_number", "5");

    let split_bill = OpenBill::query()
        .filter(OpenBill::id.ne(bill_id))
        .first_or_fail()
        .await?;
    assert!(split_bill.skip_kitchen_ticket);

    let tickets: Vec<KitchenTicket> = KitchenTicket::query().get().await?;
    assert_eq!(tickets.len(), 1);
    assert_eq!(tickets[0].open_bill_id, Some(bill_id));

    app.post(format!("/open-bills/{bill_id}/split"))
        .acting_as(&cashier)
        .json(json!({ "items": [{ "open_bill_item_id": coffee_item_id, "qty": 5 }] }))
        .await
        .assert_invalid(&["items"]);

    app.post(format!("/open-bills/{bill_id}/split"))
        .acting_as(&cashier)
        .json(json!({
            "items": [
                { "open_bill_item_id": coffee_item_id, "qty": 1 },
                { "open_bill_item_id": bill["items"][1]["id"], "qty": 1 },
            ],
        }))
        .await
        .assert_invalid(&["items"]);

    Ok(())
}

#[laravel::test]
async fn deleting_an_open_bill_removes_its_items_and_ticket(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10_000).await?;
    table("5", true).await?;

    let bill = create_bill(
        &app,
        &cashier,
        json!({
            "order_type": "dine_in",
            "table_number": "5",
            "items": [{ "product_id": coffee.id, "qty": 1 }],
        }),
    )
    .await?;
    let bill_id = bill["id"].as_u64().unwrap();

    app.delete(format!("/open-bills/{bill_id}"))
        .acting_as(&cashier)
        .await
        .assert_ok()
        .assert_json(json!({ "deleted": true }));

    assert_eq!(OpenBill::query().count().await?, 0);
    assert_eq!(OpenBillItem::query().count().await?, 0);
    assert_eq!(KitchenTicket::query().count().await?, 0);

    let log = app::models::ActivityLog::query()
        .filter(app::models::ActivityLog::action.eq("open_bill.delete"))
        .first_or_fail()
        .await?;
    assert_eq!(log.subject_id, None);
    assert_eq!(
        log.description,
        format!("Hapus pesanan terbuka {}", bill["code"].as_str().unwrap())
    );

    Ok(())
}

#[laravel::test]
async fn open_bills_require_authentication(app: Application) -> laravel::Result<()> {
    let coffee = product("KP-001", "Kopi Susu", 10_000).await?;

    app.post("/open-bills")
        .json(json!({
            "order_type": "takeaway",
            "items": [{ "product_id": coffee.id, "qty": 1 }],
        }))
        .await
        .assert_unauthorized();

    Ok(())
}

#[laravel::test]
async fn an_open_bill_cannot_hold_more_than_the_stock_or_retired_products(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10_000).await?;
    let retired = create!(Product {
        sku: "KP-OLD",
        name: "Kopi Lama",
        price: 10_000,
        cost: 5_000,
        stock: 10,
        is_active: false,
    })
    .await?;
    let stock = coffee.stock;

    for items in [
        json!([{ "product_id": coffee.id, "qty": stock }, { "product_id": coffee.id, "qty": 1, "note": "panas" }]),
        json!([{ "product_id": retired.id, "qty": 1 }]),
    ] {
        app.post("/open-bills")
            .acting_as(&cashier)
            .json(json!({ "order_type": "takeaway", "items": items }))
            .await
            .assert_invalid(&["items"]);
    }

    assert_eq!(OpenBill::query().count().await?, 0);

    Ok(())
}
