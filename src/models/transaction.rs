use laravel::auth::policy;
use laravel::model::{BelongsTo, Faker, HasMany, IntoCreate, create, factory, model};
use laravel::numeric::Decimal;
use laravel::prelude::*;
use laravel::time::Timestamp;
use serde::{Deserialize, Serialize};

use crate::models::User;

#[derive(Clone, Copy, Debug, PartialEq, Eq, Hash, Serialize, Deserialize, Enum)]
#[serde(rename_all = "snake_case")]
pub enum PaymentMethod {
    Cash,
    Qris,
    Transfer,
    Card,
    Mixed,
}

impl PaymentMethod {
    pub const CHOICES: [PaymentMethod; 4] = [
        PaymentMethod::Cash,
        PaymentMethod::Qris,
        PaymentMethod::Transfer,
        PaymentMethod::Card,
    ];

    pub fn label(self) -> &'static str {
        match self {
            PaymentMethod::Cash => "Tunai",
            PaymentMethod::Qris => "QRIS",
            PaymentMethod::Transfer => "Transfer",
            PaymentMethod::Card => "Kartu",
            PaymentMethod::Mixed => "Gabungan",
        }
    }
}

#[derive(Clone, Copy, Debug, PartialEq, Eq, Serialize, Deserialize, Enum)]
#[serde(rename_all = "snake_case")]
pub enum TransactionStatus {
    Completed,
    Voided,
}

#[model]
pub struct Transaction {
    pub id: u64,
    pub receipt_no: String,
    pub user_id: u64,
    #[default]
    pub subtotal: i64,
    #[default]
    pub discount: i64,
    #[default]
    pub tax_rate: Decimal,
    #[default]
    pub tax: i64,
    #[default]
    pub total: i64,
    #[default]
    pub cash: i64,
    #[default]
    pub change: i64,
    #[default]
    pub payment_method: PaymentMethod,
    #[default]
    pub status: TransactionStatus,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to]
    pub user: BelongsTo<User>,
    #[has_many]
    pub items: HasMany<TransactionItem>,
    #[has_many]
    pub payments: HasMany<TransactionPayment>,
}

#[model]
pub struct TransactionItem {
    pub id: u64,
    pub transaction_id: u64,
    pub product_id: u64,
    pub product_name: String,
    pub product_category: Option<String>,
    pub price: i64,
    #[default]
    pub cost: i64,
    pub qty: i64,
    pub subtotal: i64,
    #[default]
    pub discount: i64,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,
}

impl TransactionItem {
    pub fn net_subtotal(&self) -> i64 {
        self.subtotal - self.discount
    }
}

#[model]
pub struct TransactionPayment {
    pub id: u64,
    pub transaction_id: u64,
    pub method: PaymentMethod,
    pub amount: i64,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,
}

pub struct TransactionPolicy;

#[policy]
impl TransactionPolicy {
    pub fn view(user: &User, transaction: &Transaction) -> bool {
        user.is_admin() || transaction.user_id == user.id
    }
}

#[factory(Transaction)]
pub struct TransactionFactory;

impl TransactionFactory {
    fn definition(fake: &mut Faker) -> impl IntoCreate<Transaction> {
        let total = 18_000;

        create!(Transaction {
            receipt_no: format!("TRX-{}", fake.unique().alphanumeric(12).to_uppercase()),
            user: User::factory(),
            subtotal: total,
            total,
            cash: total,
        })
    }

    pub fn receipt_no(self, receipt_no: impl Into<String>) -> Self {
        let receipt_no = receipt_no.into();
        self.state(move |transaction, _| transaction.receipt_no(&receipt_no))
    }

    pub fn total(self, total: i64) -> Self {
        self.state(move |transaction, _| transaction.subtotal(total).total(total).cash(total))
    }

    pub fn created_at(self, created_at: Timestamp) -> Self {
        self.state(move |transaction, _| transaction.created_at(created_at))
    }
}
