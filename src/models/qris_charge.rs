use laravel::model::model;
use laravel::prelude::*;
use laravel::time::Timestamp;
use serde::{Deserialize, Serialize};

#[derive(Clone, Copy, Debug, PartialEq, Eq, Serialize, Deserialize, Enum)]
#[serde(rename_all = "snake_case")]
pub enum QrisStatus {
    Pending,
    Paid,
    Failed,
}

impl QrisStatus {
    /// Midtrans `transaction_status`, folded into what the cashier needs to know.
    pub fn from_midtrans(status: &str) -> Self {
        match status {
            "settlement" | "capture" => QrisStatus::Paid,
            "expire" | "cancel" | "deny" | "failure" => QrisStatus::Failed,
            _ => QrisStatus::Pending,
        }
    }
}

/// A QRIS code generated through Midtrans for one sale, or for the open bill of a table.
#[model]
pub struct QrisCharge {
    pub id: u64,
    pub order_id: String,
    pub branch_id: u64,
    pub user_id: u64,
    pub amount: i64,
    #[default]
    pub status: QrisStatus,
    pub qr_string: String,
    pub transaction_id: Option<u64>,
    pub open_bill_id: Option<u64>,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,
}
