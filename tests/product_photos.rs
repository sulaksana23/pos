use app::models::{Product, ProductPhoto, User};
use laravel::testing::prelude::*;
use serde_json::{Value, json};

/// The first bytes of a PNG, which is all the server looks at.
const PNG: &str = "data:image/png;base64,iVBORw0KGgo=";
const JPEG: &str = "data:image/jpeg;base64,/9j/4A==";

fn form(extra: Value) -> Value {
    let mut form = json!({
        "sku": "KP-1", "name": "Kopi", "price": 10_000, "stock": 5, "is_active": true,
    });
    form.as_object_mut().unwrap().extend(extra.as_object().unwrap().clone());

    form
}

#[laravel::test]
async fn a_photo_is_stored_replaced_and_removed(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    app.post("/products")
        .acting_as(&admin)
        .json(form(json!({ "photo": PNG })))
        .await
        .assert_redirect_to("/products");

    let product = Product::query().first_or_fail().await?;
    let first = product.image.clone().unwrap();
    // Customers at the table see it too, so it needs no sign-in.
    app.get(&first)
        .await
        .assert_ok()
        .assert_header("content-type", "image/png")
        .assert_header("x-content-type-options", "nosniff");

    let edit = format!("/products/{}", product.id);
    let kept = form(json!({ "image": first }));
    app.put(&edit)
        .acting_as(&admin)
        .json(kept)
        .await
        .assert_redirect_to("/products");
    assert_eq!(ProductPhoto::query().count().await?, 1);

    app.put(&edit)
        .acting_as(&admin)
        .json(form(json!({ "image": first, "photo": JPEG })))
        .await
        .assert_redirect_to("/products");
    let second = Product::find_or_fail(product.id).await?.image.unwrap();
    assert_ne!(first, second);
    assert_eq!(ProductPhoto::query().first_or_fail().await?.mime, "image/jpeg");

    app.put(&edit)
        .acting_as(&admin)
        .json(form(json!({ "image": null })))
        .await
        .assert_redirect_to("/products");
    assert_eq!(Product::find_or_fail(product.id).await?.image, None);
    assert_eq!(ProductPhoto::query().count().await?, 0);
    app.get(&second).await.assert_not_found();

    Ok(())
}

#[laravel::test]
async fn only_small_pictures_are_accepted(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;
    let large = format!("data:image/jpeg;base64,/9j/{}", "A".repeat(1_400_000));

    for photo in ["data:image/svg+xml;base64,PHN2Zz4=", "bukan foto", large.as_str()] {
        app.post("/products")
            .acting_as(&admin)
            .json(form(json!({ "photo": photo })))
            .await
            .assert_invalid(&["photo"]);
    }
    assert_eq!(Product::query().count().await?, 0);

    Ok(())
}
