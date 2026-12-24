use std::collections::HashSet;

use laravel::db;
use laravel::inertia::{self, Page, props};
use laravel::model::{create, update};
use laravel::prelude::*;
use laravel::validation::invalid;
use serde::Serialize;
use serde_json::json;

use crate::models::{Modifier, ModifierGroup, Product};

#[laravel::input]
#[validate(authenticated)]
pub struct ModifierGroupForm {
    #[validate(required, max_length(64))]
    pub name: String,
    pub is_multiple: Option<bool>,
    pub is_required: Option<bool>,
    pub is_active: Option<bool>,
    #[validate(required, min_items(1), max_items(50))]
    pub options: Vec<ModifierOptionInput>,
    pub product_ids: Option<Vec<u64>>,
}

#[laravel::input]
pub struct ModifierOptionInput {
    pub id: Option<u64>,
    #[validate(required, max_length(64))]
    pub name: String,
    #[validate(min_value(0), max_value(100_000_000))]
    pub price: Option<i64>,
    pub is_active: Option<bool>,
}

impl ModifierGroupForm {
    fn is_active(&self) -> bool {
        self.is_active.unwrap_or(false)
    }

    async fn validate(&self) -> laravel::Result<()> {
        let mut seen: HashSet<String> = HashSet::new();

        for option in &self.options {
            if !seen.insert(option.name.trim().to_lowercase()) {
                invalid!(options => "Nama opsi dalam satu grup tidak boleh sama.");
            }
        }

        if let Some(product_ids) = &self.product_ids
            && !product_ids.is_empty()
        {
            let known = Product::query().filter(Product::id.is_in(product_ids)).count().await?;
            if known != product_ids.len() as u64 {
                invalid!(product_ids => "Produk yang dipilih tidak ditemukan.");
            }
        }

        Ok(())
    }
}

#[derive(Serialize)]
struct GroupRow {
    id: u64,
    name: String,
    is_multiple: bool,
    is_required: bool,
    is_active: bool,
    rule_label: String,
    products_count: u64,
    options: Vec<OptionRow>,
}

#[derive(Serialize)]
struct OptionRow {
    id: u64,
    name: String,
    price: i64,
    is_active: bool,
    sort_order: i64,
}

#[derive(Serialize)]
struct ProductOption {
    id: u64,
    name: String,
    category: Option<String>,
    is_active: bool,
}

pub async fn index() -> laravel::Result<Page> {
    let mut groups: Vec<GroupRow> = Vec::new();

    for group in ModifierGroup::query().order_by(ModifierGroup::name).get().await? {
        let options = group
            .modifiers()
            .order_by(Modifier::sort_order)
            .order_by(Modifier::id)
            .get()
            .await?
            .into_iter()
            .map(|modifier| OptionRow {
                id: modifier.id,
                name: modifier.name,
                price: modifier.price,
                is_active: modifier.is_active,
                sort_order: modifier.sort_order,
            })
            .collect();

        let rule_label = group.rule_label();
        let products_count = group.products().count().await?;

        groups.push(GroupRow {
            id: group.id,
            name: group.name,
            is_multiple: group.is_multiple,
            is_required: group.is_required,
            is_active: group.is_active,
            rule_label,
            products_count,
            options,
        });
    }

    Ok(inertia::render("ModifierGroups/Index", props! { groups }))
}

pub async fn create() -> laravel::Result<Page> {
    let products = product_options().await?;

    Ok(inertia::render(
        "ModifierGroups/Create",
        props! {
            products,
            selectedProductIds => Vec::<u64>::new(),
        },
    ))
}

pub async fn store(Valid(form): Valid<ModifierGroupForm>) -> laravel::Result<Redirect> {
    form.validate().await?;

    db::transaction(async |_| {
        let group = create!(ModifierGroup {
            name: form.name.trim(),
            is_multiple: form.is_multiple.unwrap_or(false),
            is_required: form.is_required.unwrap_or(false),
            is_active: form.is_active(),
        })
        .await?;

        sync_options(&group, &form.options).await?;
        group
            .products()
            .sync(&form.product_ids.clone().unwrap_or_default())
            .await?;

        Ok(())
    })
    .await?;

    inertia::flash("success", "Grup varian/tambahan berhasil ditambahkan.")?;

    Ok(redirect!(index))
}

