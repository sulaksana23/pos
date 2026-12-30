use laravel::inertia::{self, Page, props};
use laravel::prelude::*;
use laravel::validation::invalid;
use serde_json::{Value, json};

use crate::actions::self_order::{self, SelfOrderLine};
use crate::actions::{qris, recipes, stock, table_payments};
use crate::http::handlers::kasir::active_modifier_groups;
use crate::models::{Branch, DiningTable, Product};

async fn resolve_table(token: &str) -> laravel::Result<DiningTable> {
    let table = DiningTable::query()
        .filter(DiningTable::public_token.eq(token))
        .first()
        .await?;

    match table {
        Some(table) if table.is_active => {
            Branch::enter(table.branch_id);

            Ok(table)
        }
        _ => Err(laravel::abort(404)),
    }
}

pub async fn show(Params(token): Params<String>) -> laravel::Result<Page> {
    let table = resolve_table(&token).await?;
    let token = table.public_token.clone().unwrap_or_default();

    let levels = stock::levels().await?;
    let mut products = Vec::new();
    let menu = Product::query()
        .filter(Product::active() & Product::is_ingredient.eq(false))
        .order_by(Product::name)
        .get()
        .await?;
    let recipe_book = recipes::of(&menu.iter().map(|product| product.id).collect::<Vec<_>>()).await?;

    let modifier_groups = active_modifier_groups(&menu).await?;

    for product in menu {
        products.push(json!({
            "id": product.id,
            "name": product.name,
            "category": product.category,
            "image": product.image,
            "price": levels.price(&product),
            "stock": recipes::available(&levels.apply(product.clone()), &recipe_book, &levels),
            "modifier_groups": modifier_groups.get(&product.id),
        }));
    }

    let existing_bill = match self_order::latest_qr_bill(&table).await? {
        Some(bill) => Some(self_order::self_order_payload(&bill).await?),
        None => None,
    };

    Ok(inertia::render(
        "SelfOrder/Show",
        props! {
            table => json!({
                "id": table.id,
                "number": table.number,
                "label": table.label(),
            }),
            storeUrl => format!("/order/{token}"),
            statusUrl => format!("/order/{token}/status"),
            cancelUrl => format!("/order/{token}/cancel"),
            payUrl => qris::enabled().then(|| format!("/order/{token}/pay")),
            products,
            existingBill => existing_bill,
        },
    ))
}

pub async fn status(Params(token): Params<String>) -> laravel::Result<Json<Value>> {
    let table = resolve_table(&token).await?;

    Ok(Json(self_order::status_payload(&table).await?))
}

#[laravel::input]
#[validate(anyone)]
pub struct SelfOrderForm {
    #[validate(max_length(100))]
    pub customer_name: Option<String>,
    #[validate(max_length(255))]
    pub note: Option<String>,
    #[validate(required, min_items(1), max_items(50))]
    pub items: Vec<SelfOrderItemForm>,
}

#[laravel::input]
pub struct SelfOrderItemForm {
    #[validate(required, exists(Product::id))]
    pub product_id: u64,
    #[validate(required, min_value(1), max_value(99))]
    pub qty: i64,
    #[validate(max_length(255))]
    pub note: Option<String>,
    #[validate(max_items(20))]
    pub modifier_ids: Option<Vec<u64>>,
}

pub async fn store(Params(token): Params<String>, Valid(form): Valid<SelfOrderForm>) -> laravel::Result<Json<Value>> {
    let table = resolve_table(&token).await?;

    let lines: Vec<SelfOrderLine> = form
        .items
        .into_iter()
        .map(|item| SelfOrderLine {
            product_id: item.product_id,
            qty: item.qty,
            note: item.note,
            modifier_ids: item.modifier_ids.unwrap_or_default(),
        })
        .collect();

    let bill = self_order::place(&table, form.customer_name.as_deref(), form.note.as_deref(), &lines).await?;

    Ok(Json(json!({
        "open_bill": self_order::self_order_payload(&bill).await?,
        "message": "Pesanan terkirim ke dapur. Pantau statusnya di halaman ini.",
    })))
}

/// A QRIS code that pays for the whole table order.
pub async fn pay(Params(token): Params<String>) -> laravel::Result<Json<Value>> {
    let table = resolve_table(&token).await?;

    let Some(bill) = self_order::latest_qr_bill(&table).await? else {
        invalid!(payment => "Tidak ada pesanan yang perlu dibayar.");
    };

    table_payments::charge(&bill).await?;

    Ok(Json(
        json!({ "open_bill": self_order::self_order_payload(&bill).await? }),
    ))
}

pub async fn cancel(Params(token): Params<String>) -> laravel::Result<Json<Value>> {
    let table = resolve_table(&token).await?;

    match self_order::cancel(&table).await? {
        Some(error) => invalid!(items => error),
        None => Ok(Json(json!({
            "open_bill": null,
            "message": "Pesanan berhasil dibatalkan.",
        }))),
    }
}
