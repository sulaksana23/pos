use app::models::{
    ActivityLog, Customer, KitchenStatus, KitchenTicket, Product, Setting, Transaction, TransactionReturn,
    TransactionStatus, User, Voucher, VoucherType,
};
use laravel::model::create;
use laravel::testing::prelude::*;
use serde_json::{Value, json};

async fn product(sku: &str, name: &str, price: i64) -> laravel::Result<Product> {
    create!(Product {
        sku,
        name,
        price,
        cost: price / 2,
        stock: 10,
        stock_alert: 2,
    })
    .await
}

fn item_map(pairs: &[(u64, i64)]) -> Value {
    let mut map = serde_json::Map::new();

    for (id, qty) in pairs {
        map.insert(id.to_string(), json!(qty));
    }

    Value::Object(map)
}

#[laravel::test]
async fn admin_records_a_partial_return_and_stock_comes_back(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 18_000).await?;

    let sold = app
        .post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2 }],
            "cash": 50_000,
        }))
        .await;
    sold.assert_ok();
    let transaction_id = sold.json()["id"].as_u64().unwrap();

    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 8);

    let item_id = app::models::TransactionItem::query().first_or_fail().await?.id;

    app.post(format!("/transactions/{transaction_id}/returns"))
        .acting_as(&admin)
        .json(json!({
            "reason": "Satu gelas tumpah",
            "items": item_map(&[(item_id, 1)]),
        }))
        .await
        .assert_redirect_to(format!("/transactions/{transaction_id}"))
        .assert_session_has(
            "inertia.flash_data.success",
            "Retur berhasil dicatat dan stok produk sudah dikembalikan.",
        );

    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 9);

    let transaction_return = TransactionReturn::query()
        .with(TransactionReturn::items)
        .first_or_fail()
        .await?;
    assert_eq!(transaction_return.refund_total, 18_000);
    assert_eq!(transaction_return.gross_amount, 18_000);
    assert_eq!(transaction_return.cost_total, 9_000);
    assert_eq!(transaction_return.reason, "Satu gelas tumpah");
    assert_eq!(transaction_return.user_id, admin.id);
    assert_eq!(transaction_return.items[0].qty, 1);

    let return_log = ActivityLog::query()
        .filter(ActivityLog::action.eq("transaction.return"))
        .first_or_fail()
        .await?;
    assert_eq!(return_log.user_id, Some(admin.id));
    assert_eq!(return_log.subject_id, Some(transaction_id));
    assert_eq!(
        return_log
            .properties
            .as_ref()
            .map(|properties| properties.0["return_id"].clone()),
        Some(json!(transaction_return.id)),
    );

    app.get(format!("/transactions/{transaction_id}"))
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Transactions/Show")
        .equals("transaction.returned_total", 18_000)
        .equals("transaction.is_fully_returned", false)
        .equals("transaction.can_return", true)
        .equals("transaction.items.0.returned_qty", 1)
        .equals("transaction.items.0.remaining_qty", 1)
        .equals("transaction.returns.0.reason", "Satu gelas tumpah")
        .satisfies("exchangeProducts", |items: Vec<Value>| !items.is_empty());

    Ok(())
}

#[laravel::test]
async fn returns_cannot_exceed_the_remaining_quantity_or_skip_the_reason(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 18_000).await?;

    let sold = app
        .post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2 }],
            "cash": 50_000,
        }))
        .await;
    sold.assert_ok();
    let transaction_id = sold.json()["id"].as_u64().unwrap();
    let item_id = app::models::TransactionItem::query().first_or_fail().await?.id;

    app.post(format!("/transactions/{transaction_id}/returns"))
        .acting_as(&admin)
        .json(json!({
            "reason": "Retur penuh",
            "items": item_map(&[(item_id, 2)]),
        }))
        .await
        .assert_redirect_to(format!("/transactions/{transaction_id}"));

    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 10);

    app.post(format!("/transactions/{transaction_id}/returns"))
        .acting_as(&admin)
        .json(json!({
            "reason": "Retur berlebih",
            "items": item_map(&[(item_id, 1)]),
        }))
        .await
        .assert_invalid(&["items"]);

    app.post(format!("/transactions/{transaction_id}/returns"))
        .acting_as(&admin)
        .json(json!({
            "reason": "",
            "items": item_map(&[(item_id, 1)]),
        }))
        .await
        .assert_invalid(&["reason"]);

    app.post(format!("/transactions/{transaction_id}/returns"))
        .acting_as(&admin)
        .json(json!({
            "reason": "Tidak ada qty",
            "items": item_map(&[(item_id, 0)]),
        }))
        .await
        .assert_invalid(&["items"]);

    assert_eq!(TransactionReturn::query().count().await?, 1);
    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 10);

    app.get(format!("/transactions/{transaction_id}"))
        .acting_as(&admin)
        .await
        .assert_inertia()
        .equals("transaction.is_fully_returned", true)
        .equals("transaction.can_return", false);

    Ok(())
}

