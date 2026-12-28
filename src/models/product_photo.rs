use laravel::model::model;
use laravel::time::Timestamp;

/// A product's uploaded photo; `data` holds the picture in base64.
#[model]
pub struct ProductPhoto {
    pub id: u64,
    pub product_id: u64,
    pub mime: String,
    pub data: String,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,
}
