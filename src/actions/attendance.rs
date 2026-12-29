//! Clocking in and out. Opening a cashier shift clocks the cashier in as well.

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

    create!(Attendance {
        branch_id: Branch::current_id(),
        user_id: user.id,
        clock_in_at: laravel::now().timestamp(),
    })
    .await
}

pub async fn clock_out(attendance: &Attendance) -> laravel::Result<()> {
    if attendance.clock_out_at.is_some() {
        invalid!(attendance => "Anda sudah absen pulang.");
    }

    update!(Attendance::query().filter(Attendance::id.eq(attendance.id)) {
        clock_out_at: Some(laravel::now().timestamp()),
    })
    .await?;

    Ok(())
}
