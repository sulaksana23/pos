use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("stock_counts", |table| {
            table.id();
            table.foreign_id("branch_id").constrained();
            table.foreign_id("user_id").constrained();
            table.string("status").length(16).default("counting");
            table.string("note").nullable();
            table.foreign_id("decided_by").nullable().references("users");
            table.timestamp("decided_at").nullable();
            table.timestamps();

            table.index(["branch_id", "status"]);
        })
        .await?;

    tx.schema()
        .create("stock_count_items", |table| {
            table.id();
            table.foreign_id("stock_count_id").constrained().cascade_on_delete();
            table.foreign_id("product_id").constrained();
            // The system's stock when the item was counted; the difference is applied to the
            // stock at approval, so sales made while counting are kept.
            table.big_integer("expected");
            table.big_integer("counted");
            table.timestamps();

            table.unique(["stock_count_id", "product_id"]);
        })
        .await
}
