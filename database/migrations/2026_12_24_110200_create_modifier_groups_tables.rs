use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("modifier_groups", |table| {
            table.id();
            table.string("name").length(64);
            table.boolean("is_multiple").default(false);
            table.boolean("is_required").default(false);
            table.boolean("is_active").default(true);
            table.timestamps();
        })
        .await?;

    tx.schema()
        .create("modifiers", |table| {
            table.id();
            table.foreign_id("modifier_group_id").constrained().cascade_on_delete();
            table.string("name").length(64);
            table.big_integer("price").default(0);
            table.boolean("is_active").default(true);
            table.big_integer("sort_order").default(0);
            table.timestamps();
        })
        .await?;

    tx.schema()
        .create("modifier_group_product", |table| {
            table.foreign_id("product_id").constrained().cascade_on_delete();
            table.foreign_id("modifier_group_id").constrained().cascade_on_delete();
            table.unique(["product_id", "modifier_group_id"]);
        })
        .await
}
