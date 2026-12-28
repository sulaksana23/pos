//! Customers settling their own table order with QRIS, without the cashier.

use laravel::cache;
use laravel::db;
use laravel::http::StatusCode;
use laravel::model::{create, update};
use laravel::prelude::*;
use laravel::validation::invalid;
use serde_json::{Value, json};

use crate::actions::sales::{self, Payment, Sale, SaleLine};
use crate::actions::{kitchen, open_bills, qris};
use crate::models::{
    ActivityLog, Branch, OpenBill, PaymentMethod, QrisCharge, QrisStatus, Role, Setting, Transaction, User,
};
use crate::support::{money, qr};

/// Owns the sales paid from the table page; nobody can sign in as this user.
const SYSTEM_EMAIL: &str = "pesanan-qr@pos.invalid";

/// How long a code is reused, the same as Midtrans keeps a QRIS code open.
const CODE_MINUTES: i64 = 15;

/// A code for the whole order. One that is still open for the same amount is used again.
pub async fn charge(bill: &OpenBill) -> laravel::Result<QrisCharge> {
    if !qris::enabled() {
        invalid!(payment => "Pembayaran QRIS belum tersedia. Silakan bayar di kasir.");
    }

    if paid_charge(bill.id).await?.is_some() {
        invalid!(payment => "Pembayaran QRIS sudah kami terima. Kasir akan menyelesaikannya.");
    }

    let system = system_user().await?;
    let amount = quote(bill, &system).await?;

    if let Some(pending) = pending(bill.id).await?
        && pending.amount == amount
    {
        return Ok(pending);
    }

    close(bill).await?;

    let charge = qris::charge(amount, &system).await?;
    update!(QrisCharge::query().filter(QrisCharge::id.eq(charge.id)) {
        open_bill_id: Some(bill.id),
    })
    .await?;

    Ok(charge)
}

/// Asks Midtrans about an open code and records the sale once it is paid.
pub async fn sync(bill: &OpenBill) -> laravel::Result<()> {
    let Some(charge) = pending(bill.id).await? else {
        return Ok(());
    };

    // Anyone can open a table's page, so Midtrans is asked at most once every four seconds.
    if !cache::add(&format!("qris-sync-{}", charge.id), true, 4.seconds()).await? {
        return Ok(());
    }

    let charge = qris::refresh(charge).await?;

    if charge.status == QrisStatus::Paid {
        settle(&charge).await?;
    }

    Ok(())
}

/// Finishes the order behind a code Midtrans has just notified us about.
pub async fn settle_order(order_id: &str) -> laravel::Result<()> {
    let charge = QrisCharge::query()
        .filter(QrisCharge::order_id.eq(order_id))
        .first()
        .await?;

    let Some(charge) = charge.filter(|charge| charge.status == QrisStatus::Paid && charge.transaction_id.is_none())
    else {
        return Ok(());
    };

    Branch::enter(charge.branch_id);

    if charge.open_bill_id.is_some() {
        settle(&charge).await?;
    } else if User::query()
        .filter(User::id.eq(charge.user_id) & User::email.eq(SYSTEM_EMAIL))
        .exists()
        .await?
    {
        report_unmatched(&charge).await?;
    }

    Ok(())
}

/// Closes the order's open codes before it is changed, deleted or paid another way. Returns money that
/// already came in without having become a sale.
pub async fn close(bill: &OpenBill) -> laravel::Result<Option<QrisCharge>> {
    let open: Vec<QrisCharge> = QrisCharge::query()
        .filter(QrisCharge::open_bill_id.eq(bill.id) & QrisCharge::status.eq(QrisStatus::Pending))
        .get()
        .await?;

    for charge in open {
        let charge = qris::expire(charge).await?;

        if charge.status == QrisStatus::Paid && Box::pin(settle(&charge)).await?.is_some() {
            invalid!(payment => "Pesanan ini baru saja dibayar pelanggan lewat QRIS. Muat ulang halaman.");
        }
    }

    paid_charge(bill.id).await
}

/// Like [`close`], but refuses once money came in, unless it is a code the cashier is using right now.
pub async fn close_or_fail(bill: &OpenBill, used_charge_ids: &[u64]) -> laravel::Result<()> {
    if let Some(paid) = close(bill).await?
        && !used_charge_ids.contains(&paid.id)
    {
        invalid!(payment => format!(
            "Pelanggan sudah membayar {} lewat QRIS untuk {}. Muat ulang kasir, buka pesanannya, lalu selesaikan dengan pembayaran itu.",
            money::rupiah(paid.amount),
            bill.code,
        ));
    }

    Ok(())
}

/// Where the payment stands, for the table page.
pub async fn payload(bill: &OpenBill) -> laravel::Result<Option<Value>> {
    let charge = match paid_charge(bill.id).await? {
        Some(charge) => Some(charge),
        None => pending(bill.id).await?,
    };

    let Some(charge) = charge else {
        return Ok(None);
    };
    let qr_svg = match charge.status {
        QrisStatus::Pending => Some(qr::svg(&charge.qr_string, 6, 2)?),
        _ => None,
    };

    Ok(Some(
        json!({ "status": charge.status, "amount": charge.amount, "qr_svg": qr_svg }),
    ))
}

