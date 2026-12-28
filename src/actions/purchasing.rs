use laravel::db;
use laravel::model::{create, update};
use laravel::time::civil::Date;
use laravel::validation::invalid;

use crate::actions::{expiry, stock};
use crate::models::{
    Branch, Product, ProductBatch, Purchase, PurchaseItem, PurchaseReceipt, PurchaseReceiptItem, PurchaseReturn,
    PurchaseReturnItem, PurchaseStatus, StockAdjustment, StockAdjustmentReason, VendorReturnReason,
};
use crate::support::clock::StoreClock;

/// One delivered line: how many of a purchase item arrived, and their expiry date.
pub struct Delivered {
    pub item_id: u64,
    pub qty: i64,
    pub expires_at: Option<Date>,
}

/// One line going back to the supplier.
pub struct SentBack {
    pub item_id: u64,
    pub qty: i64,
}

/// Every item still owed by the supplier, as one full delivery.
pub fn everything_left(items: &[PurchaseItem]) -> Vec<Delivered> {
    items
        .iter()
        .map(|item| Delivered {
            item_id: item.id,
            qty: item.outstanding_qty(),
            expires_at: item.expires_at,
        })
        .collect()
}

async fn lock(purchase_id: u64) -> laravel::Result<(Purchase, Vec<PurchaseItem>)> {
    let purchase = Purchase::query()
        .filter(Purchase::id.eq(purchase_id))
        .lock_for_update()
        .first_or_fail()
        .await?;
    let items = PurchaseItem::query()
        .filter(PurchaseItem::purchase_id.eq(purchase.id))
        .order_by(PurchaseItem::id)
        .get()
        .await?;

    Ok((purchase, items))
}

/// Records a delivery (goods received note): stock goes up and the shared cost becomes a weighted
/// average. Short deliveries leave the order open for the rest. Must run inside a transaction.
pub async fn receive(
    purchase_id: u64,
    user_id: u64,
    lines: Option<Vec<Delivered>>,
    note: Option<&str>,
) -> laravel::Result<PurchaseReceipt> {
    let (purchase, items) = lock(purchase_id).await?;

    if !purchase.awaits_goods() {
        invalid!(items => "Pembelian ini sudah diterima penuh atau dibatalkan.");
    }

    if purchase.is_past_not_after(StoreClock::load().await?.today()) {
        invalid!(items => "PO sudah lewat batas tanggal terima. Tutup sisanya atau buat PO baru.");
    }

    let lines: Vec<Delivered> = lines
        .unwrap_or_else(|| everything_left(&items))
        .into_iter()
        .filter(|line| line.qty > 0)
        .collect();

    if lines.is_empty() {
        invalid!(items => "Isi jumlah barang yang datang.");
    }

    for line in &lines {
        let Some(item) = items.iter().find(|item| item.id == line.item_id) else {
            invalid!(items => "Barang ini tidak ada di PO.");
        };

        if line.qty > item.outstanding_qty() {
            invalid!(items => format!("{} melebihi sisa pesanan ({}).", item.product_name, item.outstanding_qty()));
        }
    }

    let receipt = create!(PurchaseReceipt {
        branch_id: Branch::current_id(),
        purchase_id: purchase.id,
        code: PurchaseReceipt::next_code().await?,
        user_id,
        note,
    })
    .await?;

    for line in &lines {
        let item = items
            .iter()
            .find(|item| item.id == line.item_id)
            .expect("checked above");
        let product = Product::query()
            .filter(Product::id.eq(item.product_id))
            .lock_for_update()
            .first_or_fail()
            .await?;
        expiry::settle(&product).await?;
        let before = stock::here(&product).await?;
        // The cost is shared, so it is averaged over every branch and goods on the way.
        let base = (product.stock + stock::on_the_way(product.id).await?).max(0);
        let cost = if base + line.qty > 0 {
            ((base as f64 * product.cost as f64 + item.value_of(line.qty) as f64) / (base + line.qty) as f64).round()
                as i64
        } else {
            item.cost
        };

        update!(Product::query().filter(Product::id.eq(product.id)) { cost }).await?;
        stock::change(product.id, line.qty).await?;

        create!(StockAdjustment {
            branch_id: Branch::current_id(),
            product_id: product.id,
            user_id,
            qty_before: before,
            qty_change: line.qty,
            qty_after: before + line.qty,
            reason: StockAdjustmentReason::Purchase,
            note: format!("Pembelian {} ({})", purchase.code, receipt.code),
        })
        .await?;

        if let Some(expires_at) = line.expires_at {
            create!(ProductBatch {
                branch_id: Branch::current_id(),
                product_id: product.id,
                purchase_id: Some(purchase.id),
                expires_at,
                qty: line.qty,
            })
            .await?;
        }

        create!(PurchaseReceiptItem {
            purchase_receipt_id: receipt.id,
            purchase_item_id: item.id,
            product_id: product.id,
            qty: line.qty,
            expires_at: line.expires_at,
        })
        .await?;

        update!(PurchaseItem::query().filter(PurchaseItem::id.eq(item.id)) {
            received_qty: item.received_qty + line.qty,
            expires_at: line.expires_at.or(item.expires_at),
        })
        .await?;
    }

    let complete = items.iter().all(|item| {
        let arrived: i64 = lines
            .iter()
            .filter(|line| line.item_id == item.id)
            .map(|line| line.qty)
            .sum();
        item.received_qty + arrived >= item.qty
    });

    update!(Purchase::query().filter(Purchase::id.eq(purchase.id)) {
        status: if complete { PurchaseStatus::Received } else { PurchaseStatus::PartiallyReceived },
        received_at: Some(laravel::now().timestamp()),
        received_by: Some(user_id),
    })
    .await?;

    Ok(receipt)
}

