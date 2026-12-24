use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("categories", |table| {
            table.id();
            table.string("name").length(64).unique();
            table.boolean("is_active").default(true);
            table.timestamps();
        })
        .await
}
