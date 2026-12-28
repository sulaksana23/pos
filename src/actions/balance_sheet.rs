use laravel::db;
use serde_json::{Value, json};

use crate::actions::stock;
use crate::models::{BalanceEntry, BalanceKind, Branch, Product, Purchase};

/// The current branch's balance sheet as of now: what it owns, what it owes, and the owner's share.
pub async fn build() -> laravel::Result<Value> {
    let branch = Branch::current_id();
    let entries: Vec<BalanceEntry> = BalanceEntry::query()
        .filter(BalanceEntry::branch_id.eq(branch))
        .get()
        .await?;
    let entry = |kind: BalanceKind| -> i64 {
        entries
            .iter()
            .filter(|entry| entry.kind == kind)
            .map(|entry| entry.amount)
            .sum()
    };

    let totals = db::query!(
        "WITH sales AS (SELECT id, total, tax, change FROM transactions WHERE branch_id = {branch} AND status = 'completed'), \
         returns AS (SELECT * FROM transaction_returns WHERE transaction_id IN (SELECT id FROM sales)), \
         payments AS (SELECT method, amount FROM transaction_payments WHERE transaction_id IN (SELECT id FROM sales)) \
         SELECT \
         (SELECT COALESCE(SUM(total), 0) FROM sales)::bigint AS sold, \
         (SELECT COALESCE(SUM(tax), 0) FROM sales)::bigint AS sales_tax, \
         (SELECT COALESCE(SUM(change), 0) FROM sales)::bigint AS change_given, \
         (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE method = 'credit')::bigint AS credit, \
         (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE method <> 'credit')::bigint AS paid, \
         (SELECT COALESCE(SUM(cost * qty), 0) FROM transaction_items WHERE transaction_id IN (SELECT id FROM sales))::bigint AS sales_cost, \
         (SELECT COALESCE(SUM(refund_total), 0) FROM returns)::bigint AS refunds, \
         (SELECT COALESCE(SUM(debt_reduction), 0) FROM returns)::bigint AS debt_reduced, \
         (SELECT COALESCE(SUM(tax_share), 0) FROM returns)::bigint AS returned_tax, \
         (SELECT COALESCE(SUM(cost_total), 0) FROM returns)::bigint AS returned_cost, \
         (SELECT COALESCE(SUM(amount), 0) FROM debt_payments WHERE branch_id = {branch})::bigint AS debt_paid, \
         (SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE branch_id = {branch})::bigint AS expenses, \
         (SELECT COALESCE(SUM(amount), 0) FROM purchase_payments WHERE branch_id = {branch})::bigint AS supplier_paid, \
         (SELECT COALESCE(SUM(i.qty * p.cost), 0) FROM stock_transfer_items i \
         JOIN stock_transfers t ON t.id = i.stock_transfer_id JOIN products p ON p.id = i.product_id \
         WHERE t.from_branch_id = {branch} AND t.status = 'sent')::bigint AS on_the_way"
    )
    .select()
    .await?;
    let sum = |name: &str| -> laravel::Result<i64> { totals[0].try_get(name) };

    let refunds = sum("refunds")?;
    let debt_reduced = sum("debt_reduced")?;
    let debt_paid = sum("debt_paid")?;
    let expenses = sum("expenses")?;
    let supplier_paid = sum("supplier_paid")?;
    let tax = sum("sales_tax")? - sum("returned_tax")?;
    let tax_paid = entry(BalanceKind::TaxPaid);
    let supplier_debt = received_from_suppliers(branch).await? - supplier_paid;

    let assets = [
        (
            "Kas & bank",
            entry(BalanceKind::Cash) + sum("paid")? - sum("change_given")? + debt_paid
                - (refunds - debt_reduced)
                - expenses
                - supplier_paid
                - tax_paid,
        ),
        ("Piutang kasbon", sum("credit")? - debt_reduced - debt_paid),
        ("Persediaan barang", stock_value().await?),
        ("Barang dalam pengiriman", sum("on_the_way")?),
        ("Uang muka ke supplier", (-supplier_debt).max(0)),
        ("Aset tetap", entry(BalanceKind::Asset)),
    ];
    let liabilities = [
        ("Hutang supplier", supplier_debt.max(0)),
        ("PPN belum disetor", tax - tax_paid),
        ("Utang lain", entry(BalanceKind::Liability)),
    ];

    let profit = sum("sold")? - refunds - tax - (sum("sales_cost")? - sum("returned_cost")?) - expenses;
    let total = |rows: &[(&str, i64)]| -> i64 { rows.iter().map(|(_, amount)| amount).sum() };
    // Capital isn't recorded on its own, so it is whatever profit doesn't explain.
    let equity = [
        ("Modal & penyesuaian", total(&assets) - total(&liabilities) - profit),
        ("Laba terkumpul", profit),
    ];
    let section = |title: &str, rows: &[(&str, i64)]| {
        json!({
            "title": title,
            "rows": rows.iter().map(|(label, amount)| json!({ "label": label, "amount": amount })).collect::<Vec<_>>(),
            "total": total(rows),
        })
    };

    Ok(json!([
        section("Aset", &assets),
        section("Kewajiban", &liabilities),
        section("Modal", &equity),
    ]))
}

/// What arrived and wasn't sent back; goods still to come aren't owed yet.
async fn received_from_suppliers(branch: u64) -> laravel::Result<i64> {
    Ok(Purchase::query()
        .filter(Purchase::branch_id.eq(branch))
        .with(Purchase::items)
        .get()
        .await?
        .iter()
        .map(|purchase| {
            let received: i64 = purchase.items.iter().map(|item| item.value_of(item.received_qty)).sum();

            received - purchase.returned_total
        })
        .sum())
}

async fn stock_value() -> laravel::Result<i64> {
    let levels = stock::levels().await?;

    Ok(Product::query()
        .get()
        .await?
        .iter()
        .map(|product| levels.of(product).max(0) * product.cost)
        .sum())
}
