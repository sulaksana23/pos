use laravel::prelude::*;

use crate::actions::product_photos;

/// A product photo, public because the table order page shows it too.
pub async fn show(Params(product): Params<u64>) -> laravel::Result<Response> {
    let Some((mime, bytes)) = product_photos::find(product).await? else {
        laravel::abort!(404);
    };

    Ok(bytes.with_headers([
        ("content-type", mime),
        ("cache-control", "public, max-age=31536000, immutable".to_owned()),
        ("x-content-type-options", "nosniff".to_owned()),
    ]))
}
