use laravel::model::{Faker, HasMany, IntoCreate, create, factory, model};
use laravel::time::Timestamp;

use crate::models::Purchase;

#[model]
pub struct Supplier {
    pub id: u64,
    pub name: String,
    pub phone: Option<String>,
    pub address: Option<String>,
    pub note: Option<String>,
    #[default]
    pub is_active: bool,
    /// Days of credit on each purchase; 0 means paid on delivery.
    #[default]
    pub payment_terms: i64,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[has_many]
    pub purchases: HasMany<Purchase>,
}

#[factory(Supplier)]
pub struct SupplierFactory;

impl SupplierFactory {
    fn definition(fake: &mut Faker) -> impl IntoCreate<Supplier> {
        create!(Supplier {
            name: format!("CV {}", fake.unique().word()),
        })
    }
}
