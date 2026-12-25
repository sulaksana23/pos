use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("activity_logs", |table| {
            table.id();
            table.foreign_id("user_id").nullable().references("users").null_on_delete();
            table.string("action").length(64).index();
            table.string("subject_type").nullable();
            table.big_integer("subject_id").nullable();
            table.string("description");
            table.json("properties").nullable();
            table.string("ip_address").length(45).nullable();
            table.timestamp("created_at").use_current();
            table.index(["created_at"]);
        })
        .await
}
