use laravel::inertia::{self, Page, props};
use laravel::model::{create, update};
use laravel::prelude::*;
use laravel::time::civil::Date;
use laravel::validation::invalid;
use serde_json::{Value, json};

use crate::models::{Category, Product, Promotion, PromotionKind};

#[laravel::input]
#[validate(authenticated)]
pub struct PromotionForm {
    #[validate(required, max_length(100))]
    pub name: String,
    pub kind: PromotionKind,
    #[validate(exists(Product::id))]
    pub product_id: Option<u64>,
    #[validate(max_length(64))]
    pub category: Option<String>,
    #[validate(min_value(1), max_value(999))]
    pub buy_qty: Option<i64>,
    #[validate(min_value(1), max_value(999))]
    pub free_qty: Option<i64>,
    #[validate(min_value(1), max_value(100))]
    pub percent: Option<i64>,
    pub starts_on: Option<Date>,
    pub ends_on: Option<Date>,
    pub start_time: Option<String>,
    pub end_time: Option<String>,
    pub is_active: Option<bool>,
}

struct Terms {
    buy_qty: i64,
    free_qty: i64,
    percent: i64,
    start_time: Option<String>,
    end_time: Option<String>,
    category: Option<String>,
}

impl PromotionForm {
    fn terms(&self) -> laravel::Result<Terms> {
        let (buy_qty, free_qty, percent) = match self.kind {
            PromotionKind::FreeItems => match (self.buy_qty, self.free_qty) {
                (Some(buy), Some(free)) => (buy, free, 0),
                _ => invalid!(buy_qty => "Isi jumlah beli dan jumlah gratis."),
            },
            PromotionKind::Percent => match self.percent {
                Some(percent) => (0, 0, percent),
                None => invalid!(percent => "Isi besar diskon dalam persen."),
            },
        };

        if let (Some(start), Some(end)) = (self.starts_on, self.ends_on)
            && end < start
        {
            invalid!(ends_on => "Tanggal selesai harus setelah tanggal mulai.");
        }

        let clock = |value: &Option<String>| {
            value
                .as_deref()
                .map(str::trim)
                .filter(|value| !value.is_empty())
                .map(|value| format!("{value:0>5}"))
        };
        let (start_time, end_time) = (clock(&self.start_time), clock(&self.end_time));
        let valid = |value: &str| {
            value.len() == 5
                && value.as_bytes()[2] == b':'
                && value[..2].parse::<u8>().is_ok_and(|hour| hour < 24)
                && value[3..].parse::<u8>().is_ok_and(|minute| minute < 60)
        };

        if start_time.is_some() != end_time.is_some() {
            invalid!(start_time => "Isi jam mulai dan jam selesai, atau kosongkan keduanya.");
        }

        if [&start_time, &end_time]
            .into_iter()
            .flatten()
            .any(|value| !valid(value))
        {
            invalid!(start_time => "Jam harus berformat HH:MM, misalnya 15:00.");
        }

        Ok(Terms {
            buy_qty,
            free_qty,
            percent,
            start_time,
            end_time,
            category: self
                .category
                .as_deref()
                .map(str::trim)
                .filter(|category| !category.is_empty() && self.product_id.is_none())
                .map(str::to_owned),
        })
    }
}

pub async fn index() -> laravel::Result<Page> {
    let products: Vec<Value> = Product::query()
        .filter(Product::active() & Product::is_ingredient.eq(false))
        .order_by(Product::name)
        .get()
        .await?
        .iter()
        .map(|product| json!({ "id": product.id, "label": format!("{} ({})", product.name, product.sku) }))
        .collect();
    let names: std::collections::HashMap<u64, String> = Product::query()
        .get()
        .await?
        .into_iter()
        .map(|product| (product.id, product.name))
        .collect();
    let promotions: Vec<Value> = Promotion::query()
        .order_by(Promotion::id.desc())
        .get()
        .await?
        .iter()
        .map(|promotion| {
            json!({
                "id": promotion.id,
                "name": promotion.name,
                "kind": promotion.kind,
                "label": promotion.label(),
                "product_id": promotion.product_id,
                "product": promotion.product_id.and_then(|id| names.get(&id)),
                "category": promotion.category,
                "buy_qty": promotion.buy_qty,
                "free_qty": promotion.free_qty,
                "percent": promotion.percent,
                "starts_on": promotion.starts_on.map(|date| date.to_string()),
                "ends_on": promotion.ends_on.map(|date| date.to_string()),
                "start_time": promotion.start_time,
                "end_time": promotion.end_time,
                "is_active": promotion.is_active,
            })
        })
        .collect();
    let categories = Category::query().order_by(Category::name).pluck(Category::name).await?;

    Ok(inertia::render(
        "Promotions/Index",
        props! { promotions, products, categories },
    ))
}

pub async fn store(Valid(form): Valid<PromotionForm>) -> laravel::Result<Redirect> {
    let terms = form.terms()?;

    create!(Promotion {
        name: form.name.trim(),
        kind: form.kind,
        product_id: form.product_id,
        category: terms.category,
        buy_qty: terms.buy_qty,
        free_qty: terms.free_qty,
        percent: terms.percent,
        starts_on: form.starts_on,
        ends_on: form.ends_on,
        start_time: terms.start_time,
        end_time: terms.end_time,
        is_active: form.is_active.unwrap_or(true),
    })
    .await?;
    inertia::flash("success", "Promo ditambahkan dan langsung berlaku di kasir.")?;

    Ok(Redirect::to("/promotions"))
}

pub async fn update(promotion: Promotion, Valid(form): Valid<PromotionForm>) -> laravel::Result<Redirect> {
    let terms = form.terms()?;

    update!(Promotion::query().filter(Promotion::id.eq(promotion.id)) {
        name: form.name.trim(),
        kind: form.kind,
        product_id: form.product_id,
        category: terms.category,
        buy_qty: terms.buy_qty,
        free_qty: terms.free_qty,
        percent: terms.percent,
        starts_on: form.starts_on,
        ends_on: form.ends_on,
        start_time: terms.start_time,
        end_time: terms.end_time,
        is_active: form.is_active.unwrap_or(true),
    })
    .await?;
    inertia::flash("success", "Promo diperbarui.")?;

    Ok(Redirect::to("/promotions"))
}

pub async fn destroy(promotion: Promotion) -> laravel::Result<Redirect> {
    Promotion::query()
        .filter(Promotion::id.eq(promotion.id))
        .delete()
        .await?;
    inertia::flash("success", "Promo dihapus.")?;

    Ok(Redirect::to("/promotions"))
}