#[laravel::test]
async fn partial_returns_allocate_discount_and_tax_and_full_return_refunds_the_exact_total(
    app: Application,
) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let cashier = User::factory().create().await?;
    let cake = product("CK-001", "Kue", 25_000).await?;

    let sold = app
        .post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": cake.id, "qty": 2 }],
            "discount": 5_000,
            "tax_rate": 10,
            "cash": 60_000,
        }))
        .await;
    sold.assert_ok();
    sold.assert_json_path("subtotal", 50_000);
    sold.assert_json_path("discount", 5_000);
    sold.assert_json_path("tax", 4_500);
    sold.assert_json_path("total", 49_500);
    let transaction_id = sold.json()["id"].as_u64().unwrap();
    let item_id = app::models::TransactionItem::query().first_or_fail().await?.id;

    app.post(format!("/transactions/{transaction_id}/returns"))
        .acting_as(&admin)
        .json(json!({ "reason": "Retur sebagian", "items": item_map(&[(item_id, 1)]) }))
        .await
        .assert_redirect_to(format!("/transactions/{transaction_id}"));

    let first = TransactionReturn::query().first_or_fail().await?;
    assert_eq!(first.gross_amount, 25_000);
    assert_eq!(first.discount_share, 2_500);
    assert_eq!(first.tax_share, 2_250);
    assert_eq!(first.refund_total, 24_750);
    assert_eq!(first.cost_total, 12_500);

    app.post(format!("/transactions/{transaction_id}/returns"))
        .acting_as(&admin)
        .json(json!({ "reason": "Retur sisa", "items": item_map(&[(item_id, 1)]) }))
        .await
        .assert_redirect_to(format!("/transactions/{transaction_id}"));

    let returns: Vec<TransactionReturn> = TransactionReturn::query().order_by(TransactionReturn::id).get().await?;
    assert_eq!(returns.len(), 2);
    assert_eq!(returns[0].refund_total + returns[1].refund_total, 49_500);
    assert_eq!(returns[1].discount_share, 2_500);
    assert_eq!(returns[1].tax_share, 2_250);

    Ok(())
}

#[laravel::test]
async fn voiding_restores_stock_voucher_points_and_closes_the_kitchen_ticket(app: Application) -> laravel::Result<()> {
    Setting::set("loyalty_earn_per", "10000").await?;
    Setting::set("loyalty_point_value", "1000").await?;
    let admin = User::factory().admin().create().await?;
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 18_000).await?;
    let customer = Customer::factory()
        .state(|customer, _| customer.points(10))
        .create()
        .await?;
    let promo = create!(Voucher {
        code: "HEMAT",
        name: "Hemat",
        voucher_type: VoucherType::Nominal,
        value: 2_000,
        is_active: true,
    })
    .await?;

    let sold = app
        .post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2 }],
            "cash": 50_000,
            "customer_id": customer.id,
            "redeem_points": 4,
            "voucher_code": "HEMAT",
        }))
        .await;
    sold.assert_ok();
    let transaction_id = sold.json()["id"].as_u64().unwrap();

    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 8);
    assert_eq!(Customer::find_or_fail(customer.id).await?.points, 10 - 4 + 3);
    assert_eq!(Voucher::find_or_fail(promo.id).await?.used_count, 1);

    app.post(format!("/transactions/{transaction_id}/void"))
        .acting_as(&admin)
        .json(json!({ "reason": "Salah input" }))
        .await
        .assert_redirect_to(format!("/transactions/{transaction_id}"))
        .assert_session_has(
            "inertia.flash_data.success",
            "Transaksi dibatalkan dan stok produk sudah dikembalikan.",
        );

    let transaction = Transaction::find_or_fail(transaction_id).await?;
    assert_eq!(transaction.status, TransactionStatus::Voided);
    assert_eq!(transaction.void_reason.as_deref(), Some("Salah input"));
    assert_eq!(transaction.voided_by, Some(admin.id));
    assert!(transaction.voided_at.is_some());

    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 10);
    assert_eq!(Voucher::find_or_fail(promo.id).await?.used_count, 0);
    assert_eq!(Customer::find_or_fail(customer.id).await?.points, 10);

    let ticket = KitchenTicket::query().first_or_fail().await?;
    assert_eq!(ticket.status, KitchenStatus::Completed);

    let void_log = ActivityLog::query()
        .filter(ActivityLog::action.eq("transaction.void"))
        .first_or_fail()
        .await?;
    assert_eq!(void_log.user_id, Some(admin.id));
    assert_eq!(void_log.subject_id, Some(transaction_id));
    assert_eq!(
        void_log
            .properties
            .as_ref()
            .map(|properties| properties.0["reason"].clone()),
        Some(json!("Salah input")),
    );

    app.post(format!("/transactions/{transaction_id}/void"))
        .acting_as(&admin)
        .json(json!({ "reason": "Lagi" }))
        .await
        .assert_redirect_to(format!("/transactions/{transaction_id}"))
        .assert_session_has("inertia.flash_data.error", "Transaksi ini sudah dibatalkan sebelumnya.");

    app.post(format!("/transactions/{transaction_id}/returns"))
        .acting_as(&admin)
        .json(json!({ "reason": "Coba retur", "items": item_map(&[(1, 1)]) }))
        .await
        .assert_redirect_to(format!("/transactions/{transaction_id}"))
        .assert_session_has(
            "inertia.flash_data.error",
            "Transaksi yang sudah dibatalkan tidak dapat diretur.",
        );

    Ok(())
}

