use laravel::inertia::{self, Page, props};
use laravel::prelude::*;
use serde_json::{Value, json};

use crate::actions::{recipes, stock, stock_counts};
use crate::models::{Branch, Product, StockCount, StockCountItem, StockCountStatus, User};
use crate::support::clock::StoreClock;

#[laravel::input]
#[validate(authenticated)]
pub struct StartCountForm {
    #[validate(max_length(255))]
    pub note: Option<String>,
}

fn here(count: &StockCount) -> laravel::Result<()> {
    if count.branch_id != Branch::current_id() {
        laravel::abort!(404);
    }

    Ok(())
}

pub async fn index() -> laravel::Result<Page> {
    let clock = StoreClock::load().await?;
    let counts: Vec<Value> = StockCount::query()
        .filter(StockCount::branch_id.eq(Branch::current_id()))
        .with(StockCount::user)
        .with_count(StockCount::items)
        .order_by(StockCount::id.desc())
        .limit(30)
        .get()
        .await?
        .iter()
        .map(|count| {
            json!({
                "id": count.id,
                "status": count.status,
                "status_label": count.status.label(),
                "user": count.user.name,
                "note": count.note,
                "items": count.items.count(),
                "created_at": clock.stamp(count.created_at),
            })
        })
        .collect();

    Ok(inertia::render(
        "StockCounts/Index",
        props! { counts, hasOpen => stock_counts::open().await?.is_some() },
    ))
}

pub async fn store(
    Authenticated(user): Authenticated<User>,
    Valid(form): Valid<StartCountForm>,
) -> laravel::Result<Redirect> {
    let note = form.note.as_deref().map(str::trim).filter(|note| !note.is_empty());
    let count = stock_counts::start(&user, note).await?;

    Ok(Redirect::to(format!("/stock-counts/{}", count.id)))
}

/// Staff see only what they counted; admins also see the system's stock, the difference and its value.
pub async fn show(Authenticated(user): Authenticated<User>, count: StockCount) -> laravel::Result<Page> {
    here(&count)?;
    let clock = StoreClock::load().await?;
    let admin = user.is_admin();
    let items: Vec<StockCountItem> = StockCountItem::query()
        .filter(StockCountItem::stock_count_id.eq(count.id))
        .with(StockCountItem::product)
        .order_by(StockCountItem::updated_at.desc())
        .get()
        .await?;
    let rows: Vec<Value> = items
        .iter()
        .map(|item| {
            let mut row = json!({
                "id": item.id,
                "product_id": item.product_id,
                "name": item.product.name,
                "sku": item.product.sku,
                "unit_name": item.product.unit_name,
                "counted": item.counted,
            });
            if admin {
                row["expected"] = json!(item.expected);
                row["difference"] = json!(item.difference());
                row["value"] = json!(item.difference() * item.product.cost);
            }
            row
        })
        .collect();

    let recipe_book = recipes::all().await?;
    let levels = stock::levels().await?;
    let products: Vec<Value> = if count.status == StockCountStatus::Counting {
        Product::query()
            .order_by(Product::name)
            .get()
            .await?
            .iter()
            .filter(|product| !recipe_book.contains_key(&product.id))
            .map(|product| {
                json!({
                    "id": product.id,
                    "name": product.name,
                    "sku": product.sku,
                    "barcode": product.barcode,
                    "unit_name": product.unit_name,
                    "inactive": !product.is_active && levels.of(product) == 0,
                })
            })
            .collect()
    } else {
        Vec::new()
    };

    Ok(inertia::render(
        "StockCounts/Show",
        props! {
            count => json!({
                "id": count.id,
                "status": count.status,
                "status_label": count.status.label(),
                "note": count.note,
                "created_at": clock.stamp(count.created_at),
                "decided_at": count.decided_at.map(|at| clock.stamp(at)),
            }),
            items => rows,
            products,
            canDecide => admin,
        },
    ))
}

/// Cancels a count that is still open.
pub async fn destroy(Authenticated(user): Authenticated<User>, count: StockCount) -> laravel::Result<Redirect> {
    here(&count)?;
    stock_counts::cancel(&count, &user).await?;
    inertia::flash(
        "success",
        format!("Stok opname #{} dibatalkan. Stok tidak berubah.", count.id),
    )?;

    Ok(Redirect::to("/stock-counts"))
}
