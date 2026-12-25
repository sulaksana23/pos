use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("suppliers", |table| {
            table.id();
            table.string("name").length(100).unique();
            table.string("phone").length(30).nullable();
            table.string("address").length(255).nullable();
            table.string("note").length(255).nullable();
            table.boolean("is_active").default(true);
            table.timestamps();
        })
        .await?;

    tx.schema()
        .create("purchases", |table| {
            table.id();
            table.string("code").length(32).unique();
            table.foreign_id("supplier_id").constrained();
            table.foreign_id("user_id").constrained();
            table.string("status").length(20).default("ordered").index();
            table.date("ordered_at");
            table.date("due_date").nullable();
            table.timestamp("received_at").nullable();
            table.foreign_id("received_by").nullable().references("users");
            table.big_integer("total").default(0);
            table.big_integer("paid_amount").default(0);
            table.string("note").length(255).nullable();
            table.timestamps();
        })
        .await?;

    tx.schema()
        .create("purchase_items", |table| {
            table.id();
            table.foreign_id("purchase_id").constrained().cascade_on_delete();
            table.foreign_id("product_id").constrained();
            table.string("product_name");
            table.big_integer("qty");
            table.big_integer("cost");
            table.big_integer("subtotal");
            table.timestamps();
        })
        .await?;

    tx.schema()
        .create("purchase_payments", |table| {
            table.id();
            table.foreign_id("purchase_id").constrained().cascade_on_delete();
            table.foreign_id("user_id").constrained();
            table.date("paid_at");
            table.big_integer("amount");
            table.string("payment_method").length(20).default("cash");
            table.string("note").length(255).nullable();
            table.timestamps();
        })
        .await
}
