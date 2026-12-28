use laravel::db::Json;
use laravel::model::{BelongsTo, Faker, HasMany, IntoCreate, create, factory, model};
use laravel::prelude::*;
use laravel::time::Timestamp;
use serde::{Deserialize, Serialize};

use crate::models::{Customer, ModifierSnapshot, OrderType, QrisCharge, QrisStatus};
use crate::support::clock::StoreClock;
use crate::support::money;

#[derive(Clone, Copy, Debug, PartialEq, Eq, Serialize, Deserialize, Enum)]
#[serde(rename_all = "snake_case")]
pub enum OpenBillSource {
    Kasir,
    Qr,
}

impl OpenBillSource {
    pub fn label(self) -> &'static str {
        match self {
            OpenBillSource::Kasir => "Kasir",
            OpenBillSource::Qr => "QR",
        }
    }
}

#[model]
pub struct OpenBill {
    pub id: u64,
    #[default]
    pub branch_id: u64,
    pub code: String,
    #[default]
    pub order_type: OrderType,
    pub table_number: Option<String>,
    pub customer_name: Option<String>,
    pub customer_id: Option<u64>,
    pub note: Option<String>,
    #[default]
    pub source: OpenBillSource,
    #[default]
    pub skip_kitchen_ticket: bool,
    pub user_id: Option<u64>,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to]
    pub customer: BelongsTo<Option<Customer>>,
    #[has_many]
    pub items: HasMany<OpenBillItem>,
    #[has_many]
    pub qris_charges: HasMany<QrisCharge>,
}

impl OpenBill {
    pub async fn next_code_prefix() -> laravel::Result<String> {
        let clock = StoreClock::load().await?;

        Ok(format!("OB-{}-", clock.now().format("%Y%m%d")))
    }

    /// Next running order code for today, like `OB-20261224-0001`.
    pub async fn next_code() -> laravel::Result<String> {
        let prefix = Self::next_code_prefix().await?;

        let last = OpenBill::query()
            .filter(OpenBill::code.starts_with(&prefix))
            .pluck(OpenBill::code)
            .await?
            .iter()
            .filter_map(|code| code[prefix.len()..].parse::<u32>().ok())
            .max()
            .unwrap_or(0);

        Ok(format!("{prefix}{:04}", last + 1))
    }

    pub fn label(&self) -> String {
        let mut parts = vec![self.order_type.label().to_owned()];

        if self.order_type == OrderType::DineIn
            && let Some(table) = self.table_number.as_deref().filter(|table| !table.is_empty())
        {
            parts.push(format!("Meja {table}"));
        }

        if let Some(name) = self.customer_name.as_deref().filter(|name| !name.is_empty()) {
            parts.push(name.to_owned());
        }

        parts.join(" · ")
    }

    /// Money the customer paid from the table that hasn't become a sale. Needs `qris_charges` loaded.
    pub fn paid_charge(&self) -> Option<&QrisCharge> {
        self.qris_charges
            .iter()
            .find(|charge| charge.status == QrisStatus::Paid && charge.transaction_id.is_none())
    }

    pub fn total(&self) -> i64 {
        self.items.iter().map(OpenBillItem::net_subtotal).sum()
    }

    pub fn items_count(&self) -> i64 {
        self.items.iter().map(|item| item.qty).sum()
    }
}

#[model]
pub struct OpenBillItem {
    pub id: u64,
    pub open_bill_id: u64,
    pub product_id: u64,
    pub product_name: String,
    pub product_category: Option<String>,
    pub price: i64,
    pub qty: i64,
    #[default]
    pub discount: i64,
    pub note: Option<String>,
    pub modifiers: Option<Json<Vec<ModifierSnapshot>>>,
    /// A pack size instead of single units, and how many base units it holds.
    pub unit_id: Option<u64>,
    #[default]
    pub unit_qty: i64,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,
}

impl OpenBillItem {
    pub fn net_subtotal(&self) -> i64 {
        (self.price * self.qty - self.discount).max(0)
    }

    pub fn modifier_summary(&self) -> Option<String> {
        let modifiers = self.modifiers.as_ref()?;

        if modifiers.is_empty() {
            return None;
        }

        Some(
            modifiers
                .iter()
                .map(|modifier| {
                    if modifier.price > 0 {
                        format!("{} (+{})", modifier.name, money::rupiah(modifier.price))
                    } else {
                        modifier.name.clone()
                    }
                })
                .collect::<Vec<_>>()
                .join(", "),
        )
    }

    pub fn modifier_ids(&self) -> Vec<u64> {
        let mut ids: Vec<u64> = match &self.modifiers {
            Some(modifiers) => modifiers.iter().map(|modifier| modifier.id).collect(),
            None => Vec::new(),
        };
        ids.sort_unstable();

        ids
    }
}

#[factory(OpenBill)]
pub struct OpenBillFactory;

impl OpenBillFactory {
    fn definition(fake: &mut Faker) -> impl IntoCreate<OpenBill> {
        create!(OpenBill {
            code: format!("OB-{}", fake.unique().alphanumeric(10).to_uppercase())
        })
    }
}
