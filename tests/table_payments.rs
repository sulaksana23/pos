use std::sync::{Arc, Mutex};

use app::actions::qris;
use app::models::{
    ActivityLog, Customer, DiningTable, KitchenTicket, OpenBill, Product, QrisCharge, QrisStatus, Setting, Transaction,
    User,
};
use laravel::http::client::{self, HttpFake, Request};
use laravel::model::{create, update};
use laravel::testing::prelude::*;
use serde_json::{Value, json};

const KEY: &str = "SB-Mid-server-test";

fn app_with_midtrans() -> Application {
    app::testing::configure()
        .with_env("POS_MIDTRANS_SERVER_KEY", KEY)
        .create()
}

/// A table with two coffees ordered, and what Midtrans says about its codes.
struct Shop {
    app: Application,
    token: String,
    coffee: Product,
    midtrans: Arc<Mutex<&'static str>>,
    _http: HttpFake,
}

impl Shop {
    async fn open(app: Application) -> laravel::Result<Self> {
        let midtrans = Arc::new(Mutex::new("pending"));
        let status = Arc::clone(&midtrans);
        let http = client::fake()
            .with("*/v2/charge", json!({ "qr_string": "00020101021226" }))
            .with(
                "*",
                move |_: &Request| json!({ "transaction_status": *status.lock().unwrap() }),
            );
        Setting::set("default_tax_rate", "10").await?;
        let table = create!(DiningTable {
            number: "5",
            public_token: Some(DiningTable::new_token()),
            is_active: true,
        })
        .await?;
        let coffee = create!(Product {
            sku: "KP-1",
            name: "Kopi",
            price: 10_000,
            cost: 4_000,
            stock: 10,
        })
        .await?;
        let shop = Self {
            app,
            token: table.public_token.unwrap(),
            coffee,
            midtrans,
            _http: http,
        };
        shop.order(2).await;

        Ok(shop)
    }

    fn midtrans_says(&self, status: &'static str) {
        *self.midtrans.lock().unwrap() = status;
    }

    async fn order(&self, qty: i64) {
        self.app
            .post(format!("/order/{}", self.token))
            .json(json!({ "items": [{ "product_id": self.coffee.id, "qty": qty }] }))
            .await
            .assert_ok();
    }

    async fn pay(&self) -> laravel::Result<QrisCharge> {
        self.app
            .post(format!("/order/{}/pay", self.token))
            .json(json!({}))
            .await
            .assert_ok()
            .assert_json_path("open_bill.payment.status", "pending");

        QrisCharge::query()
            .order_by(QrisCharge::id.desc())
            .first_or_fail()
            .await
    }

    async fn status(&self) -> Value {
        self.app.get(format!("/order/{}/status", self.token)).await.json()
    }

    async fn notify(&self, charge: &QrisCharge) {
        let gross = format!("{}.00", charge.amount);
        self.app
            .post("/api/midtrans/notification")
            .json(json!({
                "order_id": charge.order_id,
                "status_code": "200",
                "gross_amount": gross,
                "transaction_status": "settlement",
                "signature_key": qris::signature(&charge.order_id, "200", &gross, KEY),
            }))
            .await
            .assert_ok();
    }

    fn sale(&self, bill: &OpenBill, extra: Value) -> Value {
        let mut sale = json!({
            "open_bill_id": bill.id,
            "tax_rate": 10,
            "items": [{ "product_id": self.coffee.id, "qty": 2 }],
        });
        sale.as_object_mut().unwrap().extend(extra.as_object().unwrap().clone());

        sale
    }
}

