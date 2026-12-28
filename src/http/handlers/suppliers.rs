use laravel::inertia::{self, Page, props};
use laravel::model::{create, update};
use laravel::prelude::*;
use laravel::validation::{Rule, Rules};
use serde_json::{Value, json};

use crate::models::{Branch, Purchase, Supplier};

#[laravel::input]
#[validate(authenticated, rules = Self::rules)]
pub struct SupplierForm {
    #[validate(required, max_length(100))]
    pub name: String,
    #[validate(max_length(30))]
    pub phone: Option<String>,
    #[validate(max_length(255))]
    pub address: Option<String>,
    #[validate(max_length(255))]
    pub note: Option<String>,
    pub is_active: Option<bool>,
    #[validate(min_value(0), max_value(365))]
    pub payment_terms: Option<i64>,
}

impl SupplierForm {
    async fn rules(&self, request: &Request, rules: Rules) -> laravel::Result<Rules> {
        let existing: Option<Supplier> = match request.route("supplier") {
            Some(_) => Some(request.bound().await?),
            None => None,
        };

        let name = match &existing {
            Some(supplier) => Rule::unique(Supplier::name).ignore(supplier.id),
            None => Rule::unique(Supplier::name),
        };

        Ok(rules.field("name", [name]))
    }

    fn clean(value: &Option<String>) -> Option<String> {
        value
            .as_deref()
            .map(str::trim)
            .filter(|text| !text.is_empty())
            .map(str::to_owned)
    }
}

/// Suppliers with their purchase count and remaining debt in this branch.
pub async fn index() -> laravel::Result<Page> {
    let suppliers: Vec<Supplier> = Supplier::query()
        .order_by(Supplier::name)
        .order_by(Supplier::id)
        .get()
        .await?;
    let purchases: Vec<Purchase> = Purchase::query()
        .filter(Purchase::branch_id.eq(Branch::current_id()))
        .get()
        .await?;

    let rows: Vec<Value> = suppliers
        .iter()
        .map(|supplier| {
            let own: Vec<&Purchase> = purchases
                .iter()
                .filter(|purchase| purchase.supplier_id == supplier.id)
                .collect();
            let debt: i64 = own.iter().map(|purchase| purchase.outstanding()).sum();

            json!({
                "id": supplier.id,
                "name": supplier.name,
                "phone": supplier.phone,
                "address": supplier.address,
                "note": supplier.note,
                "is_active": supplier.is_active,
                "payment_terms": supplier.payment_terms,
                "purchases_count": own.len(),
                "debt": debt,
            })
        })
        .collect();

    let total_debt: i64 = purchases.iter().map(|purchase| purchase.outstanding()).sum();

    Ok(inertia::render(
        "Suppliers/Index",
        props! {
            suppliers => rows,
            totalDebt => total_debt,
        },
    ))
}

pub async fn store(Valid(form): Valid<SupplierForm>) -> laravel::Result<Redirect> {
    let phone = SupplierForm::clean(&form.phone);
    let address = SupplierForm::clean(&form.address);
    let note = SupplierForm::clean(&form.note);

    create!(Supplier {
        name: form.name.trim(),
        phone: phone.as_deref(),
        address: address.as_deref(),
        note: note.as_deref(),
        is_active: form.is_active.unwrap_or(true),
        payment_terms: form.payment_terms.unwrap_or(0),
    })
    .await?;

    inertia::flash("success", "Supplier berhasil ditambahkan.")?;

    Ok(Redirect::to("/suppliers"))
}

pub async fn update(supplier: Supplier, Valid(form): Valid<SupplierForm>) -> laravel::Result<Redirect> {
    let phone = SupplierForm::clean(&form.phone);
    let address = SupplierForm::clean(&form.address);
    let note = SupplierForm::clean(&form.note);

    update!(Supplier::query().filter(Supplier::id.eq(supplier.id)) {
        name: form.name.trim(),
        phone: phone.as_deref(),
        address: address.as_deref(),
        note: note.as_deref(),
        is_active: form.is_active.unwrap_or(false),
        payment_terms: form.payment_terms.unwrap_or(0),
    })
    .await?;

    inertia::flash("success", "Supplier berhasil diperbarui.")?;

    Ok(Redirect::to("/suppliers"))
}

pub async fn destroy(supplier: Supplier) -> laravel::Result<Redirect> {
    if supplier.purchases().exists().await? {
        inertia::flash(
            "error",
            format!(
                "Supplier {} sudah punya riwayat pembelian. Nonaktifkan saja.",
                supplier.name
            ),
        )?;

        return Ok(Redirect::to("/suppliers"));
    }

    supplier.delete().await?;

    inertia::flash("success", "Supplier berhasil dihapus.")?;

    Ok(Redirect::to("/suppliers"))
}
