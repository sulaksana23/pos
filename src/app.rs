use laravel::foundation::ApplicationBuilder;
use laravel::{Application, inertia, model};

use crate::http::middleware::{HandleInertiaRequests, use_branch};
use crate::models::User;
use crate::routes;
use crate::support::money;

laravel::db::migrations!(fn migrations = "database/migrations");

pub fn configure() -> ApplicationBuilder {
    Application::configure()
        .with_migrations(migrations())
        .with_schema(laravel::db::schema!("database/schema"))
        .with_auth(|auth, _| {
            auth.session::<model::Users<User>>();
            auth.tokens().prefix("pos_");
        })
        .with_routing(|routing, _| {
            routing
                .web(routes::web::routes)
                .api(routes::api::routes)
                .channels(routes::channels::routes)
                .health("/up");
        })
        .with_middleware(|middleware, _| {
            // Cloudflare Tunnel / reverse proxy on this machine forwards HTTPS as X-Forwarded-*.
            middleware.trust_proxies(["127.0.0.1/32", "::1/128"]);
            middleware.web(|web| {
                web.append(use_branch);
                web.append(inertia::middleware(HandleInertiaRequests));
            });
            middleware.api(|api| {
                api.append(use_branch);
            });
        })
        .with_views(|views, _| {
            views.minijinja(|environment| {
                environment.add_filter("rupiah", money::rupiah);
            });
        })
}

pub fn create() -> Application {
    configure().create()
}
