use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .alter("transactions", |table| {
            table.big_integer("adjustment").default(0);
        })
        .await?;
    tx.schema()
        .alter("customers", |table| {
            table.big_integer("credit_limit").nullable();
        })
        .await
}
