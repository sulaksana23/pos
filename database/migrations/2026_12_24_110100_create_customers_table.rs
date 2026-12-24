use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("customers", |table| {
            table.id();
            table.string("name").length(100);
            table.string("phone").length(30).nullable().unique();
            table.string("email").nullable();
            table.string("note").nullable();
            table.big_integer("points").default(0);
            table.timestamps();

            table.index(["name"]);
        })
        .await
}
