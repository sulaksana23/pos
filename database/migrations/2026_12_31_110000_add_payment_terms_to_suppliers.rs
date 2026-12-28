use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .alter("suppliers", |table| {
            // Days of credit the supplier gives; 0 means paid on delivery.
            table.big_integer("payment_terms").default(0);
        })
        .await
}
