use app::models::{
    KitchenTicketItem, Modifier, ModifierGroup, OpenBill, OpenBillItem, Product, ProductUnit, Transaction,
    TransactionItem, User,
};
use laravel::model::create;
use laravel::testing::prelude::*;
use serde_json::json;

async fn noodles() -> laravel::Result<Product> {
    create!(Product {
        sku: "MI-001",
        name: "Mi Instan",
        price: 3_500,
        cost: 2_800,
        stock: 100,
    })
    .await
}

#[laravel::test]
async fn admins_add_pack_sizes_that_cashiers_can_sell(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let cashier = User::factory().create().await?;
    let noodles = noodles().await?;

    app.post(format!("/products/{}/units", noodles.id))
        .acting_as(&cashier)
        .json(json!({ "name": "Dus", "qty": 40, "price": 130_000 }))
        .await
        .assert_forbidden();

    app.post(format!("/products/{}/units", noodles.id))
        .acting_as(&admin)
        .json(json!({ "name": "Dus", "qty": 40, "price": 130_000, "barcode": "8990001" }))
        .await
        .assert_redirect_to(format!("/products/{}/edit", noodles.id));

    app.post(format!("/products/{}/units", noodles.id))
        .acting_as(&admin)
        .json(json!({ "name": "Dus", "qty": 20, "price": 65_000 }))
        .await
        .assert_invalid(&["name"]);

    app.get("/kasir")
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .equals("products.0.units.0.name", "Dus")
        .equals("products.0.units.0.barcode", "8990001");

    Ok(())
}

#[laravel::test]
async fn a_box_sells_at_its_price_and_takes_its_size_from_stock(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let noodles = noodles().await?;
    let box_of_40 = create!(ProductUnit {
        product_id: noodles.id,
        name: "Dus",
        qty: 40,
        price: 130_000,
    })
    .await?;

    app.post("/kasir")
        .acting_as(&admin)
        .json(json!({
            "items": [
                { "product_id": noodles.id, "qty": 2, "unit_id": box_of_40.id },
                { "product_id": noodles.id, "qty": 3 },
            ],
            "cash": 300_000,
        }))
        .await
        .assert_ok()
        .assert_json_path("total", 270_500);

    assert_eq!(Product::query().first_or_fail().await?.stock, 17);

    let boxes = TransactionItem::query()
        .filter(TransactionItem::unit_qty.eq(40))
        .first_or_fail()
        .await?;
    assert_eq!(boxes.product_name, "Mi Instan (Dus)");
    assert_eq!(boxes.cost, 112_000);

    // Only 17 left: half a box short.
    app.post("/kasir")
        .acting_as(&admin)
        .json(json!({ "items": [{ "product_id": noodles.id, "qty": 1, "unit_id": box_of_40.id }], "cash": 200_000 }))
        .await
        .assert_invalid(&["items"]);

    let sale = Transaction::query().first_or_fail().await?;
    app.post(format!("/transactions/{}/returns", sale.id))
        .acting_as(&admin)
        .json(json!({ "reason": "Dus penyok", "items": { boxes.id.to_string(): 1 } }))
        .await
        .assert_redirect();

    assert_eq!(Product::query().first_or_fail().await?.stock, 57);

    Ok(())
}

#[laravel::test]
async fn a_unit_of_another_product_is_refused(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let noodles = noodles().await?;
    let other = create!(Product {
        sku: "GL-001",
        name: "Gula",
        price: 17_000,
        cost: 15_000,
        stock: 100,
    })
    .await?;
    let sack = create!(ProductUnit {
        product_id: other.id,
        name: "Karung",
        qty: 50,
        price: 800_000,
    })
    .await?;

    app.post("/kasir")
        .acting_as(&admin)
        .json(json!({ "items": [{ "product_id": noodles.id, "qty": 1, "unit_id": sack.id }], "cash": 900_000 }))
        .await
        .assert_invalid(&["items"]);

    Ok(())
}

async fn a_box_of(product: &Product) -> laravel::Result<ProductUnit> {
    create!(ProductUnit {
        product_id: product.id,
        name: "Dus",
        qty: 40,
        price: 130_000,
    })
    .await
}

