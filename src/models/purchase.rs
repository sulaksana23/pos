use laravel::db::{self, Condition};
use laravel::model::{BelongsTo, Faker, HasMany, IntoCreate, create, factory, model};
use laravel::prelude::*;
use laravel::time::Timestamp;
use laravel::time::civil::Date;
use serde::{Deserialize, Serialize};

use crate::models::{PaymentMethod, Product, Supplier, User};
use crate::support::clock::StoreClock;
use crate::support::money;

#[derive(Clone, Copy, Debug, PartialEq, Eq, Serialize, Deserialize, Enum)]
#[serde(rename_all = "snake_case")]
pub enum PurchaseStatus {
    Ordered,
    PartiallyReceived,
    Received,
    Cancelled,
}

impl PurchaseStatus {
    pub const CHOICES: [PurchaseStatus; 4] = [
        PurchaseStatus::Ordered,
        PurchaseStatus::PartiallyReceived,
        PurchaseStatus::Received,
        PurchaseStatus::Cancelled,
    ];

    pub fn label(self) -> &'static str {
        match self {
            PurchaseStatus::Ordered => "Dipesan",
            PurchaseStatus::PartiallyReceived => "Diterima sebagian",
            PurchaseStatus::Received => "Diterima",
            PurchaseStatus::Cancelled => "Dibatalkan",
        }
    }
}

#[model]
pub struct Purchase {
    pub id: u64,
    #[default]
    pub branch_id: u64,
    pub code: String,
    pub supplier_id: u64,
    pub user_id: u64,
    #[default]
    pub status: PurchaseStatus,
    pub ordered_at: Date,
    pub due_date: Option<Date>,
    /// Last day the supplier may deliver; later goods are refused.
    pub not_after: Option<Date>,
    pub received_at: Option<Timestamp>,
    pub received_by: Option<u64>,
    #[default]
    pub total: i64,
    #[default]
    pub paid_amount: i64,
    /// Value of goods sent back to the supplier, which lowers what is owed.
    #[default]
    pub returned_total: i64,
    pub note: Option<String>,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to]
    pub supplier: BelongsTo<Supplier>,
    #[belongs_to]
    pub user: BelongsTo<User>,
    #[belongs_to(foreign_key = "received_by")]
    pub received_by_user: BelongsTo<Option<User>>,
    #[has_many]
    pub items: HasMany<PurchaseItem>,
    #[has_many]
    pub payments: HasMany<PurchasePayment>,
    #[has_many]
    pub receipts: HasMany<PurchaseReceipt>,
    #[has_many]
    pub returns: HasMany<PurchaseReturn>,
}

impl Purchase {
    pub fn status_label(&self) -> &'static str {
        self.status.label()
    }

    /// Remaining debt to the supplier; cancelled purchases owe nothing.
    pub fn outstanding(&self) -> i64 {
        (self.payable() - self.paid_amount).max(0)
    }

    /// What the supplier is owed after goods sent back.
    pub fn payable(&self) -> i64 {
        if self.status == PurchaseStatus::Cancelled {
            0
        } else {
            (self.total - self.returned_total).max(0)
        }
    }

    /// Money the supplier still has to pay back.
    pub fn overpaid(&self) -> i64 {
        (self.paid_amount - self.payable()).max(0)
    }

    /// Still waiting for goods from the supplier.
    pub fn awaits_goods(&self) -> bool {
        matches!(self.status, PurchaseStatus::Ordered | PurchaseStatus::PartiallyReceived)
    }

    /// The delivery window closed before every item arrived.
    pub fn is_past_not_after(&self, today: Date) -> bool {
        self.awaits_goods() && self.not_after.is_some_and(|last| last < today)
    }

    pub fn is_overdue(&self, today: Date) -> bool {
        self.outstanding() > 0 && self.due_date.is_some_and(|due| due < today)
    }

    /// Purchases that still owe money and were not cancelled.
    pub fn unpaid() -> Condition {
        Purchase::status.ne(PurchaseStatus::Cancelled) & db::raw!("paid_amount < total - returned_total")
    }

    pub async fn next_code() -> laravel::Result<String> {
        let prefix = daily_prefix("PO").await?;
        let codes = Purchase::query()
            .filter(Purchase::code.starts_with(&prefix))
            .pluck(Purchase::code)
            .await?;

        Ok(next_in(&prefix, &codes))
    }
}

#[model]
pub struct PurchaseItem {
    pub id: u64,
    pub purchase_id: u64,
    pub product_id: u64,
    pub product_name: String,
    pub qty: i64,
    pub cost: i64,
    pub subtotal: i64,
    pub expires_at: Option<Date>,
    #[default]
    pub received_qty: i64,
    #[default]
    pub returned_qty: i64,
    /// The pack the order was written in; `qty` and `cost` are always per single piece.
    pub unit_id: Option<u64>,
    pub unit_name: Option<String>,
    #[default]
    pub unit_qty: i64,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to]
    pub purchase: BelongsTo<Purchase>,
    #[belongs_to]
    pub product: BelongsTo<Product>,
}

impl PurchaseItem {
    /// What `qty` pieces of this line are worth. Read from the subtotal, because a pack's price
    /// rarely divides evenly into pieces.
    pub fn value_of(&self, qty: i64) -> i64 {
        if self.qty == 0 {
            return 0;
        }

        let (subtotal, qty, ordered) = (i128::from(self.subtotal), i128::from(qty), i128::from(self.qty));

        ((subtotal * qty + ordered / 2) / ordered) as i64
    }

