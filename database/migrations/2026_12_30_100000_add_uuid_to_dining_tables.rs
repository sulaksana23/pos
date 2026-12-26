use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.query(
        "ALTER TABLE dining_tables ADD COLUMN uuid uuid NOT NULL UNIQUE DEFAULT gen_random_uuid()",
    )
    .statement()
    .await?;

    Ok(())
}
