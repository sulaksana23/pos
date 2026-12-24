use app::models::{Customer, Product, Setting, Transaction, User, Voucher, VoucherType};
use laravel::model::create;
use laravel::model::update;
use laravel::testing::prelude::*;
use serde_json::json;

async fn product(price: i64) -> laravel::Result<Product> {
    create!(Product {
        sku: "KP-001",
        name: "Kopi Susu",
        price,
        cost: 10_000,
        stock: 50,
        stock_alert: 2,
    })
    .await
}

async fn voucher(code: &str, voucher_type: VoucherType, value: i64) -> laravel::Result<Voucher> {
    create!(Voucher {
        code,
        name: "Promo",
        voucher_type,
        value,
        is_active: true,
    })
    .await
}

#[laravel::test]
async fn a_nominal_voucher_reduces_the_total_and_counts_usage(app: Application) -> laravel::Result<()> {
    let promo = voucher("HEMAT10", VoucherType::Nominal, 10_000).await?;
    let coffee = product(50_000).await?;
    let cashier = User::factory().create().await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "cash": 50_000,
            "voucher_code": "hemat10",
        }))
        .await
        .assert_ok()
        .assert_json(json!({
            "total": 40_000,
            "discount": 10_000,
            "voucher_code": "HEMAT10",
            "voucher_discount": 10_000,
        }));

    let transaction = Transaction::query().first_or_fail().await?;
    assert_eq!(transaction.voucher_id, Some(promo.id));
    assert_eq!(Voucher::find_or_fail(promo.id).await?.used_count, 1);

    Ok(())
}

#[laravel::test]
async fn a_percent_voucher_respects_its_max_discount_and_is_applied_before_tax(
    app: Application,
) -> laravel::Result<()> {
    let promo = voucher("SETENGAH", VoucherType::Percent, 50).await?;
    let mut promo = promo;
    promo.max_discount = Some(15_000);
    update!(Voucher::query().filter(Voucher::id.eq(promo.id)) { max_discount: Some(15_000) }).await?;

    let coffee = product(50_000).await?;
    let cashier = User::factory().create().await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "cash": 50_000,
            "tax_rate": 10,
            "voucher_code": "SETENGAH",
        }))
        .await
        .assert_ok()
        .assert_json(json!({
            "total": 38_500,
            "discount": 15_000,
            "voucher_discount": 15_000,
            "tax": 3_500,
        }));

    Ok(())
}

#[laravel::test]
async fn voucher_rules_are_enforced(app: Application) -> laravel::Result<()> {
    let coffee = product(50_000).await?;
    let cashier = User::factory().create().await?;
    let inactive = voucher("MATI", VoucherType::Nominal, 5_000).await?;
    update!(Voucher::query().filter(Voucher::id.eq(inactive.id)) { is_active: false }).await?;
    let big = voucher("BESAR", VoucherType::Nominal, 5_000).await?;
    update!(Voucher::query().filter(Voucher::id.eq(big.id)) { min_spend: 60_000 }).await?;
    let expired = voucher("KADALUARSA", VoucherType::Nominal, 5_000).await?;
    let yesterday = laravel::time::today().yesterday()?;
    update!(Voucher::query().filter(Voucher::id.eq(expired.id)) { ends_at: Some(yesterday) }).await?;
    let limited = voucher("KUOTA", VoucherType::Nominal, 5_000).await?;
    update!(Voucher::query().filter(Voucher::id.eq(limited.id)) { usage_limit: Some(1), used_count: 1 }).await?;

    for code in ["MATI", "BESAR", "KADALUARSA", "KUOTA", "TIDAKADA"] {
        app.post("/kasir")
            .acting_as(&cashier)
            .json(json!({
                "items": [{ "product_id": coffee.id, "qty": 1 }],
                "cash": 50_000,
                "voucher_code": code,
            }))
            .await
            .assert_invalid(&["voucher_code"]);
    }

    assert_eq!(Transaction::query().count().await?, 0);

    Ok(())
}

