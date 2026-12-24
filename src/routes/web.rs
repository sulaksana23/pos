use laravel::auth::{Authenticate, RedirectIfAuthenticated};
use laravel::prelude::*;
use laravel::routing::resource;

use crate::http::handlers::{
    categories, customers, home, kasir, login, logout, modifier_groups, products, register, transactions, vouchers,
};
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

        route.get("/vouchers/check", vouchers::check);
        route.get("/customers/search", customers::search);
        route.get("/customers", customers::index);
        route.post("/customers", customers::store);
        route.get("/customers/{customer}", customers::show);

        route.middleware(ensure_admin).group(|route| {
            resource!(categories::{index, store, update, destroy});
            resource!(products::{create, store, edit, update, destroy});
            resource!(customers::{edit, update, destroy});
            resource!(vouchers::{index, store, edit, update, destroy});
            resource!(modifier_groups::{index, create, store, edit, update, destroy});
        });
    });

    route.fallback(async || laravel::abort(404));
}
