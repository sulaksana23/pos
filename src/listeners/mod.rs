use laravel::broadcast;
use laravel::event::{Event, listener};
use laravel::task;
use serde_json::json;

use crate::events::{KitchenTicketsChanged, SelfOrderStatusChanged};
use crate::support::thermal;

#[listener]
pub async fn broadcast_kitchen_changed(event: Event<KitchenTicketsChanged>) {
    let payload = json!({
        "action": event.action,
        "ticket_ids": event.ticket_ids.clone(),
    });

    if let Err(error) = broadcast::private("kitchen").send_now("kitchen.changed", payload).await {
        tracing::warn!(%error, "Gagal menyiarkan perubahan tiket dapur");
    }
}

#[listener]
pub async fn broadcast_self_order_status(event: Event<SelfOrderStatusChanged>) {
    let channel = format!("self-order.{}", event.token);

    if let Err(error) = broadcast::public(channel).send_now("status.changed", json!({})).await {
        tracing::warn!(%error, "Gagal menyiarkan status pesanan mandiri");
    }
}

/// Prints freshly created kitchen tickets when the thermal printer is set to auto-print.
#[listener]
pub async fn auto_print_new_kitchen_ticket(event: Event<KitchenTicketsChanged>) {
    if event.action != "created" {
        return;
    }

    for ticket_id in event.ticket_ids.clone() {
        if let Err(error) = task::background(print_ticket(ticket_id)) {
            tracing::warn!(%error, ticket_id, "Gagal menjadwalkan cetak otomatis tiket dapur");
        }
    }
}

async fn print_ticket(ticket_id: u64) -> laravel::Result<()> {
    thermal::auto_print_kitchen_ticket(ticket_id).await;

    Ok(())
}
