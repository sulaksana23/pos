use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("attendances", |table| {
            table.id();
            table.foreign_id("branch_id").constrained();
            table.foreign_id("user_id").constrained();
            table.timestamp("clock_in_at");
            table.timestamp("clock_out_at").nullable();
            table.timestamps();

            table.index(["user_id", "clock_out_at"]);
            table.index(["branch_id", "clock_in_at"]);
        })
        .await
}
