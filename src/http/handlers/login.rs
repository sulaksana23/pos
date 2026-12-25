use laravel::auth::Auth;
use laravel::hash::Password;
use laravel::inertia::{self, Page, props};
use laravel::prelude::*;
use laravel::rate_limit::{self, Limit};
use laravel::validation::{ValidRequest, invalid};

use crate::http::handlers::{kasir, register};
use crate::models::User;

#[laravel::input]
#[validate(anyone)]
pub struct Login {
    #[transform(lowercase)]
    #[validate(required, email)]
    pub email: String,
    #[validate(required)]
    pub password: Password,
    #[serde(default)]
    pub remember: bool,
}

#[laravel::auth::page(login)]
pub async fn create() -> laravel::Result<Page> {
    let registration_open = register::is_open().await?;

    Ok(inertia::render(
        "Auth/Login",
        props! { registrationOpen => registration_open },
    ))
}

pub async fn store(auth: Auth<User>, input: ValidRequest<Login>) -> laravel::Result<Redirect> {
    let (form, request) = input.into_parts();
    let throttle_key = format!("login:{}|{}", form.email, request.ip_network());
    let ip_throttle_key = format!("login-ip:{}", request.ip_network());

    if let Err(error) = rate_limit::attempt(&ip_throttle_key, Limit::per_minute(20)).await? {
        invalid!(email => format!(
            "Terlalu banyak percobaan masuk. Coba lagi dalam {} detik.",
            error.retry_after().as_millis().div_ceil(1000).max(1),
        ));
    }

    if let Err(error) = rate_limit::attempt(&throttle_key, Limit::per_minute(5)).await? {
        invalid!(email => format!(
            "Terlalu banyak percobaan masuk. Coba lagi dalam {} detik.",
            error.retry_after().as_millis().div_ceil(1000).max(1),
        ));
    }

    // Deactivated accounts fail like a wrong password, so the form doesn't reveal which accounts exist...
    let Some(user) = auth
        .validate(&form.email, &form.password)
        .await?
        .filter(|user| user.active)
    else {
        invalid!(email => "Email atau password salah, atau akun sudah dinonaktifkan.");
    };

    auth.login(&user).remember(form.remember).await?;
    rate_limit::clear(&throttle_key).await?;

    Ok(Redirect::intended(kasir::index, ()))
}
