use laravel::http::middleware::Throttle;
use laravel::http::{Next, middleware};
use laravel::prelude::*;

/// Limits QR orders and cancellations to ten per minute for each table token and client.
#[middleware]
pub async fn throttle_self_order(request: Request, next: Next) -> laravel::Result<Response> {
    let token = request.route("token").unwrap_or_default();

    Throttle::per_minute(10)
        .bucket("self-order")
        .by(format!("{token}|{}", request.ip_network()))
        .handle(request, next)
        .await
}
