use laravel::model::{BelongsToMany, Faker, HasMany, IntoCreate, create, factory, model};
use laravel::time::Timestamp;

use crate::models::{Modifier, Product};

#[model]
pub struct ModifierGroup {
    pub id: u64,
    pub name: String,
    #[default]
    pub is_multiple: bool,
    #[default]
    pub is_required: bool,
    #[default]
    pub is_active: bool,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[has_many]
    pub modifiers: HasMany<Modifier>,
    #[belongs_to_many]
    pub products: BelongsToMany<Product>,
}

impl ModifierGroup {
    pub fn rule_label(&self) -> String {
        format!(
            "{} · {}",
            if self.is_multiple {
                "Pilih beberapa"
            } else {
                "Pilih satu"
            },
            if self.is_required { "wajib" } else { "opsional" },
        )
    }
}

#[factory(ModifierGroup)]
pub struct ModifierGroupFactory;

impl ModifierGroupFactory {
    fn definition(fake: &mut Faker) -> impl IntoCreate<ModifierGroup> {
        create!(ModifierGroup { name: fake.words(2) })
    }

    pub fn single_required(self) -> Self {
        self.state(|group, _| group.is_required(true))
    }

    pub fn inactive(self) -> Self {
        self.state(|group, _| group.is_active(false))
    }
}
