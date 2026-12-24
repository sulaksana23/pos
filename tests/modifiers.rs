use app::models::{Modifier, ModifierGroup, Product, Transaction, User};
use laravel::model::create;
use laravel::model::update;
use laravel::testing::prelude::*;
use serde_json::json;

async fn product() -> laravel::Result<Product> {
    create!(Product {
        sku: "KP-001",
        name: "Kopi Susu",
        price: 18_000,
        cost: 9_000,
        stock: 20,
        stock_alert: 2,
    })
    .await
}

async fn group(name: &str, is_multiple: bool, is_required: bool) -> laravel::Result<ModifierGroup> {
    create!(ModifierGroup {
        name,
        is_multiple,
        is_required,
        is_active: true,
    })
    .await
}

async fn option(group: &ModifierGroup, name: &str, price: i64) -> laravel::Result<Modifier> {
    create!(Modifier {
        modifier_group_id: group.id,
        name,
        price,
        is_active: true,
    })
    .await
}

#[laravel::test]
async fn a_sale_prices_modifiers_and_stores_a_snapshot(app: Application) -> laravel::Result<()> {
    let coffee = product().await?;
    let size = group("Ukuran", false, true).await?;
    option(&size, "Regular", 0).await?;
    let large = option(&size, "Large", 5_000).await?;
    size.products().attach(&coffee).await?;

    let cashier = User::factory().create().await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1, "modifier_ids": [large.id] }],
            "cash": 30_000,
        }))
        .await
        .assert_ok()
        .assert_json(json!({
            "subtotal": 23_000,
            "total": 23_000,
            "items": [{ "name": "Kopi Susu", "price": 23_000, "modifiers": "Large (+Rp 5.000)" }],
        }));

    let transaction = Transaction::query().with(Transaction::items).first_or_fail().await?;
    let item = &transaction.items[0];
    assert_eq!(item.price, 23_000);

    let snapshot = item.modifiers.as_ref().expect("modifier snapshot stored");
    assert_eq!(snapshot.len(), 1);
    assert_eq!(snapshot[0].id, large.id);
    assert_eq!(snapshot[0].group, "Ukuran");
    assert_eq!(snapshot[0].name, "Large");
    assert_eq!(snapshot[0].price, 5_000);

    Ok(())
}

#[laravel::test]
async fn the_same_product_with_different_modifiers_stays_on_separate_lines(app: Application) -> laravel::Result<()> {
    let coffee = product().await?;
    let size = group("Ukuran", false, false).await?;
    let large = option(&size, "Large", 5_000).await?;
    size.products().attach(&coffee).await?;

    let cashier = User::factory().create().await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [
                { "product_id": coffee.id, "qty": 1 },
                { "product_id": coffee.id, "qty": 1, "modifier_ids": [large.id] },
            ],
            "cash": 50_000,
        }))
        .await
        .assert_ok()
        .assert_json_count_at("items", 2)
        .assert_json_path("subtotal", 41_000);

    Ok(())
}

#[laravel::test]
async fn a_required_group_must_be_chosen(app: Application) -> laravel::Result<()> {
    let coffee = product().await?;
    let size = group("Ukuran", false, true).await?;
    option(&size, "Regular", 0).await?;
    size.products().attach(&coffee).await?;
    let cashier = User::factory().create().await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({ "items": [{ "product_id": coffee.id, "qty": 1 }], "cash": 30_000 }))
        .await
        .assert_invalid(&["items"]);

    assert_eq!(Transaction::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn a_single_choice_group_rejects_two_options(app: Application) -> laravel::Result<()> {
    let coffee = product().await?;
    let size = group("Ukuran", false, false).await?;
    let regular = option(&size, "Regular", 0).await?;
    let large = option(&size, "Large", 5_000).await?;
    size.products().attach(&coffee).await?;
    let cashier = User::factory().create().await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1, "modifier_ids": [regular.id, large.id] }],
            "cash": 30_000,
        }))
        .await
        .assert_invalid(&["items"]);

    Ok(())
}

#[laravel::test]
async fn an_option_from_another_product_or_an_inactive_one_is_rejected(app: Application) -> laravel::Result<()> {
    let coffee = product().await?;
    let other_product = create!(Product {
        sku: "MK-001",
        name: "Roti",
        price: 10_000,
        stock: 5,
    })
    .await?;
    let size = group("Ukuran", false, false).await?;
    let large = option(&size, "Large", 5_000).await?;
    let hidden = option(&size, "Rahasia", 1_000).await?;
    update!(Modifier::query().filter(Modifier::id.eq(hidden.id)) { is_active: false }).await?;
    size.products().attach(&other_product).await?;

    let cashier = User::factory().create().await?;

    for id in [large.id, hidden.id] {
        app.post("/kasir")
            .acting_as(&cashier)
            .json(json!({
                "items": [{ "product_id": coffee.id, "qty": 1, "modifier_ids": [id] }],
                "cash": 30_000,
            }))
            .await
            .assert_invalid(&["items"]);
    }

    Ok(())
}

