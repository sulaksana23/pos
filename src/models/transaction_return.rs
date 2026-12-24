use laravel::model::{BelongsTo, HasMany, model};
use laravel::time::Timestamp;

use crate::models::User;

#[model]
pub struct TransactionReturn {
    pub id: u64,
    pub transaction_id: u64,
    pub user_id: u64,
    pub reason: String,
    #[default]
    pub gross_amount: i64,
    #[default]
    pub discount_share: i64,
    #[default]
    pub tax_share: i64,
    #[default]
    pub refund_total: i64,
    #[default]
    pub cost_total: i64,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to]
    pub user: BelongsTo<User>,
    #[has_many]
    pub items: HasMany<TransactionReturnItem>,
}

#[model]
pub struct TransactionReturnItem {
    pub id: u64,
    pub transaction_return_id: u64,
    pub transaction_item_id: u64,
    pub product_id: u64,
    pub product_name: String,
    pub price: i64,
    #[default]
    pub cost: i64,
    pub qty: i64,
    pub subtotal: i64,
    #[default]
    pub discount_share: i64,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,
}
