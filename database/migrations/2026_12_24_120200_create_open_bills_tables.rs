use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("open_bills", |table| {
            table.id();
            table.string("code").length(32).unique();
            table.string("order_type").length(20).default("dine_in");
            table.string("table_number").length(20).nullable();
            table.string("customer_name").length(100).nullable();
            table.string("note").nullable();
            table.string("source").length(20).default("kasir");
            table.boolean("skip_kitchen_ticket").default(false);
            table.foreign_id("user_id").nullable().references("users").null_on_delete();
            table.timestamps();
        })
        .await?;

    tx.schema()
        .create("open_bill_items", |table| {
            table.id();
            table.foreign_id("open_bill_id").constrained().cascade_on_delete();
            table.foreign_id("product_id").constrained();
            table.string("product_name");
            table.string("product_category").length(64).nullable();
            table.big_integer("price");
            table.big_integer("qty");
            table.big_integer("discount").default(0);
            table.string("note").nullable();
            table.json("modifiers").nullable();
            table.timestamps();
        })
        .await
}
