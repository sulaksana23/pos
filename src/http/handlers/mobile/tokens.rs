use laravel::auth::{Auth, PersonalAccessToken};
use laravel::hash::Password;
use laravel::http::NoContent;
use laravel::prelude::*;
use laravel::rate_limit::{self, Limit};
use laravel::validation::{ValidRequest, invalid};
use serde_json::{Value, json};

use crate::models::User;

/// A phone that hasn't signed in again for this long has to.
const TOKEN_DAYS: i64 = 90;

#[laravel::input]
#[validate(anyone)]
pub struct DeviceLogin {
    #[transform(lowercase)]
    #[validate(required, email)]
    pub email: String,
    #[validate(required)]
    pub password: Password,
    #[validate(required, max_length(100))]
    pub device_name: String,
}

pub async fn store(auth: Auth<User>, input: ValidRequest<DeviceLogin>) -> laravel::Result<Json<Value>> {
    let (form, request) = input.into_parts();
    // The web login's keys, so guesses here and there count together.
    let throttle_key = format!("login:{}|{}", form.email, request.ip_network());
    let ip_throttle_key = format!("login-ip:{}", request.ip_network());

    for (key, limit) in [
        (&ip_throttle_key, Limit::per_minute(20)),
        (&throttle_key, Limit::per_minute(5)),
    ] {
        if let Err(error) = rate_limit::attempt(key, limit).await? {
            invalid!(email => format!(
                "Terlalu banyak percobaan masuk. Coba lagi dalam {} detik.",
                error.retry_after().as_millis().div_ceil(1000).max(1),
            ));
        }
    }

    let Some(user) = auth
        .validate(&form.email, &form.password)
        .await?
        .filter(|user| user.active)
    else {
        invalid!(email => "Email atau password salah, atau akun sudah dinonaktifkan.");
    };

    let token = PersonalAccessToken::create(&user, &form.device_name)
        .expires_in((TOKEN_DAYS * 24).hours())
        .await?;

    rate_limit::clear(&throttle_key).await?;

    Ok(Json(json!({ "token": token.plain_text() })))
}

pub async fn destroy(auth: Auth<User>) -> laravel::Result<NoContent> {
    auth.token().await?.or_abort(401)?.revoke().await?;

    Ok(NoContent)
}
