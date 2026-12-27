use app::models::User;
use laravel::testing::prelude::*;

#[laravel::test]
async fn signed_in_staff_open_the_customer_display(app: Application) -> laravel::Result<()> {
    let cashier = User::factory().create().await?;

    app.get("/customer-display").await.assert_redirect_to("/login");
    app.get("/customer-display")
        .acting_as(&cashier)
        .await
        .assert_inertia()
        .component("CustomerDisplay")
        .has("storeName");

    Ok(())
}
