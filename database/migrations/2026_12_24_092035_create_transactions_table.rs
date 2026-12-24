use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("transactions", |table| {
            table.id();
            table.string("receipt_no").length(32).unique();
            table.foreign_id("user_id").constrained();
            table.big_integer("subtotal").default(0);
            table.big_integer("discount").default(0);
            table.decimal("tax_rate", 5, 2).default(0);
            table.big_integer("tax").default(0);
            table.big_integer("total").default(0);
            table.big_integer("cash").default(0);
            table.big_integer("change").default(0);
            table.string("payment_method").length(16).default("cash");
            table.string("status").length(16).default("completed");
            table.timestamps();

            table.index(["status", "created_at"]);
        })
        .await?;

    tx.schema()
        .create("transaction_items", |table| {
            table.id();
            table.foreign_id("transaction_id").constrained().cascade_on_delete();
            table.foreign_id("product_id").constrained();
            table.string("product_name");
            table.string("product_category").length(64).nullable();
            table.big_integer("price");
            table.big_integer("cost").default(0);
            table.big_integer("qty");
            table.big_integer("subtotal");
            table.big_integer("discount").default(0);
            table.timestamps();
        })
        .await?;

    tx.schema()
        .create("transaction_payments", |table| {
            table.id();
            table.foreign_id("transaction_id").constrained().cascade_on_delete();
            table.string("method").length(16).index();
            table.big_integer("amount");
            table.timestamps();
        })
        .await
}
