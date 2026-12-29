use app::models::{Product, Transaction, TransactionItem, User};
use laravel::model::{create, update};
use laravel::testing::prelude::*;
use serde_json::json;

async fn product(sku: &str, name: &str, stock: i64) -> laravel::Result<Product> {
    create!(Product {
        sku,
        name,
        category: "Minuman",
        price: 18_000,
        cost: 9_000,
        stock,
        stock_alert: 3,
    })
    .await
}

#[laravel::test]
async fn the_kasir_page_lists_active_products_only(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    product("KP-001", "Kopi Susu", 10).await?;
    let inactive = Product::factory().inactive().create().await?;

    app.get("/kasir")
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .component("Kasir")
        .has_count("products", 1)
        .first("products", |product| {
            product
                .equals("name", "Kopi Susu")
                .equals("price", 18_000)
                .equals("stock", 10)
                .equals("category", "Minuman")
                .equals("sku", "KP-001")
                .has("id")
                .etc()
        })
        .equals("defaultTaxRate", 0.0);

    assert_ne!(inactive.name, "Kopi Susu");

    Ok(())
}

#[laravel::test]
async fn a_sale_records_lines_payments_and_takes_stock(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;

    let response = app
        .post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2 }],
            "cash": 50_000,
        }))
        .await;

    response.assert_ok().assert_json(json!({
        "total": 36_000,
        "subtotal": 36_000,
        "cash": 50_000,
        "change": 14_000,
        "payment_method": "cash",
        "payment_method_label": "Tunai",
        "items": [{ "name": "Kopi Susu", "qty": 2, "subtotal": 36_000, "net_subtotal": 36_000 }],
    }));

    let transaction = Transaction::query()
        .with((Transaction::items, Transaction::payments))
        .first_or_fail()
        .await?;

    assert_eq!(transaction.user_id, cashier.id);
    assert_eq!(transaction.total, 36_000);
    assert_eq!(transaction.items.len(), 1);
    assert_eq!(transaction.items[0].product_category.as_deref(), Some("Minuman"));
    assert_eq!(transaction.payments.len(), 1);
    assert_eq!(transaction.payments[0].amount, 50_000);
    let receipt_url = response.json()["receipt_url"].as_str().unwrap_or_default().to_owned();
    assert!(receipt_url.ends_with(&format!("/transactions/{}/receipt", transaction.id)));

    let coffee = Product::find_or_fail(coffee.id).await?;
    assert_eq!(coffee.stock, 8);

    Ok(())
}

#[laravel::test]
async fn receipt_numbers_increment_per_day(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;
    let prefix = format!("TRX-{}-", laravel::now().format("%Y%m%d"));

    for sequence in 1..=2 {
        app.post("/kasir")
            .acting_as(&cashier)
            .json(json!({
                "items": [{ "product_id": coffee.id, "qty": 1 }],
                "cash": 20_000,
            }))
            .await
            .assert_ok()
            .assert_json_path("receipt_no", format!("{prefix}{sequence:04}"));
    }

    assert_eq!(Transaction::query().count().await?, 2);

    Ok(())
}

#[laravel::test]
async fn insufficient_stock_is_rejected_and_nothing_is_saved(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 2).await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 3 }],
            "cash": 100_000,
        }))
        .await
        .assert_invalid(&["items"]);

    assert_eq!(Transaction::query().count().await?, 0);
    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 2);

    Ok(())
}

#[laravel::test]
async fn duplicate_lines_are_summed_before_the_stock_check(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 5).await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [
                { "product_id": coffee.id, "qty": 4 },
                { "product_id": coffee.id, "qty": 4 },
            ],
            "cash": 200_000,
        }))
        .await
        .assert_invalid(&["items"]);

    assert_eq!(Transaction::query().count().await?, 0);
    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 5);

    Ok(())
}

