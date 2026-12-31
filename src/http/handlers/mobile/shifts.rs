use laravel::prelude::*;
use laravel::validation::ValidRequest;
use serde_json::{Value, json};

use crate::actions::drawer;
use crate::http::handlers::shifts::{self, CloseShiftForm, OpenShiftForm};
use crate::models::{CashierShift, User};
use crate::support::clock::StoreClock;

fn payload(shift: &CashierShift, clock: &StoreClock) -> Value {
    json!({
        "id": shift.id,
        "opened_at": clock.stamp(shift.opened_at),
        "opening_cash": shift.opening_cash,
    })
}

/// The cashier's open shift. The expected cash is left out, so the drawer is counted blind.
pub async fn show(Authenticated(user): Authenticated<User>) -> laravel::Result<Json<Value>> {
    let clock = StoreClock::load().await?;
    let shift = drawer::open_shift_of(user.id).await?;

    Ok(Json(json!({ "shift": shift.map(|shift| payload(&shift, &clock)) })))
}

pub async fn store(
    Authenticated(user): Authenticated<User>,
    Valid(form): Valid<OpenShiftForm>,
) -> laravel::Result<Json<Value>> {
    let shift = shifts::open(&user, form.opening_cash).await?;

    Ok(Json(json!({ "shift": payload(&shift, &StoreClock::load().await?) })))
}

pub async fn close(
    Authenticated(user): Authenticated<User>,
    shift: CashierShift,
    input: ValidRequest<CloseShiftForm>,
) -> laravel::Result<Json<Value>> {
    let (form, request) = input.into_parts();
    let difference = shifts::settle(&user, &shift, &form, &request.ip().to_string()).await?;

    Ok(Json(json!({ "difference": difference })))
}
