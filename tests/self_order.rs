use app::models::{
    DiningTable, KitchenStatus, KitchenTicket, Modifier, ModifierGroup, OpenBill, OpenBillSource, Product, User,
};
use laravel::broadcast;
use laravel::model::{create, update};
use laravel::testing::prelude::*;
use serde_json::json;

async fn table(number: &str, active: bool) -> laravel::Result<DiningTable> {
    create!(DiningTable {
        number,
        public_token: Some(DiningTable::new_token()),
        capacity: Some(4),
        is_active: active,
    })
    .await
}

async fn product(sku: &str, name: &str, price: i64, stock: i64) -> laravel::Result<Product> {
    create!(Product {
        sku,
        name,
        image: Some("/images/products/kopi-susu.svg"),
        price,
        cost: price / 2,
        stock,
        stock_alert: 1,
    })
    .await
}

#[laravel::test]
async fn the_menu_page_renders_for_an_active_table_token(app: Application) -> laravel::Result<()> {
    let active = table("5", true).await?;
    let inactive = table("9", false).await?;
    let coffee = product("KP-001", "Kopi Susu", 10_000, 20).await?;

    let token = active.public_token.clone().unwrap();

    app.get(format!("/order/{token}"))
        .await
        .assert_inertia()
        .component("SelfOrder/Show")
        .equals("table.label", "Meja 5")
        .equals("storeUrl", format!("/order/{token}"))
        .equals("existingBill", serde_json::Value::Null)
        .first("products", |row| {
            row.equals("name", "Kopi Susu")
                .equals("image", "/images/products/kopi-susu.svg")
                .equals("price", 10_000)
                .equals("stock", 20)
                .etc()
        });

    app.get(format!("/order/{}", inactive.public_token.clone().unwrap()))
        .await
        .assert_not_found();
    app.get("/order/tidak-ada").await.assert_not_found();

    let _ = coffee;

    Ok(())
}

#[laravel::test]
async fn a_customer_order_becomes_a_qr_open_bill_with_a_kitchen_ticket(app: Application) -> laravel::Result<()> {
    let table = table("5", true).await?;
    let coffee = product("KP-001", "Kopi Susu", 10_000, 20).await?;
    let token = table.public_token.clone().unwrap();

    app.post(format!("/order/{token}"))
        .json(json!({
            "customer_name": "Budi",
            "note": "cepat ya",
            "items": [{ "product_id": coffee.id, "qty": 2, "note": "less ice" }],
        }))
        .await
        .assert_ok()
        .assert_json_path("message", "Pesanan terkirim ke dapur. Pantau statusnya di halaman ini.")
        .assert_json_path("open_bill.label", "Dine-in · Meja 5 · Budi")
        .assert_json_path("open_bill.total", 20_000)
        .assert_json_path("open_bill.source", "qr")
        .assert_json_path("open_bill.status_key", "pending")
        .assert_json_path("open_bill.queue_ahead", 0)
        .assert_json_path("open_bill.timeline.0.done", true);

    let bill = OpenBill::query().with(OpenBill::items).first_or_fail().await?;
    assert_eq!(bill.source, OpenBillSource::Qr);
    assert_eq!(bill.user_id, None);
    assert_eq!(bill.table_number.as_deref(), Some("5"));
    assert_eq!(bill.items[0].qty, 2);
    assert_eq!(bill.items[0].note.as_deref(), Some("less ice"));

    let ticket = KitchenTicket::query()
        .with(KitchenTicket::items)
        .first_or_fail()
        .await?;
    assert_eq!(ticket.status, KitchenStatus::Pending);
    assert_eq!(ticket.table_number.as_deref(), Some("5"));
    assert_eq!(ticket.open_bill_id, Some(bill.id));
    assert_eq!(ticket.items[0].qty, 2);

    // A second order from the same table joins the same QR bill.
    app.post(format!("/order/{token}"))
        .json(json!({
            "items": [
                { "product_id": coffee.id, "qty": 2, "note": "less ice" },
                { "product_id": coffee.id, "qty": 1 },
            ],
        }))
        .await
        .assert_ok()
        .assert_json_path("open_bill.total", 50_000);

    assert_eq!(OpenBill::query().count().await?, 1);

    let bill = OpenBill::query().with(OpenBill::items).first_or_fail().await?;
    assert_eq!(bill.items.len(), 2);
    assert_eq!(bill.items.iter().map(|item| item.qty).sum::<i64>(), 5);
    assert_eq!(bill.customer_name.as_deref(), Some("Budi"));

    let ticket = KitchenTicket::query()
        .with(KitchenTicket::items)
        .first_or_fail()
        .await?;
    assert_eq!(ticket.items.iter().map(|item| item.qty).sum::<i64>(), 5);

    Ok(())
}

