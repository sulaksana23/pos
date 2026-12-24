use laravel::db::{self, Condition};
use laravel::inertia::{self, Page, props};
use laravel::model::{create, update};
use laravel::prelude::*;
use laravel::validation::{Rule, Rules};
use serde::Serialize;

use crate::models::{Category, Product};

#[laravel::query]
#[derive(Serialize)]
pub struct ProductFilters {
    #[validate(max_length(64))]
    pub q: Option<String>,
    #[validate(max_length(64))]
    pub category: Option<String>,
}

#[laravel::input(fills = Product)]
#[validate(authenticated, rules = Self::rules)]
pub struct ProductForm {
    #[validate(required, max_length(32))]
    pub sku: String,
    #[validate(required, max_length(255))]
    pub name: String,
    #[validate(max_length(64))]
    pub category: Option<String>,
    #[validate(required, min_value(0))]
    pub price: i64,
    #[fill(skip)]
    #[validate(min_value(0))]
    pub cost: Option<i64>,
    #[validate(required, min_value(0))]
    pub stock: i64,
    #[fill(skip)]
    #[validate(min_value(0))]
    pub stock_alert: Option<i64>,
    #[fill(skip)]
    pub is_active: Option<bool>,
}

impl ProductForm {
    /// A product must use an active master category, though an existing product may keep its
    /// current one after that category is deactivated.
    async fn rules(&self, request: &Request, rules: Rules) -> laravel::Result<Rules> {
        let product: Option<Product> = match request.route("product") {
            Some(_) => Some(request.bound().await?),
            None => None,
        };

        let sku = match &product {
            Some(product) => Rule::unique(Product::sku).ignore(product.id),
            None => Rule::unique(Product::sku),
        };

        let category = Rule::exists(Category::name)
            .filter(category_options(
                product.as_ref().and_then(|product| product.category.as_deref()),
            ))
            .message("Pilih kategori dari daftar master kategori yang aktif.");

        Ok(rules.field("sku", [sku]).field("category", [category]))
    }
}

#[derive(Serialize)]
struct ProductRow {
    #[serde(flatten)]
    product: Product,
    is_low_stock: bool,
    has_transactions: bool,
}

pub async fn index(Query(filters): Query<ProductFilters>) -> laravel::Result<Page> {
    let search = filters
        .q
        .as_deref()
        .map(|term| Product::name.contains(term) | Product::sku.contains(term));

    let products = Product::query()
        .with_exists(Product::transaction_items)
        .filter(search)
        .filter(Product::category.eq_if_some(filters.category.clone()))
        .order_by(Product::name)
        .order_by(Product::id)
        .paginate(10)
        .await?
        .with_query_string()
        .map(|product| ProductRow {
            is_low_stock: product.is_low_stock(),
            has_transactions: product.transaction_items.exists(),
            product,
        });

    let summary = serde_json::json!({
        "total": Product::query().count().await?,
        "low": Product::query()
            .filter(Product::active() & Product::stock.le(Product::stock_alert))
            .count()
            .await?,
        "inactive": Product::query().filter(Product::is_active.eq(false)).count().await?,
    });

    let categories = Category::query().order_by(Category::name).pluck(Category::name).await?;

    Ok(inertia::render(
        "Products/Index",
        props! { products, summary, categories, filters },
    ))
}

pub async fn create() -> laravel::Result<Page> {
    let category_options = category_names(None).await?;

    Ok(inertia::render(
        "Products/Create",
        props! { categoryOptions => category_options },
    ))
}

pub async fn store(Valid(input): Valid<ProductForm>) -> laravel::Result<Redirect> {
    create!(Product {
        cost: input.cost.unwrap_or(0),
        stock_alert: input.stock_alert.unwrap_or(5),
        is_active: input.is_active.unwrap_or(true),
        ..&input
    })
    .await?;

    inertia::flash("success", "Produk berhasil ditambahkan.")?;

    Ok(redirect!(index))
}

pub async fn edit(product: Product) -> laravel::Result<Page> {
    let category_options = category_names(product.category.as_deref()).await?;

    Ok(inertia::render(
        "Products/Edit",
        props! { product, categoryOptions => category_options },
    ))
}

pub async fn update(product: Product, Valid(input): Valid<ProductForm>) -> laravel::Result<Redirect> {
    db::transaction(async |_| {
        let mut locked = Product::query()
            .filter(Product::id.eq(product.id))
            .lock_for_update()
            .first_or_fail()
            .await?;

        update!(locked {
            cost: input.cost.unwrap_or(0),
            stock_alert: input.stock_alert.unwrap_or(5),
            is_active: input.is_active.unwrap_or(false),
            ..&input
        })
        .await?;

        Ok(())
    })
    .await?;

    inertia::flash("success", "Produk berhasil diperbarui.")?;

    Ok(redirect!(index))
}

pub async fn destroy(product: Product) -> laravel::Result<Redirect> {
    if product.transaction_items().exists().await? {
        inertia::flash(
            "error",
            format!(
                "Produk {} sudah punya riwayat transaksi. Nonaktifkan saja agar tidak tampil di kasir.",
                product.name,
            ),
        )?;

        return Ok(redirect!(index));
    }

    product.delete().await?;

    inertia::flash("success", "Produk berhasil dihapus.")?;

    Ok(redirect!(index))
}

/// The categories a product form offers: every active category, plus the product's current one.
async fn category_names(current: Option<&str>) -> laravel::Result<Vec<String>> {
    Category::query()
        .filter(category_options(current))
        .order_by(Category::name)
        .pluck(Category::name)
        .await
}

fn category_options(current: Option<&str>) -> Condition {
    match current.filter(|name| !name.is_empty()) {
        Some(name) => Category::is_active.eq(true) | Category::name.eq(name),
        None => Category::is_active.eq(true),
    }
}