#[laravel::test]
async fn a_transaction_with_returns_cannot_be_voided(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 18_000).await?;

    let sold = app
        .post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2 }],
            "cash": 50_000,
        }))
        .await;
    sold.assert_ok();
    let transaction_id = sold.json()["id"].as_u64().unwrap();
    let item_id = app::models::TransactionItem::query().first_or_fail().await?.id;

    app.post(format!("/transactions/{transaction_id}/returns"))
        .acting_as(&admin)
        .json(json!({ "reason": "Retur", "items": item_map(&[(item_id, 1)]) }))
        .await
        .assert_redirect_to(format!("/transactions/{transaction_id}"));

    app.post(format!("/transactions/{transaction_id}/void"))
        .acting_as(&admin)
        .json(json!({ "reason": "Void" }))
        .await
        .assert_redirect_to(format!("/transactions/{transaction_id}"))
        .assert_session_has(
            "inertia.flash_data.error",
            "Transaksi yang sudah punya retur tidak dapat dibatalkan. Retur sisa barangnya saja.",
        );

    assert_eq!(
        Transaction::find_or_fail(transaction_id).await?.status,
        TransactionStatus::Completed
    );

    Ok(())
}

#[laravel::test]
async fn only_admins_can_void_return_or_exchange(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 18_000).await?;

    let sold = app
        .post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "cash": 20_000,
        }))
        .await;
    sold.assert_ok();
    let transaction_id = sold.json()["id"].as_u64().unwrap();

    app.post(format!("/transactions/{transaction_id}/void"))
        .acting_as(&cashier)
        .json(json!({ "reason": "Coba" }))
        .await
        .assert_forbidden();
    app.post(format!("/transactions/{transaction_id}/returns"))
        .acting_as(&cashier)
        .json(json!({ "reason": "Coba", "items": item_map(&[(1, 1)]) }))
        .await
        .assert_forbidden();
    app.post(format!("/transactions/{transaction_id}/exchange"))
        .acting_as(&cashier)
        .json(json!({
            "reason": "Coba",
            "items": item_map(&[(1, 1)]),
            "replacement": [{ "product_id": coffee.id, "qty": 1 }],
            "payment_method": "cash",
            "cash": 20_000,
        }))
        .await
        .assert_forbidden();

    Ok(())
}

