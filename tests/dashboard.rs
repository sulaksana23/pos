use app::models::{PaymentMethod, Product, Transaction, TransactionReturn, TransactionStatus, User};
use laravel::model::{create, update};
use laravel::testing::prelude::*;
use laravel::time::Timestamp;
use serde_json::Value;

async fn product(sku: &str, name: &str, stock: i64, stock_alert: i64) -> laravel::Result<Product> {
    create!(Product {
        sku,
        name,
        price: 20_000,
        cost: 8_000,
        stock,
        stock_alert,
    })
    .await
}

async fn sale(user: &User, receipt_no: &str, product: &Product, qty: i64) -> laravel::Result<Transaction> {
    let total = product.price * qty;

    let transaction = create!(Transaction {
        receipt_no,
        user,
        subtotal: total,
        total,
        cash: total,
        change: 0,
        payment_method: PaymentMethod::Cash,
    })
    .await?;

    create!(transaction.items() {
        product_id: product.id,
        product_name: &product.name,
        price: product.price,
        cost: product.cost,
        qty,
        subtotal: total,
    })
    .await?;

    create!(transaction.payments() {
        method: PaymentMethod::Cash,
        amount: total,
    })
    .await?;

    Ok(transaction)
}

#[laravel::test]
async fn dashboard_summarizes_todays_sales_returns_low_stock_and_latest_transactions(
    app: Application,
) -> laravel::Result<()> {
    app.travel_to("2026-12-17T12:00:00Z".parse::<Timestamp>()?);

    let admin = User::factory().admin().create().await?;
    let kasir = User::factory().create().await?;

    let coffee = product("KP-001", "Kopi Susu", 30, 5).await?;
    product("SN-001", "Keripik", 3, 5).await?;

    let transaction = sale(&kasir, "TRX-DASH-0001", &coffee, 2).await?;
    let item = app::models::TransactionItem::query().first_or_fail().await?;

    let transaction_return = create!(TransactionReturn {
        transaction_id: transaction.id,
        user_id: admin.id,
        reason: "Retur",
        gross_amount: 20_000,
        refund_total: 20_000,
        cost_total: 8_000,
    })
    .await?;
    create!(transaction_return.items() {
        transaction_item_id: item.id,
        product_id: item.product_id,
        product_name: &item.product_name,
        price: 20_000,
        cost: 8_000,
        qty: 1,
        subtotal: 20_000,
    })
    .await?;

    // Transaksi batal tidak ikut dihitung.
    let voided = sale(&kasir, "TRX-VOID-0001", &coffee, 1).await?;
    update!(Transaction::query().filter(Transaction::id.eq(voided.id)) {
        status: TransactionStatus::Voided,
    })
    .await?;

    app.get("/dashboard")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Dashboard")
        .satisfies("stats", |stats: Vec<Value>| {
            stats[0]["value"] == "Rp 20.000"
                && stats[1]["value"] == "1"
                && stats[2]["value"] == "1"
                && stats[3]["value"] == "1 produk"
        })
        .satisfies("weekly", |days: Vec<Value>| {
            days.len() == 7 && days[6]["total"] == 20_000 && days[6]["is_today"] == true && days[0]["total"] == 0
        })
        .equals("weeklyTotal", 20_000)
        .satisfies("topProducts", |rows: Vec<Value>| {
            rows.len() == 1 && rows[0]["product_name"] == "Kopi Susu" && rows[0]["qty_sum"] == 2
        })
        .satisfies("latestTransactions", |rows: Vec<Value>| {
            rows.iter().any(|row| {
                row["receipt_no"] == "TRX-DASH-0001" && row["items_count"] == 1 && row["status"] == "completed"
            })
        })
        .satisfies("lowStockProducts", |rows: Vec<Value>| {
            rows.len() == 1 && rows[0]["name"] == "Keripik" && rows[0]["stock"] == 3
        });

    // Kasir hanya mengasir: dashboard mengalihkan ke halaman kasir.
    app.get("/dashboard")
        .acting_as(&kasir)
        .await
        .assert_redirect_to("/kasir");

    Ok(())
}

#[laravel::test]
async fn the_chart_covers_the_chosen_period(app: Application) -> laravel::Result<()> {
    let kasir = User::factory().admin().create().await?;

    app.get("/dashboard?days=30")
        .acting_as(&kasir)
        .await
        .assert_inertia()
        .equals("days", 30)
        .satisfies("weekly", |days: Vec<Value>| {
            days.len() == 30 && days[29]["is_today"] == true && days[29]["date"].is_string()
        });
    app.get("/dashboard?days=9")
        .acting_as(&kasir)
        .await
        .assert_inertia()
        .equals("days", 7);

    Ok(())
}
