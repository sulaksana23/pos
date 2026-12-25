use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("expenses", |table| {
            table.id();
            table.date("date");
            table.string("category").length(32);
            table.string("description");
            table.big_integer("amount");
            table.string("payment_method").length(20).default("cash");
            table.string("note").nullable();
            table.foreign_id("user_id").constrained();
            table.timestamps();
            table.index(["date"]);
        })
        .await?;

    tx.schema()
        .create("cash_closings", |table| {
            table.id();
            table.date("date").unique();
            table.foreign_id("user_id").constrained();
            table.big_integer("opening_cash").default(0);
            table.big_integer("cash_sales").default(0);
            table.big_integer("cash_refunds").default(0);
            table.big_integer("cash_expenses").default(0);
            table.big_integer("expected_cash").default(0);
            table.big_integer("counted_cash").default(0);
            table.big_integer("difference").default(0);
            table.string("note").nullable();
            table.timestamps();
        })
        .await
}
