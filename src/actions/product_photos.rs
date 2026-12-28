use base64::Engine;
use base64::engine::general_purpose::STANDARD;
use laravel::model::{create, update};
use laravel::validation::invalid;
use sha2::{Digest, Sha256};

use crate::models::{Product, ProductPhoto};

const MAX_BYTES: usize = 1024 * 1024;

/// Stores a photo sent as a `data:` URL and points the product at it. The address changes with the
/// picture, so browsers can keep each one forever.
pub async fn save(product_id: u64, data_url: &str) -> laravel::Result<()> {
    let encoded = data_url.split_once("base64,").map_or("", |(_, data)| data);
    let bytes = STANDARD.decode(encoded).unwrap_or_default();

    let Some(mime) = mime_of(&bytes) else {
        invalid!(photo => "Foto harus berupa JPG, PNG, atau WebP.");
    };

    if bytes.len() > MAX_BYTES {
        invalid!(photo => "Ukuran foto paling besar 1 MB.");
    }

    remove(product_id).await?;
    create!(ProductPhoto {
        product_id,
        mime,
        data: encoded,
    })
    .await?;

    let version = hex::encode(&Sha256::digest(&bytes)[..4]);
    update!(Product::query().filter(Product::id.eq(product_id)) {
        image: Some(format!("{}?v={version}", path(product_id))),
    })
    .await?;

    Ok(())
}

/// Drops the stored photo once the product points at another picture, or at none.
pub async fn remove_unused(product_id: u64, image: Option<&str>) -> laravel::Result<()> {
    if image.is_some_and(|image| image.starts_with(&path(product_id))) {
        return Ok(());
    }

    remove(product_id).await
}

/// The picture and its type.
pub async fn find(product_id: u64) -> laravel::Result<Option<(String, Vec<u8>)>> {
    let photo = ProductPhoto::query()
        .filter(ProductPhoto::product_id.eq(product_id))
        .first()
        .await?;

    Ok(match photo {
        Some(photo) => Some((
            photo.mime,
            STANDARD
                .decode(photo.data)
                .map_err(|error| laravel::Error::msg(error.to_string()))?,
        )),
        None => None,
    })
}

async fn remove(product_id: u64) -> laravel::Result<()> {
    ProductPhoto::query()
        .filter(ProductPhoto::product_id.eq(product_id))
        .delete()
        .await?;

    Ok(())
}

fn path(product_id: u64) -> String {
    format!("/product-photos/{product_id}")
}

/// Read from the picture itself, since the browser can claim any type.
fn mime_of(bytes: &[u8]) -> Option<&'static str> {
    match bytes {
        [0xFF, 0xD8, 0xFF, ..] => Some("image/jpeg"),
        [0x89, b'P', b'N', b'G', b'\r', b'\n', 0x1A, b'\n', ..] => Some("image/png"),
        [b'R', b'I', b'F', b'F', _, _, _, _, b'W', b'E', b'B', b'P', ..] => Some("image/webp"),
        _ => None,
    }
}