/// Cancels an order nothing arrived for, and returns what was already paid for it.
pub async fn cancel(purchase_id: u64) -> laravel::Result<i64> {
    db::transaction(async |_| {
        let (purchase, _) = lock(purchase_id).await?;

        if purchase.status != PurchaseStatus::Ordered {
            invalid!(items => "Hanya pesanan yang belum diterima yang bisa dibatalkan.");
        }

        update!(Purchase::query().filter(Purchase::id.eq(purchase.id)) {
            status: PurchaseStatus::Cancelled,
        })
        .await?;

        Ok(purchase.paid_amount)
    })
    .await
}

/// Stops waiting for the rest of a short delivery: the order is billed for what arrived.
pub async fn close_short(purchase_id: u64) -> laravel::Result<i64> {
    db::transaction(async |_| {
        let (purchase, items) = lock(purchase_id).await?;

        if purchase.status != PurchaseStatus::PartiallyReceived {
            invalid!(items => "Hanya PO yang diterima sebagian yang bisa ditutup.");
        }

        let total: i64 = items.iter().map(|item| item.value_of(item.received_qty)).sum();

        for item in &items {
            update!(PurchaseItem::query().filter(PurchaseItem::id.eq(item.id)) {
                qty: item.received_qty,
                subtotal: item.value_of(item.received_qty),
            })
            .await?;
        }

        update!(Purchase::query().filter(Purchase::id.eq(purchase.id)) {
            status: PurchaseStatus::Received,
            total,
        })
        .await?;

        Ok(purchase.total - total)
    })
    .await
}

/// Sends received goods back to the supplier: stock goes down and the debt shrinks by their cost.
/// Must run inside a transaction.
pub async fn return_to_vendor(
    purchase_id: u64,
    user_id: u64,
    reason: VendorReturnReason,
    note: Option<&str>,
    lines: Vec<SentBack>,
) -> laravel::Result<PurchaseReturn> {
    let (purchase, items) = lock(purchase_id).await?;

    if purchase.status == PurchaseStatus::Cancelled {
        invalid!(items => "Pembelian yang dibatalkan tidak bisa diretur.");
    }

    let lines: Vec<SentBack> = lines.into_iter().filter(|line| line.qty > 0).collect();

    if lines.is_empty() {
        invalid!(items => "Isi jumlah barang yang dikembalikan.");
    }

    let mut checked = Vec::new();

    for line in &lines {
        let Some(item) = items.iter().find(|item| item.id == line.item_id) else {
            invalid!(items => "Barang ini tidak ada di PO.");
        };

        if line.qty > item.returnable_qty() {
            invalid!(items => format!(
                "{} hanya bisa diretur paling banyak {}.",
                item.product_name,
                item.returnable_qty()
            ));
        }

        let product = Product::query()
            .filter(Product::id.eq(item.product_id))
            .lock_for_update()
            .first_or_fail()
            .await?;
        let on_hand = stock::here(&product).await?;

        if line.qty > on_hand {
            invalid!(items => format!("Stok {} di cabang ini tinggal {on_hand}.", item.product_name));
        }

        checked.push((item, product, on_hand, line.qty));
    }

    let sent_back = create!(PurchaseReturn {
        branch_id: Branch::current_id(),
        purchase_id: purchase.id,
        code: PurchaseReturn::next_code().await?,
        user_id,
        reason,
        note,
    })
    .await?;
    let mut total = 0;

    for (item, product, before, qty) in checked {
        // Counted from the running total, so returning everything adds up to the exact bill.
        let subtotal = item.value_of(item.returned_qty + qty) - item.value_of(item.returned_qty);
        total += subtotal;

        expiry::take(&product, qty).await?;
        stock::change(product.id, -qty).await?;

        create!(StockAdjustment {
            branch_id: Branch::current_id(),
            product_id: product.id,
            user_id,
            qty_before: before,
            qty_change: -qty,
            qty_after: before - qty,
            reason: StockAdjustmentReason::SupplierReturn,
            note: format!("Retur {} ({})", sent_back.code, purchase.code),
        })
        .await?;

        create!(PurchaseReturnItem {
            purchase_return_id: sent_back.id,
            purchase_item_id: item.id,
            product_id: product.id,
            product_name: item.product_name.clone(),
            qty,
            cost: item.cost,
            subtotal,
        })
        .await?;

        update!(PurchaseItem::query().filter(PurchaseItem::id.eq(item.id)) {
            returned_qty: item.returned_qty + qty,
        })
        .await?;
    }

    update!(PurchaseReturn::query().filter(PurchaseReturn::id.eq(sent_back.id)) { total }).await?;
    update!(Purchase::query().filter(Purchase::id.eq(purchase.id)) {
        returned_total: purchase.returned_total + total,
    })
    .await?;

    Ok(PurchaseReturn { total, ..sent_back })
}
