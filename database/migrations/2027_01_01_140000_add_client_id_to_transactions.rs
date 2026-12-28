use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    // Names a sale on the cashier's device, so sending it again never records it twice.
    tx.schema()
        .alter("transactions", |table| {
            table.string("client_id").length(64).nullable().unique();
        })
        .await
}
