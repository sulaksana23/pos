use laravel::model::model;
use laravel::prelude::*;
use laravel::time::Timestamp;
use laravel::time::civil::Date;
use serde::{Deserialize, Serialize};

#[derive(Clone, Copy, Debug, PartialEq, Eq, Serialize, Deserialize, Enum)]
#[serde(rename_all = "snake_case")]
pub enum BalanceKind {
    Cash,
    Asset,
    Liability,
    TaxPaid,
}

impl BalanceKind {
    pub const CHOICES: [BalanceKind; 4] = [
        BalanceKind::Cash,
        BalanceKind::Asset,
        BalanceKind::Liability,
        BalanceKind::TaxPaid,
    ];

    pub fn label(self) -> &'static str {
        match self {
            BalanceKind::Cash => "Saldo kas & bank",
            BalanceKind::Asset => "Aset tetap",
            BalanceKind::Liability => "Utang lain",
            BalanceKind::TaxPaid => "Setoran PPN",
        }
    }
}

/// A balance sheet amount no transaction accounts for, like an opening bank balance, a fridge or a loan.
#[model]
pub struct BalanceEntry {
    pub id: u64,
    pub branch_id: u64,
    pub user_id: u64,
    pub kind: BalanceKind,
    pub name: String,
    pub amount: i64,
    pub date: Date,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,
}
