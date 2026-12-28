use laravel::inertia::{self, Page, props};
use serde_json::{Value, json};

use crate::models::{
    Branch, Purchase, PurchaseItem, PurchaseReceipt, PurchaseReceiptItem, PurchaseReturn, PurchaseReturnItem, Setting,
    Supplier, User,
};
use crate::support::clock::StoreClock;

/// What differs between the printed order, delivery note, and return note.
struct Document {
    title: &'static str,
    code: String,
    details: Vec<(&'static str, String)>,
    rows: Vec<Value>,
    total: Option<i64>,
    note: Option<String>,
    signatures: [&'static str; 2],
}

async fn page(purchase: &Purchase, document: Document) -> laravel::Result<Page> {
    let supplier = Supplier::find_or_fail(purchase.supplier_id).await?;

    Ok(inertia::render(
        "Purchases/Print",
        props! {
            document => json!({
                "title": document.title,
                "code": document.code,
                "details": document.details,
                "rows": document.rows,
                "total": document.total,
                "note": document.note,
                "signatures": document.signatures,
                "back_url": format!("/purchases/{}", purchase.id),
            }),
            store => json!({
                "name": Setting::store_name().await?,
                "address": Branch::current_address().await?,
                "phone": Branch::current_phone().await?,
            }),
            supplier => json!({
                "name": supplier.name,
                "address": supplier.address,
                "phone": supplier.phone,
            }),
        },
    ))
}

async fn items_of(purchase: &Purchase) -> laravel::Result<Vec<PurchaseItem>> {
    purchase.items().order_by(PurchaseItem::id).get().await
}

pub async fn order(purchase: Purchase) -> laravel::Result<Page> {
    let rows = items_of(&purchase)
        .await?
        .iter()
        .map(|item| {
            json!({
                "name": item.product_name,
                "qty": item.qty_label(item.qty),
                "price": item.unit_cost(),
                "subtotal": item.subtotal,
            })
        })
        .collect();
    let mut details = vec![
        ("Tanggal pesan", purchase.ordered_at.to_string()),
        ("Status", purchase.status_label().to_owned()),
    ];

    if let Some(date) = purchase.not_after {
        details.push(("Terima paling lambat", date.to_string()));
    }

    if let Some(date) = purchase.due_date {
        details.push(("Jatuh tempo", date.to_string()));
    }

    let document = Document {
        title: "Pesanan Pembelian (PO)",
        code: purchase.code.clone(),
        details,
        rows,
        total: Some(purchase.total),
        note: purchase.note.clone(),
        signatures: ["Pemesan", "Supplier"],
    };

    page(&purchase, document).await
}

pub async fn receipt(purchase: Purchase, receipt: PurchaseReceipt) -> laravel::Result<Page> {
    if receipt.purchase_id != purchase.id {
        laravel::abort!(404);
    }

    let items = items_of(&purchase).await?;
    let lines: Vec<PurchaseReceiptItem> = receipt.items().order_by(PurchaseReceiptItem::id).get().await?;
    let rows = lines
        .iter()
        .filter_map(|line| {
            let item = items.iter().find(|item| item.id == line.purchase_item_id)?;

            Some(json!({
                "name": item.product_name,
                "qty": item.qty_label(line.qty),
                "expires_at": line.expires_at.map(|date| date.to_string()),
            }))
        })
        .collect();
    let document = Document {
        title: "Bukti Terima Barang (GRN)",
        code: receipt.code.clone(),
        details: vec![
            ("No. PO", purchase.code.clone()),
            ("Diterima", StoreClock::load().await?.stamp(receipt.created_at)),
            ("Penerima", User::find_or_fail(receipt.user_id).await?.name),
        ],
        rows,
        total: None,
        note: receipt.note.clone(),
        signatures: ["Penerima", "Pengirim"],
    };

    page(&purchase, document).await
}

pub async fn vendor_return(purchase: Purchase, sent_back: PurchaseReturn) -> laravel::Result<Page> {
    if sent_back.purchase_id != purchase.id {
        laravel::abort!(404);
    }

    let items = items_of(&purchase).await?;
    let lines: Vec<PurchaseReturnItem> = sent_back.items().order_by(PurchaseReturnItem::id).get().await?;
    let rows = lines
        .iter()
        .map(|line| {
            let qty = items
                .iter()
                .find(|item| item.id == line.purchase_item_id)
                .map_or_else(|| line.qty.to_string(), |item| item.qty_label(line.qty));

            json!({ "name": line.product_name, "qty": qty, "subtotal": line.subtotal })
        })
        .collect();
    let document = Document {
        title: "Retur ke Supplier (RTV)",
        code: sent_back.code.clone(),
        details: vec![
            ("No. PO", purchase.code.clone()),
            ("Diretur", StoreClock::load().await?.stamp(sent_back.created_at)),
            ("Alasan", sent_back.reason.label().to_owned()),
            ("Petugas", User::find_or_fail(sent_back.user_id).await?.name),
        ],
        rows,
        total: Some(sent_back.total),
        note: sent_back.note.clone(),
        signatures: ["Pengirim", "Supplier"],
    };

    page(&purchase, document).await
}
