use app::models::{Expense, ExpenseCategory, PaymentMethod, User};
use laravel::model::{create, update};
use laravel::testing::prelude::*;
use laravel::time::civil::Date;
use serde_json::{Value, json};

async fn expense(
    user: &User,
    date: &str,
    category: ExpenseCategory,
    description: &str,
    amount: i64,
) -> laravel::Result<Expense> {
    create!(Expense {
        date: date.parse::<Date>()?,
        category,
        description,
        amount,
        payment_method: PaymentMethod::Cash,
        user_id: user.id,
    })
    .await
}

#[laravel::test]
async fn kasir_cannot_manage_expenses(app: Application) -> laravel::Result<()> {
    let kasir = User::factory().create().await?;
    let admin = User::factory().admin().create().await?;
    let existing = expense(
        &admin,
        "2026-12-10",
        ExpenseCategory::Listrik,
        "Tagihan listrik",
        250_000,
    )
    .await?;

    app.get("/expenses").acting_as(&kasir).await.assert_forbidden();
    app.get("/expenses/create").acting_as(&kasir).await.assert_forbidden();
    app.post("/expenses")
        .acting_as(&kasir)
        .json(json!({
            "date": "2026-12-10",
            "category": "listrik",
            "description": "Coba",
            "amount": 1_000,
        }))
        .await
        .assert_forbidden();
    app.get(format!("/expenses/{}/edit", existing.id))
        .acting_as(&kasir)
        .await
        .assert_forbidden();
    app.put(format!("/expenses/{}", existing.id))
        .acting_as(&kasir)
        .json(json!({
            "date": "2026-12-10",
            "category": "listrik",
            "description": "Coba",
            "amount": 1_000,
        }))
        .await
        .assert_forbidden();
    app.delete(format!("/expenses/{}", existing.id))
        .acting_as(&kasir)
        .await
        .assert_forbidden();

    assert_eq!(Expense::query().count().await?, 1);
    assert_eq!(Expense::find_or_fail(existing.id).await?.amount, 250_000);

    Ok(())
}

