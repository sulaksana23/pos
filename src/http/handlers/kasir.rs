use laravel::inertia::{self, Page, props};
use laravel::numeric::Decimal;
use laravel::prelude::*;
use serde::Serialize;

use crate::actions::sales::{self, Payment, Sale, SaleLine};
use crate::config::pos::Pos;
use crate::http::handlers::transactions;
use crate::models::{PaymentMethod, Product, Transaction, User};

#[laravel::input]
#[validate(authenticated)]
pub struct NewSale {
    #[validate(required, min_items(1))]
    pub items: Vec<NewSaleItem>,
    #[validate(min_value(0), required_without(payments))]
    pub cash: Option<i64>,
    #[validate(min_items(1), required_without(cash))]
    pub payments: Option<Vec<NewSalePayment>>,
    #[validate(min_value(0))]
    pub discount: Option<i64>,
    #[validate(min_value(0), max_value(100))]
    pub tax_rate: Option<Decimal>,
    #[validate(one_of([PaymentMethod::Cash, PaymentMethod::Qris, PaymentMethod::Transfer, PaymentMethod::Card]))]
    pub payment_method: Option<PaymentMethod>,
}

#[laravel::input]
pub struct NewSaleItem {
    #[validate(required, exists(Product::id))]
    pub product_id: u64,
    #[validate(required, min_value(1), max_value(999))]
    pub qty: i64,
    #[validate(min_value(0))]
    pub discount: Option<i64>,
}

#[laravel::input]
pub struct NewSalePayment {
    #[validate(required, one_of([PaymentMethod::Cash, PaymentMethod::Qris, PaymentMethod::Transfer, PaymentMethod::Card]))]
    pub method: PaymentMethod,
    #[validate(required, min_value(1), max_value(1_000_000_000))]
    pub amount: i64,
}

impl NewSale {
    fn into_sale(self) -> Sale {
        let lines = self.items.into_iter().map(|item| SaleLine {
            product_id: item.product_id,
            qty: item.qty,
            discount: item.discount.unwrap_or(0),
        });

        Sale {
            lines: sales::merge_lines(lines),
            cash: self.cash.unwrap_or(0),
            payment_method: self.payment_method.unwrap_or(PaymentMethod::Cash),
            discount: self.discount.unwrap_or(0),
            tax_rate: self.tax_rate.unwrap_or_default().round(2),
            payments: self.payments.map(|payments| {
                payments
                    .into_iter()
                    .map(|payment| Payment {
                        method: payment.method,
                        amount: payment.amount,
                    })
                    .collect()
            }),
        }
    }
}

#[derive(Serialize)]
struct KasirProduct {
    id: u64,
    sku: String,
    name: String,
    category: Option<String>,
    price: i64,
    stock: i64,
}

#[laravel::auth::page(home)]
pub async fn index() -> laravel::Result<Page> {
    let products: Vec<KasirProduct> = Product::query()
        .filter(Product::active())
        .order_by(Product::name)
        .get()
        .await?
        .into_iter()
        .map(|product| KasirProduct {
            id: product.id,
            sku: product.sku,
            name: product.name,
            category: product.category,
            price: product.price,
            stock: product.stock,
        })
        .collect();

    let default_tax_rate = laravel::config().section::<Pos>().tax_rate.to_f64().unwrap_or(0.0);

    Ok(inertia::render(
        "Kasir",
        props! { products, defaultTaxRate => default_tax_rate },
    ))
}

pub async fn store(
    Authenticated(cashier): Authenticated<User>,
    Valid(input): Valid<NewSale>,
) -> laravel::Result<Json<SaleReceipt>> {
    let transaction = sales::create(&input.into_sale(), &cashier).await?;

    Ok(Json(SaleReceipt::new(&transaction)?))
}

/// The receipt summary the cashier screen shows once a sale is recorded.
#[derive(Serialize)]
pub struct SaleReceipt {
    id: u64,
    receipt_no: String,
    receipt_url: String,
    date: String,
    items: Vec<SaleReceiptItem>,
    subtotal: i64,
    discount: i64,
    tax_rate: f64,
    tax: i64,
    total: i64,
    cash: i64,
    change: i64,
    payment_method: PaymentMethod,
    payment_method_label: &'static str,
    payments: Vec<SaleReceiptPayment>,
}

#[derive(Serialize)]
struct SaleReceiptItem {
    name: String,
    price: i64,
    qty: i64,
    subtotal: i64,
    discount: i64,
    net_subtotal: i64,
}

#[derive(Serialize)]
struct SaleReceiptPayment {
    method: PaymentMethod,
    method_label: &'static str,
    amount: i64,
}

impl SaleReceipt {
    fn new(transaction: &Transaction) -> laravel::Result<Self> {
        Ok(Self {
            id: transaction.id,
            receipt_no: transaction.receipt_no.clone(),
            receipt_url: route!(transactions::receipt::show, transaction)?,
            date: transaction.created_at.format("%d/%m/%Y %H:%M").to_string(),
            items: transaction
                .items
                .iter()
                .map(|item| SaleReceiptItem {
                    name: item.product_name.clone(),
                    price: item.price,
                    qty: item.qty,
                    subtotal: item.subtotal,
                    discount: item.discount,
                    net_subtotal: item.net_subtotal(),
                })
                .collect(),
            subtotal: transaction.subtotal,
            discount: transaction.discount,
            tax_rate: transaction.tax_rate.to_f64().unwrap_or(0.0),
            tax: transaction.tax,
            total: transaction.total,
            cash: transaction.cash,
            change: transaction.change,
            payment_method: transaction.payment_method,
            payment_method_label: transaction.payment_method.label(),
            payments: transaction
                .payments
                .iter()
                .map(|payment| SaleReceiptPayment {
                    method: payment.method,
                    method_label: payment.method.label(),
                    amount: payment.amount,
                })
                .collect(),
        })
    }
}
