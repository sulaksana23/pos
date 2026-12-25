use laravel::db::seeder;
use laravel::model::create;
use laravel::prelude::*;

use crate::models::{Category, Expense, ExpenseCategory, Modifier, ModifierGroup, PaymentMethod, Product, Role, User};

/// Keeps the demo accounts and sample catalog in place, so seeding twice is safe.
#[seeder(default, without_events)]
pub async fn database() -> laravel::Result<()> {
    let admin = User::update_or_create(
        User::email.eq("admin@pos.test"),
        create!(User {
            name: "Admin Toko",
            password: "password",
            role: Role::Admin,
            ..
        }),
    )
    .await?;

    seed_categories().await?;
    seed_products().await?;
    seed_modifier_groups().await?;
    seed_expenses(admin.id).await
}

/// Sample operating expenses so profit and cash flow reports start out populated.
async fn seed_expenses(user_id: u64) -> laravel::Result<()> {
    if Expense::query().exists().await? {
        return Ok(());
    }

    let samples = [
        (6, ExpenseCategory::Listrik, "Token listrik", 200_000, PaymentMethod::Qris),
        (5, ExpenseCategory::Bahan, "Belanja bahan baku", 350_000, PaymentMethod::Transfer),
        (3, ExpenseCategory::Transport, "Ongkos kirim supplier", 75_000, PaymentMethod::Cash),
        (1, ExpenseCategory::Perlengkapan, "Gelas & sedotan", 120_000, PaymentMethod::Cash),
        (0, ExpenseCategory::Lainnya, "Kebersihan toko", 50_000, PaymentMethod::Cash),
    ];

    let today = laravel::time::today();

    for (days_ago, category, description, amount, payment_method) in samples {
        create!(Expense {
            date: today.minus(days_ago.days()),
            category,
            description,
            amount,
            payment_method,
            user_id,
        })
        .await?;
    }

    Ok(())
}

async fn seed_categories() -> laravel::Result<()> {
    for name in ["Minuman", "Makanan", "Camilan"] {
        Category::first_or_create(Category::name.eq(name), create!(Category { .. })).await?;
    }

    Ok(())
}

async fn seed_products() -> laravel::Result<()> {
    let catalog = [
        ("KP-001", "Kopi Susu Gula Aren", "Minuman", 18_000, 9_000, 40, 10),
        ("KP-002", "Americano", "Minuman", 15_000, 6_000, 35, 10),
        ("KP-003", "Matcha Latte", "Minuman", 22_000, 11_000, 25, 8),
        ("MK-001", "Croissant Butter", "Makanan", 20_000, 10_000, 18, 5),
        ("MK-002", "Roti Bakar Cokelat", "Makanan", 16_000, 7_000, 22, 5),
        ("MK-003", "Kentang Goreng", "Makanan", 17_000, 8_000, 30, 8),
        ("AT-001", "Air Mineral 600ml", "Minuman", 5_000, 2_500, 60, 15),
        ("SN-001", "Keripik Singkong", "Camilan", 12_000, 6_000, 4, 5),
    ];

    for (sku, name, category, price, cost, stock, stock_alert) in catalog {
        Product::update_or_create(
            Product::sku.eq(sku),
            create!(Product {
                name,
                category,
                price,
                cost,
                stock,
                stock_alert,
                ..
            }),
        )
        .await?;
    }

    Ok(())
}

type ModifierSeed = (
    &'static str,
    bool,
    bool,
    &'static [(&'static str, i64)],
    &'static [&'static str],
);

async fn seed_modifier_groups() -> laravel::Result<()> {
    let groups: [ModifierSeed; 4] = [
        (
            "Ukuran",
            false,
            true,
            &[("Regular", 0), ("Large", 5_000)],
            &["KP-001", "KP-002", "KP-003"],
        ),
        (
            "Gula",
            false,
            false,
            &[("Normal", 0), ("Less Sugar", 0), ("Tanpa Gula", 0)],
            &["KP-001", "KP-003"],
        ),
        (
            "Tambahan Kopi",
            true,
            false,
            &[("Extra Shot", 6_000), ("Oat Milk", 7_000)],
            &["KP-001", "KP-002"],
        ),
        (
            "Topping",
            true,
            false,
            &[("Keju", 4_000), ("Saus Sambal", 0)],
            &["MK-002", "MK-003"],
        ),
    ];

    for (name, is_multiple, is_required, options, skus) in groups {
        let group = ModifierGroup::update_or_create(
            ModifierGroup::name.eq(name),
            create!(ModifierGroup {
                is_multiple,
                is_required,
                is_active: true,
                ..
            }),
        )
        .await?;

        for (index, (option_name, price)) in options.iter().enumerate() {
            Modifier::update_or_create(
                Modifier::modifier_group_id.eq(group.id) & Modifier::name.eq(*option_name),
                create!(Modifier {
                    price: *price,
                    is_active: true,
                    sort_order: index as i64,
                    ..
                }),
            )
            .await?;
        }

        let skus: Vec<&str> = skus.to_vec();
        let product_ids: Vec<u64> = Product::query()
            .filter(Product::sku.is_in(skus))
            .pluck(Product::id)
            .await?;
        group.products().attach_missing(&product_ids).await?;
    }

    Ok(())
}