#[laravel::test]
async fn a_box_waits_on_an_open_bill_until_it_is_paid(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let noodles = noodles().await?;
    let unit = a_box_of(&noodles).await?;
    let bill = |bill_id: Option<u64>, items: serde_json::Value| json!({ "open_bill_id": bill_id, "order_type": "takeaway", "items": items });

    // Three boxes are 120 of the 100 in stock.
    app.post("/open-bills")
        .acting_as(&admin)
        .json(bill(
            None,
            json!([{ "product_id": noodles.id, "qty": 3, "unit_id": unit.id }]),
        ))
        .await
        .assert_invalid(&["items"]);

    app.post("/open-bills")
        .acting_as(&admin)
        .json(bill(None, json!([{ "product_id": noodles.id, "qty": 2 }])))
        .await
        .assert_ok();
    let first = OpenBill::query().first_or_fail().await?;

    // Swapping two singles for two boxes has to reach the kitchen.
    app.post("/open-bills")
        .acting_as(&admin)
        .json(bill(
            Some(first.id),
            json!([{ "product_id": noodles.id, "qty": 2, "unit_id": unit.id }]),
        ))
        .await
        .assert_ok()
        .assert_json_path("open_bill.total", 260_000)
        .assert_json_path("open_bill.items.0.name", "Mi Instan (Dus)")
        .assert_json_path("open_bill.items.0.unit_id", unit.id)
        .assert_json_path("open_bill.items.0.unit_qty", 40);
    assert_eq!(
        KitchenTicketItem::query().first_or_fail().await?.product_name,
        "Mi Instan (Dus)"
    );

    app.delete(format!("/products/{}/units/{}", noodles.id, unit.id))
        .acting_as(&admin)
        .await
        .assert_redirect();
    assert!(ProductUnit::query().exists().await?);

    // A split box is still a box.
    let line = OpenBillItem::query().first_or_fail().await?;
    app.post(format!("/open-bills/{}/split", first.id))
        .acting_as(&admin)
        .json(json!({ "items": [{ "open_bill_item_id": line.id, "qty": 1 }] }))
        .await
        .assert_ok()
        .assert_json_path("split_bill.items.0.unit_id", unit.id)
        .assert_json_path("split_bill.items.0.unit_qty", 40);

    app.post("/kasir")
        .acting_as(&admin)
        .json(json!({
            "open_bill_id": first.id,
            "items": [{ "product_id": noodles.id, "qty": 1, "unit_id": unit.id }],
            "cash": 130_000,
        }))
        .await
        .assert_ok();
    assert_eq!(Product::query().first_or_fail().await?.stock, 60);

    Ok(())
}

#[laravel::test]
async fn merging_bills_keeps_boxes_apart_from_singles(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let noodles = noodles().await?;
    // Priced like a single, so only the unit tells the lines apart.
    let unit = create!(ProductUnit {
        product_id: noodles.id,
        name: "Pak",
        qty: 5,
        price: 3_500,
    })
    .await?;

    for unit_id in [None, Some(unit.id)] {
        app.post("/open-bills")
            .acting_as(&admin)
            .json(json!({
                "order_type": "takeaway",
                "items": [{ "product_id": noodles.id, "qty": 1, "unit_id": unit_id }],
            }))
            .await
            .assert_ok();
    }

    let bills = OpenBill::query().order_by(OpenBill::id).get().await?;
    app.post(format!("/open-bills/{}/merge", bills[0].id))
        .acting_as(&admin)
        .json(json!({ "source_bill_id": bills[1].id }))
        .await
        .assert_ok();
    assert_eq!(OpenBillItem::query().count().await?, 2);

    Ok(())
}

#[laravel::test]
async fn a_box_sells_without_the_options_a_single_requires(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let noodles = noodles().await?;
    let unit = a_box_of(&noodles).await?;
    let group = create!(ModifierGroup {
        name: "Rasa",
        is_required: true,
    })
    .await?;
    create!(Modifier {
        modifier_group_id: group.id,
        name: "Soto",
    })
    .await?;
    noodles.modifier_groups().attach(group.id).await?;

    let sell = |unit_id: Option<u64>| json!({ "items": [{ "product_id": noodles.id, "qty": 1, "unit_id": unit_id }], "cash": 200_000 });
    app.post("/kasir")
        .acting_as(&admin)
        .json(sell(None))
        .await
        .assert_invalid(&["items"]);
    app.post("/kasir")
        .acting_as(&admin)
        .json(sell(Some(unit.id)))
        .await
        .assert_ok();

    Ok(())
}

#[laravel::test]
async fn restocking_counts_the_pieces_in_boxes_sold(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let noodles = noodles().await?;
    let unit = a_box_of(&noodles).await?;
    Product::query()
        .update_values(laravel::db::values! { stock_alert: 5 })
        .await?;

    app.post("/kasir")
        .acting_as(&admin)
        .json(json!({
            "items": [
                { "product_id": noodles.id, "qty": 2, "unit_id": unit.id },
                { "product_id": noodles.id, "qty": 15 },
            ],
            "cash": 400_000,
        }))
        .await
        .assert_ok();

    // 95 pieces a month is 45 for two weeks, and 5 are left.
    app.get("/purchases/create")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .equals("suggestions.0.qty", 40);

    Ok(())
}
