use laravel::db::Transaction;

/// Two requests at the same moment could each start a stock count or clock the same person in.
/// Any such duplicates are closed first, keeping the one that was started first.
pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.query(
        "UPDATE stock_counts SET status = 'cancelled', updated_at = now() \
         WHERE status IN ('counting', 'submitted') AND EXISTS (\
             SELECT 1 FROM stock_counts earlier WHERE earlier.branch_id = stock_counts.branch_id \
             AND earlier.status IN ('counting', 'submitted') AND earlier.id < stock_counts.id)",
    )
    .statement()
    .await?;
    tx.query(
        "UPDATE attendances SET clock_out_at = clock_in_at, updated_at = now() \
         WHERE clock_out_at IS NULL AND EXISTS (\
             SELECT 1 FROM attendances earlier WHERE earlier.user_id = attendances.user_id \
             AND earlier.clock_out_at IS NULL AND earlier.id < attendances.id)",
    )
    .statement()
    .await?;

    tx.query(
        "CREATE UNIQUE INDEX stock_counts_one_open ON stock_counts (branch_id) \
         WHERE status IN ('counting', 'submitted')",
    )
    .statement()
    .await?;
    tx.query("CREATE UNIQUE INDEX attendances_one_open ON attendances (user_id) WHERE clock_out_at IS NULL")
        .statement()
        .await?;

    Ok(())
}
