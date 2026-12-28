use laravel::inertia::{self, Page, props};
use laravel::model::create;
use laravel::prelude::*;
use laravel::time::civil::Date;
use laravel::validation::{ValidRequest, invalid};
use serde_json::{Value, json};

use crate::actions::balance_sheet;
use crate::models::{ActivityLog, BalanceEntry, BalanceKind, Branch, User};
use crate::support::clock::StoreClock;
use crate::support::money;

pub async fn index() -> laravel::Result<Page> {
    let entries: Vec<Value> = BalanceEntry::query()
        .filter(BalanceEntry::branch_id.eq(Branch::current_id()))
        .order_by(BalanceEntry::date.desc())
        .order_by(BalanceEntry::id.desc())
        .get()
        .await?
        .iter()
        .map(|entry| {
            json!({
                "id": entry.id,
                "kind_label": entry.kind.label(),
                "name": entry.name,
                "amount": entry.amount,
                "date": entry.date.format("%d/%m/%Y").to_string(),
            })
        })
        .collect();
    let kinds: Vec<Value> = BalanceKind::CHOICES
        .iter()
        .map(|kind| json!({ "value": kind, "label": kind.label() }))
        .collect();

    Ok(inertia::render(
        "Reports/BalanceSheet",
        props! { sections => balance_sheet::build().await?, entries, kinds },
    ))
}

#[laravel::input]
#[validate(authenticated)]
pub struct BalanceEntryForm {
    #[validate(required)]
    pub kind: Option<BalanceKind>,
    #[validate(required, max_length(100))]
    pub name: String,
    /// Negative lowers the kind's balance, like a loan instalment or a machine's wear.
    #[validate(required, min_value(-1_000_000_000_000), max_value(1_000_000_000_000))]
    pub amount: i64,
    #[validate(required)]
    pub date: Option<Date>,
}

pub async fn store(
    Authenticated(user): Authenticated<User>,
    input: ValidRequest<BalanceEntryForm>,
) -> laravel::Result<Redirect> {
    let (form, request) = input.into_parts();
    let today = StoreClock::load().await?.today();
    let date = form.date.unwrap_or(today);

    if form.amount == 0 {
        invalid!(amount => "Jumlah tidak boleh 0.");
    }

    if date > today {
        invalid!(date => "Tanggal tidak boleh setelah hari ini.");
    }

    let entry = create!(BalanceEntry {
        branch_id: Branch::current_id(),
        user_id: user.id,
        kind: form.kind.unwrap_or(BalanceKind::Cash),
        name: form.name.trim(),
        amount: form.amount,
        date,
    })
    .await?;
    let ip = request.ip().to_string();
    ActivityLog::record(
        Some(user.id),
        Some(&ip),
        "balance.create",
        format!("Isian neraca {} {}", entry.name, money::rupiah(entry.amount)),
        Some(("balance_entries", entry.id)),
        None,
    )
    .await?;

    inertia::flash("success", "Isian neraca disimpan.")?;

    Ok(Redirect::to("/reports/balance-sheet"))
}

pub async fn destroy(
    Authenticated(user): Authenticated<User>,
    entry: BalanceEntry,
    request: Request,
) -> laravel::Result<Redirect> {
    let ip = request.ip().to_string();
    ActivityLog::record(
        Some(user.id),
        Some(&ip),
        "balance.delete",
        format!("Hapus isian neraca {} {}", entry.name, money::rupiah(entry.amount)),
        None,
        None,
    )
    .await?;
    entry.delete().await?;

    inertia::flash("success", "Isian neraca dihapus.")?;

    Ok(Redirect::to("/reports/balance-sheet"))
}
