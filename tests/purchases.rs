use app::models::{
    ActivityLog, Branch, Product, ProductUnit, Purchase, PurchaseItem, PurchaseReceipt, PurchaseReturn, PurchaseStatus,
    StockAdjustment, Supplier, User,
};
use laravel::model::{create, update};
use laravel::testing::prelude::*;
use serde_json::{Value, json};

fn today() -> String {
    laravel::time::today().to_string()
}

fn stamp() -> String {
    laravel::time::today().format("%Y%m%d").to_string()
}

async fn product(name: &str, stock: i64, cost: i64) -> laravel::Result<Product> {
    create!(Product {
        name,
        sku: format!("SKU-{}", name.to_uppercase().replace(' ', "-")),
        price: cost * 2,
        cost,
        stock,
        is_active: true,
    })
    .await
}

async fn latest() -> laravel::Result<Purchase> {
    Purchase::query().order_by(Purchase::id.desc()).first_or_fail().await
}

#[laravel::test]
async fn kasir_cannot_manage_purchases(app: Application) -> laravel::Result<()> {
    let kasir = User::factory().create().await?;
    let admin = User::factory().admin().create().await?;
    let supplier = Supplier::factory().create().await?;
    let item = product("Kopi", 5, 10_000).await?;
    let day = today();

    app.get("/purchases").acting_as(&kasir).await.assert_forbidden();
    app.get("/purchases/create").acting_as(&kasir).await.assert_forbidden();
    app.post("/purchases")
        .acting_as(&kasir)
        .json(json!({
            "supplier_id": supplier.id,
            "ordered_at": day,
            "items": [{ "product_id": item.id, "qty": 2, "cost": 9_000 }],
        }))
        .await
        .assert_forbidden();

    let response = app
        .post("/purchases")
        .acting_as(&admin)
        .json(json!({
            "supplier_id": supplier.id,
            "ordered_at": day,
            "items": [{ "product_id": item.id, "qty": 2, "cost": 9_000 }],
        }))
        .await;
    let purchase = latest().await?;
    response.assert_redirect_to(format!("/purchases/{}", purchase.id));

    app.get(format!("/purchases/{}", purchase.id))
        .acting_as(&kasir)
        .await
        .assert_forbidden();
    app.post(format!("/purchases/{}/receipts", purchase.id))
        .acting_as(&kasir)
        .await
        .assert_forbidden();
    app.post(format!("/purchases/{}/cancel", purchase.id))
        .acting_as(&kasir)
        .await
        .assert_forbidden();
    app.post(format!("/purchases/{}/payments", purchase.id))
        .acting_as(&kasir)
        .json(json!({ "amount": 1_000, "paid_at": day, "payment_method": "cash" }))
        .await
        .assert_forbidden();

    assert_eq!(Purchase::query().count().await?, 1);
    assert_eq!(StockAdjustment::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn creating_a_purchase_computes_total_and_code(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let supplier = Supplier::factory().create().await?;
    let coffee = product("Kopi", 5, 10_000).await?;
    let milk = product("Susu", 2, 15_000).await?;
    let day = today();
    let first_code = format!("PO-{}-0001", stamp());

    let response = app
        .post("/purchases")
        .acting_as(&admin)
        .json(json!({
            "supplier_id": supplier.id,
            "ordered_at": day,
            "due_date": "2099-01-05",
            "note": "  Kirim pagi  ",
            "items": [
                { "product_id": coffee.id, "qty": 10, "cost": 9_500 },
                { "product_id": milk.id, "qty": 4, "cost": 14_000 },
            ],
        }))
        .await;
    let purchase = latest().await?;
    response
        .assert_redirect_to(format!("/purchases/{}", purchase.id))
        .assert_session_has(
            "inertia.flash_data.success",
            format!("Pembelian {first_code} berhasil dibuat."),
        );

    assert_eq!(purchase.code, first_code);
    assert_eq!(purchase.status, PurchaseStatus::Ordered);
    assert_eq!(purchase.total, 151_000);
    assert_eq!(purchase.paid_amount, 0);
    assert_eq!(purchase.outstanding(), 151_000);
    assert_eq!(purchase.note.as_deref(), Some("Kirim pagi"));
    assert_eq!(
        purchase.due_date.map(|date| date.to_string()).as_deref(),
        Some("2099-01-05")
    );
    assert_eq!(purchase.user_id, admin.id);

    // Stok belum bertambah sebelum barang diterima.
    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 5);
    assert_eq!(StockAdjustment::query().count().await?, 0);

    app.get(format!("/purchases/{}", purchase.id))
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Purchases/Show")
        .equals("purchase.code", first_code.as_str())
        .satisfies("purchase.items", |items: Vec<Value>| {
            items.len() == 2 && items[0]["product_name"] == "Kopi" && items[0]["subtotal"] == 95_000
        })
        .satisfies("paymentMethods", |methods: Vec<Value>| methods.len() == 4);

    // Kode berikutnya berurutan.
    let response = app
        .post("/purchases")
        .acting_as(&admin)
        .json(json!({
            "supplier_id": supplier.id,
            "ordered_at": day,
            "items": [{ "product_id": coffee.id, "qty": 1, "cost": 9_500 }],
        }))
        .await;
    let second = latest().await?;
    response.assert_redirect_to(format!("/purchases/{}", second.id));
    assert_eq!(second.code, format!("PO-{}-0002", stamp()));

    Ok(())
}

#[laravel::test]
async fn purchase_validation_rejects_bad_payload(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let supplier = Supplier::factory().create().await?;
    let inactive = Supplier::factory()
        .state(|supplier, _| supplier.is_active(false))
        .create()
        .await?;
    let coffee = product("Kopi", 5, 10_000).await?;
    let day = today();

    app.post("/purchases")
        .acting_as(&admin)
        .json(json!({ "supplier_id": supplier.id, "ordered_at": day, "items": [] }))
        .await
        .assert_invalid(&["items"]);

    app.post("/purchases")
        .acting_as(&admin)
        .json(json!({
            "supplier_id": supplier.id,
            "ordered_at": "2099-01-01",
            "items": [{ "product_id": coffee.id, "qty": 1, "cost": 9_000 }],
        }))
        .await
        .assert_invalid(&["ordered_at"]);

    app.post("/purchases")
        .acting_as(&admin)
        .json(json!({
            "supplier_id": inactive.id,
            "ordered_at": day,
            "items": [{ "product_id": coffee.id, "qty": 1, "cost": 9_000 }],
        }))
        .await
        .assert_invalid(&["supplier_id"]);

    app.post("/purchases")
        .acting_as(&admin)
        .json(json!({
            "supplier_id": supplier.id,
            "ordered_at": day,
            "items": [{ "product_id": coffee.id, "qty": 0, "cost": 9_000 }],
        }))
        .await
        .assert_invalid(&["items.0.qty"]);

    app.post("/purchases")
        .acting_as(&admin)
        .json(json!({
            "supplier_id": supplier.id,
            "ordered_at": day,
            "items": [
                { "product_id": coffee.id, "qty": 1, "cost": 9_000 },
                { "product_id": coffee.id, "qty": 2, "cost": 9_000 },
            ],
        }))
        .await
        .assert_invalid(&["items"]);

    assert_eq!(Purchase::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn receiving_a_purchase_updates_stock_and_weighted_cost(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let supplier = Supplier::factory().create().await?;
    let coffee = product("Kopi", 10, 10_000).await?;
    let day = today();

    app.post("/purchases")
        .acting_as(&admin)
        .json(json!({
            "supplier_id": supplier.id,
            "ordered_at": day,
            "items": [{ "product_id": coffee.id, "qty": 10, "cost": 12_000 }],
        }))
        .await;

    let purchase = latest().await?;

    app.post(format!("/purchases/{}/receipts", purchase.id))
        .acting_as(&admin)
        .await
        .assert_redirect_to(format!("/purchases/{}", purchase.id));

    let received = Purchase::find_or_fail(purchase.id).await?;
    assert_eq!(received.status, PurchaseStatus::Received);
    assert_eq!(received.received_by, Some(admin.id));
    assert!(received.received_at.is_some());

    let updated = Product::find_or_fail(coffee.id).await?;
    assert_eq!(updated.stock, 20);
    assert_eq!(updated.cost, 11_000);

    let adjustment = StockAdjustment::query().first_or_fail().await?;
    assert_eq!(adjustment.product_id, coffee.id);
    assert_eq!(adjustment.qty_before, 10);
    assert_eq!(adjustment.qty_change, 10);
    assert_eq!(adjustment.qty_after, 20);
    assert_eq!(adjustment.reason_label(), "Pembelian dari supplier");
    assert_eq!(
        adjustment.note.as_deref(),
        Some(format!("Pembelian {} (GRN-{}-0001)", purchase.code, stamp()).as_str())
    );
    assert_eq!(adjustment.user_id, admin.id);

    // Menerima dua kali ditolak dan stok tidak berubah.
    app.post(format!("/purchases/{}/receipts", purchase.id))
        .acting_as(&admin)
        .await
        .assert_invalid(&["items"]);

    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 20);
    assert_eq!(StockAdjustment::query().count().await?, 1);

    Ok(())
}

#[laravel::test]
async fn receive_now_adds_stock_immediately(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let supplier = Supplier::factory().create().await?;
    let coffee = product("Kopi", 0, 0).await?;

    let response = app
        .post("/purchases")
        .acting_as(&admin)
        .json(json!({
            "supplier_id": supplier.id,
            "ordered_at": today(),
            "receive_now": true,
            "items": [{ "product_id": coffee.id, "qty": 8, "cost": 7_500 }],
        }))
        .await;
    let purchase = latest().await?;
    response.assert_redirect_to(format!("/purchases/{}", purchase.id));
    assert_eq!(purchase.status, PurchaseStatus::Received);

    let updated = Product::find_or_fail(coffee.id).await?;
    assert_eq!(updated.stock, 8);
    assert_eq!(updated.cost, 7_500);

    Ok(())
}

#[laravel::test]
async fn cancelling_a_purchase_with_a_down_payment_leaves_money_to_get_back(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let supplier = Supplier::factory().create().await?;
    let coffee = product("Kopi", 5, 10_000).await?;
    let day = today();

    app.post("/purchases")
        .acting_as(&admin)
        .json(json!({
            "supplier_id": supplier.id,
            "ordered_at": day,
            "items": [{ "product_id": coffee.id, "qty": 2, "cost": 9_000 }],
        }))
        .await;

    let purchase = latest().await?;

    app.post(format!("/purchases/{}/payments", purchase.id))
        .acting_as(&admin)
        .json(json!({ "amount": 5_000, "paid_at": day, "payment_method": "transfer" }))
        .await
        .assert_redirect_to(format!("/purchases/{}", purchase.id));

    app.post(format!("/purchases/{}/cancel", purchase.id))
        .acting_as(&admin)
        .await
        .assert_redirect_to(format!("/purchases/{}", purchase.id))
        .assert_session_has(
            "inertia.flash_data.success",
            format!(
                "Pembelian {} dibatalkan. Tagih kembali Rp 5.000 yang sudah dibayar ke supplier.",
                purchase.code
            ),
        );

    let refundable = Purchase::find_or_fail(purchase.id).await?;
    assert_eq!(refundable.status, PurchaseStatus::Cancelled);
    assert_eq!((refundable.outstanding(), refundable.overpaid()), (0, 5_000));

    // PO lain yang belum dibayar bisa dibatalkan dan tercatat di audit log.
    app.post("/purchases")
        .acting_as(&admin)
        .json(json!({
            "supplier_id": supplier.id,
            "ordered_at": day,
            "items": [{ "product_id": coffee.id, "qty": 1, "cost": 9_000 }],
        }))
        .await;

    let second = latest().await?;

    app.post(format!("/purchases/{}/cancel", second.id))
        .acting_as(&admin)
        .await
        .assert_redirect_to(format!("/purchases/{}", second.id))
        .assert_session_has(
            "inertia.flash_data.success",
            format!("Pembelian {} dibatalkan.", second.code),
        );

    let cancelled = Purchase::find_or_fail(second.id).await?;
    assert_eq!(cancelled.status, PurchaseStatus::Cancelled);
    assert_eq!(cancelled.outstanding(), 0);

    let log = ActivityLog::query().latest(ActivityLog::id).first_or_fail().await?;
    assert_eq!(log.action, "purchase.cancel");
    assert_eq!(log.action_label(), "Batalkan pembelian");
    assert_eq!(log.description, format!("Batalkan pembelian {}", second.code));

    Ok(())
}

#[laravel::test]
async fn payments_reduce_outstanding_and_reject_overpayment(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let supplier = Supplier::factory().create().await?;
    let coffee = product("Kopi", 5, 10_000).await?;
    let day = today();

    app.post("/purchases")
        .acting_as(&admin)
        .json(json!({
            "supplier_id": supplier.id,
            "ordered_at": day,
            "items": [{ "product_id": coffee.id, "qty": 10, "cost": 9_000 }],
        }))
        .await;

    let purchase = latest().await?;

    app.post(format!("/purchases/{}/payments", purchase.id))
        .acting_as(&admin)
        .json(json!({ "amount": 50_000, "paid_at": day, "payment_method": "transfer", "note": " Cicilan 1 " }))
        .await
        .assert_redirect_to(format!("/purchases/{}", purchase.id))
        .assert_session_has("inertia.flash_data.success", "Pembayaran ke supplier tercatat.");

    let paid = Purchase::find_or_fail(purchase.id).await?;
    assert_eq!(paid.paid_amount, 50_000);
    assert_eq!(paid.outstanding(), 40_000);

    app.post(format!("/purchases/{}/payments", purchase.id))
        .acting_as(&admin)
        .json(json!({ "amount": 45_000, "paid_at": day, "payment_method": "cash" }))
        .await
        .assert_invalid(&["amount"]);

    assert_eq!(Purchase::find_or_fail(purchase.id).await?.paid_amount, 50_000);

    app.get(format!("/purchases/{}", purchase.id))
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Purchases/Show")
        .equals("purchase.paid_amount", 50_000)
        .equals("purchase.outstanding", 40_000)
        .satisfies("purchase.payments", |payments: Vec<Value>| {
            payments.len() == 1
                && payments[0]["amount"] == 50_000
                && payments[0]["method_label"] == "Transfer"
                && payments[0]["note"] == "Cicilan 1"
        });

    Ok(())
}

#[laravel::test]
async fn index_filters_by_status_supplier_and_unpaid(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let first = Supplier::factory().create().await?;
    let second = Supplier::factory().create().await?;
    let coffee = product("Kopi", 5, 10_000).await?;
    let day = today();

    for (supplier, qty) in [(&first, 2), (&first, 3), (&second, 1)] {
        app.post("/purchases")
            .acting_as(&admin)
            .json(json!({
                "supplier_id": supplier.id,
                "ordered_at": day,
                "items": [{ "product_id": coffee.id, "qty": qty, "cost": 9_000 }],
            }))
            .await;
    }

    let purchases = Purchase::query().order_by(Purchase::id).get().await?;
    app.post(format!("/purchases/{}/payments", purchases[0].id))
        .acting_as(&admin)
        .json(json!({ "amount": 18_000, "paid_at": day, "payment_method": "cash" }))
        .await;
    app.post(format!("/purchases/{}/receipts", purchases[1].id))
        .acting_as(&admin)
        .await;
    app.post(format!("/purchases/{}/cancel", purchases[2].id))
        .acting_as(&admin)
        .await;

    // Sisa hutang: PO pertama lunas, PO kedua 27.000 belum dibayar, PO ketiga dibatalkan.
    app.get("/purchases")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Purchases/Index")
        .satisfies("summary", |summary: Value| {
            summary["ordered"] == 1 && summary["debt"] == 27_000 && summary["overdue"] == 0
        })
        .satisfies("purchases.data", |rows: Vec<Value>| rows.len() == 3);

    app.get(format!("/purchases?supplier_id={}", first.id))
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Purchases/Index")
        .satisfies("purchases.data", |rows: Vec<Value>| rows.len() == 2);

    app.get("/purchases?status=received")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Purchases/Index")
        .satisfies("purchases.data", |rows: Vec<Value>| rows.len() == 1);

    app.get("/purchases?unpaid=1")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Purchases/Index")
        .satisfies("purchases.data", |rows: Vec<Value>| rows.len() == 1)
        .satisfies("filters", |filters: Value| filters["unpaid"] == true);

    Ok(())
}

#[laravel::test]
async fn low_stock_products_are_suggested_for_restocking(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let sugar = create!(Product {
        sku: "GL-001",
        name: "Gula",
        price: 17_000,
        cost: 15_000,
        stock: 33,
        stock_alert: 5,
    })
    .await?;
    create!(Product {
        sku: "KP-001",
        name: "Kopi",
        price: 10_000,
        cost: 5_000,
        stock: 50,
        stock_alert: 5,
    })
    .await?;

    // 30 sold over the month is about 14 for the next two weeks.
    app.post("/kasir")
        .acting_as(&admin)
        .json(json!({ "items": [{ "product_id": sugar.id, "qty": 30 }], "cash": 600_000 }))
        .await
        .assert_ok();

    app.get("/purchases/create")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .satisfies("suggestions", |rows: Vec<Value>| rows.len() == 1)
        .equals("suggestions.0.product_id", sugar.id)
        .equals("suggestions.0.qty", 11)
        .equals("suggestions.0.cost", 15_000);

    Ok(())
}

#[laravel::test]
async fn the_due_date_follows_the_suppliers_credit_terms(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let supplier = Supplier::factory().create().await?;
    let cash_supplier = Supplier::factory().create().await?;
    update!(Supplier::query().filter(Supplier::id.eq(supplier.id)) { payment_terms: 30 }).await?;
    let coffee = product("Kopi", 5, 10_000).await?;
    let order = |supplier_id: u64, due_date: Option<&str>| {
        json!({
            "supplier_id": supplier_id,
            "ordered_at": "2026-12-01",
            "due_date": due_date,
            "items": [{ "product_id": coffee.id, "qty": 1, "cost": 9_000 }],
        })
    };

    for body in [
        order(supplier.id, None),
        order(supplier.id, Some("2026-12-10")),
        order(cash_supplier.id, None),
    ] {
        app.post("/purchases").acting_as(&admin).json(body).await;
    }

    let due: Vec<Option<String>> = Purchase::query()
        .order_by(Purchase::id)
        .get()
        .await?
        .iter()
        .map(|purchase| purchase.due_date.map(|date| date.to_string()))
        .collect();
    assert_eq!(
        due,
        [Some("2026-12-31".to_owned()), Some("2026-12-10".to_owned()), None]
    );

    app.put(format!("/suppliers/{}", cash_supplier.id))
        .acting_as(&admin)
        .json(json!({ "name": cash_supplier.name, "payment_terms": 14, "is_active": true }))
        .await
        .assert_redirect_to("/suppliers");
    assert_eq!(Supplier::find_or_fail(cash_supplier.id).await?.payment_terms, 14);

    Ok(())
}

async fn ordered(
    app: &Application,
    admin: &User,
    product: &Product,
    qty: i64,
    extra: Value,
) -> laravel::Result<Purchase> {
    let supplier = Supplier::factory().create().await?;
    let mut body = json!({
        "supplier_id": supplier.id,
        "ordered_at": today(),
        "items": [{ "product_id": product.id, "qty": qty, "cost": 10_000 }],
    });
    body.as_object_mut()
        .expect("object")
        .extend(extra.as_object().expect("object").clone());
    app.post("/purchases").acting_as(admin).json(body).await;

    latest().await
}

#[laravel::test]
async fn goods_can_arrive_in_several_deliveries(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let coffee = product("Kopi", 0, 10_000).await?;
    let purchase = ordered(&app, &admin, &coffee, 10, json!({})).await?;
    let item = PurchaseItem::query().first_or_fail().await?;

    app.post(format!("/purchases/{}/receipts", purchase.id))
        .acting_as(&admin)
        .json(json!({ "qty": { item.id.to_string(): 11 } }))
        .await
        .assert_invalid(&["items"]);

    app.post(format!("/purchases/{}/receipts", purchase.id))
        .acting_as(&admin)
        .json(json!({ "qty": { item.id.to_string(): 6 }, "note": "Kiriman pertama" }))
        .await
        .assert_redirect_to(format!("/purchases/{}", purchase.id));
    assert_eq!(
        Purchase::find_or_fail(purchase.id).await?.status,
        PurchaseStatus::PartiallyReceived
    );
    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 6);

    // The supplier cannot send the rest, so the order closes and is billed for what came.
    app.post(format!("/purchases/{}/cancel", purchase.id))
        .acting_as(&admin)
        .await
        .assert_redirect_to(format!("/purchases/{}", purchase.id));
    let closed = Purchase::find_or_fail(purchase.id).await?;
    assert_eq!((closed.status, closed.total), (PurchaseStatus::Received, 60_000));
    assert_eq!(PurchaseReceipt::query().count().await?, 1);

    Ok(())
}

#[laravel::test]
async fn late_goods_are_refused_after_the_not_after_date(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let coffee = product("Kopi", 0, 10_000).await?;
    let purchase = ordered(&app, &admin, &coffee, 5, json!({})).await?;
    update!(Purchase::query().filter(Purchase::id.eq(purchase.id)) {
        not_after: Some("2020-01-01".parse::<laravel::time::civil::Date>()?),
    })
    .await?;

    app.post(format!("/purchases/{}/receipts", purchase.id))
        .acting_as(&admin)
        .await
        .assert_invalid(&["items"]);
    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 0);

    app.post("/purchases")
        .acting_as(&admin)
        .json(json!({
            "supplier_id": purchase.supplier_id,
            "ordered_at": today(),
            "not_after": "2020-01-01",
            "items": [{ "product_id": coffee.id, "qty": 1, "cost": 10_000 }],
        }))
        .await
        .assert_invalid(&["not_after"]);

    Ok(())
}

