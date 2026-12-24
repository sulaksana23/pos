use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .alter("transactions", |table| {
            table.foreign_id("customer_id").nullable().constrained().null_on_delete();
            table.big_integer("points_earned").default(0);
            table.big_integer("points_redeemed").default(0);
            table.big_integer("points_discount").default(0);
            table.foreign_id("voucher_id").nullable().constrained().null_on_delete();
            table.string("voucher_code").length(32).nullable();
            table.big_integer("voucher_discount").default(0);
            table.string("order_type").length(20).default("dine_in");
            table.string("table_number").length(20).nullable();
            table.string("customer_name").length(100).nullable();
            table.string("order_note").nullable();
            table.timestamp("voided_at").nullable();
            table.string("void_reason").nullable();
            table.foreign_id("voided_by").nullable().references("users").null_on_delete();
            table.foreign_id("exchange_of_transaction_id").nullable().references("transactions").null_on_delete();
        })
        .await
}