#[laravel::test]
async fn exchanging_items_records_a_return_and_creates_the_replacement_sale(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 18_000).await?;
    let tea = product("TE-001", "Teh Tarik", 20_000).await?;

    let sold = app
        .post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2 }],
            "cash": 50_000,
        }))
        .await;
    sold.assert_ok();
    let original_id = sold.json()["id"].as_u64().unwrap();
    let item_id = app::models::TransactionItem::query().first_or_fail().await?.id;

    let response = app
        .post(format!("/transactions/{original_id}/exchange"))
        .acting_as(&admin)
        .json(json!({
            "reason": "Ganti rasa",
            "items": item_map(&[(item_id, 1)]),
            "replacement": [{ "product_id": tea.id, "qty": 1 }],
            "payment_method": "cash",
            "cash": 20_000,
        }))
        .await;

    let replacement_id = Transaction::query()
        .filter(Transaction::id.ne(original_id))
        .first_or_fail()
        .await?
        .id;

    response
        .assert_redirect_to(format!("/transactions/{replacement_id}"))
        .assert_session_has(
            "inertia.flash_data.success",
            format!(
                "Tukar barang tercatat: barang dari {} diretur dan transaksi pengganti {} dibuat.",
                Transaction::find_or_fail(original_id).await?.receipt_no,
                Transaction::find_or_fail(replacement_id).await?.receipt_no,
            ),
        );

    let replacement = Transaction::query()
        .filter(Transaction::id.eq(replacement_id))
        .with(Transaction::items)
        .first_or_fail()
        .await?;
    assert_eq!(replacement.exchange_of_transaction_id, Some(original_id));
    assert_eq!(replacement.total, 20_000);
    assert_eq!(replacement.user_id, admin.id);
    assert_eq!(replacement.items.len(), 1);
    assert_eq!(replacement.items[0].product_name, "Teh Tarik");

    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 9);
    assert_eq!(Product::find_or_fail(tea.id).await?.stock, 9);
    assert_eq!(TransactionReturn::query().count().await?, 1);

    let exchange_log = ActivityLog::query()
        .filter(ActivityLog::action.eq("transaction.exchange"))
        .first_or_fail()
        .await?;
    assert_eq!(exchange_log.subject_id, Some(original_id));
    assert_eq!(
        exchange_log
            .properties
            .as_ref()
            .map(|properties| properties.0["new_transaction_id"].clone()),
        Some(json!(replacement_id)),
    );

    app.get(format!("/transactions/{original_id}"))
        .acting_as(&admin)
        .await
        .assert_inertia()
        .equals("transaction.exchanges.0.id", replacement_id);
    app.get(format!("/transactions/{replacement_id}"))
        .acting_as(&admin)
        .await
        .assert_inertia()
        .equals("transaction.exchange_of.id", original_id);

    Ok(())
}

#[laravel::test]
async fn exchange_errors_roll_back_and_validate(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 18_000).await?;
    let tea = product("TE-001", "Teh Tarik", 20_000).await?;

    let sold = app
        .post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2 }],
            "cash": 50_000,
        }))
        .await;
    sold.assert_ok();
    let transaction_id = sold.json()["id"].as_u64().unwrap();
    let item_id = app::models::TransactionItem::query().first_or_fail().await?.id;

    app.post(format!("/transactions/{transaction_id}/exchange"))
        .acting_as(&admin)
        .json(json!({
            "reason": "Tanpa barang",
            "items": item_map(&[(item_id, 1)]),
            "replacement": [{ "product_id": tea.id, "qty": 1 }],
            "payment_method": "cash",
        }))
        .await
        .assert_invalid(&["cash"]);

    app.post(format!("/transactions/{transaction_id}/exchange"))
        .acting_as(&admin)
        .json(json!({
            "reason": "Tanpa pilih",
            "items": item_map(&[(item_id, 0)]),
            "replacement": [{ "product_id": tea.id, "qty": 1 }],
            "payment_method": "cash",
            "cash": 20_000,
        }))
        .await
        .assert_invalid(&["items"]);

    app.post(format!("/transactions/{transaction_id}/exchange"))
        .acting_as(&admin)
        .json(json!({
            "reason": "Stok kurang",
            "items": item_map(&[(item_id, 1)]),
            "replacement": [{ "product_id": tea.id, "qty": 99 }],
            "payment_method": "cash",
            "cash": 2_000_000,
        }))
        .await
        .assert_invalid(&["exchange"]);

    assert_eq!(TransactionReturn::query().count().await?, 0);
    assert_eq!(Transaction::query().count().await?, 1);
    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 8);
    assert_eq!(Product::find_or_fail(tea.id).await?.stock, 10);

    app.post(format!("/transactions/{transaction_id}/void"))
        .acting_as(&admin)
        .json(json!({ "reason": "Batal" }))
        .await
        .assert_redirect_to(format!("/transactions/{transaction_id}"));

    app.post(format!("/transactions/{transaction_id}/exchange"))
        .acting_as(&admin)
        .json(json!({
            "reason": "Sudah void",
            "items": item_map(&[(item_id, 1)]),
            "replacement": [{ "product_id": tea.id, "qty": 1 }],
            "payment_method": "cash",
            "cash": 20_000,
        }))
        .await
        .assert_invalid(&["items"]);

    Ok(())
}
