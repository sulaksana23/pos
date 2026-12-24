use laravel::db::seeder;
use laravel::model::create;

use crate::models::{Category, Product, Role, User};

/// Keeps the demo accounts and sample catalog in place, so seeding twice is safe.
#[seeder(default, without_events)]
pub async fn database() -> laravel::Result<()> {
    User::update_or_create(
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
    seed_products().await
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
