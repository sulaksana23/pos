use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    // A pack still on an open bill can't be deleted, since checkout needs its price and size.
    tx.schema()
        .alter("open_bill_items", |table| {
            table.foreign_id("unit_id").nullable().references("product_units");
            table.big_integer("unit_qty").default(1);
        })
        .await
}
