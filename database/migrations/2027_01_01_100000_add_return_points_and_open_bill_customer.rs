use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .alter("transaction_returns", |table| {
            table.big_integer("points_deducted").default(0);
            table.big_integer("points_restored").default(0);
        })
        .await?;
    tx.schema()
        .alter("open_bills", |table| {
            table.foreign_id("customer_id").nullable().constrained().null_on_delete();
        })
        .await
}
