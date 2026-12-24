use laravel::db;
use laravel::inertia::{self, Page, props};
use laravel::model::{create, update};
use laravel::prelude::*;
use serde::Serialize;

use crate::models::{Category, Product};

#[laravel::input]
#[validate(authenticated)]
pub struct NewCategory {
    #[validate(required, max_length(64), unique(Category::name))]
    pub name: String,
    pub is_active: Option<bool>,
}

#[laravel::input]
#[validate(authenticated)]
pub struct CategoryChanges {
    #[validate(required, max_length(64), unique(Category::name, ignore = route))]
    pub name: String,
    #[serde(default)]
    pub is_active: bool,
}

#[derive(Serialize)]
struct CategoryRow {
    id: u64,
    name: String,
    is_active: bool,
    products_count: u64,
}

pub async fn index() -> laravel::Result<Page> {
    let categories: Vec<CategoryRow> = Category::query()
        .with_count(Category::products)
        .order_by(Category::name)
        .get()
        .await?
        .into_iter()
        .map(|category| CategoryRow {
            products_count: category.products.count(),
            id: category.id,
            name: category.name,
            is_active: category.is_active,
        })
        .collect();

    let uncategorized_count = Product::query()
        .filter(Product::category.is_null() | Product::category.eq(""))
        .count()
        .await?;

    Ok(inertia::render(
        "Categories/Index",
        props! { categories, uncategorizedCount => uncategorized_count },
    ))
}

pub async fn store(Valid(input): Valid<NewCategory>) -> laravel::Result<Redirect> {
    create!(Category {
        name: &input.name,
        is_active: input.is_active.unwrap_or(true),
    })
    .await?;

    inertia::flash("success", "Kategori berhasil ditambahkan.")?;

    Ok(redirect!(index))
}

/// Renaming a category renames it on the products that use it too.
pub async fn update(mut category: Category, Valid(input): Valid<CategoryChanges>) -> laravel::Result<Redirect> {
    db::transaction(async |_| {
        if input.name != category.name {
            update!(Product::query().filter(Product::category.eq(&category.name)) {
                category: &input.name,
            })
            .await?;
        }

        update!(category {
            name: &input.name,
            is_active: input.is_active,
        })
        .await?;

        Ok(())
    })
    .await?;

    inertia::flash("success", "Kategori berhasil diperbarui.")?;

    Ok(redirect!(index))
}

pub async fn destroy(category: Category) -> laravel::Result<Redirect> {
    let product_count = category.products().count().await?;

    if product_count > 0 {
        inertia::flash(
            "error",
            format!(
                "Kategori {} masih dipakai {product_count} produk. Pindahkan produknya ke kategori lain atau nonaktifkan kategorinya.",
                category.name,
            ),
        )?;

        return Ok(redirect!(index));
    }

    category.delete().await?;

    inertia::flash("success", "Kategori berhasil dihapus.")?;

    Ok(redirect!(index))
}
