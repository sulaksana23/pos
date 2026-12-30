//! Stock counts: staff count the shelves without seeing the system's numbers, and an admin
//! approves the differences into stock.

use laravel::db;
use laravel::model::{create, update};
use laravel::validation::invalid;
use serde_json::json;

use crate::actions::{expiry, recipes, stock};
use crate::models::{
    ActivityLog, Branch, Product, StockAdjustment, StockAdjustmentReason, StockCount, StockCountItem, StockCountStatus,
    User,
};

/// The branch's count still in progress or waiting for approval, if any.
pub async fn open() -> laravel::Result<Option<StockCount>> {
    StockCount::query()
        .filter(
            StockCount::branch_id.eq(Branch::current_id())
                & StockCount::status.is_in([StockCountStatus::Counting, StockCountStatus::Submitted]),
        )
        .first()
        .await
}

pub async fn start(user: &User, note: Option<&str>) -> laravel::Result<StockCount> {
    if let Some(count) = open().await? {
        invalid!(note => format!("Stok opname #{} belum selesai. Lanjutkan atau minta admin membatalkannya.", count.id));
    }

    let created = db::transaction(async |_| {
        create!(StockCount {
            branch_id: Branch::current_id(),
            user_id: user.id,
            status: StockCountStatus::Counting,
            note,
        })
        .await
    })
    .await;

    match created {
        Err(error) if db::is_unique_violation(&error) => {
            invalid!(note => "Stok opname lain baru saja dimulai. Muat ulang halaman ini.")
        }
        created => created,
    }
}

/// The count as it is now, held until the transaction ends so its status can't change meanwhile.
async fn lock(id: u64) -> laravel::Result<StockCount> {
    StockCount::query()
        .filter(StockCount::id.eq(id))
        .lock_for_update()
        .first_or_fail()
        .await
}

/// Records what is on the shelf now. Counting a product again replaces its number.
pub async fn record(count: &StockCount, product_id: u64, counted: i64) -> laravel::Result<()> {
    db::transaction(async |_| {
        let count = lock(count.id).await?;

        if count.status != StockCountStatus::Counting {
            invalid!(counted => "Stok opname ini sudah dikirim dan tidak bisa diubah lagi.");
        }

        let Some(product) = Product::query().filter(Product::id.eq(product_id)).first().await? else {
            invalid!(product_id => "Produk tidak ditemukan.");
        };

        if recipes::of(&[product.id]).await?.contains_key(&product.id) {
            invalid!(product_id => format!("{} dibuat dari resep; hitung bahan bakunya.", product.name));
        }

        let expected = stock::here(&product).await?;
        let existing = || {
            StockCountItem::query()
                .filter(StockCountItem::stock_count_id.eq(count.id) & StockCountItem::product_id.eq(product.id))
        };

        if existing().exists().await? {
            update!(existing() { expected, counted }).await?;
        } else {
            create!(StockCountItem {
                stock_count_id: count.id,
                product_id: product.id,
                expected,
                counted,
            })
            .await?;
        }

        Ok(())
    })
    .await
}

pub async fn submit(count: &StockCount) -> laravel::Result<()> {
    db::transaction(async |_| {
        let count = lock(count.id).await?;

        if count.status != StockCountStatus::Counting {
            invalid!(count => "Stok opname ini sudah dikirim.");
        }

        if !StockCountItem::query()
            .filter(StockCountItem::stock_count_id.eq(count.id))
            .exists()
            .await?
        {
            invalid!(count => "Hitung minimal satu barang sebelum dikirim.");
        }

        update!(StockCount::query().filter(StockCount::id.eq(count.id)) { status: StockCountStatus::Submitted })
            .await?;

        Ok(())
    })
    .await
}

/// Applies each difference to today's stock and logs it as a stock-opname adjustment.
pub async fn approve(count: &StockCount, admin: &User, ip: &str) -> laravel::Result<()> {
    db::transaction(async |_| {
        if lock(count.id).await?.status != StockCountStatus::Submitted {
            invalid!(count => "Hanya stok opname yang sudah dikirim yang bisa disetujui.");
        }

        let items = StockCountItem::query()
            .filter(StockCountItem::stock_count_id.eq(count.id))
            .order_by(StockCountItem::product_id)
            .get()
            .await?;
        let mut value = 0;

        for item in items.iter().filter(|item| item.difference() != 0) {
            let product = Product::query()
                .filter(Product::id.eq(item.product_id))
                .lock_for_update()
                .first_or_fail()
                .await?;
            let before = stock::here(&product).await?;

            if item.difference() > 0 {
                expiry::settle(&product).await?;
            }

            stock::change(product.id, item.difference()).await?;
            value += item.difference() * product.cost;

            create!(StockAdjustment {
                branch_id: Branch::current_id(),
                product_id: product.id,
                user_id: admin.id,
                qty_before: before,
                qty_change: item.difference(),
                qty_after: before + item.difference(),
                reason: StockAdjustmentReason::StockOpname,
                note: Some(format!("Stok opname #{}", count.id)),
            })
            .await?;
        }

        update!(StockCount::query().filter(StockCount::id.eq(count.id)) {
            status: StockCountStatus::Approved,
            decided_by: Some(admin.id),
            decided_at: Some(laravel::now().timestamp()),
        })
        .await?;

        ActivityLog::record(
            Some(admin.id),
            Some(ip),
            "stock_count.approve",
            format!("Setujui stok opname #{}", count.id),
            Some(("stock_counts", count.id)),
            Some(json!({ "items": items.len(), "value": value })),
        )
        .await?;

        Ok(())
    })
    .await
}

pub async fn cancel(count: &StockCount, admin: &User) -> laravel::Result<()> {
    db::transaction(async |_| {
        if !matches!(
            lock(count.id).await?.status,
            StockCountStatus::Counting | StockCountStatus::Submitted
        ) {
            invalid!(count => "Stok opname ini sudah selesai.");
        }

        update!(StockCount::query().filter(StockCount::id.eq(count.id)) {
            status: StockCountStatus::Cancelled,
            decided_by: Some(admin.id),
            decided_at: Some(laravel::now().timestamp()),
        })
        .await?;

        Ok(())
    })
    .await
}
