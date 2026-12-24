use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("kitchen_tickets", |table| {
            table.id();
            table.string("ticket_no").length(32).unique();
            table.foreign_id("open_bill_id").nullable().constrained().null_on_delete();
            table.foreign_id("transaction_id").nullable().constrained().null_on_delete();
            table.string("order_type").length(20).default("dine_in");
            table.string("table_number").length(20).nullable();
            table.string("customer_name").length(100).nullable();
            table.string("note").nullable();
            table.string("status").length(20).default("pending").index();
            table.foreign_id("user_id").nullable().references("users").null_on_delete();
            table.timestamp("started_at").nullable();
            table.timestamp("ready_at").nullable();
            table.timestamp("completed_at").nullable();
            table.timestamps();
        })
        .await?;

    tx.schema()
        .create("kitchen_ticket_items", |table| {
            table.id();
            table.foreign_id("kitchen_ticket_id").constrained().cascade_on_delete();
            table.foreign_id("product_id").nullable().constrained().null_on_delete();
            table.string("product_name");
            table.string("product_category").length(64).nullable();
            table.big_integer("qty");
            table.string("note").nullable();
            table.json("modifiers").nullable();
            table.timestamps();
        })
        .await
}
