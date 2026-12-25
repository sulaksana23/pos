use app::models::{Purchase, Supplier, User};
use laravel::model::create;
use laravel::testing::prelude::*;
use serde_json::{Value, json};

#[laravel::test]
async fn kasir_cannot_manage_suppliers(app: Application) -> laravel::Result<()> {
    let kasir = User::factory().create().await?;
    let admin = User::factory().admin().create().await?;
    let supplier = Supplier::factory().create().await?;

    app.get("/suppliers").acting_as(&kasir).await.assert_forbidden();
    app.post("/suppliers")
        .acting_as(&kasir)
        .json(json!({ "name": "CV Coba" }))
        .await
        .assert_forbidden();
    app.put(format!("/suppliers/{}", supplier.id))
        .acting_as(&kasir)
        .json(json!({ "name": "CV Ubah" }))
        .await
        .assert_forbidden();
    app.delete(format!("/suppliers/{}", supplier.id))
        .acting_as(&kasir)
        .await
        .assert_forbidden();

    assert_eq!(Supplier::query().count().await?, 1);

    app.get("/suppliers")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Suppliers/Index")
        .satisfies("suppliers", |rows: Vec<Value>| rows.len() == 1);

    Ok(())
}

#[laravel::test]
async fn admin_can_create_update_and_delete_supplier(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;

    app.post("/suppliers")
        .acting_as(&admin)
        .json(json!({
            "name": " CV Sumber Rejeki ",
            "phone": " 0812 ",
            "address": " Jl. Melati 5 ",
            "note": "",
            "is_active": true,
        }))
        .await
        .assert_redirect_to("/suppliers")
        .assert_session_has("inertia.flash_data.success", "Supplier berhasil ditambahkan.");

    let saved = Supplier::query().first_or_fail().await?;
    assert_eq!(saved.name, "CV Sumber Rejeki");
    assert_eq!(saved.phone.as_deref(), Some("0812"));
    assert_eq!(saved.address.as_deref(), Some("Jl. Melati 5"));
    assert_eq!(saved.note, None);
    assert!(saved.is_active);

    app.put(format!("/suppliers/{}", saved.id))
        .acting_as(&admin)
        .json(json!({
            "name": "CV Sumber Rejeki Jaya",
            "is_active": false,
        }))
        .await
        .assert_redirect_to("/suppliers")
        .assert_session_has("inertia.flash_data.success", "Supplier berhasil diperbarui.");

    let updated = Supplier::find_or_fail(saved.id).await?;
    assert_eq!(updated.name, "CV Sumber Rejeki Jaya");
    assert!(!updated.is_active);
    assert_eq!(updated.phone, None);

    app.delete(format!("/suppliers/{}", saved.id))
        .acting_as(&admin)
        .await
        .assert_redirect_to("/suppliers")
        .assert_session_has("inertia.flash_data.success", "Supplier berhasil dihapus.");

    assert_eq!(Supplier::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn supplier_with_purchase_history_cannot_be_deleted(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let supplier = Supplier::factory().create().await?;

    create!(Purchase {
        code: "PO-20261225-0001",
        supplier_id: supplier.id,
        user_id: admin.id,
        ordered_at: "2026-12-25".parse::<laravel::time::civil::Date>()?,
        total: 100_000,
    })
    .await?;

    app.delete(format!("/suppliers/{}", supplier.id))
        .acting_as(&admin)
        .await
        .assert_redirect_to("/suppliers")
        .assert_session_has(
            "inertia.flash_data.error",
            format!(
                "Supplier {} sudah punya riwayat pembelian. Nonaktifkan saja.",
                supplier.name
            ),
        );

    assert_eq!(Supplier::query().count().await?, 1);

    app.get("/suppliers")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("Suppliers/Index")
        .equals("totalDebt", 100_000)
        .satisfies("suppliers", |rows: Vec<Value>| {
            rows.len() == 1 && rows[0]["purchases_count"] == 1 && rows[0]["debt"] == 100_000
        });

    Ok(())
}

#[laravel::test]
async fn supplier_validation_rejects_duplicate_and_empty_name(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let supplier = Supplier::factory()
        .state(|supplier, _| supplier.name("CV Kembar"))
        .create()
        .await?;

    app.post("/suppliers")
        .acting_as(&admin)
        .json(json!({ "name": "" }))
        .await
        .assert_invalid(&["name"]);

    app.post("/suppliers")
        .acting_as(&admin)
        .json(json!({ "name": "CV Kembar" }))
        .await
        .assert_invalid(&["name"]);

    app.put(format!("/suppliers/{}", supplier.id))
        .acting_as(&admin)
        .json(json!({ "name": "CV Kembar" }))
        .await
        .assert_redirect_to("/suppliers");

    assert_eq!(Supplier::query().count().await?, 1);

    Ok(())
}
