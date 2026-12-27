use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("promotions", |table| {
            table.id();
            table.string("name").length(100);
            table.string("kind").length(16);
            table.foreign_id("product_id").nullable().constrained().cascade_on_delete();
            table.string("category").length(64).nullable();
            table.big_integer("buy_qty").default(0);
            table.big_integer("free_qty").default(0);
            table.big_integer("percent").default(0);
            table.date("starts_on").nullable();
            table.date("ends_on").nullable();
            table.string("start_time").length(5).nullable();
            table.string("end_time").length(5).nullable();
            table.boolean("is_active").default(true);
            table.timestamps();
        })
        .await?;

    tx.schema()
        .alter("transaction_items", |table| {
            table.string("promotion").length(100).nullable();
        })
        .await
}
