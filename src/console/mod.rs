mod backup;
mod daily_report;
mod inspire;

use laravel::config::Config;
use laravel::schedule::{self, Schedule};

use crate::config::pos::Pos;
use crate::support::clock::StoreClock;

#[schedule::tasks]
fn schedule(schedule: &mut Schedule, config: &Config) {
    schedule.command("inspire").hourly();
    schedule.command("auth:prune-tokens").daily();

    let pos = config.section::<Pos>();
    let backup_time = format!("{:0>5}", pos.backup_time.trim());

    // The scheduler runs in UTC, so the shop's own clock decides when the backup is due...
    schedule.command("pos:backup").every_minute().when(move || {
        let backup_time = backup_time.clone();

        async move {
            let clock = StoreClock::load().await?;

            Ok::<_, laravel::Error>(clock.time(laravel::now().timestamp()) == backup_time)
        }
    });

    let report_time = format!("{:0>5}", pos.report_time.trim());
    let wants_report = pos.report_emails.is_some() || pos.telegram_bot_token.is_some();

    schedule.command("pos:daily-report").every_minute().when(move || {
        let report_time = report_time.clone();

        async move {
            let clock = StoreClock::load().await?;

            Ok::<_, laravel::Error>(wants_report && clock.time(laravel::now().timestamp()) == report_time)
        }
    });
}
