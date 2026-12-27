use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .alter("users", |table| {
            // Hundredths of a percent, so 2.5% is 250.
            table.big_integer("commission_bps").default(0);
            table.big_integer("monthly_target").default(0);
        })
        .await
}
