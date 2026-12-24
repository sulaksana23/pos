use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("vouchers", |table| {
            table.id();
            table.string("code").length(32).unique();
            table.string("name").length(100);
            table.string("type").length(10).default("nominal");
            table.big_integer("value");
            table.big_integer("min_spend").default(0);
            table.big_integer("max_discount").nullable();
            table.date("starts_at").nullable();
            table.date("ends_at").nullable();
            table.big_integer("usage_limit").nullable();
            table.big_integer("used_count").default(0);
            table.boolean("is_active").default(true);
            table.timestamps();
        })
        .await
}
