use laravel::prelude::*;

use crate::http::handlers::kasir;

pub async fn show() -> Redirect {
    redirect!(kasir::index)
}
