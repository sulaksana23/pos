//! Cup and package stickers: one label per item, numbered within the order.

use laravel::inertia::{self, Page, props};
use laravel::prelude::*;
use serde_json::{Value, json};

use crate::models::{KitchenTicket, ModifierSnapshot, Setting, Transaction, TransactionPolicy, User};
use crate::support::clock::StoreClock;

/// Names only: a sticker says "Large, Less sugar", not the prices.
fn options(modifiers: Option<&[ModifierSnapshot]>) -> Option<String> {
    let names: Vec<&str> = modifiers?.iter().map(|modifier| modifier.name.as_str()).collect();

    (!names.is_empty()).then(|| names.join(", "))
}

fn labels(lines: impl Iterator<Item = (String, i64, Option<String>, Option<String>)>) -> Vec<Value> {
    let lines: Vec<_> = lines.collect();
    let total: i64 = lines.iter().map(|line| line.1).sum();
    let mut number = 0;
    let mut labels = Vec::new();

    for (name, qty, options, note) in lines {
        for _ in 0..qty {
            number += 1;
            labels.push(json!({ "name": name, "options": options, "note": note, "number": number, "total": total }));
        }
    }

    labels
}

async fn render(order_no: &str, order_label: String, at: String, labels: Vec<Value>) -> laravel::Result<Page> {
    Ok(inertia::render(
        "OrderLabels",
        props! {
            storeName => Setting::store_name().await.unwrap_or_else(|_| "POS".into()),
            order => json!({ "number": order_no, "label": order_label, "at": at }),
            labels,
        },
    ))
}

pub async fn transaction(Authenticated(user): Authenticated<User>, transaction: Transaction) -> laravel::Result<Page> {
    user.authorize(TransactionPolicy::view, &transaction).await?;
    let clock = StoreClock::load().await?;
    let mut transaction = transaction;
    transaction.load(Transaction::items).await?;

    let lines = transaction.items.iter().map(|item| {
        (
            item.product_name.clone(),
            item.qty,
            options(item.modifiers.as_deref().map(Vec::as_slice)),
            item.note.clone(),
        )
    });
    let labels = labels(lines);

    render(
        &transaction.receipt_no,
        transaction.order_label(),
        clock.time(transaction.created_at),
        labels,
    )
    .await
}

pub async fn kitchen_ticket(ticket: KitchenTicket) -> laravel::Result<Page> {
    let clock = StoreClock::load().await?;
    let ticket = KitchenTicket::query()
        .filter(KitchenTicket::id.eq(ticket.id))
        .with(KitchenTicket::items)
        .first_or_fail()
        .await?;

    let lines = ticket.items.iter().map(|item| {
        (
            item.product_name.clone(),
            item.qty,
            options(item.modifiers.as_deref().map(Vec::as_slice)),
            item.note.clone(),
        )
    });
    let labels = labels(lines);

    render(
        &ticket.ticket_no,
        ticket.order_label(),
        clock.time(ticket.created_at),
        labels,
    )
    .await
}
