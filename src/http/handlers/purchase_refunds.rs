use laravel::db;
use laravel::inertia;
use laravel::model::{create, update};
use laravel::prelude::*;
use laravel::validation::invalid;

use crate::http::handlers::purchases::PurchasePaymentForm;
use crate::models::{ActivityLog, Branch, Purchase, PurchasePayment, User};
use crate::support::money;

/// Records money the supplier pays back after a return, a closed order, or a cancelled down payment.
/// It is kept as a negative payment, so the drawer and cash flow count it as money coming in.
pub async fn store(
    Authenticated(user): Authenticated<User>,
    purchase: Purchase,
    Valid(form): Valid<PurchasePaymentForm>,
) -> laravel::Result<Redirect> {
    let note = form.note.as_deref().map(str::trim).filter(|note| !note.is_empty());

    db::transaction(async |_| {
        let locked = Purchase::query()
            .filter(Purchase::id.eq(purchase.id))
            .lock_for_update()
            .first_or_fail()
            .await?;
        let overpaid = locked.overpaid();

        if form.amount > overpaid {
            invalid!(amount => format!("Pengembalian melebihi kelebihan bayar ({}).", money::rupiah(overpaid)));
        }

        create!(PurchasePayment {
            branch_id: Branch::current_id(),
            purchase_id: locked.id,
            user_id: user.id,
            paid_at: form.paid_at,
            amount: -form.amount,
            payment_method: form.payment_method,
            note,
        })
        .await?;

        update!(Purchase::query().filter(Purchase::id.eq(locked.id)) {
            paid_amount: locked.paid_amount - form.amount,
        })
        .await?;

        Ok(())
    })
    .await?;

    ActivityLog::record(
        Some(user.id),
        None,
        "purchase.refund",
        format!("Terima uang kembali dari supplier untuk {}", purchase.code),
        Some(("purchases", purchase.id)),
        Some(serde_json::json!({ "amount": form.amount, "method": form.payment_method })),
    )
    .await?;

    inertia::flash(
        "success",
        format!("Uang kembali {} dari supplier tercatat.", money::rupiah(form.amount)),
    )?;

    Ok(Redirect::to(format!("/purchases/{}", purchase.id)))
}