    /// The price of one pack, or of one piece when bought by the piece.
    pub fn unit_cost(&self) -> i64 {
        if self.qty == 0 {
            self.cost * self.unit_qty
        } else {
            self.value_of(self.unit_qty)
        }
    }

    /// A quantity as people read it, like `2 Dus (80)`.
    pub fn qty_label(&self, qty: i64) -> String {
        match &self.unit_name {
            Some(name) if qty > 0 && qty % self.unit_qty == 0 => {
                format!("{} {name} ({})", qty / self.unit_qty, money::number(qty))
            }
            _ => money::number(qty),
        }
    }

    /// Ordered but not delivered yet.
    pub fn outstanding_qty(&self) -> i64 {
        (self.qty - self.received_qty).max(0)
    }

    /// Delivered and not sent back yet.
    pub fn returnable_qty(&self) -> i64 {
        (self.received_qty - self.returned_qty).max(0)
    }
}

/// One delivery against a purchase order (goods received note).
#[model]
pub struct PurchaseReceipt {
    pub id: u64,
    #[default]
    pub branch_id: u64,
    pub purchase_id: u64,
    pub code: String,
    pub user_id: u64,
    pub note: Option<String>,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to]
    pub user: BelongsTo<User>,
    #[has_many]
    pub items: HasMany<PurchaseReceiptItem>,
}

#[model]
pub struct PurchaseReceiptItem {
    pub id: u64,
    pub purchase_receipt_id: u64,
    pub purchase_item_id: u64,
    pub product_id: u64,
    pub qty: i64,
    pub expires_at: Option<Date>,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,
}

impl PurchaseReceipt {
    pub async fn next_code() -> laravel::Result<String> {
        let prefix = daily_prefix("GRN").await?;
        let codes = PurchaseReceipt::query()
            .filter(PurchaseReceipt::code.starts_with(&prefix))
            .pluck(PurchaseReceipt::code)
            .await?;

        Ok(next_in(&prefix, &codes))
    }
}

#[derive(Clone, Copy, Debug, PartialEq, Eq, Serialize, Deserialize, Enum)]
#[serde(rename_all = "snake_case")]
pub enum VendorReturnReason {
    Damaged,
    Expired,
    WrongItem,
    Excess,
    Other,
}

impl VendorReturnReason {
    pub const CHOICES: [VendorReturnReason; 5] = [
        VendorReturnReason::Damaged,
        VendorReturnReason::Expired,
        VendorReturnReason::WrongItem,
        VendorReturnReason::Excess,
        VendorReturnReason::Other,
    ];

    pub fn label(self) -> &'static str {
        match self {
            VendorReturnReason::Damaged => "Rusak / cacat",
            VendorReturnReason::Expired => "Kedaluwarsa",
            VendorReturnReason::WrongItem => "Salah kirim",
            VendorReturnReason::Excess => "Kelebihan kirim",
            VendorReturnReason::Other => "Lainnya",
        }
    }
}

/// Goods sent back to the supplier (return to vendor).
#[model]
pub struct PurchaseReturn {
    pub id: u64,
    #[default]
    pub branch_id: u64,
    pub purchase_id: u64,
    pub code: String,
    pub user_id: u64,
    pub reason: VendorReturnReason,
    pub note: Option<String>,
    #[default]
    pub total: i64,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to]
    pub user: BelongsTo<User>,
    #[has_many]
    pub items: HasMany<PurchaseReturnItem>,
}

#[model]
pub struct PurchaseReturnItem {
    pub id: u64,
    pub purchase_return_id: u64,
    pub purchase_item_id: u64,
    pub product_id: u64,
    pub product_name: String,
    pub qty: i64,
    pub cost: i64,
    pub subtotal: i64,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,
}

impl PurchaseReturn {
    pub async fn next_code() -> laravel::Result<String> {
        let prefix = daily_prefix("RTV").await?;
        let codes = PurchaseReturn::query()
            .filter(PurchaseReturn::code.starts_with(&prefix))
            .pluck(PurchaseReturn::code)
            .await?;

        Ok(next_in(&prefix, &codes))
    }
}

async fn daily_prefix(kind: &str) -> laravel::Result<String> {
    Ok(format!(
        "{kind}-{}-",
        StoreClock::load().await?.today().format("%Y%m%d")
    ))
}

fn next_in(prefix: &str, codes: &[String]) -> String {
    let last = codes
        .iter()
        .filter_map(|code| code[prefix.len()..].parse::<u32>().ok())
        .max()
        .unwrap_or(0);

    format!("{prefix}{:04}", last + 1)
}

#[model]
pub struct PurchasePayment {
    pub id: u64,
    #[default]
    pub branch_id: u64,
    pub purchase_id: u64,
    pub user_id: u64,
    pub paid_at: Date,
    pub amount: i64,
    #[default]
    pub payment_method: PaymentMethod,
    pub note: Option<String>,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to]
    pub purchase: BelongsTo<Purchase>,
    #[belongs_to]
    pub user: BelongsTo<User>,
}

impl PurchasePayment {
    pub fn method_label(&self) -> &'static str {
        self.payment_method.label()
    }
}

#[factory(Purchase)]
pub struct PurchaseFactory;

impl PurchaseFactory {
    fn definition(fake: &mut Faker) -> impl IntoCreate<Purchase> {
        create!(Purchase {
            code: format!("PO-{}", fake.unique().alphanumeric(10).to_uppercase()),
            supplier: Supplier::factory(),
            user: User::factory(),
            ordered_at: laravel::time::today(),
        })
    }
}
