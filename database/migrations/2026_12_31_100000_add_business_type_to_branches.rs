use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .alter("branches", |table| {
            table.string("business_type").length(16).default("restaurant");
        })
        .await?;

    // The shop-wide choice from 0.9.0 becomes every branch's starting point.
    tx.query("UPDATE branches SET business_type = 'retail' \
         WHERE EXISTS (SELECT 1 FROM settings WHERE key = 'business_type' AND value = 'retail')").statement().await?;
    tx.query("DELETE FROM settings WHERE key = 'business_type'").statement().await?;

    // The first admin owns the shop and keeps the power to open every branch.
    tx.query("UPDATE users SET role = 'superadmin' \
         WHERE id = (SELECT min(id) FROM users WHERE role = 'admin')").statement().await?;

    Ok(())
}