#[laravel::test]
async fn self_orders_validate_stock_and_required_modifiers(app: Application) -> laravel::Result<()> {
    let table = table("5", true).await?;
    let coffee = product("KP-001", "Kopi Susu", 10_000, 3).await?;
    let size = create!(ModifierGroup {
        name: "Ukuran",
        is_multiple: false,
        is_required: true,
        is_active: true,
    })
    .await?;
    let large = create!(Modifier {
        modifier_group_id: size.id,
        name: "Large",
        price: 4_000,
        is_active: true,
    })
    .await?;
    size.products().attach(&coffee).await?;
    let token = table.public_token.clone().unwrap();

    app.post(format!("/order/{token}"))
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
        }))
        .await
        .assert_invalid(&["items"]);

    app.post(format!("/order/{token}"))
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 4, "modifier_ids": [large.id] }],
        }))
        .await
        .assert_invalid(&["items"]);

    app.post(format!("/order/{token}"))
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2, "modifier_ids": [large.id] }],
        }))
        .await
        .assert_ok()
        .assert_json_path("open_bill.total", 28_000)
        .assert_json_path("open_bill.items.0.modifiers", "Large (+Rp 4.000)")
        .assert_json_path("open_bill.items.0.modifier_ids.0", large.id);

    assert_eq!(OpenBill::query().count().await?, 1);

    Ok(())
}

#[laravel::test]
async fn a_customer_can_cancel_only_while_the_ticket_is_pending(app: Application) -> laravel::Result<()> {
    let table = table("5", true).await?;
    let coffee = product("KP-001", "Kopi Susu", 10_000, 20).await?;
    let token = table.public_token.clone().unwrap();

    // Nothing to cancel yet.
    app.post(format!("/order/{token}/cancel"))
        .json(json!({}))
        .await
        .assert_invalid(&["items"]);

    app.post(format!("/order/{token}"))
        .json(json!({ "items": [{ "product_id": coffee.id, "qty": 1 }] }))
        .await
        .assert_ok();

    app.post(format!("/order/{token}/cancel"))
        .json(json!({}))
        .await
        .assert_ok()
        .assert_json_path("message", "Pesanan berhasil dibatalkan.")
        .assert_json_path("open_bill", serde_json::Value::Null);

    assert_eq!(OpenBill::query().count().await?, 0);
    assert_eq!(KitchenTicket::query().count().await?, 0);

    app.post(format!("/order/{token}"))
        .json(json!({ "items": [{ "product_id": coffee.id, "qty": 1 }] }))
        .await
        .assert_ok();

    let ticket = KitchenTicket::query().first_or_fail().await?;
    let mut ticket = ticket;
    ticket.transition_to(KitchenStatus::Cooking).await?;

    app.post(format!("/order/{token}/cancel"))
        .json(json!({}))
        .await
        .assert_invalid(&["items"]);

    assert_eq!(OpenBill::query().count().await?, 1);
    assert_eq!(
        KitchenTicket::query().first_or_fail().await?.status,
        KitchenStatus::Cooking
    );

    let _ = update!(Product::query().filter(Product::id.eq(coffee.id)) { stock: 20 }).await;

    Ok(())
}

