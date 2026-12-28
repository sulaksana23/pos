use app::models::{
    Branch, BusinessType, KitchenStatus, KitchenTicket, OpenBill, OrderType, Product, Transaction, User,
};
use laravel::broadcast;
use laravel::model::create;
use laravel::model::update;
use laravel::testing::prelude::*;
use serde_json::json;

async fn product(sku: &str, name: &str) -> laravel::Result<Product> {
    create!(Product {
        sku,
        name,
        price: 10_000,
        cost: 5_000,
        stock: 50,
        stock_alert: 2,
    })
    .await
}

#[laravel::test]
async fn a_sale_creates_a_ticket_that_moves_through_the_kitchen_board(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu").await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2 }],
            "cash": 20_000,
            "order_type": "dine_in",
            "table_number": "5",
        }))
        .await
        .assert_ok();

    let ticket = KitchenTicket::query()
        .with(KitchenTicket::items)
        .first_or_fail()
        .await?;
    assert_eq!(ticket.status, KitchenStatus::Pending);
    assert!(ticket.ticket_no.starts_with("KT-"));
    assert!(ticket.transaction_id.is_some());
    assert_eq!(ticket.table_number.as_deref(), Some("5"));
    assert_eq!(ticket.items.len(), 1);
    assert_eq!(ticket.items[0].qty, 2);

    app.get("/kitchen")
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .component("Kitchen/Index")
        .equals("stats.pending", 1)
        .equals("stats.cooking", 0)
        .first("columns.pending", |row| {
            row.equals("label", "Dine-in · Meja 5")
                .equals("paid", true)
                .first("items", |item| {
                    item.equals("product_name", "Kopi Susu").equals("qty", 2).etc()
                })
                .etc()
        });

    app.get("/kitchen/feed")
        .acting_as(&cashier)
        .await
        .assert_ok()
        .assert_json_path("counts.pending", 1)
        .assert_json_path("tickets.0.label", "Dine-in · Meja 5")
        .assert_json_path("tickets.0.items_count", 2);

    app.patch(format!("/kitchen/{}/status", ticket.id))
        .acting_as(&cashier)
        .json(json!({ "status": "cooking" }))
        .await
        .assert_ok()
        .assert_json_path("ticket.status", "cooking")
        .assert_json_path("ticket.status_label", "Dimasak");

    let cooking = KitchenTicket::find_or_fail(ticket.id).await?;
    assert!(cooking.started_at.is_some());

    app.patch(format!("/kitchen/{}/status", ticket.id))
        .acting_as(&cashier)
        .json(json!({ "status": "ready" }))
        .await
        .assert_ok()
        .assert_json_path("ticket.status", "ready");

    let ready = KitchenTicket::find_or_fail(ticket.id).await?;
    assert!(ready.ready_at.is_some());

    // A misclick on the ready column can be rolled back to cooking.
    app.patch(format!("/kitchen/{}/status", ticket.id))
        .acting_as(&cashier)
        .json(json!({ "status": "cooking" }))
        .await
        .assert_ok()
        .assert_json_path("ticket.status", "cooking");
    assert!(KitchenTicket::find_or_fail(ticket.id).await?.ready_at.is_none());

    app.patch(format!("/kitchen/{}/status", ticket.id))
        .acting_as(&cashier)
        .json(json!({ "status": "ready" }))
        .await
        .assert_ok();
    app.patch(format!("/kitchen/{}/status", ticket.id))
        .acting_as(&cashier)
        .json(json!({ "status": "completed" }))
        .await
        .assert_ok()
        .assert_json_path("ticket.status", "completed");

    let done = KitchenTicket::find_or_fail(ticket.id).await?;
    assert!(done.completed_at.is_some());

    app.get("/kitchen")
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .equals("stats.pending", 0)
        .equals("stats.completed_today", 1)
        .has_count("columns.pending", 0)
        .has_count("columns.cooking", 0)
        .has_count("columns.ready", 0);

    Ok(())
}

#[laravel::test]
async fn illegal_status_moves_are_rejected(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu").await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "cash": 10_000,
        }))
        .await
        .assert_ok();

    let ticket = KitchenTicket::query().first_or_fail().await?;

    for target in ["ready", "completed", "pending"] {
        app.patch(format!("/kitchen/{}/status", ticket.id))
            .acting_as(&cashier)
            .json(json!({ "status": target }))
            .await
            .assert_invalid(&["status"]);
    }

    assert_eq!(
        KitchenTicket::find_or_fail(ticket.id).await?.status,
        KitchenStatus::Pending
    );

    app.patch(format!("/kitchen/{}/status", ticket.id))
        .acting_as(&cashier)
        .json(json!({ "status": "cooking" }))
        .await
        .assert_ok();
    app.patch(format!("/kitchen/{}/status", ticket.id))
        .acting_as(&cashier)
        .json(json!({ "status": "pending" }))
        .await
        .assert_ok();

    let back = KitchenTicket::find_or_fail(ticket.id).await?;
    assert_eq!(back.status, KitchenStatus::Pending);
    assert!(back.started_at.is_none());

    Ok(())
}

