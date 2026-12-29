use laravel::model::{BelongsTo, model};
use laravel::time::Timestamp;

use crate::models::User;

/// One stretch of work: clocked in at a branch, and out again.
#[model]
pub struct Attendance {
    pub id: u64,
    pub branch_id: u64,
    pub user_id: u64,
    pub clock_in_at: Timestamp,
    pub clock_out_at: Option<Timestamp>,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to]
    pub user: BelongsTo<User>,
}

impl Attendance {
    /// Minutes worked, up to `now` while still clocked in.
    pub fn minutes(&self, now: Timestamp) -> i64 {
        let end = self.clock_out_at.unwrap_or(now);

        (end.as_second() - self.clock_in_at.as_second()).max(0) / 60
    }
}