#[laravel::test]
async fn goods_go_back_to_the_supplier_and_lower_the_debt(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let coffee = product("Kopi", 0, 10_000).await?;
    let purchase = ordered(&app, &admin, &coffee, 10, json!({ "receive_now": true })).await?;
    let item = PurchaseItem::query().first_or_fail().await?;

    app.post(format!("/purchases/{}/returns", purchase.id))
        .acting_as(&admin)
        .json(json!({ "qty": { item.id.to_string(): 11 }, "reason": "damaged" }))
        .await
        .assert_invalid(&["items"]);

    app.post(format!("/purchases/{}/returns", purchase.id))
        .acting_as(&admin)
        .json(json!({ "qty": { item.id.to_string(): 3 }, "reason": "damaged", "note": "Kemasan bocor" }))
        .await
        .assert_redirect_to(format!("/purchases/{}", purchase.id));

    let after = Purchase::find_or_fail(purchase.id).await?;
    assert_eq!((after.returned_total, after.outstanding()), (30_000, 70_000));
    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 7);
    assert_eq!(PurchaseItem::find_or_fail(item.id).await?.returnable_qty(), 7);
    let sent_back = PurchaseReturn::query().first_or_fail().await?;
    assert!(sent_back.code.starts_with("RTV-"));
    assert_eq!(sent_back.total, 30_000);
    let adjustment = StockAdjustment::query()
        .latest(StockAdjustment::id)
        .first_or_fail()
        .await?;
    assert_eq!(
        (adjustment.qty_change, adjustment.reason_label()),
        (-3, "Retur ke supplier")
    );

    Ok(())
}

