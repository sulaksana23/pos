use laravel::console::{Console, command};
use laravel::time::civil::Date;

use crate::actions::daily_report;
use crate::config::pos::Pos;
use crate::support::clock::StoreClock;

/// Send today's sales, low stock and expiry summary to email and/or Telegram.
#[command("pos:daily-report")]
pub async fn send_daily_report(
    /// Day to report, as YYYY-MM-DD (defaults to today in shop time).
    #[arg(long)]
    date: Option<String>,
    console: &mut Console,
) -> laravel::Result<u8> {
    let date = match date {
        Some(text) => match text.parse::<Date>() {
            Ok(date) => date,
            Err(_) => {
                console.error(format!("Tanggal {text} tidak valid, pakai format YYYY-MM-DD."));
                return Ok(1);
            }
        },
        None => StoreClock::load().await?.today(),
    };

    let pos = laravel::config().section::<Pos>().clone();
    let reports = daily_report::compose(date).await?;
    let count = reports.len();
    let channels = daily_report::deliver(reports, &pos).await?;

    if channels == 0 {
        console.error("Isi POS_REPORT_EMAILS atau POS_TELEGRAM_BOT_TOKEN dan POS_TELEGRAM_CHAT_ID di .env.");
        return Ok(1);
    }

    console.info(format!("Laporan {date} untuk {count} cabang terkirim."));

    Ok(0)
}
