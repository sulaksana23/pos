use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    // Ingredients are products bought and stocked like any other, but never sold at the till.
    tx.schema()
        .alter("products", |table| {
            table.boolean("is_ingredient").default(false);
            table.string("unit_name").length(20).nullable();
        })
        .await?;

    tx.schema()
        .create("recipe_items", |table| {
            table.id();
            table.foreign_id("product_id").constrained().cascade_on_delete();
            table.foreign_id("ingredient_id").references("products").restrict_on_delete();
            table.big_integer("qty");
            table.timestamps();

            table.unique(["product_id", "ingredient_id"]);
        })
        .await
}
