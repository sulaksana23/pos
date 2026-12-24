use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("transaction_returns", |table| {
            table.id();
            table.foreign_id("transaction_id").constrained().cascade_on_delete();
            table.foreign_id("user_id").constrained();
            table.string("reason");
            table.big_integer("gross_amount").default(0);
            table.big_integer("discount_share").default(0);
            table.big_integer("tax_share").default(0);
            table.big_integer("refund_total").default(0);
            table.big_integer("cost_total").default(0);
            table.timestamps();
        })
        .await?;

    tx.schema()
        .create("transaction_return_items", |table| {
            table.id();
            table.foreign_id("transaction_return_id").constrained().cascade_on_delete();
            table.foreign_id("transaction_item_id").constrained().cascade_on_delete();
            table.foreign_id("product_id").constrained();
            table.string("product_name");
            table.big_integer("price");
            table.big_integer("cost").default(0);
            table.big_integer("qty");
            table.big_integer("subtotal");
            table.big_integer("discount_share").default(0);
            table.timestamps();
        })
        .await
}