#[laravel::test]
async fn duplicate_lines_merge_item_discounts(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 5).await?;

    let response = app
        .post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [
                { "product_id": coffee.id, "qty": 1, "discount": 1_000 },
                { "product_id": coffee.id, "qty": 1, "discount": 2_000 },
            ],
            "cash": 50_000,
        }))
        .await;

    response
        .assert_ok()
        .assert_json_count_at("items", 1)
        .assert_json(json!({
            "subtotal": 36_000,
            "discount": 3_000,
            "total": 33_000,
            "items": [{ "qty": 2, "discount": 3_000 }],
        }));

    let transaction = Transaction::query().first_or_fail().await?;
    assert_eq!(
        TransactionItem::query()
            .filter(TransactionItem::transaction_id.eq(transaction.id))
            .count()
            .await?,
        1
    );
    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 3);

    Ok(())
}

#[laravel::test]
async fn cash_less_than_the_total_is_rejected(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "cash": 1_000,
        }))
        .await
        .assert_invalid(&["cash"]);

    assert_eq!(Transaction::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn an_inactive_product_cannot_be_sold(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let inactive = Product::factory().inactive().create().await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": inactive.id, "qty": 1 }],
            "cash": 50_000,
        }))
        .await
        .assert_invalid(&["items"]);

    assert_eq!(Transaction::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn a_non_cash_payment_is_exact_with_no_change(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "cash": 1_000,
            "payment_method": "qris",
        }))
        .await
        .assert_ok()
        .assert_json(json!({
            "payment_method": "qris",
            "payment_method_label": "QRIS",
            "total": 18_000,
            "cash": 18_000,
            "change": 0,
        }));

    let transaction = Transaction::query().first_or_fail().await?;
    assert_eq!(transaction.cash, 18_000);
    assert_eq!(transaction.change, 0);

    Ok(())
}

#[laravel::test]
async fn an_invalid_payment_method_is_rejected(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "cash": 20_000,
            "payment_method": "bitcoin",
        }))
        .await
        .assert_invalid(&["payment_method"]);

    assert_eq!(Transaction::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn an_empty_cart_is_rejected(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({ "items": [], "cash": 10_000 }))
        .await
        .assert_invalid(&["items"]);

    Ok(())
}

#[laravel::test]
async fn transaction_discount_and_tax_are_applied_to_the_total(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;

    // 2 x 18.000 = 36.000; diskon 6.000 -> 30.000; PPN 10% = 3.000; total 33.000.
    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2 }],
            "cash": 50_000,
            "discount": 6_000,
            "tax_rate": 10,
        }))
        .await
        .assert_ok()
        .assert_json(json!({
            "subtotal": 36_000,
            "discount": 6_000,
            "tax_rate": 10.0,
            "tax": 3_000,
            "total": 33_000,
            "cash": 50_000,
            "change": 17_000,
        }));

    let transaction = Transaction::query().first_or_fail().await?;
    assert_eq!(transaction.discount, 6_000);
    assert_eq!(transaction.tax, 3_000);
    assert_eq!(transaction.total, 33_000);

    Ok(())
}

#[laravel::test]
async fn a_discount_cannot_exceed_the_subtotal(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "cash": 50_000,
            "discount": 18_001,
        }))
        .await
        .assert_invalid(&["discount"]);

    assert_eq!(Transaction::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn the_tax_rate_must_be_between_zero_and_hundred(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;

    for rate in [101, -1] {
        app.post("/kasir")
            .acting_as(&cashier)
            .json(json!({
                "items": [{ "product_id": coffee.id, "qty": 1 }],
                "cash": 50_000,
                "tax_rate": rate,
            }))
            .await
            .assert_invalid(&["tax_rate"]);
    }

    assert_eq!(Transaction::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn cash_must_cover_the_total_after_discount_and_tax(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;

    // Total akhir 36.000 + PPN 10% = 39.600; tunai 38.000 kurang.
    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2 }],
            "cash": 38_000,
            "tax_rate": 10,
        }))
        .await
        .assert_invalid(&["cash"]);

    assert_eq!(Transaction::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn an_item_discount_reduces_the_line_and_the_total(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;

    // 2 x 18.000 = 36.000; diskon item 3.000 -> 33.000; PPN 11% = 3.630; total 36.630.
    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2, "discount": 3_000 }],
            "payments": [{ "method": "cash", "amount": 40_000 }],
            "tax_rate": 11,
        }))
        .await
        .assert_ok()
        .assert_json(json!({
            "subtotal": 36_000,
            "discount": 3_000,
            "tax": 3_630,
            "total": 36_630,
            "change": 3_370,
            "items": [{ "subtotal": 36_000, "discount": 3_000, "net_subtotal": 33_000 }],
        }));

    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 8);

    Ok(())
}

