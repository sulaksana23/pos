use laravel::auth::{Authenticate, RedirectIfAuthenticated};
use laravel::prelude::*;
use laravel::routing::resource;

use crate::http::handlers::{categories, home, kasir, login, logout, products, register, transactions};
use crate::http::middleware::{ensure_active, ensure_admin};

pub fn routes(route: &mut Router) {
    route.get("/", home::show);

    route.middleware(RedirectIfAuthenticated).group(|route| {
        route.get("/login", login::create);
        route.post("/login", login::store);
        route.get("/register", register::create);
        route.post("/register", register::store);
    });

    route.post("/logout", logout::store);

    route.middleware((Authenticate, ensure_active)).group(|route| {
        route.get("/kasir", kasir::index);
        route.post("/kasir", kasir::store);

        resource!(transactions::{index, show});
        resource!(transactions::receipt).single();
        resource!(products::{index});

        route.middleware(ensure_admin).group(|route| {
            resource!(categories::{index, store, update, destroy});
            resource!(products::{create, store, edit, update, destroy});
        });
    });

    route.fallback(async || laravel::abort(404));
}
