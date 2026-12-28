use app::models::{
    ActivityLog, BalanceEntry, Branch, Customer, Expense, ExpenseCategory, PaymentMethod, Product, TransactionItem,
    User,
};
use laravel::model::create;
use laravel::testing::prelude::*;
use laravel::time::civil::date;
use serde_json::{Value, json};

async fn sheet(app: &Application, admin: &User) -> Value {
    let page = app.get("/reports/balance-sheet").acting_as(admin).await;
    page.assert_ok();

    page.assert_inertia().prop("sections").unwrap().clone()
}

fn row(sheet: &Value, label: &str) -> i64 {
    sheet
        .as_array()
        .unwrap()
        .iter()
        .flat_map(|section| section["rows"].as_array().unwrap())
        .find(|row| row["label"] == label)
        .unwrap_or_else(|| panic!("no row {label}"))["amount"]
        .as_i64()
        .unwrap()
}

#[laravel::test]
async fn the_sheet_follows_sales_returns_debts_and_expenses(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let member = create!(Customer { name: "Budi" }).await?;
    let rice = create!(Product {
        sku: "BR-1",
        name: "Beras",
        price: 10_000,
        cost: 6_000,
        stock: 10,
    })
    .await?;

    // Four for cash with 10% tax, two on credit.
    let sold = app
        .post("/kasir")
        .acting_as(&admin)
        .json(json!({ "items": [{ "product_id": rice.id, "qty": 4 }], "tax_rate": 10, "cash": 50_000 }))
        .await;
    sold.assert_ok();
    app.post("/kasir")
        .acting_as(&admin)
        .json(json!({
            "items": [{ "product_id": rice.id, "qty": 2 }],
            "customer_id": member.id,
            "payments": [{ "method": "credit", "amount": 20_000 }],
        }))
        .await
        .assert_ok();
    app.post(format!("/customers/{}/debt-payments", member.id))
        .acting_as(&admin)
        .json(json!({ "amount": 5_000, "method": "cash" }))
        .await;

    // One of the four comes back, and the shop pays for electricity.
    let sale_id = sold.json()["id"].as_u64().unwrap();
    let item = TransactionItem::query()
        .filter(TransactionItem::transaction_id.eq(sale_id))
        .first_or_fail()
        .await?;
    app.post(format!("/transactions/{sale_id}/returns"))
        .acting_as(&admin)
        .json(json!({ "reason": "Kutu", "items": { item.id.to_string(): 1 } }))
        .await;
    create!(Expense {
        branch_id: 1,
        date: date(2026, 1, 1),
        category: ExpenseCategory::Listrik,
        description: "Token",
        amount: 3_000,
        payment_method: PaymentMethod::Cash,
        user_id: admin.id,
    })
    .await?;

    for (kind, amount) in [
        ("cash", 100_000),
        ("asset", 50_000),
        ("liability", 30_000),
        ("tax_paid", 1_000),
    ] {
        app.post("/reports/balance-sheet")
            .acting_as(&admin)
            .json(json!({ "kind": kind, "name": "Awal", "amount": amount, "date": "2026-01-01" }))
            .await
            .assert_redirect_to("/reports/balance-sheet");
    }

    let sheet = sheet(&app, &admin).await;
    // 100.000 + 44.000 + 5.000 - 11.000 - 3.000 - 1.000
    assert_eq!(row(&sheet, "Kas & bank"), 134_000);
    assert_eq!(row(&sheet, "Piutang kasbon"), 15_000);
    assert_eq!(row(&sheet, "Persediaan barang"), 5 * 6_000);
    assert_eq!(row(&sheet, "PPN belum disetor"), 2_000);
    // Five sold at a margin of 4.000 each, less the electricity.
    assert_eq!(row(&sheet, "Laba terkumpul"), 17_000);
    assert_eq!(
        sheet[0]["total"].as_i64(),
        Some(sheet[1]["total"].as_i64().unwrap() + sheet[2]["total"].as_i64().unwrap())
    );

    Ok(())
}

#[laravel::test]
async fn goods_that_arrived_unpaid_are_owed_to_the_supplier(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let rice = create!(Product {
        sku: "BR-1",
        name: "Beras",
        price: 10_000,
        cost: 6_000,
        stock: 0,
    })
    .await?;
    let supplier = app::models::Supplier::factory().create().await?;
    let purchase = create!(app::models::Purchase {
        branch_id: 1,
        code: "PO-1",
        supplier_id: supplier.id,
        user_id: admin.id,
        ordered_at: date(2026, 1, 1),
        total: 60_000,
        paid_amount: 10_000,
    })
    .await?;
    create!(app::models::PurchaseItem {
        purchase_id: purchase.id,
        product_id: rice.id,
        product_name: "Beras",
        qty: 10,
        cost: 6_000,
        subtotal: 60_000,
        received_qty: 4,
    })
    .await?;
    create!(app::models::PurchasePayment {
        branch_id: 1,
        purchase_id: purchase.id,
        user_id: admin.id,
        paid_at: date(2026, 1, 1),
        amount: 10_000,
    })
    .await?;

    let sheet = sheet(&app, &admin).await;
    assert_eq!(row(&sheet, "Hutang supplier"), 14_000);
    assert_eq!(row(&sheet, "Uang muka ke supplier"), 0);
    assert_eq!(row(&sheet, "Kas & bank"), -10_000);

    Ok(())
}

#[laravel::test]
async fn entries_are_checked_logged_and_kept_per_branch(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    for (field, value) in [("amount", json!(0)), ("date", json!("2999-01-01")), ("name", json!(""))] {
        let mut entry = json!({ "kind": "cash", "name": "Awal", "amount": 5, "date": "2026-01-01" });
        entry[field] = value;
        app.post("/reports/balance-sheet")
            .acting_as(&admin)
            .json(entry)
            .await
            .assert_invalid(&[field]);
    }

    app.post("/reports/balance-sheet")
        .acting_as(&admin)
        .json(json!({ "kind": "cash", "name": "Awal", "amount": -5, "date": "2026-01-01" }))
        .await;
    let entry = BalanceEntry::query().first_or_fail().await?;

    let branch = Branch::factory().create().await?;
    let elsewhere = User::factory()
        .admin()
        .state(move |user, _| user.branch_id(branch.id))
        .create()
        .await?;
    let path = format!("/reports/balance-sheet/{}", entry.id);
    app.delete(&path).acting_as(&elsewhere).await.assert_not_found();
    app.get("/reports/balance-sheet")
        .acting_as(&User::factory().create().await?)
        .await
        .assert_status(403);

    app.delete(&path)
        .acting_as(&admin)
        .await
        .assert_redirect_to("/reports/balance-sheet");
    assert_eq!(BalanceEntry::query().count().await?, 0);
    assert_eq!(
        ActivityLog::query()
            .filter(ActivityLog::action.starts_with("balance."))
            .count()
            .await?,
        2
    );

    Ok(())
}
