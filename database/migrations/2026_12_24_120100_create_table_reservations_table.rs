use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("table_reservations", |table| {
            table.id();
            table.foreign_id("dining_table_id").nullable().references("dining_tables").null_on_delete();
            table.string("table_number").length(20);
            table.string("customer_name").length(100);
            table.string("customer_phone").length(30).nullable();
            table.big_integer("party_size").default(1);
            table.date_time("reserved_at");
            table.string("note").nullable();
            table.string("status").length(20).default("booked");
            table.timestamp("seated_at").nullable();
            table.foreign_id("user_id").nullable().references("users").null_on_delete();
            table.timestamps();

            table.index(["reserved_at", "status"]);
        })
        .await
}
