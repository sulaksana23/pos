use laravel::model::{BelongsTo, HasMany, model};
use laravel::prelude::*;
use laravel::time::Timestamp;
use serde::{Deserialize, Serialize};

use crate::models::{Product, User};

#[derive(Clone, Copy, Debug, PartialEq, Eq, Serialize, Deserialize, Enum)]
#[serde(rename_all = "snake_case")]
pub enum StockCountStatus {
    Counting,
    Submitted,
    Approved,
    Cancelled,
}

impl StockCountStatus {
    pub fn label(self) -> &'static str {
        match self {
            StockCountStatus::Counting => "Sedang dihitung",
            StockCountStatus::Submitted => "Menunggu persetujuan",
            StockCountStatus::Approved => "Disetujui",
            StockCountStatus::Cancelled => "Dibatalkan",
        }
    }
}

/// A physical stock count of one branch: counted blind, then approved by an admin.
#[model]
pub struct StockCount {
    pub id: u64,
    pub branch_id: u64,
    pub user_id: u64,
    pub status: StockCountStatus,
    pub note: Option<String>,
    pub decided_by: Option<u64>,
    pub decided_at: Option<Timestamp>,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to]
    pub user: BelongsTo<User>,
    #[has_many]
    pub items: HasMany<StockCountItem>,
}

#[model]
pub struct StockCountItem {
    pub id: u64,
    pub stock_count_id: u64,
    pub product_id: u64,
    pub expected: i64,
    pub counted: i64,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to]
    pub product: BelongsTo<Product>,
}

impl StockCountItem {
    pub fn difference(&self) -> i64 {
        self.counted - self.expected
    }
}
