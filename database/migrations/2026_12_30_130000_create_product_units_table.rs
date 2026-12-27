use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("product_units", |table| {
            table.id();
            table.foreign_id("product_id").constrained().cascade_on_delete();
            table.string("name").length(20);
            table.big_integer("qty");
            table.big_integer("price");
            table.string("barcode").length(64).nullable().unique();
            table.timestamps();

            table.unique(["product_id", "name"]);
        })
        .await?;

    // How many base units one sold unit takes from stock; 1 for the product's own unit.
    tx.schema()
        .alter("transaction_items", |table| {
            table.big_integer("unit_qty").default(1);
        })
        .await
}