/// Turns a paid order into a sale. When its total changed or stock ran out, the order stays open and the
/// cashier finishes it with the money that came in.
async fn settle(charge: &QrisCharge) -> laravel::Result<Option<Transaction>> {
    let Some(bill_id) = charge.open_bill_id else {
        return Ok(None);
    };
    let Some(seller) = User::query().filter(User::id.eq(charge.user_id)).first().await? else {
        return Ok(None);
    };

    // Recording a sale needs a lot of stack in a debug build, and this already runs deep inside a request.
    let settled = Box::pin(db::transaction(async |_| {
        let locked = OpenBill::query()
            .filter(OpenBill::id.eq(bill_id))
            .lock_for_update()
            .first()
            .await?;

        if locked.is_none() {
            return Ok(None);
        }

        let bill = open_bills::load(bill_id).await?;
        let payment = Payment {
            method: PaymentMethod::Qris,
            amount: charge.amount,
            qris_charge_id: Some(charge.id),
        };
        let transaction = Box::pin(sales::create(&sale_of(&bill, Some(vec![payment])).await?, &seller)).await?;
        kitchen::link_open_bill_ticket(&bill, &transaction).await?;
        open_bills::delete(&bill).await?;

        Ok(Some(transaction))
    }))
    .await;

    match settled {
        Err(error) if error.status() == StatusCode::UNPROCESSABLE_ENTITY => Ok(None),
        settled => settled,
    }
}

/// What the order costs, found by recording the sale and rolling it back.
async fn quote(bill: &OpenBill, seller: &User) -> laravel::Result<i64> {
    let sale = sale_of(&open_bills::load(bill.id).await?, None).await?;
    let mut total = None;
    let rolled_back: laravel::Result<()> = Box::pin(db::transaction(async |_| {
        total = Some(Box::pin(sales::create(&sale, seller)).await?.total);

        Err(laravel::Error::msg("Hanya menghitung total."))
    }))
    .await;

    match (total, rolled_back) {
        (Some(total), _) if total > 0 => Ok(total),
        (Some(_), _) => invalid!(payment => "Pesanan ini tidak perlu dibayar. Silakan hubungi kasir."),
        (None, Err(error)) if error.status() == StatusCode::UNPROCESSABLE_ENTITY => {
            invalid!(payment => error.to_string())
        }
        (None, Err(error)) => Err(error),
        (None, Ok(())) => Err(laravel::Error::msg("Total pesanan tidak bisa dihitung.")),
    }
}

/// The order as a sale. Without payments it counts as paid in full.
async fn sale_of(bill: &OpenBill, payments: Option<Vec<Payment>>) -> laravel::Result<Sale> {
    let lines = bill
        .items
        .iter()
        .map(|item| SaleLine {
            product_id: item.product_id,
            qty: item.qty,
            discount: item.discount,
            note: item.note.clone(),
            modifier_ids: item.modifier_ids(),
            unit_id: item.unit_id,
            enforce_required_modifiers: false,
        })
        .collect();

    Ok(Sale {
        tax_rate: Setting::default_tax_rate().await?.round(2),
        payments,
        order_type: bill.order_type,
        table_number: bill.table_number.clone(),
        customer_name: bill.customer_name.clone(),
        order_note: bill.note.clone(),
        customer_id: bill.customer_id,
        ..Sale::new(lines, 0, PaymentMethod::Qris)
    })
}

async fn paid_charge(bill_id: u64) -> laravel::Result<Option<QrisCharge>> {
    QrisCharge::query()
        .filter(
            QrisCharge::open_bill_id.eq(bill_id)
                & QrisCharge::status.eq(QrisStatus::Paid)
                & QrisCharge::transaction_id.is_null(),
        )
        .order_by(QrisCharge::id.desc())
        .first()
        .await
}

async fn pending(bill_id: u64) -> laravel::Result<Option<QrisCharge>> {
    let since = laravel::now().timestamp().minus(CODE_MINUTES.minutes());

    QrisCharge::query()
        .filter(
            QrisCharge::open_bill_id.eq(bill_id)
                & QrisCharge::status.eq(QrisStatus::Pending)
                & QrisCharge::created_at.ge(since),
        )
        .order_by(QrisCharge::id.desc())
        .first()
        .await
}

/// Money for an order that was already closed: noted once, so the owner can pay it back.
async fn report_unmatched(charge: &QrisCharge) -> laravel::Result<()> {
    let reported = ActivityLog::query()
        .filter(
            ActivityLog::action.eq("qris.unmatched")
                & ActivityLog::subject_type.eq("qris_charges")
                & ActivityLog::subject_id.eq(charge.id),
        )
        .exists()
        .await?;

    if !reported {
        ActivityLog::record(
            None,
            None,
            "qris.unmatched",
            format!(
                "QRIS {} ({}) dibayar setelah pesanannya ditutup. Kembalikan uangnya ke pelanggan.",
                money::rupiah(charge.amount),
                charge.order_id,
            ),
            Some(("qris_charges", charge.id)),
            None,
        )
        .await?;
    }

    Ok(())
}

async fn system_user() -> laravel::Result<User> {
    if let Some(user) = User::query().filter(User::email.eq(SYSTEM_EMAIL)).first().await? {
        return Ok(user);
    }

    let password = laravel::str::random(40);

    create!(User {
        name: "Pesanan QR",
        email: SYSTEM_EMAIL,
        password: password.as_str(),
        role: Role::Kasir,
        active: false,
    })
    .await
}
