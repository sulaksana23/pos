use laravel::auth::Auth;
use laravel::http::{Next, middleware};
use laravel::inertia;
use laravel::prelude::*;

use crate::http::handlers::{kasir, login};
use crate::models::{Branch, User};

/// Logs out users whose account an admin has deactivated since they signed in.
#[middleware]
pub async fn ensure_active(auth: Auth<User>, request: Request, next: Next) -> laravel::Result<Response> {
    if auth.user().await?.is_some_and(|user| !user.active) {
        auth.logout().await?;
        inertia::flash("error", "Akun Anda sudah dinonaktifkan. Hubungi admin toko.")?;

        return Ok(redirect!(login::create).into_response());
    }

    Ok(next.run(request).await)
}

/// Table service (dine-in, kitchen, reservations, open bills, self-order) only exists for restaurants.
#[middleware]
pub async fn serves_tables(request: Request, next: Next) -> laravel::Result<Response> {
    if !Branch::serves_tables().await? {
        laravel::abort!(404, "Fitur ini hanya untuk restoran atau kafe.");
    }

    Ok(next.run(request).await)
}

#[middleware]
pub async fn ensure_superadmin(auth: Auth<User>, request: Request, next: Next) -> laravel::Result<Response> {
    if !auth.user().await?.is_some_and(|user| user.is_superadmin()) {
        laravel::abort!(403, "Hanya superadmin yang boleh membuka dan mengatur cabang.");
    }

    Ok(next.run(request).await)
}

#[middleware]
pub async fn ensure_admin(auth: Auth<User>, request: Request, next: Next) -> laravel::Result<Response> {
    if !auth.user().await?.is_some_and(|user| user.is_admin()) {
        laravel::abort!(403, "Hanya admin yang boleh melakukan aksi ini.");
    }

    Ok(next.run(request).await)
}

/// Cashiers only sell: pages meant for managing the shop send them back to the cashier page.
#[middleware]
pub async fn admin_or_kasir_page(auth: Auth<User>, request: Request, next: Next) -> laravel::Result<Response> {
    if !auth.user().await?.is_some_and(|user| user.is_admin()) {
        return Ok(redirect!(kasir::index).into_response());
    }

    Ok(next.run(request).await)
}
