use app::models::{
    Expense, ExpenseCategory, PaymentMethod, Product, Transaction, TransactionReturn, TransactionStatus, User,
};
use laravel::db;
use laravel::model::{create, update};
use laravel::testing::prelude::*;
use laravel::time::Timestamp;
use laravel::time::civil::Date;
use serde_json::Value;

async fn sale(
    user: &User,
    receipt_no: &str,
    at: &str,
    price: i64,
    cost: i64,
    qty: i64,
) -> laravel::Result<Transaction> {
    let product = create!(Product {
        sku: format!("SKU-{receipt_no}"),
        name: "Kopi Susu",
        price,
        cost,
        stock: 10,
    })
    .await?;

    let subtotal = price * qty;

    let transaction = create!(Transaction {
        receipt_no,
        user,
        subtotal,
        total: subtotal,
        cash: subtotal,
        change: 0,
    })
    .await?;

    let created_at: Timestamp = at.parse()?;
    Transaction::query()
        .filter(Transaction::id.eq(transaction.id))
        .update_values(db::values! { created_at: created_at })
        .await?;

    create!(transaction.items() {
        product_id: product.id,
        product_name: &product.name,
        price,
        cost,
        qty,
        subtotal,
    })
    .await?;

    create!(transaction.payments() {
        method: PaymentMethod::Cash,
        amount: subtotal,
    })
    .await?;

    Ok(transaction)
}

async fn expense(
    user: &User,
    date: &str,
    category: ExpenseCategory,
    amount: i64,
    method: PaymentMethod,
) -> laravel::Result<Expense> {
    create!(Expense {
        date: date.parse::<Date>()?,
        category,
        description: category.label(),
        amount,
        payment_method: method,
        user_id: user.id,
    })
    .await
}

#[laravel::test]
async fn kasir_cannot_access_reports(app: Application) -> laravel::Result<()> {
    let kasir = User::factory().create().await?;

    app.get("/reports").acting_as(&kasir).await.assert_forbidden();
    app.get("/reports/export").acting_as(&kasir).await.assert_forbidden();
    app.get("/reports/cash-flow").acting_as(&kasir).await.assert_forbidden();

    Ok(())
}

#[laravel::test]
async fn admin_sees_report_summary_for_period(app: Application) -> laravel::Result<()> {
    let admin = User::factory()
        .admin()
        .state(|user, _| user.name("Admin Toko"))
        .create()
        .await?;
    let kasir = User::factory().state(|user, _| user.name("Kasir A")).create().await?;

    sale(&kasir, "TRX-IN-0001", "2026-12-10T10:00:00Z", 18_000, 9_000, 2).await?;
    sale(&kasir, "TRX-IN-0002", "2026-12-11T10:00:00Z", 10_000, 4_000, 1).await?;
    sale(&kasir, "TRX-OUT-0001", "2026-10-01T10:00:00Z", 50_000, 20_000, 1).await?;

    app.get("/reports?from=2026-12-01&to=2026-12-31")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Reports/Index")
        .satisfies("summary", |summary: Value| {
            summary["revenue"] == 46_000
                && summary["gross"] == 46_000
                && summary["discount"] == 0
                && summary["tax"] == 0
                && summary["count"] == 2
                && summary["items_sold"] == 3
                && summary["cost"] == 22_000
                && summary["profit"] == 24_000
                && summary["average"] == 23_000
        })
        .satisfies("topProducts", |rows: Vec<Value>| rows[0]["qty_sum"] == 3)
        .satisfies("byCashier", |rows: Vec<Value>| {
            rows[0]["cashier"] == "Kasir A" && rows[0]["trx_count"] == 2
        });

    Ok(())
}

#[laravel::test]
async fn admin_can_export_report_csv(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let kasir = User::factory().state(|user, _| user.name("Kasir A")).create().await?;

    sale(&kasir, "TRX-EXP-0001", "2026-12-10T10:00:00Z", 18_000, 9_000, 2).await?;

    app.get("/reports/export?from=2026-12-01&to=2026-12-31")
        .acting_as(&admin)
        .await
        .assert_ok()
        .assert_header("content-type", "text/csv; charset=UTF-8")
        .assert_see("\"No. Struk\",Tanggal,Kasir,Metode,Produk,Kategori,Harga,Modal,Qty,\"Diskon Item\",Subtotal,Laba")
        .assert_see("Tunai")
        .assert_see("TRX-EXP-0001")
        .assert_see("Kasir A")
        .assert_see("Kopi Susu")
        .assert_see("18000,9000,2,0,36000,18000");

    Ok(())
}

