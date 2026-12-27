use app::actions::daily_report::DailyReport;
use app::models::Product;
use laravel::http::client;
use laravel::mail;
use laravel::model::create;
use laravel::testing::prelude::*;

fn app_with_reports() -> Application {
    app::testing::configure()
        .with_env("POS_REPORT_EMAILS", "owner@toko.test, partner@toko.test")
        .with_env("POS_TELEGRAM_BOT_TOKEN", "123:abc")
        .with_env("POS_TELEGRAM_CHAT_ID", "42")
        .create()
}

#[laravel::test(app = app_with_reports)]
async fn the_daily_report_goes_to_email_and_telegram(app: Application) -> laravel::Result<()> {
    let mail = mail::fake();
    let http = client::fake();
    create!(Product {
        sku: "GL-001",
        name: "Gula",
        price: 17_000,
        cost: 15_000,
        stock: 1,
        stock_alert: 5,
    })
    .await?;

    app.command("pos:daily-report").await.assert_successful();

    mail.assert_sent_to::<DailyReport>("owner@toko.test");
    mail.assert_sent_where::<DailyReport>(|report| {
        report.mailable().body.contains("Omzet: Rp 0") && report.mailable().body.contains("- Gula (sisa 1)")
    });
    http.assert_sent(|request| {
        request.url() == "https://api.telegram.org/bot123:abc/sendMessage" && request.data()["chat_id"] == "42"
    });

    Ok(())
}

#[laravel::test]
async fn the_daily_report_needs_somewhere_to_go(app: Application) -> laravel::Result<()> {
    let mail = mail::fake();

    app.command("pos:daily-report").await.assert_failed();
    mail.assert_nothing_sent();

    Ok(())
}
