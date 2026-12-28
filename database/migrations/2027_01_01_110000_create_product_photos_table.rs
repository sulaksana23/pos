use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    // Kept in the database, base64 encoded, so backups and moves to another server take the photos along.
    tx.schema()
        .create("product_photos", |table| {
            table.id();
            table.foreign_id("product_id").unique().constrained().cascade_on_delete();
            table.string("mime").length(32);
            table.text("data");
            table.timestamps();
        })
        .await
}
