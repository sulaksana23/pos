use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .alter("purchases", |table| {
            // Goods are refused once this day has passed.
            table.date("not_after").nullable();
            table.big_integer("returned_total").default(0);
        })
        .await?;

    tx.schema()
        .alter("purchase_items", |table| {
            table.big_integer("received_qty").default(0);
            table.big_integer("returned_qty").default(0);
        })
        .await?;

    tx.query(
        "UPDATE purchase_items SET received_qty = qty \
         WHERE purchase_id IN (SELECT id FROM purchases WHERE status = 'received')",
    )
    .statement()
    .await?;

    tx.schema()
        .create("purchase_receipts", |table| {
            table.id();
            table.foreign_id("branch_id").default(1).constrained();
            table.foreign_id("purchase_id").constrained().cascade_on_delete();
            table.string("code").length(32).unique();
            table.foreign_id("user_id").constrained();
            table.string("note").length(255).nullable();
            table.timestamps();
        })
        .await?;

    tx.schema()
        .create("purchase_receipt_items", |table| {
            table.id();
            table.foreign_id("purchase_receipt_id").constrained().cascade_on_delete();
            table.foreign_id("purchase_item_id").constrained();
            table.foreign_id("product_id").constrained();
            table.big_integer("qty");
            table.date("expires_at").nullable();
            table.timestamps();
        })
        .await?;

    tx.schema()
        .create("purchase_returns", |table| {
            table.id();
            table.foreign_id("branch_id").default(1).constrained();
            table.foreign_id("purchase_id").constrained().cascade_on_delete();
            table.string("code").length(32).unique();
            table.foreign_id("user_id").constrained();
            table.string("reason").length(20);
            table.string("note").length(255).nullable();
            table.big_integer("total").default(0);
            table.timestamps();
        })
        .await?;

    tx.schema()
        .create("purchase_return_items", |table| {
            table.id();
            table.foreign_id("purchase_return_id").constrained().cascade_on_delete();
            table.foreign_id("purchase_item_id").constrained();
            table.foreign_id("product_id").constrained();
            table.string("product_name");
            table.big_integer("qty");
            table.big_integer("cost");
            table.big_integer("subtotal");
            table.timestamps();
        })
        .await
}