#[laravel::test]
async fn a_voucher_and_points_can_be_combined(app: Application) -> laravel::Result<()> {
    Setting::set("loyalty_earn_per", "10000").await?;
    Setting::set("loyalty_point_value", "1000").await?;
    let customer = Customer::factory()
        .state(|customer, _| customer.points(10))
        .create()
        .await?;
    voucher("HEMAT10", VoucherType::Nominal, 10_000).await?;
    let coffee = product(50_000).await?;
    let cashier = User::factory().create().await?;

    app.post("/kasir")
        .acting_as(&cashier)
        .json(json!({
            "items": [{ "product_id": coffee.id, "qty": 1 }],
            "cash": 50_000,
            "customer_id": customer.id,
            "redeem_points": 5,
            "voucher_code": "HEMAT10",
        }))
        .await
        .assert_ok()
        .assert_json(json!({
            "total": 35_000,
            "discount": 15_000,
            "voucher_discount": 10_000,
            "points_discount": 5_000,
            "points_earned": 3,
        }));

    assert_eq!(Customer::find_or_fail(customer.id).await?.points, 10 - 5 + 3);

    Ok(())
}

#[laravel::test]
async fn the_check_endpoint_returns_the_discount_or_a_reason(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    voucher("HEMAT10", VoucherType::Nominal, 10_000).await?;
    let big = voucher("BESAR", VoucherType::Nominal, 5_000).await?;
    update!(Voucher::query().filter(Voucher::id.eq(big.id)) { min_spend: 100_000 }).await?;

    app.get("/vouchers/check?code=hemat10&spend=50000")
        .acting_as(&cashier)
        .await
        .assert_ok()
        .assert_json(json!({ "code": "HEMAT10", "discount": 10_000, "min_spend": 0 }));

    app.get("/vouchers/check?code=BESAR&spend=50000")
        .acting_as(&cashier)
        .await
        .assert_unprocessable()
        .assert_json_path("message", "Minimal belanja Rp 100.000 untuk voucher ini.");

    app.get("/vouchers/check?code=TIDAKADA&spend=50000")
        .acting_as(&cashier)
        .await
        .assert_unprocessable()
        .assert_json_path("message", "Kode voucher tidak ditemukan.");

    Ok(())
}

#[laravel::test]
async fn an_admin_manages_vouchers_and_a_cashier_cannot(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let cashier = User::factory().create().await?;

    app.post("/vouchers")
        .acting_as(&admin)
        .form([
            ("code", "promo50"),
            ("name", "Promo 50%"),
            ("type", "percent"),
            ("value", "50"),
            ("max_discount", "20000"),
            ("is_active", "1"),
        ])
        .await
        .assert_redirect_to("/vouchers");

    let promo = Voucher::query()
        .filter(Voucher::code.eq("PROMO50"))
        .first_or_fail()
        .await?;
    assert_eq!(promo.voucher_type, VoucherType::Percent);
    assert_eq!(promo.max_discount, Some(20_000));

    app.put(format!("/vouchers/{}", promo.id))
        .acting_as(&admin)
        .form([
            ("code", "PROMO50"),
            ("name", "Promo Separuh"),
            ("type", "percent"),
            ("value", "50"),
        ])
        .await
        .assert_redirect_to("/vouchers");

    let promo = Voucher::find_or_fail(promo.id).await?;
    assert_eq!(promo.name, "Promo Separuh");
    assert!(!promo.is_active);

    app.get("/vouchers").acting_as(&cashier).await.assert_forbidden();
    app.post("/vouchers")
        .acting_as(&cashier)
        .form([("code", "X"), ("name", "X"), ("type", "nominal"), ("value", "1")])
        .await
        .assert_forbidden();

    app.delete(format!("/vouchers/{}", promo.id))
        .acting_as(&admin)
        .await
        .assert_redirect_to("/vouchers");
    assert!(
        Voucher::query()
            .filter(Voucher::id.eq(promo.id))
            .first()
            .await?
            .is_none()
    );

    Ok(())
}

#[laravel::test]
async fn voucher_input_is_validated(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;

    app.post("/vouchers")
        .acting_as(&admin)
        .from("/vouchers")
        .form([
            ("code", "KODE SALAH!"),
            ("name", "X"),
            ("type", "nominal"),
            ("value", "1000"),
        ])
        .await
        .assert_redirect_back_with_errors(&["code"]);

    app.post("/vouchers")
        .acting_as(&admin)
        .from("/vouchers")
        .form([("code", "OK"), ("name", "X"), ("type", "percent"), ("value", "150")])
        .await
        .assert_redirect_back_with_errors(&["value"]);

    assert_eq!(Voucher::query().count().await?, 0);

    Ok(())
}
