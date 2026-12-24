use app::models::{DiningTable, ReservationStatus, TableReservation, User};
use laravel::model::create;
use laravel::testing::prelude::*;
use laravel::time::{ToSpan, civil::date};

async fn table(number: &str, active: bool) -> laravel::Result<DiningTable> {
    create!(DiningTable {
        number,
        public_token: Some(DiningTable::new_token()),
        capacity: Some(4),
        is_active: active,
    })
    .await
}

fn booking_form(table: &DiningTable, date: &str, time: &str) -> Vec<(&'static str, String)> {
    vec![
        ("dining_table_id", table.id.to_string()),
        ("customer_name", "Budi".to_owned()),
        ("party_size", "2".to_owned()),
        ("reserved_date", date.to_owned()),
        ("reserved_time", time.to_owned()),
    ]
}

#[laravel::test]
async fn a_cashier_records_and_lists_reservations(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let table = table("5", true).await?;
    let today = laravel::time::today().to_string();

    let form = booking_form(&table, &today, "18:00");

    app.post("/reservations")
        .acting_as(&cashier)
        .form(form.clone())
        .await
        .assert_redirect_to(format!("/reservations?date={today}"))
        .assert_session_has("inertia.flash_data.success", "Reservasi Budi untuk Meja 5 dicatat.");

    let reservation = TableReservation::query().first_or_fail().await?;
    assert_eq!(reservation.status, ReservationStatus::Booked);
    assert_eq!(reservation.table_number, "5");
    assert_eq!(reservation.dining_table_id, Some(table.id));
    assert_eq!(reservation.reserved_time(), "18:00");
    assert_eq!(reservation.user_id, Some(cashier.id));

    app.get(format!("/reservations?date={today}"))
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .component("Reservations/Index")
        .equals("date", today.as_str())
        .equals("summary.total", 1)
        .equals("summary.booked", 1)
        .equals("summary.guests", 2)
        .first("reservations", |row| {
            row.equals("customer_name", "Budi")
                .equals("table_number", "5")
                .equals("reserved_time", "18:00")
                .equals("status", "booked")
                .equals("status_label", "Dipesan")
                .etc()
        })
        .first("tables", |row| {
            row.equals("number", "5").equals("label", "Meja 5").etc()
        });

    Ok(())
}

#[laravel::test]
async fn a_slot_conflict_is_rejected_but_other_tables_and_times_are_free(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let table_five = table("5", true).await?;
    let table_six = table("6", true).await?;
    let today = laravel::time::today().to_string();

    app.post("/reservations")
        .acting_as(&cashier)
        .form(booking_form(&table_five, &today, "18:00"))
        .await
        .assert_redirect_to(format!("/reservations?date={today}"));

    for time in ["18:00", "18:30", "19:29"] {
        let form = booking_form(&table_five, &today, time);

        app.post("/reservations")
            .acting_as(&cashier)
            .from("/reservations")
            .form(form.clone())
            .await
            .assert_redirect_back_with_errors(&["reserved_time"]);
    }

    for (table, time) in [(&table_five, "20:30"), (&table_six, "18:30")] {
        let form = booking_form(table, &today, time);

        app.post("/reservations")
            .acting_as(&cashier)
            .form(form.clone())
            .await
            .assert_redirect_to(format!("/reservations?date={today}"));
    }

    assert_eq!(TableReservation::query().count().await?, 3);

    Ok(())
}

#[laravel::test]
async fn a_reservation_can_only_be_edited_while_booked(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let table = table("5", true).await?;
    let today = laravel::time::today().to_string();

    let form = booking_form(&table, &today, "18:00");

    app.post("/reservations")
        .acting_as(&cashier)
        .form(form.clone())
        .await
        .assert_redirect_to(format!("/reservations?date={today}"));

    let reservation = TableReservation::query().first_or_fail().await?;

    let mut edited = booking_form(&table, &today, "19:00");
    edited[1] = ("customer_name", "Budi Santoso".to_owned());

    app.put(format!("/reservations/{}", reservation.id))
        .acting_as(&cashier)
        .form(edited.clone())
        .await
        .assert_redirect_to(format!("/reservations?date={today}"))
        .assert_session_has("inertia.flash_data.success", "Reservasi berhasil diperbarui.");

    let reservation = TableReservation::find_or_fail(reservation.id).await?;
    assert_eq!(reservation.customer_name, "Budi Santoso");
    assert_eq!(reservation.reserved_time(), "19:00");

    app.post(format!("/reservations/{}/seat", reservation.id))
        .acting_as(&cashier)
        .await
        .assert_redirect_to("/kasir?table=5&customer=Budi%20Santoso")
        .assert_session_has(
            "inertia.flash_data.success",
            "Reservasi Budi Santoso didudukkan di Meja 5. Buat pesanannya di layar kasir.",
        );

    let reservation = TableReservation::find_or_fail(reservation.id).await?;
    assert_eq!(reservation.status, ReservationStatus::Seated);
    assert!(reservation.seated_at.is_some());

    app.post(format!("/reservations/{}/seat", reservation.id))
        .acting_as(&cashier)
        .await
        .assert_redirect_to(format!("/reservations?date={today}"))
        .assert_session_has("inertia.flash_data.error", "Reservasi ini tidak bisa didudukkan.");

    app.put(format!("/reservations/{}", reservation.id))
        .acting_as(&cashier)
        .form(edited.clone())
        .await
        .assert_redirect_to(format!("/reservations?date={today}"))
        .assert_session_has(
            "inertia.flash_data.error",
            "Hanya reservasi berstatus Dipesan yang bisa diubah.",
        );

    app.post(format!("/reservations/{}/complete", reservation.id))
        .acting_as(&cashier)
        .await
        .assert_redirect_to(format!("/reservations?date={today}"))
        .assert_session_has("inertia.flash_data.success", "Reservasi selesai.");

    assert_eq!(
        TableReservation::find_or_fail(reservation.id).await?.status,
        ReservationStatus::Done
    );

    app.post(format!("/reservations/{}/complete", reservation.id))
        .acting_as(&cashier)
        .await
        .assert_redirect_to(format!("/reservations?date={today}"))
        .assert_session_has(
            "inertia.flash_data.error",
            "Hanya reservasi yang sudah duduk yang bisa diselesaikan.",
        );

    Ok(())
}