#[laravel::test]
async fn the_supplier_pays_back_what_was_overpaid(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let coffee = product("Kopi", 0, 10_000).await?;
    let purchase = ordered(&app, &admin, &coffee, 10, json!({ "receive_now": true })).await?;
    let item = PurchaseItem::query().first_or_fail().await?;
    let day = today();
    let refund = |amount: i64| json!({ "amount": amount, "paid_at": day, "payment_method": "cash" });

    app.post(format!("/purchases/{}/payments", purchase.id))
        .acting_as(&admin)
        .json(refund(100_000))
        .await
        .assert_redirect_to(format!("/purchases/{}", purchase.id));

    // Nothing to pay back until goods are returned.
    app.post(format!("/purchases/{}/refunds", purchase.id))
        .acting_as(&admin)
        .json(refund(1))
        .await
        .assert_invalid(&["amount"]);

    app.post(format!("/purchases/{}/returns", purchase.id))
        .acting_as(&admin)
        .json(json!({ "qty": { item.id.to_string(): 3 }, "reason": "damaged" }))
        .await;
    assert_eq!(Purchase::find_or_fail(purchase.id).await?.overpaid(), 30_000);

    app.post(format!("/purchases/{}/refunds", purchase.id))
        .acting_as(&admin)
        .json(refund(30_001))
        .await
        .assert_invalid(&["amount"]);
    app.post(format!("/purchases/{}/refunds", purchase.id))
        .acting_as(&admin)
        .json(refund(30_000))
        .await
        .assert_redirect_to(format!("/purchases/{}", purchase.id));

    let settled = Purchase::find_or_fail(purchase.id).await?;
    assert_eq!(
        (settled.paid_amount, settled.outstanding(), settled.overpaid()),
        (70_000, 0, 0)
    );

    // Cash flow counts what was paid less what came back.
    app.get(format!("/reports/cash-flow?from={day}&to={day}"))
        .acting_as(&admin)
        .await
        .assert_inertia()
        .satisfies("summary", |summary: Value| {
            summary["supplier_paid"] == 70_000
                && summary["cash_supplier_paid"] == 70_000
                && summary["net"] == 0
                && summary["net_after_expenses"] == -70_000
        });

    Ok(())
}

