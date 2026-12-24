use laravel::model::{BelongsTo, Faker, IntoCreate, create, factory, model};
use laravel::time::Timestamp;

use crate::models::ModifierGroup;

#[model]
pub struct Modifier {
    pub id: u64,
    pub modifier_group_id: u64,
    pub name: String,
    #[default]
    pub price: i64,
    #[default]
    pub is_active: bool,
    #[default]
    pub sort_order: i64,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to]
    pub modifier_group: BelongsTo<ModifierGroup>,
}

#[factory(Modifier)]
pub struct ModifierFactory;

impl ModifierFactory {
    fn definition(fake: &mut Faker) -> impl IntoCreate<Modifier> {
        create!(Modifier {
            modifier_group: ModifierGroup::factory(),
            name: fake.word(),
        })
    }
}
