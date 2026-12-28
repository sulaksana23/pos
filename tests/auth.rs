use app::models::{Role, User};
use app::testing;
use laravel::model::create;
use laravel::testing::prelude::*;

fn open_registration() -> Application {
    testing::configure().with_env("POS_ALLOW_REGISTRATION", "true").create()
}

fn register_form<'a>(name: &'a str, email: &'a str) -> [(&'a str, &'a str); 4] {
    [
        ("name", name),
        ("email", email),
        ("password", "password123"),
        ("password_confirmation", "password123"),
    ]
}

#[laravel::test]
async fn guests_are_redirected_to_login(app: Application) {
    app.get("/kasir").await.assert_redirect_to("/login");
    app.get("/products").await.assert_redirect_to("/login");
    app.get("/categories").await.assert_redirect_to("/login");
    app.get("/transactions").await.assert_redirect_to("/login");
}

#[laravel::test]
async fn the_home_page_sends_signed_in_users_to_the_kasir(app: Application) -> laravel::Result<()> {
    let user = User::factory().create().await?;

    app.get("/").acting_as(&user).await.assert_redirect_to("/kasir");

    Ok(())
}

#[laravel::test]
async fn the_first_registered_user_becomes_the_superadmin(app: Application) -> laravel::Result<()> {
    let response = app
        .post("/register")
        .form(register_form("Pemilik", "owner@example.com"))
        .await;

    let user = User::query()
        .filter(User::email.eq("owner@example.com"))
        .first_or_fail()
        .await?;

    assert_eq!(user.role, Role::Superadmin);
    assert!(user.active);

    response.assert_redirect_to("/kasir").assert_authenticated_as(&user);

    Ok(())
}

#[laravel::test]
async fn registration_is_closed_once_users_exist(app: Application) -> laravel::Result<()> {
    User::factory().create().await?;

    app.get("/register").await.assert_not_found();
    app.post("/register")
        .form(register_form("Penyusup", "intruder@example.com"))
        .await
        .assert_not_found();

    let intruder = User::query()
        .filter(User::email.eq("intruder@example.com"))
        .first()
        .await?;

    assert!(intruder.is_none());

    Ok(())
}

#[laravel::test(app = open_registration)]
async fn new_accounts_register_as_kasir_when_sign_ups_are_allowed(app: Application) -> laravel::Result<()> {
    User::factory().create().await?;

    let response = app
        .post("/register")
        .form(register_form("Kasir Baru", "kasir@example.com"))
        .await;

    let user = User::query()
        .filter(User::email.eq("kasir@example.com"))
        .first_or_fail()
        .await?;

    assert_eq!(user.role, Role::Kasir);

    response.assert_redirect_to("/kasir").assert_authenticated_as(&user);

    Ok(())
}

#[laravel::test]
async fn users_can_sign_in_and_sign_out(app: Application) -> laravel::Result<()> {
    let user = User::factory().create().await?;

    let login = app
        .post("/login")
        .form([("email", user.email.as_str()), ("password", "password")])
        .await;

    login.assert_redirect_to("/kasir").assert_authenticated_as(&user);

    app.post("/logout")
        .with_cookies_from(&login)
        .await
        .assert_redirect_to("/login")
        .assert_guest();

    Ok(())
}

#[laravel::test]
async fn a_wrong_password_is_rejected(app: Application) -> laravel::Result<()> {
    let user = User::factory().create().await?;

    app.post("/login")
        .from("/login")
        .form([("email", user.email.as_str()), ("password", "wrong-password")])
        .await
        .assert_redirect_back_with_errors(&["email"])
        .assert_guest();

    Ok(())
}

#[laravel::test]
async fn a_deactivated_account_cannot_sign_in(app: Application) -> laravel::Result<()> {
    let user = User::factory().inactive().create().await?;

    app.post("/login")
        .from("/login")
        .form([("email", user.email.as_str()), ("password", "password")])
        .await
        .assert_redirect_back_with_errors(&["email"])
        .assert_guest();

    Ok(())
}

#[laravel::test]
async fn a_wrong_password_is_rate_limited_after_five_attempts(app: Application) -> laravel::Result<()> {
    let user = User::factory().create().await?;

    for _ in 0..5 {
        app.post("/login")
            .from("/login")
            .form([("email", user.email.as_str()), ("password", "wrong-password")])
            .await
            .assert_redirect_back_with_errors(&["email"]);
    }

    let blocked = app
        .post("/login")
        .from("/login")
        .form([("email", user.email.as_str()), ("password", "password")])
        .await;

    blocked.assert_redirect_back_with_errors(&["email"]).assert_guest();

    Ok(())
}

#[laravel::test]
async fn a_deactivated_session_is_signed_out_on_the_next_request(app: Application) -> laravel::Result<()> {
    let user = User::factory().inactive().create().await?;

    app.get("/kasir").acting_as(&user).await.assert_redirect_to("/login");

    Ok(())
}

#[laravel::test]
async fn the_login_page_offers_registration_until_the_first_account_exists(app: Application) -> laravel::Result<()> {
    app.get("/login")
        .await
        .assert_inertia()
        .component("Auth/Login")
        .equals("registrationOpen", true);

    User::factory().create().await?;

    app.get("/login")
        .await
        .assert_inertia()
        .component("Auth/Login")
        .equals("registrationOpen", false);

    Ok(())
}

#[laravel::test]
async fn signed_in_users_are_sent_away_from_the_login_page(app: Application) -> laravel::Result<()> {
    let user = User::factory().create().await?;

    app.get("/login").acting_as(&user).await.assert_redirect_to("/kasir");

    Ok(())
}

#[laravel::test]
async fn created_accounts_default_to_the_kasir_role(_app: Application) -> laravel::Result<()> {
    let user = create!(User {
        name: "Kasir",
        email: "kasir@example.com",
        password: "password"
    })
    .await?;

    assert_eq!(user.role, Role::Kasir);
    assert!(user.active);

    Ok(())
}

#[laravel::test]
async fn login_attempts_are_limited_per_ip_across_emails(app: Application) -> laravel::Result<()> {
    let user = User::factory().create().await?;

    for attempt in 0..20 {
        app.post("/login")
            .from("/login")
            .form([
                ("email", format!("orang{attempt}@example.com")),
                ("password", "wrong-password".to_owned()),
            ])
            .await
            .assert_redirect_back_with_errors(&["email"]);
    }

    app.post("/login")
        .from("/login")
        .form([("email", user.email.as_str()), ("password", "password")])
        .await
        .assert_redirect_back_with_errors(&["email"])
        .assert_guest();

    Ok(())
}
