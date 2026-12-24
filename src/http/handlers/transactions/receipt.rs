use laravel::prelude::*;
use laravel::view::View;
use serde_json::json;

use crate::models::{PaymentMethod, Transaction, TransactionPolicy, User};

/// The printable 80mm receipt.
pub async fn show(Authenticated(user): Authenticated<User>, mut transaction: Transaction) -> laravel::Result<View> {
    user.authorize(TransactionPolicy::view, &transaction).await?;

    transaction
        .load((Transaction::user, Transaction::items, Transaction::payments))
        .await?;

    let payments: Vec<_> = transaction
        .payments
        .iter()
        .map(|payment| json!({ "label": payment.method.label(), "amount": payment.amount }))
        .collect();

    Ok(view(
        "transactions.receipt",
        data! {
            store_name => laravel::config().app.name.clone(),
            transaction => &transaction,
            date => transaction.created_at.format("%d/%m/%Y %H:%M").to_string(),
            cashier => &transaction.user.name,
            payment_method_label => transaction.payment_method.label(),
            is_cash => transaction.payment_method == PaymentMethod::Cash,
            tax_rate => tax_rate_label(&transaction),
            payments,
            show_url => route!(super::show, &transaction)?,
        },
    ))
}

/// The tax rate written the Indonesian way without trailing zeros, like "11" or "2,5".
fn tax_rate_label(transaction: &Transaction) -> String {
    transaction.tax_rate.normalized().to_string().replace('.', ",")
}
