use app::models::{DiningTable, KitchenTicket, Product, Setting, TableReservation, User};
use laravel::model::create;
use laravel::testing::prelude::*;
use serde_json::Value;

async fn product() -> laravel::Result<Product> {
    create!(Product {
        sku: "KP-001",
        name: "Kopi Susu",
        price: 10_000,
        cost: 5_000,
        stock: 50,
        stock_alert: 2,
    })
    .await
}

async fn table(number: &str) -> laravel::Result<DiningTable> {
    create!(DiningTable {
        number,
        public_token: Some(DiningTable::new_token()),
        capacity: Some(4),
    })
    .await
}

#[laravel::test]
async fn an_admin_manages_tables(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let cashier = User::factory().create().await?;

    app.post("/tables")
        .acting_as(&admin)
        .form([("number", "5"), ("capacity", "4"), ("is_active", "1")])
        .await
        .assert_redirect_to("/tables");

    let created = DiningTable::query().first_or_fail().await?;
    assert_eq!(created.number, "5");
    assert_eq!(created.capacity, Some(4));
    assert!(created.is_active);
    assert_eq!(created.public_token.as_deref().map(str::len), Some(32));

    app.post("/tables")
        .acting_as(&admin)
        .from("/tables")
        .form([("number", "5")])
        .await
        .assert_redirect_back_with_errors(&["number"]);

    app.get("/tables")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Tables/Index")
        .equals("summary.total", 1)
        .equals("summary.active", 1)
        .first("tables", |row| {
            row.equals("number", "5")
                .equals("label", "Meja 5")
                .equals("capacity", 4)
                .equals("occupied", false)
                .etc()
        });

    app.put(format!("/tables/{}", created.uuid))
        .acting_as(&admin)
        .form([("number", "6"), ("capacity", "6"), ("is_active", "1")])
        .await
        .assert_redirect_to("/tables");

    let updated = DiningTable::find_or_fail(created.id).await?;
    assert_eq!(updated.number, "6");
    assert_eq!(updated.capacity, Some(6));

    app.get("/tables").acting_as(&cashier).await.assert_forbidden();
    app.post("/tables")
        .acting_as(&cashier)
        .form([("number", "9")])
        .await
        .assert_forbidden();

    app.delete(format!("/tables/{}", created.uuid))
        .acting_as(&admin)
        .await
        .assert_redirect_to("/tables");

    assert_eq!(DiningTable::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn renaming_a_table_is_blocked_while_it_has_an_open_bill(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let cashier = User::factory().create().await?;
    let table = table("5").await?;
    let coffee = product().await?;

    app.post("/open-bills")
        .acting_as(&cashier)
        .json(serde_json::json!({
            "order_type": "dine_in",
            "table_number": "5",
            "items": [{ "product_id": coffee.id, "qty": 1 }],
        }))
        .await
        .assert_ok();
    let bill = app::models::OpenBill::query().first_or_fail().await?;

    app.put(format!("/tables/{}", table.uuid))
        .acting_as(&admin)
        .form([("number", "6"), ("is_active", "1")])
        .await
        .assert_redirect_to("/tables")
        .assert_session_has(
            "inertia.flash_data.error",
            "Meja 5 masih punya pesanan terbuka. Pindahkan dulu pesanannya sebelum mengganti nomor meja.",
        );
    assert_eq!(DiningTable::find_or_fail(table.id).await?.number, "5");

    app.delete(format!("/tables/{}", table.uuid))
        .acting_as(&admin)
        .await
        .assert_redirect_to("/tables")
        .assert_session_has(
            "inertia.flash_data.error",
            "Meja 5 masih punya pesanan terbuka. Selesaikan atau pindahkan pesanannya dulu.",
        );
    assert!(DiningTable::query().first().await?.is_some());

    app.delete(format!("/open-bills/{}", bill.id))
        .acting_as(&cashier)
        .await
        .assert_ok();

    app.put(format!("/tables/{}", table.uuid))
        .acting_as(&admin)
        .form([("number", "6"), ("is_active", "1")])
        .await
        .assert_redirect_to("/tables");
    assert_eq!(DiningTable::find_or_fail(table.id).await?.number, "6");

    Ok(())
}

#[laravel::test]
async fn a_table_with_an_active_reservation_cannot_be_renamed_or_deleted(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let cashier = User::factory().create().await?;
    let table = table("5").await?;
    let today = laravel::time::today().to_string();

    app.post("/reservations")
        .acting_as(&cashier)
        .json(serde_json::json!({
            "dining_table_id": table.id,
            "customer_name": "Budi",
            "party_size": 2,
            "reserved_date": today,
            "reserved_time": "18:00",
        }))
        .await
        .assert_redirect_to(format!("/reservations?date={today}"));

    let reservation = TableReservation::query().first_or_fail().await?;

    app.put(format!("/tables/{}", table.uuid))
        .acting_as(&admin)
        .form([("number", "8"), ("is_active", "1")])
        .await
        .assert_redirect_to("/tables")
        .assert_session_has(
            "inertia.flash_data.error",
            "Meja 5 masih punya reservasi aktif. Selesaikan atau batalkan reservasinya sebelum mengganti nomor meja.",
        );

    app.delete(format!("/tables/{}", table.uuid))
        .acting_as(&admin)
        .await
        .assert_redirect_to("/tables")
        .assert_session_has(
            "inertia.flash_data.error",
            "Meja 5 masih punya reservasi aktif. Batalkan atau pindahkan reservasinya dulu.",
        );

    app.post(format!("/reservations/{}/cancel", reservation.id))
        .acting_as(&cashier)
        .await
        .assert_redirect_to(format!("/reservations?date={today}"));

    app.delete(format!("/tables/{}", table.uuid))
        .acting_as(&admin)
        .await
        .assert_redirect_to("/tables");
    assert_eq!(DiningTable::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn renaming_a_table_moves_active_kitchen_tickets_to_the_new_number(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let cashier = User::factory().create().await?;
    let table = table("5").await?;
    let coffee = product().await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(serde_json::json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "cash": 20_000,
            "order_type": "dine_in",
            "table_number": "5",
        }))
        .await
        .assert_ok();

    app.put(format!("/tables/{}", table.uuid))
        .acting_as(&admin)
        .form([("number", "7"), ("is_active", "1")])
        .await
        .assert_redirect_to("/tables");

    let ticket = KitchenTicket::query().first_or_fail().await?;
    assert_eq!(ticket.table_number.as_deref(), Some("7"));
    assert_eq!(ticket.order_label(), "Dine-in · Meja 7");

    Ok(())
}

#[laravel::test]
async fn the_tables_page_shows_occupancy_and_reservations(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let cashier = User::factory().create().await?;
    let occupied = table("5").await?;
    let reserved = table("6").await?;
    let coffee = product().await?;
    let today = laravel::time::today().to_string();

    app.post("/open-bills")
        .acting_as(&cashier)
        .json(serde_json::json!({
            "order_type": "dine_in",
            "table_number": "5",
            "items": [{ "product_id": coffee.id, "qty": 2 }],
        }))
        .await
        .assert_ok();

    app.post("/reservations")
        .acting_as(&cashier)
        .json(serde_json::json!({
            "dining_table_id": reserved.id,
            "customer_name": "Siti",
            "party_size": 3,
            "reserved_date": today,
            "reserved_time": "19:00",
        }))
        .await
        .assert_redirect_to(format!("/reservations?date={today}"));

    app.get("/tables")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Tables/Index")
        .equals("summary.occupied", 1)
        .equals("summary.reserved", 1)
        .satisfies("tables", |tables: Vec<Value>| {
            let numbers: Vec<&str> = tables.iter().map(|t| t["number"].as_str().unwrap()).collect();
            numbers == ["5", "6"]
                && tables[0]["occupied"] == true
                && tables[0]["open_bill"]["items_count"] == 2
                && tables[0]["open_bill"]["total"] == 20_000
                && tables[1]["occupied"] == false
                && tables[1]["reservations"][0]["customer_name"] == "Siti"
        });

    let _ = occupied;

    Ok(())
}

#[laravel::test]
async fn the_qr_page_opens_without_signing_in(app: Application) -> laravel::Result<()> {
    let table = table("5").await?;

    app.get(format!("/tables/{}/qr", table.uuid))
        .await
        .assert_ok()
        .assert_inertia()
        .component("Tables/Qr")
        .equals("table.number", "5");

    Ok(())
}

#[laravel::test]
async fn the_qr_page_exposes_the_order_url_and_svg(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let table = table("5").await?;
    let token = table.public_token.clone().unwrap();
    Setting::set("store_name", "Kopi Bayu").await?;
    Setting::set("store_address", "Jl. Melati 1").await?;
    Setting::set("store_phone", "08123").await?;

    app.get(format!("/tables/{}/qr", table.uuid))
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Tables/Qr")
        .equals("storeName", "Kopi Bayu")
        .equals("storeAddress", "Jl. Melati 1")
        .equals("storePhone", "08123")
        .equals("table.is_active", true)
        .satisfies("orderUrl", move |url: String| url.ends_with(&format!("/order/{token}")))
        .satisfies("qrSvg", |svg: String| svg.starts_with("<svg") && svg.contains("<path"));

    Ok(())
}

#[laravel::test]
async fn the_qr_page_cannot_be_opened_by_numeric_id(app: Application) -> laravel::Result<()> {
    let table = table("9").await?;

    app.get(format!("/tables/{}/qr", table.id)).await.assert_not_found();

    Ok(())
}
