use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("dining_tables", |table| {
            table.id();
            table.string("number").length(20).unique();
            table.string("public_token").length(40).nullable().unique();
            table.big_integer("capacity").nullable();
            table.boolean("is_active").default(true);
            table.timestamps();
        })
        .await
}