#[laravel::test]
async fn an_order_changes_until_goods_arrive_then_only_its_dates(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let coffee = product("Kopi", 0, 10_000).await?;
    let sugar = product("Gula", 0, 5_000).await?;
    let purchase = ordered(&app, &admin, &coffee, 10, json!({})).await?;
    let url = format!("/purchases/{}", purchase.id);
    let body = |product_id: u64, qty: i64, not_after: &str| {
        json!({
            "supplier_id": purchase.supplier_id,
            "ordered_at": purchase.ordered_at.to_string(),
            "not_after": not_after,
            "items": [{ "product_id": product_id, "qty": qty, "cost": 5_000 }],
        })
    };

    // An order keeps its supplier after that supplier is made inactive.
    update!(Supplier::query().filter(Supplier::id.eq(purchase.supplier_id)) { is_active: false }).await?;

    app.put(&url)
        .acting_as(&admin)
        .json(body(sugar.id, 4, "2099-01-01"))
        .await
        .assert_redirect_to(&url);
    let item = PurchaseItem::query().first_or_fail().await?;
    assert_eq!(
        (item.product_id, item.qty, latest().await?.total),
        (sugar.id, 4, 20_000)
    );
    assert_eq!(PurchaseItem::query().count().await?, 1);

    app.post(format!("{url}/receipts"))
        .acting_as(&admin)
        .json(json!({ "qty": { item.id.to_string(): 1 } }))
        .await;
    app.get(format!("{url}/edit"))
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Purchases/Create")
        .equals("purchase.items_locked", true);
    app.put(&url)
        .acting_as(&admin)
        .json(body(coffee.id, 99, "2099-02-02"))
        .await
        .assert_redirect_to(&url);
    let after = latest().await?;
    assert_eq!(
        (after.total, PurchaseItem::query().first_or_fail().await?.qty),
        (20_000, 4)
    );
    assert_eq!(
        after.not_after.map(|date| date.to_string()).as_deref(),
        Some("2099-02-02")
    );

    app.post(format!("{url}/receipts")).acting_as(&admin).await;
    app.put(&url)
        .acting_as(&admin)
        .json(body(sugar.id, 1, "2099-03-03"))
        .await
        .assert_invalid(&["items"]);

    Ok(())
}

