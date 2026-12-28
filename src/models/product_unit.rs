use laravel::model::model;
use laravel::time::Timestamp;

/// A bigger pack of a product sold at its own price, like a box of 24.
#[model]
pub struct ProductUnit {
    pub id: u64,
    pub product_id: u64,
    pub name: String,
    /// Base units in one of these.
    pub qty: i64,
    pub price: i64,
    pub barcode: Option<String>,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,
}

impl ProductUnit {
    /// How the pack reads on receipts and kitchen tickets, like `Mi Instan (Dus)`.
    pub fn name_on(&self, product_name: &str) -> String {
        format!("{product_name} ({})", self.name)
    }
}
