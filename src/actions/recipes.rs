//! Recipes: a product made from ingredients takes its stock and cost from them.

use std::collections::{BTreeMap, HashMap};

use crate::actions::stock::{self, Levels};
use crate::models::{Product, RecipeItem};

pub type Recipes = HashMap<u64, Vec<RecipeItem>>;

/// Every product's recipe.
pub async fn all() -> laravel::Result<Recipes> {
    let product_ids: Vec<u64> = RecipeItem::query().pluck(RecipeItem::product_id).await?;

    of(&product_ids).await
}

/// The recipes of these products, with each ingredient loaded; products without one are left out.
pub async fn of(product_ids: &[u64]) -> laravel::Result<Recipes> {
    let mut recipes = Recipes::new();

    for item in RecipeItem::query()
        .filter(RecipeItem::product_id.is_in(product_ids))
        .with(RecipeItem::ingredient)
        .order_by(RecipeItem::id)
        .get()
        .await?
    {
        recipes.entry(item.product_id).or_default().push(item);
    }

    Ok(recipes)
}

/// Adds `qty` base units of a product to stock (negative to take them), through its ingredients
/// when it has a recipe.
pub async fn change_stock(product_id: u64, qty: i64) -> laravel::Result<()> {
    let recipes = of(&[product_id]).await?;

    match recipes.get(&product_id) {
        Some(items) => {
            for item in items {
                stock::change(item.ingredient_id, qty * item.qty).await?;
            }
            Ok(())
        }
        None => stock::change(product_id, qty).await,
    }
}

/// What one unit costs: the ingredients it uses, or the product's own cost without a recipe.
pub fn unit_cost(product: &Product, recipes: &Recipes) -> i64 {
    match recipes.get(&product.id) {
        Some(items) => items.iter().map(|item| item.ingredient.cost * item.qty).sum(),
        None => product.cost,
    }
}

/// How many units the branch's ingredients still make; the product's own stock without a recipe.
pub fn available(product: &Product, recipes: &Recipes, levels: &Levels) -> i64 {
    match recipes.get(&product.id) {
        Some(items) => items
            .iter()
            .map(|item| levels.of(&item.ingredient).max(0) / item.qty.max(1))
            .min()
            .unwrap_or(0),
        None => product.stock,
    }
}

/// The ingredient amounts a set of product quantities needs, by ingredient.
pub fn needs(requested: &BTreeMap<u64, i64>, recipes: &Recipes) -> BTreeMap<u64, i64> {
    let mut needs = BTreeMap::new();

    for (product_id, qty) in requested {
        for item in recipes.get(product_id).into_iter().flatten() {
            *needs.entry(item.ingredient_id).or_default() += qty * item.qty;
        }
    }

    needs
}
