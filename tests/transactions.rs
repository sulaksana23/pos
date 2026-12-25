use app::models::{Product, Transaction, User};
use laravel::db;
use laravel::model::create;
use laravel::testing::prelude::*;
use laravel::time::Timestamp;
use serde_json::Value;

async fn sale(cashier: &User, receipt_no: &str, total: i64) -> laravel::Result<Transaction> {
    let product = create!(Product {
        sku: format!("SKU-{receipt_no}"),
        name: "Kopi Susu",
        price: 18_000,
        cost: 9_000,
        stock: 10,
    })
    .await?;

    let transaction = create!(Transaction {
        receipt_no,
        user: cashier,
        subtotal: total,
        total,
        cash: total + 2_000,
        change: 2_000,
    })
    .await?;

    create!(transaction.items() {
        product_id: product.id,
        product_name: &product.name,
        price: 18_000,
        cost: 9_000,
        qty: total / 18_000,
        subtotal: total,
    })
    .await?;

    Ok(transaction)
}

fn receipt_numbers(rows: Vec<Value>) -> Vec<String> {
    rows.iter()
        .map(|row| row["receipt_no"].as_str().unwrap_or_default().to_owned())
        .collect()
}

#[laravel::test]
async fn a_cashier_only_sees_their_own_transactions(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().state(|user, _| user.name("Kasir A")).create().await?;
    let other = User::factory().state(|user, _| user.name("Kasir B")).create().await?;

    let own = sale(&cashier, "TRX-OWN-0001", 36_000).await?;
    let foreign = sale(&other, "TRX-FOREIGN-0001", 36_000).await?;

    app.get("/transactions")
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .component("Transactions/Index")
        .satisfies("transactions.data", |rows: Vec<Value>| {
            receipt_numbers(rows) == ["TRX-OWN-0001"]
        });

    app.get(format!("/transactions/{}", own.id))
        .acting_as(&cashier)
        .await
        .assert_ok();
    app.get(format!("/transactions/{}/receipt", own.id))
        .acting_as(&cashier)
        .await
        .assert_ok();

    app.get(format!("/transactions/{}", foreign.id))
        .acting_as(&cashier)
        .await
        .assert_forbidden();
    app.get(format!("/transactions/{}/receipt", foreign.id))
        .acting_as(&cashier)
        .await
        .assert_forbidden();

    Ok(())
}

#[laravel::test]
async fn an_admin_sees_all_transactions_and_their_details(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let cashier = User::factory().state(|user, _| user.name("Kasir A")).create().await?;
    let transaction = sale(&cashier, "TRX-ALL-0001", 36_000).await?;

    app.get("/transactions")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Transactions/Index")
        .satisfies("transactions.data", |rows: Vec<Value>| {
            receipt_numbers(rows.clone()) == ["TRX-ALL-0001"] && rows[0]["cashier"] == "Kasir A"
        });

    app.get(format!("/transactions/{}", transaction.id))
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Transactions/Show")
        .equals("transaction.receipt_no", "TRX-ALL-0001")
        .equals("transaction.cashier", "Kasir A")
        .equals("transaction.total", 36_000)
        .first("transaction.items", |item| {
            item.equals("product_name", "Kopi Susu")
                .equals("subtotal", 36_000)
                .etc()
        });

    app.get(format!("/transactions/{}/receipt", transaction.id))
        .acting_as(&admin)
        .await
        .assert_ok()
        .assert_see("TRX-ALL-0001")
        .assert_see("Kopi Susu")
        .assert_see("38.000");

    Ok(())
}

#[laravel::test]
async fn transactions_can_be_filtered_by_receipt_and_date(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;

    let old = sale(&admin, "TRX-OLD-0001", 18_000).await?;
    let old_at: Timestamp = "2026-11-01T10:00:00Z".parse()?;
    Transaction::query()
        .filter(Transaction::id.eq(old.id))
        .update_values(db::values! { created_at: old_at })
        .await?;

    sale(&admin, "TRX-NEW-0001", 18_000).await?;

    app.get("/transactions?q=NEW")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Transactions/Index")
        .satisfies("transactions.data", |rows: Vec<Value>| {
            receipt_numbers(rows) == ["TRX-NEW-0001"]
        });

    app.get("/transactions?from=2026-11-01&to=2026-11-30")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Transactions/Index")
        .satisfies("transactions.data", |rows: Vec<Value>| {
            receipt_numbers(rows) == ["TRX-OLD-0001"]
        });

    Ok(())
}

#[laravel::test]
async fn the_filter_summary_totals_follow_the_filter(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;

    let first = sale(&admin, "TRX-A-0001", 36_000).await?;
    let first_at: Timestamp = "2026-12-01T09:00:00Z".parse()?;
    Transaction::query()
        .filter(Transaction::id.eq(first.id))
        .update_values(db::values! { created_at: first_at })
        .await?;

    sale(&admin, "TRX-B-0001", 18_000).await?;

    let today = laravel::time::today().to_string();

    app.get(format!("/transactions?from={today}&to={today}"))
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Transactions/Index")
        .satisfies("summary", |summary: Value| {
            summary["count"] == 1 && summary["total"] == 18_000 && summary["items"] == 1
        });

    Ok(())
}

#[laravel::test]
async fn guests_are_sent_to_the_login_page_from_transaction_pages(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let transaction = sale(&cashier, "TRX-GUEST-0001", 18_000).await?;

    app.get("/transactions").await.assert_redirect_to("/login");
    app.get(format!("/transactions/{}", transaction.id))
        .await
        .assert_redirect_to("/login");
    app.get(format!("/transactions/{}/receipt", transaction.id))
        .await
        .assert_redirect_to("/login");

    Ok(())
}