#[laravel::test]
async fn a_cancelled_reservation_cannot_be_seated_and_shows_in_the_summary(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let table = table("5", true).await?;
    let today = laravel::time::today().to_string();

    app.post("/reservations")
        .acting_as(&cashier)
        .form(booking_form(&table, &today, "18:00"))
        .await
        .assert_redirect_to(format!("/reservations?date={today}"));

    let reservation = TableReservation::query().first_or_fail().await?;

    app.post(format!("/reservations/{}/cancel", reservation.id))
        .acting_as(&cashier)
        .await
        .assert_redirect_to(format!("/reservations?date={today}"))
        .assert_session_has("inertia.flash_data.success", "Reservasi dibatalkan.");

    assert_eq!(
        TableReservation::find_or_fail(reservation.id).await?.status,
        ReservationStatus::Cancelled
    );

    app.post(format!("/reservations/{}/seat", reservation.id))
        .acting_as(&cashier)
        .await
        .assert_redirect_to(format!("/reservations?date={today}"))
        .assert_session_has("inertia.flash_data.error", "Reservasi ini tidak bisa didudukkan.");

    app.post(format!("/reservations/{}/cancel", reservation.id))
        .acting_as(&cashier)
        .await
        .assert_redirect_to(format!("/reservations?date={today}"))
        .assert_session_has(
            "inertia.flash_data.error",
            "Hanya reservasi berstatus Dipesan yang bisa dibatalkan.",
        );

    app.get(format!("/reservations?date={today}"))
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .equals("summary.cancelled", 1)
        .equals("summary.guests", 0);

    app.get(format!("/reservations?date={today}&status=booked"))
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .has_count("reservations", 0);

    Ok(())
}

#[laravel::test]
async fn reservation_input_is_validated(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let active = table("5", true).await?;
    let inactive = table("9", false).await?;
    let today = laravel::time::today().to_string();

    let mut bad_table = booking_form(&inactive, &today, "18:00");

    app.post("/reservations")
        .acting_as(&cashier)
        .from("/reservations")
        .form(bad_table.clone())
        .await
        .assert_redirect_back_with_errors(&["dining_table_id"]);

    bad_table = booking_form(&active, "24-12-2026", "18:00");

    app.post("/reservations")
        .acting_as(&cashier)
        .from("/reservations")
        .form(bad_table.clone())
        .await
        .assert_redirect_back_with_errors(&["reserved_date"]);

    bad_table = booking_form(&active, &today, "25:99");

    app.post("/reservations")
        .acting_as(&cashier)
        .from("/reservations")
        .form(bad_table.clone())
        .await
        .assert_redirect_back_with_errors(&["reserved_time"]);

    let mut bad_party = booking_form(&active, &today, "18:00");
    bad_party[2] = ("party_size", "0".to_owned());

    app.post("/reservations")
        .acting_as(&cashier)
        .from("/reservations")
        .form(bad_party.clone())
        .await
        .assert_redirect_back_with_errors(&["party_size"]);

    assert_eq!(TableReservation::query().count().await?, 0);

    let _ = date(2026, 12, 24);
    let _ = 1.hour();

    Ok(())
}

#[laravel::test]
async fn tomorrows_reservations_are_listed_on_their_own_date(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;
    let table = table("5", true).await?;
    let today = laravel::time::today().to_string();
    let tomorrow = (laravel::time::today() + 1.day()).to_string();

    app.post("/reservations")
        .acting_as(&cashier)
        .form(booking_form(&table, &tomorrow, "18:00"))
        .await
        .assert_redirect_to(format!("/reservations?date={tomorrow}"));

    app.get(format!("/reservations?date={today}"))
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .equals("summary.total", 0);

    app.get(format!("/reservations?date={tomorrow}"))
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .equals("summary.total", 1)
        .equals("reservations.0.reserved_date", tomorrow.as_str());

    Ok(())
}
