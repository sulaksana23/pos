use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("balance_entries", |table| {
            table.id();
            table.foreign_id("branch_id").constrained();
            table.foreign_id("user_id").constrained();
            table.string("kind").length(16);
            table.string("name").length(100);
            table.big_integer("amount");
            table.date("date");
            table.timestamps();
        })
        .await
}
