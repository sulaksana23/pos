use laravel::auth::Auth;
use laravel::hash::Password;
use laravel::inertia::{self, Page};
use laravel::model::create;
use laravel::prelude::*;
use laravel::rate_limit::{self, Limit};
use laravel::validation::{ValidRequest, ValidatesRequest, invalid};

use crate::config::pos::Pos;
use crate::http::handlers::kasir;
use crate::models::{Role, User};

#[laravel::input]
pub struct Registration {
    #[validate(required, max_length(255))]
    pub name: String,
    #[validate(required, lowercase, email, max_length(255), unique(User::email))]
    pub email: String,
    #[validate(required, password, confirmed)]
    pub password: Password,
}

impl ValidatesRequest for Registration {
    // A closed registration answers 404 rather than 403, so the page looks like it doesn't exist...
    async fn authorize(_request: &Request) -> laravel::Result<bool> {
        if !is_open().await? {
            laravel::abort!(404);
        }

        Ok(true)
    }
}

pub async fn create() -> laravel::Result<Page> {
    if !is_open().await? {
        laravel::abort!(404);
    }

    Ok(inertia::render("Auth/Register", ()))
}

pub async fn store(auth: Auth<User>, input: ValidRequest<Registration>) -> laravel::Result<Redirect> {
    let (form, request) = input.into_parts();
    let throttle_key = format!("register:{}|{}", form.email, request.ip_network());
    let ip_throttle_key = format!("register-ip:{}", request.ip_network());

    for (key, limit) in [
        (&ip_throttle_key, Limit::per_minute(20)),
        (&throttle_key, Limit::per_minute(5)),
    ] {
        if let Err(error) = rate_limit::attempt(key, limit).await? {
            invalid!(email => format!(
                "Terlalu banyak percobaan pendaftaran. Coba lagi dalam {} detik.",
                error.retry_after().as_millis().div_ceil(1000).max(1),
            ));
        }
    }

    let role = if User::query().exists().await? {
        Role::Kasir
    } else {
        Role::Superadmin
    };

    let user = create!(User {
        name: &form.name,
        email: &form.email,
        password: &form.password,
        role,
    })
    .await?;

    auth.login(&user).await?;

    Ok(redirect!(kasir::index))
}

/// Registration stays open until the first account (the store's admin) exists, unless the
/// store opts into public sign-ups.
pub async fn is_open() -> laravel::Result<bool> {
    if laravel::config().section::<Pos>().allow_registration {
        return Ok(true);
    }

    Ok(!User::query().exists().await?)
}
