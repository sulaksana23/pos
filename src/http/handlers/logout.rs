use laravel::auth::Auth;
use laravel::inertia::Inertia;
use laravel::prelude::*;

use crate::http::handlers::login;
use crate::models::User;

pub async fn store(auth: Auth<User>, inertia: Inertia) -> laravel::Result<Redirect> {
    auth.logout().await?;

    inertia.clear_history();

    Ok(redirect!(login::create))
}
