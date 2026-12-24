use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("products", |table| {
            table.id();
            table.string("sku").length(32).unique();
            table.string("name");
            table.string("category").length(64).nullable().index();
            table.big_integer("price").default(0);
            table.big_integer("cost").default(0);
            table.big_integer("stock").default(0);
            table.big_integer("stock_alert").default(5);
            table.boolean("is_active").default(true);
            table.timestamps();
        })
        .await
}