#[laravel::test]
async fn the_status_endpoint_tracks_the_kitchen_and_the_paid_state(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let table = table("5", true).await?;
    let coffee = product("KP-001", "Kopi Susu", 10_000, 20).await?;
    let token = table.public_token.clone().unwrap();

    let placed = app
        .post(format!("/order/{token}"))
        .json(json!({ "items": [{ "product_id": coffee.id, "qty": 2 }] }))
        .await;
    placed.assert_ok();
    let bill_id = OpenBill::query().first_or_fail().await?.id;

    let ticket = KitchenTicket::query().first_or_fail().await?;
    app.patch(format!("/kitchen/{}/status", ticket.id))
        .acting_as(&cashier)
        .json(json!({ "status": "cooking" }))
        .await
        .assert_ok();

    app.get(format!("/order/{token}/status"))
        .await
        .assert_ok()
        .assert_json_path("open_bill.status_key", "cooking")
        .assert_json_path("open_bill.status_label", "Sedang disiapkan")
        .assert_json_path("paid", false);
    app.get(format!("/order/{token}/status"))
        .await
        .assert_ok()
        .assert_json_path("open_bill.timeline.1.done", true);

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2 }],
            "cash": 20_000,
            "open_bill_id": bill_id,
        }))
        .await
        .assert_ok();

    app.get(format!("/order/{token}/status"))
        .await
        .assert_ok()
        .assert_json_path("open_bill", serde_json::Value::Null)
        .assert_json_path("paid", true);

    Ok(())
}

#[laravel::test]
async fn a_qr_order_broadcasts_its_status_changes(app: Application) -> laravel::Result<()> {
    let broadcasts = broadcast::fake();
    let table = table("5", true).await?;
    let coffee = product("KP-001", "Kopi Susu", 10_000, 20).await?;
    let token = table.public_token.clone().unwrap();

    app.post(format!("/order/{token}"))
        .json(json!({
            "customer_name": "Budi",
            "items": [{ "product_id": coffee.id, "qty": 1 }],
        }))
        .await
        .assert_ok();

    let records = broadcasts.broadcast_named("status.changed");
    assert!(!records.is_empty());
    assert_eq!(records[0].channels, [format!("self-order.{token}")]);
    assert_eq!(records[0].payload, json!({}));

    Ok(())
}

#[laravel::test]
async fn qr_order_submissions_are_rate_limited_per_table(app: Application) -> laravel::Result<()> {
    let table = table("5", true).await?;
    let coffee = product("KP-001", "Kopi Susu", 10_000, 20).await?;
    let token = table.public_token.clone().unwrap();

    for _ in 0..10 {
        app.post(format!("/order/{token}"))
            .json(json!({ "items": [{ "product_id": coffee.id, "qty": 1 }] }))
            .await
            .assert_ok();
    }

    app.post(format!("/order/{token}"))
        .json(json!({ "items": [{ "product_id": coffee.id, "qty": 1 }] }))
        .await
        .assert_too_many_requests();

    Ok(())
}

#[laravel::test]
async fn repeated_lines_of_one_product_count_together(app: Application) -> laravel::Result<()> {
    let table = table("5", true).await?;
    let coffee = product("KP-001", "Kopi Susu", 10_000, 5).await?;
    let token = table.public_token.clone().unwrap();

    app.post(format!("/order/{token}"))
        .json(json!({ "items": [{ "product_id": coffee.id, "qty": 1 }] }))
        .await
        .assert_ok();

    app.post(format!("/order/{token}"))
        .json(json!({
            "items": [
                { "product_id": coffee.id, "qty": 2, "note": "less ice" },
                { "product_id": coffee.id, "qty": 3 },
            ],
        }))
        .await
        .assert_invalid(&["items"]);

    app.post(format!("/order/{token}"))
        .json(json!({
            "items": [
                { "product_id": coffee.id, "qty": 1 },
                { "product_id": coffee.id, "qty": 2 },
            ],
        }))
        .await
        .assert_ok()
        .assert_json_path("open_bill.items.0.qty", 4);

    Ok(())
}