#[laravel::test]
async fn boxes_bought_enter_stock_as_pieces_and_bill_exactly(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let noodles = product("Mi", 0, 1_000).await?;
    let other = product("Gula", 0, 1_000).await?;
    let unit = create!(ProductUnit {
        product_id: noodles.id,
        name: "Dus",
        qty: 24,
        price: 130_000,
    })
    .await?;
    let boxes = |product_id: u64| json!({ "items": [{ "product_id": product_id, "unit_id": unit.id, "qty": 2, "cost": 100_000 }] });

    let purchase = ordered(&app, &admin, &noodles, 1, boxes(noodles.id)).await?;
    let item = PurchaseItem::query().first_or_fail().await?;
    // 100.000 over 24 pieces is not a whole price, yet the bill stays 200.000.
    assert_eq!((purchase.total, item.qty, item.cost), (200_000, 48, 4_167));
    assert_eq!(item.qty_label(48), "2 Dus (48)");
    assert_eq!(item.qty_label(30), "30");

    app.get(format!("/purchases/{}/edit", purchase.id))
        .acting_as(&admin)
        .await
        .assert_inertia()
        .equals("purchase.items.0.qty", 2)
        .equals("purchase.items.0.cost", 100_000);

    app.post(format!("/purchases/{}/receipts", purchase.id))
        .acting_as(&admin)
        .await;
    let stocked = Product::find_or_fail(noodles.id).await?;
    assert_eq!((stocked.stock, stocked.cost), (48, 4_167));

    // Loose pieces can go back, and returning everything clears the bill to the rupiah.
    for qty in [5, 43] {
        app.post(format!("/purchases/{}/returns", purchase.id))
            .acting_as(&admin)
            .json(json!({ "qty": { item.id.to_string(): qty }, "reason": "damaged" }))
            .await
            .assert_redirect_to(format!("/purchases/{}", purchase.id));
    }
    let cleared = Purchase::find_or_fail(purchase.id).await?;
    assert_eq!((cleared.returned_total, cleared.outstanding()), (200_000, 0));

    let mut wrong = boxes(other.id);
    wrong["supplier_id"] = json!(purchase.supplier_id);
    wrong["ordered_at"] = json!(today());
    app.post("/purchases")
        .acting_as(&admin)
        .json(wrong)
        .await
        .assert_invalid(&["items"]);

    Ok(())
}