#[laravel::test]
async fn export_subtracts_returned_quantities(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let kasir = User::factory().state(|user, _| user.name("Kasir A")).create().await?;

    let transaction = sale(&kasir, "TRX-RET-0001", "2026-12-10T10:00:00Z", 18_000, 9_000, 3).await?;
    let item = app::models::TransactionItem::query().first_or_fail().await?;

    let partial = create!(TransactionReturn {
        transaction_id: transaction.id,
        user_id: admin.id,
        reason: "Retur satu",
        gross_amount: 18_000,
        refund_total: 18_000,
        cost_total: 9_000,
    })
    .await?;
    create!(partial.items() {
        transaction_item_id: item.id,
        product_id: item.product_id,
        product_name: &item.product_name,
        price: 18_000,
        cost: 9_000,
        qty: 1,
        subtotal: 18_000,
    })
    .await?;

    // Transaksi yang seluruh barangnya diretur tidak muncul di ekspor.
    let full = sale(&kasir, "TRX-FULL-0001", "2026-12-10T11:00:00Z", 10_000, 4_000, 1).await?;
    let full_item = app::models::TransactionItem::query()
        .filter(app::models::TransactionItem::transaction_id.eq(full.id))
        .first_or_fail()
        .await?;

    let full_return = create!(TransactionReturn {
        transaction_id: full.id,
        user_id: admin.id,
        reason: "Retur penuh",
        gross_amount: 10_000,
        refund_total: 10_000,
        cost_total: 4_000,
    })
    .await?;
    create!(full_return.items() {
        transaction_item_id: full_item.id,
        product_id: full_item.product_id,
        product_name: &full_item.product_name,
        price: 10_000,
        cost: 4_000,
        qty: 1,
        subtotal: 10_000,
    })
    .await?;

    // Returns count in the period they were made, so date them inside the exported month.
    let returned_at: Timestamp = "2026-12-11T10:00:00Z".parse()?;
    TransactionReturn::query()
        .update_values(db::values! { created_at: returned_at })
        .await?;

    app.get("/reports/export?from=2026-12-01&to=2026-12-31")
        .acting_as(&admin)
        .await
        .assert_ok()
        .assert_see("18000,9000,2,0,36000,18000")
        .assert_dont_see("TRX-FULL-0001");

    Ok(())
}

#[laravel::test]
async fn sales_report_includes_expenses_and_net_profit(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let kasir = User::factory().create().await?;

    sale(&kasir, "TRX-EXP-0001", "2026-12-10T10:00:00Z", 20_000, 8_000, 2).await?;

    expense(
        &admin,
        "2026-12-10",
        ExpenseCategory::Listrik,
        5_000,
        PaymentMethod::Cash,
    )
    .await?;
    expense(
        &admin,
        "2026-12-11",
        ExpenseCategory::Gaji,
        7_000,
        PaymentMethod::Transfer,
    )
    .await?;
    // Di luar periode, tidak dihitung.
    expense(
        &admin,
        "2026-11-01",
        ExpenseCategory::Sewa,
        999_999,
        PaymentMethod::Cash,
    )
    .await?;

    app.get("/reports?from=2026-12-01&to=2026-12-31")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Reports/Index")
        .satisfies("summary", |summary: Value| {
            summary["profit"] == 24_000 && summary["expenses"] == 12_000 && summary["net_profit"] == 12_000
        })
        .satisfies("expensesByCategory", |rows: Vec<Value>| {
            rows.len() == 2
                && rows
                    .iter()
                    .any(|row| row["category"] == "Gaji karyawan" && row["total"] == 7_000)
                && rows
                    .iter()
                    .any(|row| row["category"] == "Listrik" && row["total"] == 5_000)
        });

    Ok(())
}

