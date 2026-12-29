use laravel::inertia;
use laravel::model::create;
use laravel::prelude::*;
use laravel::validation::invalid;

use crate::models::{Product, RecipeItem};

#[laravel::input]
#[validate(authenticated)]
pub struct RecipeItemForm {
    #[validate(required)]
    pub ingredient_id: u64,
    #[validate(required, min_value(1), max_value(1_000_000))]
    pub qty: i64,
}

pub async fn store(product: Product, Valid(form): Valid<RecipeItemForm>) -> laravel::Result<Redirect> {
    if product.is_ingredient {
        invalid!(ingredient_id => "Bahan baku tidak bisa punya resep.");
    }

    let Some(ingredient) = Product::query()
        .filter(Product::id.eq(form.ingredient_id) & Product::is_ingredient.eq(true))
        .first()
        .await?
    else {
        invalid!(ingredient_id => "Pilih bahan baku.");
    };

    let taken = RecipeItem::query()
        .filter(RecipeItem::product_id.eq(product.id) & RecipeItem::ingredient_id.eq(ingredient.id))
        .exists()
        .await?;

    if taken {
        invalid!(ingredient_id => format!("{} sudah ada di resep. Hapus dulu untuk mengubah jumlahnya.", ingredient.name));
    }

    create!(RecipeItem {
        product_id: product.id,
        ingredient_id: ingredient.id,
        qty: form.qty,
    })
    .await?;
    inertia::flash("success", format!("{} ditambahkan ke resep.", ingredient.name))?;

    Ok(Redirect::to(format!("/products/{}/edit", product.id)))
}

pub async fn destroy(product: Product, recipe_item: RecipeItem) -> laravel::Result<Redirect> {
    if recipe_item.product_id != product.id {
        laravel::abort!(404);
    }

    RecipeItem::query()
        .filter(RecipeItem::id.eq(recipe_item.id))
        .delete()
        .await?;
    inertia::flash("success", "Bahan dihapus dari resep.")?;

    Ok(Redirect::to(format!("/products/{}/edit", product.id)))
}