#[laravel::test]
async fn orders_deliveries_and_returns_can_be_printed(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let cashier = User::factory().create().await?;
    let coffee = product("Kopi", 0, 10_000).await?;
    let purchase = ordered(&app, &admin, &coffee, 10, json!({ "receive_now": true })).await?;
    let item = PurchaseItem::query().first_or_fail().await?;
    app.post(format!("/purchases/{}/returns", purchase.id))
        .acting_as(&admin)
        .json(json!({ "qty": { item.id.to_string(): 3 }, "reason": "damaged" }))
        .await;
    let receipt = PurchaseReceipt::query().first_or_fail().await?;
    let sent_back = PurchaseReturn::query().first_or_fail().await?;
    let url = format!("/purchases/{}", purchase.id);

    for (path, code, qty) in [
        (format!("{url}/print"), &purchase.code, "10"),
        (format!("{url}/receipts/{}/print", receipt.id), &receipt.code, "10"),
        (format!("{url}/returns/{}/print", sent_back.id), &sent_back.code, "3"),
    ] {
        app.get(&path)
            .acting_as(&admin)
            .await
            .assert_inertia()
            .component("Purchases/Print")
            .equals("document.code", code.as_str())
            .equals("document.rows.0.qty", qty);
        app.get(&path).acting_as(&cashier).await.assert_forbidden();
    }

    // A note is only reachable through its own order.
    let other = ordered(&app, &admin, &coffee, 1, json!({})).await?;
    app.get(format!("/purchases/{}/receipts/{}/print", other.id, receipt.id))
        .acting_as(&admin)
        .await
        .assert_not_found();

    Ok(())
}

#[laravel::test]
async fn supplier_debt_counts_only_the_open_branch(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let coffee = product("Kopi", 0, 10_000).await?;
    let purchase = ordered(&app, &admin, &coffee, 2, json!({})).await?;
    let branch = create!(Branch { name: "Cabang Dua" }).await?;
    create!(Purchase {
        branch_id: branch.id,
        code: "PO-LAIN",
        supplier_id: purchase.supplier_id,
        user_id: admin.id,
        ordered_at: purchase.ordered_at,
        total: 500_000,
    })
    .await?;

    app.get("/suppliers")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .equals("totalDebt", 20_000)
        .equals("suppliers.0.purchases_count", 1);

    Ok(())
}
