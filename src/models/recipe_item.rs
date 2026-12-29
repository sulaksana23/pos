use laravel::model::{BelongsTo, model};
use laravel::time::Timestamp;

use crate::models::Product;

/// How much of an ingredient one sold unit of a product uses, like 18 g of coffee in a latte.
#[model]
pub struct RecipeItem {
    pub id: u64,
    pub product_id: u64,
    pub ingredient_id: u64,
    /// In the ingredient's own unit (gram, ml, piece).
    pub qty: i64,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to(foreign_key = "ingredient_id")]
    pub ingredient: BelongsTo<Product>,
}
