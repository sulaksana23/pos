mod backup;
mod inspire;

use laravel::config::Config;
use laravel::schedule::{self, Schedule};

use crate::config::pos::Pos;

#[schedule::tasks]
fn schedule(schedule: &mut Schedule, config: &Config) {
    schedule.command("inspire").hourly();

    let pos = config.section::<Pos>();
    schedule.command("pos:backup").daily_at(&pos.backup_time);
}
