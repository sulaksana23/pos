use std::collections::BTreeMap;

use laravel::inertia::{self, Page, props};
use laravel::prelude::*;
use laravel::time::civil::Date;
use serde_json::{Value, json};

use crate::actions::attendance;
use crate::models::{Attendance, Branch, User};
use crate::support::clock::StoreClock;

#[laravel::query]
pub struct AttendanceFilters {
    pub from: Option<Date>,
    pub to: Option<Date>,
}

/// Everyone clocks themselves in and out here; admins also see the branch's hours by person.
pub async fn index(
    Authenticated(user): Authenticated<User>,
    Query(filters): Query<AttendanceFilters>,
) -> laravel::Result<Page> {
    let clock = StoreClock::load().await?;
    let now = laravel::now().timestamp();
    let today = clock.today();
    let to = filters.to.unwrap_or(today);
    let from = filters.from.unwrap_or(to.first_of_month()).min(to);
    let (start, end) = clock.days(from, to)?;

    let mut rows = Attendance::query()
        .filter(Attendance::clock_in_at.ge(start) & Attendance::clock_in_at.lt(end))
        .with(Attendance::user)
        .order_by(Attendance::clock_in_at.desc());
    rows = if user.is_admin() {
        rows.filter(Attendance::branch_id.eq(Branch::current_id()))
    } else {
        rows.filter(Attendance::user_id.eq(user.id))
    };
    let rows = rows.get().await?;

    let mut people: BTreeMap<String, (usize, i64)> = BTreeMap::new();
    for row in &rows {
        let person = people.entry(row.user.name.clone()).or_default();
        person.0 += 1;
        person.1 += row.minutes(now);
    }

    let entries: Vec<Value> = rows
        .iter()
        .take(200)
        .map(|row| {
            json!({
                "id": row.id,
                "user": row.user.name,
                "clock_in_at": clock.stamp(row.clock_in_at),
                "clock_out_at": row.clock_out_at.map(|at| clock.stamp(at)),
                "minutes": row.minutes(now),
            })
        })
        .collect();
    let summary: Vec<Value> = people
        .into_iter()
        .map(|(name, (days, minutes))| json!({ "user": name, "count": days, "minutes": minutes }))
        .collect();
    let current = attendance::open_of(user.id).await?.map(
        |open| json!({ "id": open.id, "clock_in_at": clock.stamp(open.clock_in_at), "minutes": open.minutes(now) }),
    );

    Ok(inertia::render(
        "Attendances/Index",
        props! {
            current,
            entries,
            summary,
            isAdmin => user.is_admin(),
            filters => json!({ "from": from.to_string(), "to": to.to_string() }),
        },
    ))
}

pub async fn store(Authenticated(user): Authenticated<User>) -> laravel::Result<Redirect> {
    attendance::clock_in(&user).await?;
    inertia::flash("success", "Absen masuk tercatat. Selamat bekerja!")?;

    Ok(Redirect::to("/attendances"))
}

/// Clocks out. Only the person themselves, or an admin of the branch, can.
pub async fn update(Authenticated(user): Authenticated<User>, entry: Attendance) -> laravel::Result<Redirect> {
    if entry.user_id != user.id && !(user.is_admin() && entry.branch_id == Branch::current_id()) {
        laravel::abort!(403, "Absensi ini milik orang lain.");
    }

    attendance::clock_out(&entry).await?;
    inertia::flash("success", "Absen pulang tercatat. Terima kasih!")?;

    Ok(Redirect::to("/attendances"))
}
