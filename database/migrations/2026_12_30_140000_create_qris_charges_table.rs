use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("qris_charges", |table| {
            table.id();
            table.string("order_id").length(64).unique();
            table.foreign_id("branch_id").constrained();
            table.foreign_id("user_id").constrained();
            table.big_integer("amount");
            table.string("status").length(16).default("pending");
            table.text("qr_string");
            table.foreign_id("transaction_id").nullable().constrained().null_on_delete();
            table.timestamps();
        })
        .await
}
