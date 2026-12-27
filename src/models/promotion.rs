use laravel::model::model;
use laravel::prelude::*;
use laravel::time::{Timestamp, civil::Date};
use serde::{Deserialize, Serialize};

use crate::models::Product;

#[derive(Clone, Copy, Debug, PartialEq, Eq, Serialize, Deserialize, Enum)]
#[serde(rename_all = "snake_case")]
pub enum PromotionKind {
    /// Buy `buy_qty`, get `free_qty` more of the same for free.
    FreeItems,
    /// `percent` off, often only between `start_time` and `end_time`.
    Percent,
}

#[model]
pub struct Promotion {
    pub id: u64,
    pub name: String,
    pub kind: PromotionKind,
    pub product_id: Option<u64>,
    pub category: Option<String>,
    #[default]
    pub buy_qty: i64,
    #[default]
    pub free_qty: i64,
    #[default]
    pub percent: i64,
    pub starts_on: Option<Date>,
    pub ends_on: Option<Date>,
    pub start_time: Option<String>,
    pub end_time: Option<String>,
    #[default]
    pub is_active: bool,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,
}

impl Promotion {
    /// Whether it runs on `date` at `time` (HH:MM, shop time).
    pub fn runs_at(&self, date: Date, time: &str) -> bool {
        let in_dates = self.starts_on.is_none_or(|start| date >= start) && self.ends_on.is_none_or(|end| date <= end);
        let in_hours = match (self.start_time.as_deref(), self.end_time.as_deref()) {
            (Some(start), Some(end)) => within(start, end, time),
            _ => true,
        };

        self.is_active && in_dates && in_hours
    }

    pub fn covers(&self, product: &Product) -> bool {
        match (self.product_id, self.category.as_deref()) {
            (Some(id), _) => id == product.id,
            (None, Some(category)) => product.category.as_deref() == Some(category),
            (None, None) => true,
        }
    }

    /// The discount on a line of `qty` at `unit_price`.
    pub fn discount(&self, unit_price: i64, qty: i64) -> i64 {
        match self.kind {
            PromotionKind::FreeItems if self.buy_qty > 0 && self.free_qty > 0 => {
                qty / (self.buy_qty + self.free_qty) * self.free_qty * unit_price
            }
            PromotionKind::FreeItems => 0,
            PromotionKind::Percent => unit_price * qty * self.percent / 100,
        }
    }

    pub fn label(&self) -> String {
        match self.kind {
            PromotionKind::FreeItems => format!("Beli {} gratis {}", self.buy_qty, self.free_qty),
            PromotionKind::Percent => format!("Diskon {}%", self.percent),
        }
    }
}

/// Whether `time` falls from `start` up to (not including) `end`, across midnight when `end` is earlier.
fn within(start: &str, end: &str, time: &str) -> bool {
    if start <= end {
        (start..end).contains(&time)
    } else {
        time >= start || time < end
    }
}

#[cfg(test)]
mod tests {
    use super::within;

    #[test]
    fn happy_hours_run_from_the_start_up_to_the_end() {
        assert!(within("15:00", "17:00", "15:00"));
        assert!(within("15:00", "17:00", "16:59"));
        assert!(!within("15:00", "17:00", "17:00"));

        assert!(within("22:00", "02:00", "23:30"));
        assert!(within("22:00", "02:00", "01:00"));
        assert!(!within("22:00", "02:00", "12:00"));
    }
}
