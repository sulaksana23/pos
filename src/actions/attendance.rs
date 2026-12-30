//! Clocking in and out. Opening a cashier shift clocks the cashier in as well.

use laravel::db;
use laravel::model::{create, update};
use laravel::validation::invalid;

use crate::models::{Attendance, Branch, User};

/// The user's attendance still running, at any branch.
pub async fn open_of(user_id: u64) -> laravel::Result<Option<Attendance>> {
    Attendance::query()
        .filter(Attendance::user_id.eq(user_id) & Attendance::clock_out_at.is_null())
        .first()
        .await
}

/// Clocks the user in at the current branch, unless they already are.
pub async fn clock_in(user: &User) -> laravel::Result<Attendance> {
    if let Some(open) = open_of(user.id).await? {
        return Ok(open);
    }

    let created = db::transaction(async |_| {
        create!(Attendance {
            branch_id: Branch::current_id(),
            user_id: user.id,
            clock_in_at: laravel::now().timestamp(),
        })
        .await
    })
    .await;

    match created {
        // Clocked in twice at the same moment: the first one counts.
        Err(error) if db::is_unique_violation(&error) => open_of(user.id).await?.ok_or(error),
        created => created,
    }
}

pub async fn clock_out(attendance: &Attendance) -> laravel::Result<()> {
    if attendance.clock_out_at.is_some() {
        invalid!(attendance => "Anda sudah absen pulang.");
    }

    update!(Attendance::query().filter(Attendance::id.eq(attendance.id) & Attendance::clock_out_at.is_null()) {
        clock_out_at: Some(laravel::now().timestamp()),
    })
    .await?;

    Ok(())
}