#[laravel::test]
async fn admin_can_create_update_and_delete_expense(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;

    app.post("/expenses")
        .acting_as(&admin)
        .json(json!({
            "date": "2026-12-15",
            "category": "sewa",
            "description": " Sewa lapak Desember ",
            "amount": 1_500_000,
            "payment_method": "transfer",
            "note": " Bayar transfer ",
        }))
        .await
        .assert_redirect_to("/expenses")
        .assert_session_has("inertia.flash_data.success", "Beban operasional berhasil dicatat.");

    let saved = Expense::query().first_or_fail().await?;
    assert_eq!(saved.date.to_string(), "2026-12-15");
    assert_eq!(saved.category, ExpenseCategory::Sewa);
    assert_eq!(saved.description, "Sewa lapak Desember");
    assert_eq!(saved.amount, 1_500_000);
    assert_eq!(saved.payment_method, PaymentMethod::Transfer);
    assert_eq!(saved.category_label(), "Sewa tempat");
    assert!(!saved.is_cash());
    assert_eq!(saved.note.as_deref(), Some("Bayar transfer"));
    assert_eq!(saved.user_id, admin.id);

    app.put(format!("/expenses/{}", saved.id))
        .acting_as(&admin)
        .json(json!({
            "date": "2026-12-16",
            "category": "gaji",
            "description": "Gaji karyawan",
            "amount": 2_000_000,
            "payment_method": "qris",
        }))
        .await
        .assert_redirect_to("/expenses")
        .assert_session_has("inertia.flash_data.success", "Beban operasional berhasil diperbarui.");

    let updated = Expense::find_or_fail(saved.id).await?;
    assert_eq!(updated.date.to_string(), "2026-12-16");
    assert_eq!(updated.category, ExpenseCategory::Gaji);
    assert_eq!(updated.description, "Gaji karyawan");
    assert_eq!(updated.amount, 2_000_000);
    assert_eq!(updated.payment_method, PaymentMethod::Qris);
    assert_eq!(updated.note, None);

    app.delete(format!("/expenses/{}", saved.id))
        .acting_as(&admin)
        .await
        .assert_redirect_to("/expenses")
        .assert_session_has("inertia.flash_data.success", "Beban operasional berhasil dihapus.");

    assert_eq!(Expense::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn expense_validation_rejects_invalid_payload(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;

    app.post("/expenses")
        .acting_as(&admin)
        .from("/expenses/create")
        .json(json!({
            "date": "bukan-tanggal",
            "category": "tidak-ada",
            "description": "",
            "amount": 0,
        }))
        .await
        .assert_invalid(&["category", "description", "amount"]);

    app.post("/expenses")
        .acting_as(&admin)
        .from("/expenses/create")
        .json(json!({
            "date": "bukan-tanggal",
            "category": "listrik",
            "description": "Listrik",
            "amount": 500,
        }))
        .await
        .assert_invalid(&["date"]);

    app.post("/expenses")
        .acting_as(&admin)
        .from("/expenses/create")
        .json(json!({
            "date": "2026-12-10",
            "category": "listrik",
            "description": "Listrik",
            "amount": -500,
        }))
        .await
        .assert_invalid(&["amount"]);

    app.post("/expenses")
        .acting_as(&admin)
        .from("/expenses/create")
        .json(json!({
            "date": "2026-12-10",
            "category": "listrik",
            "description": "Listrik",
            "amount": 500,
            "payment_method": "bitcoin",
        }))
        .await
        .assert_invalid(&["payment_method"]);

    assert_eq!(Expense::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn index_filters_by_search_category_and_date_and_summarizes(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let kasir = User::factory().state(|user, _| user.name("Kasir A")).create().await?;

    expense(
        &kasir,
        "2026-12-05",
        ExpenseCategory::Listrik,
        "Tagihan listrik",
        300_000,
    )
    .await?;
    let transfer = expense(&admin, "2026-12-12", ExpenseCategory::Gaji, "Gaji kasir", 1_200_000).await?;
    update!(Expense::query().filter(Expense::id.eq(transfer.id)) {
        payment_method: PaymentMethod::Transfer,
    })
    .await?;
    expense(
        &admin,
        "2026-11-20",
        ExpenseCategory::Listrik,
        "Listrik November",
        280_000,
    )
    .await?;

    app.get("/expenses")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Expenses/Index")
        .satisfies("summary", |summary: Value| {
            summary["count"] == 3
                && summary["total"] == 1_780_000
                && summary["cash"] == 580_000
                && summary["non_cash"] == 1_200_000
        })
        .satisfies("expenses.data", |rows: Vec<Value>| rows.len() == 3);

    app.get("/expenses?method=transfer")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Expenses/Index")
        .satisfies("summary", |summary: Value| {
            summary["count"] == 1 && summary["total"] == 1_200_000
        })
        .satisfies("expenses.data", |rows: Vec<Value>| {
            rows.len() == 1 && rows[0]["description"] == "Gaji kasir"
        });

    app.get("/expenses?q=listrik")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Expenses/Index")
        .satisfies("expenses.data", |rows: Vec<Value>| rows.len() == 2);

    app.get("/expenses?category=gaji")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Expenses/Index")
        .satisfies("expenses.data", |rows: Vec<Value>| {
            rows.len() == 1 && rows[0]["description"] == "Gaji kasir"
        });

    app.get("/expenses?from=2026-12-01&to=2026-12-31")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Expenses/Index")
        .satisfies("summary", |summary: Value| {
            summary["count"] == 2 && summary["total"] == 1_500_000
        });

    // Tanggal terbalik otomatis ditukar.
    app.get("/expenses?from=2026-12-31&to=2026-12-01")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Expenses/Index")
        .satisfies("summary", |summary: Value| {
            summary["count"] == 2 && summary["total"] == 1_500_000
        });

    Ok(())
}

#[laravel::test]
async fn expense_forms_render_categories_and_methods(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let saved = expense(
        &admin,
        "2026-12-10",
        ExpenseCategory::Listrik,
        "Tagihan listrik",
        250_000,
    )
    .await?;

    app.get("/expenses/create")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Expenses/Create")
        .satisfies("categories", |rows: Vec<Value>| rows.len() == 7)
        .satisfies("methods", |rows: Vec<Value>| rows.len() == 4);

    app.get(format!("/expenses/{}/edit", saved.id))
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Expenses/Edit")
        .equals("expense.description", "Tagihan listrik")
        .equals("expense.amount", 250_000)
        .equals("expense.category", "listrik");

    Ok(())
}