#[laravel::test]
async fn item_and_transaction_discounts_are_combined(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;

    // Subtotal 36.000; diskon item 2.000; diskon transaksi 1.000 -> 33.000; PPN 10% = 3.300; total 36.300.
    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2, "discount": 2_000 }],
            "cash": 50_000,
            "discount": 1_000,
            "tax_rate": 10,
        }))
        .await
        .assert_ok()
        .assert_json(json!({
            "subtotal": 36_000,
            "discount": 3_000,
            "tax": 3_300,
            "total": 36_300,
            "change": 13_700,
        }));

    Ok(())
}

#[laravel::test]
async fn an_item_discount_cannot_exceed_the_line_subtotal(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1, "discount": 18_001 }],
            "cash": 50_000,
        }))
        .await
        .assert_invalid(&["items"]);

    assert_eq!(Transaction::query().count().await?, 0);
    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 10);

    Ok(())
}

#[laravel::test]
async fn a_transaction_discount_cannot_exceed_the_subtotal_after_item_discounts(
    app: Application,
) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;

    // Subtotal 36.000; diskon item 5.000 -> sisa 31.000; diskon transaksi 31.001 ditolak.
    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2, "discount": 5_000 }],
            "cash": 50_000,
            "discount": 31_001,
        }))
        .await
        .assert_invalid(&["discount"]);

    assert_eq!(Transaction::query().count().await?, 0);
    assert_eq!(Product::find_or_fail(coffee.id).await?.stock, 10);

    Ok(())
}

#[laravel::test]
async fn a_split_payment_between_cash_and_qris_is_saved(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2 }],
            "payments": [
                { "method": "cash", "amount": 20_000 },
                { "method": "qris", "amount": 16_000 },
            ],
        }))
        .await
        .assert_ok()
        .assert_json(json!({
            "total": 36_000,
            "cash": 36_000,
            "change": 0,
            "payment_method": "mixed",
            "payment_method_label": "Gabungan",
            "payments": [
                { "method": "cash", "amount": 20_000 },
                { "method": "qris", "amount": 16_000, "method_label": "QRIS" },
            ],
        }));

    let transaction = Transaction::query().with(Transaction::payments).first_or_fail().await?;
    assert_eq!(transaction.payment_method, app::models::PaymentMethod::Mixed);
    assert_eq!(transaction.payments.len(), 2);

    let receipt = app
        .get(format!("/transactions/{}/receipt", transaction.id))
        .acting_as(&cashier)
        .await;
    receipt
        .assert_ok()
        .assert_see("Tunai")
        .assert_see("QRIS")
        .assert_see("20.000")
        .assert_see("16.000");

    app.get(format!("/transactions/{}", transaction.id))
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .component("Transactions/Show")
        .equals("transaction.payment_method_label", "Gabungan")
        .first("transaction.payments", |payment| {
            payment.equals("method_label", "Tunai").equals("amount", 20_000).etc()
        });

    Ok(())
}

#[laravel::test]
async fn a_split_payment_with_cash_overpay_returns_change(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2 }],
            "payments": [
                { "method": "cash", "amount": 30_000 },
                { "method": "transfer", "amount": 10_000 },
            ],
        }))
        .await
        .assert_ok()
        .assert_json(json!({
            "total": 36_000,
            "cash": 40_000,
            "change": 4_000,
            "payment_method": "mixed",
        }));

    Ok(())
}

