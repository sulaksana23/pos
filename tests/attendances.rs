use app::models::{Attendance, User};
use laravel::model::create;
use laravel::testing::prelude::*;
use laravel::time::Timestamp;
use serde_json::{Value, json};

fn at(time: &str) -> Timestamp {
    format!("2026-12-26T{time}Z").parse().unwrap()
}

#[laravel::test]
async fn staff_clock_in_and_out_and_admins_see_the_hours(app: Application) -> laravel::Result<()> {
    let ani = User::factory().create().await?;
    let budi = User::factory().create().await?;
    let admin = User::factory().admin().create().await?;

    app.travel_to(at("00:00:00"));
    app.post("/attendances")
        .acting_as(&ani)
        .await
        .assert_redirect_to("/attendances");
    app.post("/attendances").acting_as(&ani).await;
    assert_eq!(Attendance::query().count().await?, 1);

    let entry = Attendance::query().first_or_fail().await?;
    app.put(format!("/attendances/{}", entry.id))
        .acting_as(&budi)
        .await
        .assert_forbidden();

    app.travel_to(at("08:30:00"));
    app.put(format!("/attendances/{}", entry.id))
        .acting_as(&ani)
        .await
        .assert_redirect_to("/attendances");
    app.put(format!("/attendances/{}", entry.id))
        .acting_as(&ani)
        .await
        .assert_invalid(&["attendance"]);

    app.get("/attendances?from=2026-12-26&to=2026-12-26")
        .acting_as(&admin)
        .await
        .assert_inertia()
        .satisfies("summary", |rows: Vec<Value>| {
            rows.len() == 1 && rows[0]["minutes"] == 510 && rows[0]["count"] == 1
        });
    app.get("/attendances?from=2026-12-26&to=2026-12-26")
        .acting_as(&budi)
        .await
        .assert_inertia()
        .satisfies("entries", |rows: Vec<Value>| rows.is_empty());

    Ok(())
}

#[laravel::test]
async fn opening_a_shift_clocks_the_cashier_in(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;

    app.post("/shifts")
        .acting_as(&cashier)
        .json(json!({ "opening_cash": 50_000 }))
        .await;

    let entry = Attendance::query().first_or_fail().await?;
    assert_eq!(entry.user_id, cashier.id);
    assert!(entry.clock_out_at.is_none());

    Ok(())
}

#[laravel::test]
async fn the_database_refuses_a_second_running_attendance(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    app.post("/attendances").acting_as(&cashier).await;
    let running = Attendance::query().first_or_fail().await?;

    let second = create!(Attendance {
        branch_id: running.branch_id,
        user_id: cashier.id,
        clock_in_at: running.clock_in_at,
    })
    .await;
    assert!(second.is_err_and(|error| laravel::db::is_unique_violation(&error)));

    Ok(())
}

#[laravel::test]
async fn an_admin_clocks_out_someone_who_forgot_but_a_colleague_cannot(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let colleague = User::factory().create().await?;
    let admin = User::factory().admin().create().await?;
    app.post("/attendances").acting_as(&cashier).await;
    let running = Attendance::query().first_or_fail().await?;
    let url = format!("/attendances/{}", running.id);

    app.put(&url).acting_as(&colleague).await.assert_forbidden();
    app.put(&url).acting_as(&admin).await.assert_redirect();
    assert!(Attendance::find_or_fail(running.id).await?.clock_out_at.is_some());

    Ok(())
}
