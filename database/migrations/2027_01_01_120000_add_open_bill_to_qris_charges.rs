use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .alter("qris_charges", |table| {
            table.foreign_id("open_bill_id").nullable().constrained().null_on_delete();
        })
        .await
}