#[laravel::test]
async fn a_split_payment_below_the_total_is_rejected(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2 }],
            "payments": [
                { "method": "cash", "amount": 10_000 },
                { "method": "qris", "amount": 15_000 },
            ],
        }))
        .await
        .assert_invalid(&["payments"]);

    assert_eq!(Transaction::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn a_split_payment_with_non_cash_above_the_total_is_rejected(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 2 }],
            "payments": [{ "method": "qris", "amount": 40_000 }],
        }))
        .await
        .assert_invalid(&["payments"]);

    assert_eq!(Transaction::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn split_payment_input_is_validated(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({ "items": [{ "product_id": coffee.id, "qty": 1 }], "payments": [] }))
        .await
        .assert_invalid(&["payments"]);

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "payments": [{ "method": "bitcoin", "amount": 18_000 }],
        }))
        .await
        .assert_invalid(&["payments.0.method"]);

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "payments": [{ "method": "cash", "amount": 0 }],
        }))
        .await
        .assert_invalid(&["payments.0.amount"]);

    assert_eq!(Transaction::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn a_sale_requires_a_signed_in_cashier(app: Application) -> laravel::Result<()> {
    let coffee = product("KP-001", "Kopi Susu", 10).await?;
    let coffee_id = coffee.id;

    app.post("/kasir")
        .json(json!({ "items": [{ "product_id": coffee_id, "qty": 1 }], "cash": 20_000 }))
        .await
        .assert_unauthorized();

    Ok(())
}

#[laravel::test]
async fn a_dine_in_order_saves_its_table_customer_and_notes(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1, "note": "tanpa es" }],
            "cash": 20_000,
            "order_type": "dine_in",
            "table_number": "5",
            "customer_name": "Budi",
            "order_note": "tanpa sambal",
        }))
        .await
        .assert_ok()
        .assert_json(json!({
            "order_type": "dine_in",
            "order_label": "Dine-in · Meja 5 · Budi",
            "table_number": "5",
            "customer_name": "Budi",
            "order_note": "tanpa sambal",
            "items": [{ "name": "Kopi Susu", "note": "tanpa es" }],
        }));

    let transaction = Transaction::query().with(Transaction::items).first_or_fail().await?;
    assert_eq!(transaction.table_number.as_deref(), Some("5"));
    assert_eq!(transaction.items[0].note.as_deref(), Some("tanpa es"));

    app.get(format!("/transactions/{}", transaction.id))
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .component("Transactions/Show")
        .equals("transaction.order_label", "Dine-in · Meja 5 · Budi")
        .equals("transaction.order_note", "tanpa sambal");

    Ok(())
}

#[laravel::test]
async fn takeaway_and_delivery_orders_have_their_own_labels(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;

    for (order_type, expected) in [("takeaway", "Takeaway"), ("delivery", "Delivery · Siti")] {
        let mut body = json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "cash": 20_000,
            "order_type": order_type,
        });

        if order_type == "delivery" {
            body["customer_name"] = json!("Siti");
        }

        app.post("/kasir")
            .acting_as(&cashier)
            .json(body)
            .await
            .assert_ok()
            .assert_json_path("order_label", expected);
    }

    Ok(())
}

#[laravel::test]
async fn an_unknown_order_type_is_rejected(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 10).await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "cash": 20_000,
            "order_type": "drive_thru",
        }))
        .await
        .assert_invalid(&["order_type"]);

    assert_eq!(Transaction::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn the_kasir_page_puts_best_sellers_first_and_skips_voided_sales(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let coffee = product("KP-001", "Kopi Susu", 50).await?;
    let tea = product("TH-001", "Teh Tarik", 50).await?;
    let juice = product("JS-001", "Jus Jeruk", 50).await?;

    for (item, qty) in [(&coffee, 2), (&tea, 5), (&juice, 9)] {
        app.post("/kasir")
            .acting_as(&cashier)
            .json(json!({ "items": [{ "product_id": item.id, "qty": qty }], "cash": 500_000 }))
            .await
            .assert_ok();
    }

    let sold = TransactionItem::query()
        .filter(TransactionItem::product_id.eq(juice.id))
        .first_or_fail()
        .await?;
    update!(Transaction::query().filter(Transaction::id.eq(sold.transaction_id)) {
        voided_at: Some(laravel::now().timestamp())
    })
    .await?;

    app.get("/kasir")
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .equals("popularIds", vec![tea.id, coffee.id]);

    Ok(())
}
