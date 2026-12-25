use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("stock_adjustments", |table| {
            table.id();
            table.foreign_id("product_id").constrained();
            table.foreign_id("user_id").constrained();
            table.big_integer("qty_before");
            table.big_integer("qty_change");
            table.big_integer("qty_after");
            table.string("reason").length(32);
            table.string("note").nullable();
            table.timestamps();
            table.index(["created_at"]);
        })
        .await
}