#[laravel::test]
async fn cash_flow_report_subtracts_expenses(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let kasir = User::factory().create().await?;

    let product = create!(Product {
        sku: "SKU-CF2",
        name: "Kopi",
        price: 20_000,
        cost: 8_000,
        stock: 10,
    })
    .await?;

    // Total 40.000; tunai 50.000, kembalian 10.000 -> kas masuk tunai 40.000.
    let transaction = create!(Transaction {
        receipt_no: "TRX-CF2-0001",
        user: &kasir,
        subtotal: 40_000,
        total: 40_000,
        cash: 50_000,
        change: 10_000,
    })
    .await?;
    let created_at: Timestamp = "2026-12-10T10:00:00Z".parse()?;
    Transaction::query()
        .filter(Transaction::id.eq(transaction.id))
        .update_values(db::values! { created_at: created_at })
        .await?;

    create!(transaction.items() {
        product_id: product.id,
        product_name: &product.name,
        price: 20_000,
        cost: 8_000,
        qty: 2,
        subtotal: 40_000,
    })
    .await?;
    create!(transaction.payments() {
        method: PaymentMethod::Cash,
        amount: 50_000,
    })
    .await?;

    expense(
        &admin,
        "2026-12-10",
        ExpenseCategory::Listrik,
        12_000,
        PaymentMethod::Cash,
    )
    .await?;
    expense(
        &admin,
        "2026-12-10",
        ExpenseCategory::Bahan,
        8_000,
        PaymentMethod::Transfer,
    )
    .await?;

    app.get("/reports/cash-flow?from=2026-12-10&to=2026-12-10")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Reports/CashFlow")
        .satisfies("summary", |summary: Value| {
            summary["cash_in"] == 40_000
                && summary["expenses"] == 20_000
                && summary["cash_expenses"] == 12_000
                && summary["non_cash_expenses"] == 8_000
                && summary["net"] == 40_000
                && summary["net_after_expenses"] == 20_000
        })
        .satisfies("daily", |rows: Vec<Value>| {
            rows[0]["expenses"] == 20_000
                && rows[0]["cash_expenses"] == 12_000
                && rows[0]["non_cash_expenses"] == 8_000
                && rows[0]["net_after_expenses"] == 20_000
        })
        .satisfies("byCategory", |rows: Vec<Value>| {
            rows.len() == 2
                && rows
                    .iter()
                    .any(|row| row["category"] == "Listrik" && row["total"] == 12_000)
                && rows
                    .iter()
                    .any(|row| row["category"] == "Bahan baku" && row["total"] == 8_000)
        });

    Ok(())
}

#[laravel::test]
async fn voided_transactions_are_hidden_from_reports(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let kasir = User::factory().create().await?;

    let transaction = sale(&kasir, "TRX-VOID-0001", "2026-12-10T10:00:00Z", 20_000, 8_000, 1).await?;
    update!(Transaction::query().filter(Transaction::id.eq(transaction.id)) {
        status: TransactionStatus::Voided,
    })
    .await?;

    app.get("/reports?from=2026-12-01&to=2026-12-31")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Reports/Index")
        .satisfies("summary", |summary: Value| {
            summary["count"] == 0 && summary["revenue"] == 0
        });

    Ok(())
}

#[laravel::test]
async fn cashiers_earn_commission_against_their_monthly_target(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let kasir = User::factory().state(|user, _| user.name("Kasir A")).create().await?;

    app.put(format!("/users/{}", kasir.id))
        .acting_as(&admin)
        .json(serde_json::json!({
            "name": "Kasir A",
            "email": kasir.email,
            "role": "kasir",
            "commission_bps": 250,
            "monthly_target": 31_000,
        }))
        .await
        .assert_redirect();

    sale(&kasir, "TRX-IN-0001", "2026-12-10T10:00:00Z", 18_000, 9_000, 2).await?;
    sale(&kasir, "TRX-IN-0002", "2026-12-11T10:00:00Z", 10_000, 4_000, 1).await?;

    app.get("/reports?from=2026-12-01&to=2026-12-30")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .equals("byCashier.0.total", 46_000)
        .equals("byCashier.0.commission", 1_150)
        .equals("byCashier.0.target", 31_000)
        .equals("byCashier.0.progress", 148.4);

    Ok(())
}
