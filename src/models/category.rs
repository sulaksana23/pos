use laravel::model::{Faker, HasMany, IntoCreate, create, factory, model};
use laravel::time::Timestamp;

use crate::models::Product;

#[model]
pub struct Category {
    pub id: u64,
    pub name: String,
    #[default]
    pub is_active: bool,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[has_many(foreign_key = "category", local_key = "name")]
    pub products: HasMany<Product>,
}

#[factory(Category)]
pub struct CategoryFactory;

impl CategoryFactory {
    fn definition(fake: &mut Faker) -> impl IntoCreate<Category> {
        create!(Category {
            name: fake.unique().word(),
        })
    }

    pub fn named(self, name: impl Into<String>) -> Self {
        let name = name.into();
        self.state(move |category, _| category.name(&name))
    }

    pub fn inactive(self) -> Self {
        self.state(|category, _| category.is_active(false))
    }
}
