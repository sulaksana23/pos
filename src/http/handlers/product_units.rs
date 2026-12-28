use laravel::inertia;
use laravel::model::create;
use laravel::prelude::*;
use laravel::validation::invalid;

use crate::models::{OpenBillItem, Product, ProductUnit};

#[laravel::input]
#[validate(authenticated)]
pub struct ProductUnitForm {
    #[validate(required, max_length(20))]
    pub name: String,
    #[validate(required, min_value(2), max_value(100_000))]
    pub qty: i64,
    #[validate(required, min_value(1), max_value(1_000_000_000))]
    pub price: i64,
    #[validate(max_length(64))]
    pub barcode: Option<String>,
}

pub async fn store(product: Product, Valid(form): Valid<ProductUnitForm>) -> laravel::Result<Redirect> {
    let name = form.name.trim();
    let barcode = form.barcode.as_deref().map(str::trim).filter(|code| !code.is_empty());

    let taken_name = ProductUnit::query()
        .filter(ProductUnit::product_id.eq(product.id) & ProductUnit::name.eq(name))
        .exists()
        .await?;

    if taken_name {
        invalid!(name => format!("{} sudah punya satuan {name}.", product.name));
    }

    if let Some(barcode) = barcode {
        let taken = ProductUnit::query()
            .filter(ProductUnit::barcode.eq(barcode))
            .exists()
            .await?
            || Product::query().filter(Product::barcode.eq(barcode)).exists().await?;

        if taken {
            invalid!(barcode => "Barcode ini sudah dipakai produk atau satuan lain.");
        }
    }

    create!(ProductUnit {
        product_id: product.id,
        name,
        qty: form.qty,
        price: form.price,
        barcode,
    })
    .await?;
    inertia::flash("success", format!("Satuan {name} ditambahkan."))?;

    Ok(Redirect::to(format!("/products/{}/edit", product.id)))
}

pub async fn destroy(product: Product, unit: ProductUnit) -> laravel::Result<Redirect> {
    if unit.product_id != product.id {
        laravel::abort!(404);
    }

    if OpenBillItem::query()
        .filter(OpenBillItem::unit_id.eq(unit.id))
        .exists()
        .await?
    {
        inertia::flash(
            "error",
            format!("Satuan {} masih ada di pesanan yang belum dibayar.", unit.name),
        )?;

        return Ok(Redirect::to(format!("/products/{}/edit", product.id)));
    }

    ProductUnit::query()
        .filter(ProductUnit::id.eq(unit.id))
        .delete()
        .await?;
    inertia::flash("success", format!("Satuan {} dihapus.", unit.name))?;

    Ok(Redirect::to(format!("/products/{}/edit", product.id)))
}
