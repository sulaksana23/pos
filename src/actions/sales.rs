use std::collections::HashMap;
use std::time::Duration;

use laravel::db;
use laravel::model::{create, update};
use laravel::numeric::Decimal;
use laravel::prelude::*;
use laravel::validation::invalid;

use crate::models::{PaymentMethod, Product, Transaction, TransactionPayment, User};

const RECEIPT_ATTEMPTS: u32 = 5;

/// One cart line as the cashier sent it, after duplicate lines have been merged.
#[derive(Clone, Debug, PartialEq, Eq)]
pub struct SaleLine {
    pub product_id: u64,
    pub qty: i64,
    pub discount: i64,
}

#[derive(Clone, Copy, Debug, PartialEq, Eq)]
pub struct Payment {
    pub method: PaymentMethod,
    pub amount: i64,
}

/// A checkout from the cashier screen.
#[derive(Clone, Debug)]
pub struct Sale {
    pub lines: Vec<SaleLine>,
    pub cash: i64,
    pub payment_method: PaymentMethod,
    pub discount: i64,
    pub tax_rate: Decimal,
    pub payments: Option<Vec<Payment>>,
}

/// Records a sale and takes its items out of stock in a fresh database transaction, retrying
/// when a concurrent sale claims the same receipt number first.
pub async fn create(sale: &Sale, cashier: &User) -> laravel::Result<Transaction> {
    let mut attempt = 1;

    loop {
        match db::transaction(async |_| record(sale, cashier).await).await {
            Err(error) if db::is_unique_violation(&error) && attempt < RECEIPT_ATTEMPTS => {
                tokio::time::sleep(Duration::from_millis(10 * u64::from(attempt))).await;
                attempt += 1;
            }
            result => return result,
        }
    }
}

/// Merges cart lines for the same product, summing their quantities and item discounts.
pub fn merge_lines(lines: impl IntoIterator<Item = SaleLine>) -> Vec<SaleLine> {
    let mut merged: Vec<SaleLine> = Vec::new();

    for line in lines {
        match merged
            .iter_mut()
            .find(|existing| existing.product_id == line.product_id)
        {
            Some(existing) => {
                existing.qty += line.qty;
                existing.discount += line.discount;
            }
            None => merged.push(line),
        }
    }

    merged
}

/// Records the sale; callers run it inside a database transaction.
async fn record(sale: &Sale, cashier: &User) -> laravel::Result<Transaction> {
    let products = lock_products(&sale.lines).await?;

    let mut subtotal = 0;
    let mut item_discount = 0;

    for line in &sale.lines {
        let product = &products[&line.product_id];
        let line_subtotal = product.price * line.qty;

        if line.discount > line_subtotal {
            invalid!(items => format!("Diskon item {} melebihi subtotal baris.", product.name));
        }

        subtotal += line_subtotal;
        item_discount += line.discount;
    }

    if sale.discount > subtotal - item_discount {
        invalid!(discount => "Diskon transaksi tidak boleh melebihi subtotal setelah diskon item.");
    }

    // The discount column keeps every discount so that total = subtotal - discount + tax holds...
    let discount = item_discount + sale.discount;
    let tax = tax_for(subtotal - discount, &sale.tax_rate);
    let total = subtotal - discount + tax;
    let settlement = settle(sale, total)?;

    let transaction = create!(Transaction {
        receipt_no: next_receipt_no().await?,
        user: cashier,
        subtotal,
        discount,
        tax_rate: &sale.tax_rate,
        tax,
        total,
        cash: settlement.cash,
        change: settlement.change,
        payment_method: settlement.method,
    })
    .await?;

    for payment in &settlement.payments {
        create!(TransactionPayment {
            transaction_id: transaction.id,
            method: payment.method,
            amount: payment.amount,
        })
        .await?;
    }

    for line in &sale.lines {
        let product = &products[&line.product_id];

        create!(transaction.items() {
            product_id: product.id,
            product_name: &product.name,
            product_category: product.category.clone(),
            price: product.price,
            cost: product.cost,
            qty: line.qty,
            subtotal: product.price * line.qty,
            discount: line.discount,
        })
        .await?;

        update!(Product::query().filter(Product::id.eq(product.id)) { stock -= line.qty }).await?;
    }

    Transaction::query()
        .with((Transaction::user, Transaction::items, Transaction::payments))
        .find_or_fail(transaction.id)
        .await
}

