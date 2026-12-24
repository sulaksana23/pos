use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .alter("transaction_items", |table| {
            table.string("note").nullable();
            table.json("modifiers").nullable();
        })
        .await
}