pub async fn edit(modifier_group: ModifierGroup) -> laravel::Result<Page> {
    let products = product_options().await?;
    let selected_ids: Vec<u64> = modifier_group.products().query().pluck(Product::id).await?;

    let options: Vec<OptionRow> = modifier_group
        .modifiers()
        .order_by(Modifier::sort_order)
        .order_by(Modifier::id)
        .get()
        .await?
        .into_iter()
        .map(|modifier| OptionRow {
            id: modifier.id,
            name: modifier.name,
            price: modifier.price,
            is_active: modifier.is_active,
            sort_order: modifier.sort_order,
        })
        .collect();

    let group = json!({
        "id": modifier_group.id,
        "name": modifier_group.name,
        "is_multiple": modifier_group.is_multiple,
        "is_required": modifier_group.is_required,
        "is_active": modifier_group.is_active,
        "options": options,
    });

    Ok(inertia::render(
        "ModifierGroups/Edit",
        props! {
            group,
            products,
            selectedProductIds => selected_ids,
        },
    ))
}

pub async fn update(modifier_group: ModifierGroup, Valid(form): Valid<ModifierGroupForm>) -> laravel::Result<Redirect> {
    form.validate().await?;

    db::transaction(async |_| {
        update!(ModifierGroup::query().filter(ModifierGroup::id.eq(modifier_group.id)) {
            name: form.name.trim(),
            is_multiple: form.is_multiple.unwrap_or(false),
            is_required: form.is_required.unwrap_or(false),
            is_active: form.is_active(),
        })
        .await?;

        sync_options(&modifier_group, &form.options).await?;
        modifier_group
            .products()
            .sync(&form.product_ids.clone().unwrap_or_default())
            .await?;

        Ok(())
    })
    .await?;

    inertia::flash("success", "Grup varian/tambahan berhasil diperbarui.")?;

    Ok(redirect!(index))
}

pub async fn destroy(modifier_group: ModifierGroup) -> laravel::Result<Redirect> {
    let name = modifier_group.name.clone();
    modifier_group.delete().await?;

    inertia::flash("success", format!("Grup {name} berhasil dihapus."))?;

    Ok(redirect!(index))
}

/// Updates the options that still exist, adds new ones, and removes the ones left out.
async fn sync_options(group: &ModifierGroup, options: &[ModifierOptionInput]) -> laravel::Result<()> {
    let existing: Vec<Modifier> = group.modifiers().get().await?;
    let mut kept: Vec<u64> = Vec::new();

    for (index, option) in options.iter().enumerate() {
        let name = option.name.trim();
        let price = option.price.unwrap_or(0);
        let is_active = option.is_active.unwrap_or(false);
        let sort_order = index as i64;

        let current = option
            .id
            .and_then(|id| existing.iter().find(|modifier| modifier.id == id));

        match current {
            Some(current) => {
                update!(Modifier::query().filter(Modifier::id.eq(current.id)) {
                    name,
                    price,
                    is_active,
                    sort_order,
                })
                .await?;
                kept.push(current.id);
            }
            None => {
                let created = create!(Modifier {
                    modifier_group_id: group.id,
                    name,
                    price,
                    is_active,
                    sort_order,
                })
                .await?;
                kept.push(created.id);
            }
        }
    }

    for modifier in existing {
        if !kept.contains(&modifier.id) {
            modifier.delete().await?;
        }
    }

    Ok(())
}

async fn product_options() -> laravel::Result<Vec<ProductOption>> {
    Ok(Product::query()
        .order_by(Product::name)
        .order_by(Product::id)
        .get()
        .await?
        .into_iter()
        .map(|product| ProductOption {
            id: product.id,
            name: product.name,
            category: product.category,
            is_active: product.is_active,
        })
        .collect())
}