#[laravel::test]
async fn paying_an_open_bill_links_its_ticket_to_the_transaction(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu").await?;

    let response = app
        .post("/open-bills")
        .acting_as(&cashier)
        .json(json!({
            "order_type": "takeaway",
            "customer_name": "Siti",
            "items": [{ "product_id": coffee.id, "qty": 2 }],
        }))
        .await;
    response.assert_ok();
    let bill_id = response.json()["open_bill"]["id"].as_u64().unwrap();

    let ticket = KitchenTicket::query().first_or_fail().await?;
    app.patch(format!("/kitchen/{}/status", ticket.id))
        .acting_as(&cashier)
        .json(json!({ "status": "cooking" }))
        .await
        .assert_ok();

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2 }],
            "cash": 20_000,
            "order_type": "takeaway",
            "customer_name": "Siti",
            "open_bill_id": bill_id,
        }))
        .await
        .assert_ok()
        .assert_json_path("order_label", "Takeaway · Siti");

    assert_eq!(OpenBill::query().count().await?, 0);

    let transaction = Transaction::query().first_or_fail().await?;
    let ticket = KitchenTicket::find_or_fail(ticket.id).await?;
    assert_eq!(ticket.open_bill_id, None);
    assert_eq!(ticket.transaction_id, Some(transaction.id));
    assert_eq!(ticket.status, KitchenStatus::Cooking);
    assert!(ticket.order_label().starts_with("Takeaway"));

    app.get("/kitchen")
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .equals("stats.cooking", 1);

    Ok(())
}

#[laravel::test]
async fn a_printable_kitchen_ticket_page_is_available(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu").await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1, "note": "panas" }],
            "cash": 10_000,
        }))
        .await
        .assert_ok();

    let ticket = KitchenTicket::query().first_or_fail().await?;

    app.get(format!("/kitchen/{}/print", ticket.id))
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .component("Kitchen/Ticket")
        .equals("ticket.ticket_no", ticket.ticket_no.as_str())
        .equals("ticket.items.0.note", "panas")
        .equals("ticket.items.0.product_name", "Kopi Susu");

    Ok(())
}

#[laravel::test]
async fn guests_cannot_open_the_kitchen_board(app: Application) -> laravel::Result<()> {
    app.get("/kitchen").await.assert_redirect_to("/login");
    app.get("/kitchen/feed").await.assert_redirect_to("/login");

    Ok(())
}

#[laravel::test]
async fn kitchen_changes_broadcast_to_the_kitchen_channel(app: Application) -> laravel::Result<()> {
    let broadcasts = broadcast::fake();
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu").await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "cash": 10_000,
            "order_type": "takeaway",
        }))
        .await
        .assert_ok();

    let ticket = KitchenTicket::query().first_or_fail().await?;
    let created = broadcasts.broadcast_named("kitchen.changed");
    assert_eq!(created.len(), 1);
    assert_eq!(created[0].channels, ["private-kitchen"]);
    assert_eq!(created[0].payload["action"], "created");
    assert_eq!(created[0].payload["ticket_ids"], json!([ticket.id]));

    app.patch(format!("/kitchen/{}/status", ticket.id))
        .acting_as(&cashier)
        .json(json!({ "status": "cooking" }))
        .await
        .assert_ok();

    let actions: Vec<String> = broadcasts
        .broadcast_named("kitchen.changed")
        .into_iter()
        .map(|record| record.payload["action"].as_str().unwrap_or_default().to_owned())
        .collect();
    assert_eq!(actions, ["created", "status"]);

    Ok(())
}

#[laravel::test]
async fn a_retail_shop_sells_without_tables_or_kitchen(app: Application) -> laravel::Result<()> {
    update!(Branch::query().filter(Branch::id.eq(Branch::MAIN)) { business_type: BusinessType::Retail }).await?;
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu").await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "cash": 10_000,
            "order_type": "dine_in",
        }))
        .await
        .assert_ok();

    let sale = Transaction::query().first_or_fail().await?;
    assert_eq!(sale.order_type, OrderType::Takeaway);
    assert_eq!(sale.table_number, None);
    assert_eq!(KitchenTicket::query().count().await?, 0);

    app.get("/kitchen").acting_as(&cashier).await.assert_not_found();
    app.get("/reservations").acting_as(&cashier).await.assert_not_found();
    app.post("/open-bills")
        .acting_as(&cashier)
        .json(json!({ "items": [{ "product_id": coffee.id, "qty": 1 }] }))
        .await
        .assert_not_found();

    Ok(())
}