#[laravel::test]
async fn the_kasir_screen_exposes_modifier_groups(app: Application) -> laravel::Result<()> {
    let coffee = product().await?;
    let size = group("Ukuran", false, true).await?;
    option(&size, "Large", 5_000).await?;
    size.products().attach(&coffee).await?;
    let cashier = User::factory().create().await?;

    app.get("/kasir")
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .component("Kasir")
        .first("products", |product| {
            product
                .equals("name", "Kopi Susu")
                .first("modifier_groups", |group| {
                    group
                        .equals("name", "Ukuran")
                        .equals("is_required", true)
                        .equals("is_multiple", false)
                        .first("options", |option| {
                            option.equals("name", "Large").equals("price", 5_000).etc()
                        })
                        .etc()
                })
                .etc()
        });

    Ok(())
}

#[laravel::test]
async fn an_admin_can_create_and_update_a_group_with_options_and_products(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let coffee = product().await?;

    app.post("/modifier-groups")
        .acting_as(&admin)
        .json(json!({
            "name": "Ukuran",
            "is_multiple": false,
            "is_required": true,
            "is_active": true,
            "options": [
                { "name": "Regular", "price": 0, "is_active": true },
                { "name": "Large", "price": 5_000, "is_active": true },
            ],
            "product_ids": [coffee.id],
        }))
        .await
        .assert_redirect_to("/modifier-groups");

    let group = ModifierGroup::query().first_or_fail().await?;
    assert_eq!(group.name, "Ukuran");
    assert!(group.is_required);
    assert_eq!(group.modifiers().count().await?, 2);
    assert_eq!(group.products().count().await?, 1);

    let options: Vec<Modifier> = group.modifiers().order_by(Modifier::sort_order).get().await?;
    let large = options.iter().find(|option| option.name == "Large").unwrap();

    app.put(format!("/modifier-groups/{}", group.id))
        .acting_as(&admin)
        .json(json!({
            "name": "Ukuran Minuman",
            "is_multiple": false,
            "is_required": true,
            "is_active": true,
            "options": [
                { "id": large.id, "name": "Large", "price": 6_000, "is_active": true },
                { "name": "Extra Large", "price": 8_000, "is_active": true },
            ],
            "product_ids": [],
        }))
        .await
        .assert_redirect_to("/modifier-groups");

    let group = ModifierGroup::find_or_fail(group.id).await?;
    assert_eq!(group.name, "Ukuran Minuman");

    let options: Vec<Modifier> = group.modifiers().order_by(Modifier::sort_order).get().await?;
    assert_eq!(options.len(), 2);
    assert_eq!(options[0].name, "Large");
    assert_eq!(options[0].price, 6_000);
    assert_eq!(options[1].name, "Extra Large");
    assert_eq!(group.products().count().await?, 0);

    app.get("/modifier-groups")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("ModifierGroups/Index")
        .first("groups", |row| {
            row.equals("name", "Ukuran Minuman").equals("products_count", 0).etc()
        });

    app.get(format!("/modifier-groups/{}/edit", group.id))
        .acting_as(&admin)
        .await
        .assert_inertia()
        .component("ModifierGroups/Edit")
        .has("selectedProductIds");

    Ok(())
}

#[laravel::test]
async fn duplicate_option_names_are_rejected(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;

    app.post("/modifier-groups")
        .acting_as(&admin)
        .json(json!({
            "name": "Ukuran",
            "options": [
                { "name": "Large", "price": 5_000, "is_active": true },
                { "name": "large", "price": 6_000, "is_active": true },
            ],
        }))
        .await
        .assert_invalid(&["options"]);

    assert_eq!(ModifierGroup::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn a_cashier_cannot_manage_modifier_groups(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;

    app.get("/modifier-groups").acting_as(&cashier).await.assert_forbidden();
    app.get("/modifier-groups/create")
        .acting_as(&cashier)
        .await
        .assert_forbidden();
    app.post("/modifier-groups")
        .acting_as(&cashier)
        .json(json!({ "name": "X", "options": [{ "name": "A" }] }))
        .await
        .assert_forbidden();

    Ok(())
}
