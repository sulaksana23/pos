use laravel::validation::invalid;

use crate::models::{Modifier, ModifierGroup, ModifierSnapshot, Product};

#[derive(Clone, Debug, Default)]
pub struct ResolvedModifiers {
    pub extra: i64,
    pub snapshot: Option<Vec<ModifierSnapshot>>,
}

/// Validates the chosen options for a product and prices them. Fails when an option doesn't
/// belong to the product, a single-choice group gets more than one, or a required group is empty.
pub async fn resolve(
    product: &Product,
    modifier_ids: &[u64],
    enforce_required: bool,
) -> laravel::Result<ResolvedModifiers> {
    let ids = normalize(modifier_ids);

    let groups: Vec<ModifierGroup> = product
        .modifier_groups()
        .query()
        .filter(ModifierGroup::is_active.eq(true))
        .order_by(ModifierGroup::id)
        .get()
        .await?;

    let group_ids: Vec<u64> = groups.iter().map(|group| group.id).collect();

    let modifiers: Vec<Modifier> = if group_ids.is_empty() {
        Vec::new()
    } else {
        Modifier::query()
            .filter(Modifier::modifier_group_id.is_in(&group_ids) & Modifier::is_active.eq(true))
            .order_by(Modifier::sort_order)
            .order_by(Modifier::id)
            .get()
            .await?
    };

    if ids
        .iter()
        .any(|id| !modifiers.iter().any(|modifier| modifier.id == *id))
    {
        invalid!(items => format!(
            "Pilihan varian/tambahan untuk {} tidak valid atau sudah tidak tersedia.",
            product.name,
        ));
    }

    for group in &groups {
        let chosen = modifiers
            .iter()
            .filter(|modifier| modifier.modifier_group_id == group.id && ids.contains(&modifier.id))
            .count();
        let has_options = modifiers.iter().any(|modifier| modifier.modifier_group_id == group.id);

        if !group.is_multiple && chosen > 1 {
            invalid!(items => format!("{} untuk {} hanya boleh dipilih satu.", group.name, product.name));
        }

        if enforce_required && group.is_required && chosen == 0 && has_options {
            invalid!(items => format!("Pilih {} untuk {}.", group.name, product.name));
        }
    }

    let mut resolved = ResolvedModifiers::default();

    for id in &ids {
        let Some(modifier) = modifiers.iter().find(|modifier| modifier.id == *id) else {
            continue;
        };

        let group = groups
            .iter()
            .find(|group| group.id == modifier.modifier_group_id)
            .map(|group| group.name.clone())
            .unwrap_or_default();

        resolved.extra += modifier.price;
        resolved.snapshot.get_or_insert_with(Vec::new).push(ModifierSnapshot {
            id: modifier.id,
            group,
            name: modifier.name.clone(),
            price: modifier.price,
        });
    }

    Ok(resolved)
}

/// Sorted, de-duplicated modifier ids used to group identical cart lines.
pub fn normalize(modifier_ids: &[u64]) -> Vec<u64> {
    let mut ids: Vec<u64> = modifier_ids.iter().copied().filter(|id| *id > 0).collect();
    ids.sort_unstable();
    ids.dedup();

    ids
}