/// Locks the sale's product rows so concurrent sales can't oversell, and checks each product
/// can cover the total quantity the sale asks for.
async fn lock_products(lines: &[SaleLine]) -> laravel::Result<HashMap<u64, Product>> {
    let ids: Vec<u64> = lines.iter().map(|line| line.product_id).collect();

    let products: HashMap<u64, Product> = Product::query()
        .filter(Product::id.is_in(&ids))
        .order_by(Product::id)
        .lock_for_update()
        .get()
        .await?
        .into_iter()
        .map(|product| (product.id, product))
        .collect();

    for line in lines {
        let Some(product) = products.get(&line.product_id) else {
            invalid!(items => "Produk tidak ditemukan.");
        };

        if !product.is_active {
            invalid!(items => format!("Produk {} tidak aktif.", product.name));
        }

        if product.stock < line.qty {
            invalid!(items => format!("Stok {} tidak cukup (tersisa {}).", product.name, product.stock));
        }
    }

    Ok(products)
}

/// The tax on an amount, rounded half away from zero to whole rupiah.
pub fn tax_for(amount: i64, rate: &Decimal) -> i64 {
    (Decimal::from(amount) * rate / Decimal::from(100))
        .round(0)
        .to_i64()
        .unwrap_or_default()
}

struct Settlement {
    method: PaymentMethod,
    cash: i64,
    change: i64,
    payments: Vec<Payment>,
}

/// Applies the payment rules: non-cash payments are always exact, and in a split payment only
/// cash can give change.
fn settle(sale: &Sale, total: i64) -> laravel::Result<Settlement> {
    if let Some(payments) = &sale.payments {
        let paid: i64 = payments.iter().map(|payment| payment.amount).sum();
        let non_cash: i64 = payments
            .iter()
            .filter(|payment| payment.method != PaymentMethod::Cash)
            .map(|payment| payment.amount)
            .sum();

        if non_cash > total {
            invalid!(payments => "Pembayaran non-tunai melebihi total belanja.");
        }

        if paid < total {
            invalid!(payments => "Total pembayaran kurang dari total belanja.");
        }

        let first = payments[0].method;
        let method = if payments.iter().all(|payment| payment.method == first) {
            first
        } else {
            PaymentMethod::Mixed
        };

        return Ok(Settlement {
            method,
            cash: paid,
            change: paid - total,
            payments: payments.clone(),
        });
    }

    if sale.payment_method != PaymentMethod::Cash {
        return Ok(Settlement {
            method: sale.payment_method,
            cash: total,
            change: 0,
            payments: vec![Payment {
                method: sale.payment_method,
                amount: total,
            }],
        });
    }

    if sale.cash < total {
        invalid!(cash => "Jumlah tunai kurang dari total belanja.");
    }

    Ok(Settlement {
        method: PaymentMethod::Cash,
        cash: sale.cash,
        change: sale.cash - total,
        payments: vec![Payment {
            method: PaymentMethod::Cash,
            amount: sale.cash,
        }],
    })
}

/// The next receipt number for today, like `TRX-20261224-0001`.
async fn next_receipt_no() -> laravel::Result<String> {
    let prefix = format!("TRX-{}-", laravel::now().format("%Y%m%d"));

    let last = Transaction::query()
        .filter(Transaction::receipt_no.starts_with(&prefix))
        .pluck(Transaction::receipt_no)
        .await?
        .iter()
        .filter_map(|receipt_no| receipt_no[prefix.len()..].parse::<u32>().ok())
        .max()
        .unwrap_or(0);

    Ok(format!("{prefix}{:04}", last + 1))
}