#[laravel::test(app = app_with_midtrans)]
async fn a_customer_pays_the_table_order_and_it_becomes_a_sale(app: Application) -> laravel::Result<()> {
    let shop = Shop::open(app).await?;
    let charge = shop.pay().await?;
    assert_eq!(charge.amount, 22_000);
    assert_eq!(Transaction::query().count().await?, 0);
    assert_eq!(Product::find_or_fail(shop.coffee.id).await?.stock, 10);

    // Asking again shows the same code.
    assert_eq!(shop.pay().await?.id, charge.id);
    assert_eq!(shop.status().await["open_bill"]["payment"]["status"], "pending");

    shop.midtrans_says("settlement");
    // Asked a moment ago, so Midtrans is left alone.
    assert_eq!(Transaction::query().count().await?, 0);
    shop.app.travel(5.seconds());
    assert_eq!(shop.status().await, json!({ "open_bill": null, "paid": true }));

    let sale = Transaction::query().first_or_fail().await?;
    let seller = User::find_or_fail(sale.user_id).await?;
    assert_eq!((sale.total, sale.table_number.as_deref()), (22_000, Some("5")));
    assert_eq!((seller.name.as_str(), seller.active), ("Pesanan QR", false));
    assert_eq!(QrisCharge::find_or_fail(charge.id).await?.transaction_id, Some(sale.id));
    assert_eq!(
        KitchenTicket::query().first_or_fail().await?.transaction_id,
        Some(sale.id)
    );
    assert_eq!(Product::find_or_fail(shop.coffee.id).await?.stock, 8);

    // The notification that follows doesn't sell it again.
    shop.notify(&charge).await;
    assert_eq!(Transaction::query().count().await?, 1);

    Ok(())
}

#[laravel::test(app = app_with_midtrans)]
async fn the_notification_alone_is_enough(app: Application) -> laravel::Result<()> {
    let shop = Shop::open(app).await?;
    let charge = shop.pay().await?;
    shop.notify(&charge).await;

    assert_eq!(Transaction::query().count().await?, 1);
    assert_eq!(OpenBill::query().count().await?, 0);

    Ok(())
}

#[laravel::test(app = app_with_midtrans)]
async fn adding_items_replaces_the_code(app: Application) -> laravel::Result<()> {
    let shop = Shop::open(app).await?;
    let first = shop.pay().await?;
    shop.order(1).await;
    let second = shop.pay().await?;

    assert_eq!(QrisCharge::find_or_fail(first.id).await?.status, QrisStatus::Failed);
    assert_eq!(second.amount, 33_000);

    Ok(())
}

#[laravel::test(app = app_with_midtrans)]
async fn money_that_no_longer_fits_is_finished_by_the_cashier(app: Application) -> laravel::Result<()> {
    let shop = Shop::open(app).await?;
    let charge = shop.pay().await?;
    update!(Product::query().filter(Product::id.eq(shop.coffee.id)) { price: 15_000 }).await?;
    shop.notify(&charge).await;

    assert_eq!(Transaction::query().count().await?, 0);
    assert_eq!(shop.status().await["open_bill"]["payment"]["status"], "paid");
    for action in ["pay", "cancel"] {
        shop.app
            .post(format!("/order/{}/{action}", shop.token))
            .json(json!({}))
            .await
            .assert_invalid(&["payment"]);
    }

    let cashier = User::factory().create().await?;
    let bill = OpenBill::query().first_or_fail().await?;
    shop.app
        .get("/kasir")
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .equals("openBills.0.qris_paid", json!({ "id": charge.id, "amount": 22_000 }));
    shop.app
        .post("/kasir")
        .acting_as(&cashier)
        .json(shop.sale(&bill, json!({ "cash": 50_000 })))
        .await
        .assert_invalid(&["payment"]);
    shop.app
        .post("/kasir")
        .acting_as(&cashier)
        .json(shop.sale(
            &bill,
            json!({ "payments": [
                { "method": "qris", "amount": 22_000, "qris_charge_id": charge.id },
                { "method": "cash", "amount": 11_000 },
            ] }),
        ))
        .await
        .assert_ok()
        .assert_json_path("total", 33_000);
    assert_eq!(OpenBill::query().count().await?, 0);

    Ok(())
}

