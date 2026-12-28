use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    // Quantities stay in single pieces; the name and size remember the pack the order was written in.
    tx.schema()
        .alter("purchase_items", |table| {
            table
                .foreign_id("unit_id")
                .nullable()
                .references("product_units")
                .null_on_delete();
            table.string("unit_name").length(20).nullable();
            table.big_integer("unit_qty").default(1);
        })
        .await
}