#[laravel::test(app = app_with_midtrans)]
async fn the_cashier_cannot_charge_an_order_the_customer_just_paid(app: Application) -> laravel::Result<()> {
    let shop = Shop::open(app).await?;
    let charge = shop.pay().await?;
    shop.midtrans_says("settlement");
    let bill = OpenBill::query().first_or_fail().await?;

    shop.app
        .post("/kasir")
        .acting_as(&User::factory().create().await?)
        .json(shop.sale(&bill, json!({ "cash": 50_000 })))
        .await
        .assert_invalid(&["payment"]);

    let sale = Transaction::query().first_or_fail().await?;
    assert_eq!(QrisCharge::find_or_fail(charge.id).await?.transaction_id, Some(sale.id));
    assert_eq!(Transaction::query().count().await?, 1);

    Ok(())
}

#[laravel::test(app = app_with_midtrans)]
async fn paying_at_the_cashier_closes_the_code_and_late_money_is_reported(app: Application) -> laravel::Result<()> {
    let shop = Shop::open(app).await?;
    let charge = shop.pay().await?;
    let bill = OpenBill::query().first_or_fail().await?;
    shop.app
        .post("/kasir")
        .acting_as(&User::factory().create().await?)
        .json(shop.sale(&bill, json!({ "cash": 50_000 })))
        .await
        .assert_ok();
    assert_eq!(QrisCharge::find_or_fail(charge.id).await?.status, QrisStatus::Failed);

    shop.notify(&charge).await;
    shop.notify(&charge).await;
    assert_eq!(Transaction::query().count().await?, 1);
    assert_eq!(
        ActivityLog::query()
            .filter(ActivityLog::action.eq("qris.unmatched"))
            .count()
            .await?,
        1
    );

    Ok(())
}

#[laravel::test(app = app_with_midtrans)]
async fn deleting_a_paid_order_notes_the_refund(app: Application) -> laravel::Result<()> {
    let shop = Shop::open(app).await?;
    let charge = shop.pay().await?;
    update!(Product::query().filter(Product::id.eq(shop.coffee.id)) { price: 15_000 }).await?;
    shop.notify(&charge).await;
    let bill = OpenBill::query().first_or_fail().await?;

    shop.app
        .delete(format!("/open-bills/{}", bill.id))
        .acting_as(&User::factory().create().await?)
        .await
        .assert_ok();

    let log = ActivityLog::query()
        .filter(ActivityLog::action.eq("open_bill.delete"))
        .first_or_fail()
        .await?;
    assert!(log.description.contains("Rp 22.000"), "{}", log.description);

    Ok(())
}

#[laravel::test(app = app_with_midtrans)]
async fn an_unreachable_midtrans_keeps_the_table_page_working(app: Application) -> laravel::Result<()> {
    let shop = Shop::open(app).await?;
    shop.pay().await?;
    drop(shop._http);
    let _http = client::fake().with("*", client::failed_connection());

    shop.app.travel(5.seconds());
    shop.app
        .get(format!("/order/{}/status", shop.token))
        .await
        .assert_ok()
        .assert_json_path("open_bill.payment.status", "pending");

    Ok(())
}

#[laravel::test(app = app_with_midtrans)]
async fn the_table_page_hides_member_details(app: Application) -> laravel::Result<()> {
    let shop = Shop::open(app).await?;
    let member = create!(Customer {
        name: "Budi",
        phone: Some("0812999888"),
    })
    .await?;
    update!(OpenBill::query() { customer_id: Some(member.id) }).await?;

    let page = shop.app.get(format!("/order/{}", shop.token)).await;
    page.assert_dont_see("0812999888");
    page.assert_inertia()
        .equals("payUrl", format!("/order/{}/pay", shop.token));

    Ok(())
}

#[laravel::test]
async fn without_a_server_key_the_table_page_offers_no_payment(app: Application) -> laravel::Result<()> {
    let shop = Shop::open(app).await?;

    shop.app
        .get(format!("/order/{}", shop.token))
        .await
        .assert_inertia()
        .equals("payUrl", Value::Null);
    shop.app
        .post(format!("/order/{}/pay", shop.token))
        .json(json!({}))
        .await
        .assert_invalid(&["payment"]);

    Ok(())
}
