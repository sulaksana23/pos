use laravel::http::client;
use laravel::mail::{self, Mailable, Message};
use laravel::time::civil::Date;

use crate::actions::{expiry, reports, stock};
use crate::config::pos::Pos;
use crate::models::{Branch, Product};
use crate::support::money::rupiah;

/// The end-of-day summary of one branch, as plain text.
pub struct DailyReport {
    pub subject: String,
    pub body: String,
}

impl Mailable for DailyReport {
    fn build(&self) -> laravel::Result<Message> {
        Ok(Message::new().subject(&self.subject).text(&self.body))
    }
}

/// One report per active branch, each read as that branch sees its own stock and sales.
pub async fn compose(date: Date) -> laravel::Result<Vec<DailyReport>> {
    let branches = Branch::query()
        .filter(Branch::active())
        .order_by(Branch::id)
        .get()
        .await?;
    let mut composed = Vec::with_capacity(branches.len());

    for branch in branches {
        Branch::enter(branch.id);
        composed.push(of_branch(&branch, date).await?);
    }

    Ok(composed)
}

async fn of_branch(branch: &Branch, date: Date) -> laravel::Result<DailyReport> {
    let report = reports::sales_report(date, date).await?;
    let summary = &report["summary"];
    let amount = |key: &str| summary[key].as_i64().unwrap_or(0);

    let levels = stock::levels().await?;
    let recipe_book = crate::actions::recipes::all().await?;
    let low: Vec<String> = Product::query()
        .filter(Product::active())
        .order_by(Product::name)
        .get()
        .await?
        .into_iter()
        .filter(|product| !recipe_book.contains_key(&product.id))
        .map(|product| levels.apply(product))
        .filter(|product| product.stock <= product.stock_alert)
        .map(|product| format!("- {} (sisa {})", product.name, product.stock))
        .collect();

    let expiring: Vec<String> = expiry::remaining()
        .await?
        .into_iter()
        .filter(|(batch, _)| (batch.expires_at - date).get_days() <= expiry::WARNING_DAYS)
        .map(|(batch, qty)| format!("- {} ×{} ({})", batch.product.name, qty, batch.expires_at))
        .collect();

    let mut body = format!(
        "Laporan harian {name}, {date}\n\n\
         Omzet: {revenue}\n\
         Transaksi: {count}\n\
         Laba kotor: {profit}\n\
         Pengeluaran: {expenses}\n\
         Laba bersih: {net}\n",
        name = branch.name,
        revenue = rupiah(amount("revenue")),
        count = amount("count"),
        profit = rupiah(amount("profit")),
        expenses = rupiah(amount("expenses")),
        net = rupiah(amount("net_profit")),
    );

    for (title, lines) in [("Stok menipis", &low), ("Kedaluwarsa / hampir kedaluwarsa", &expiring)] {
        if !lines.is_empty() {
            body.push_str(&format!("\n{title} ({}):\n{}\n", lines.len(), lines.join("\n")));
        }
    }

    Ok(DailyReport {
        subject: format!("Laporan harian {} {date}", branch.name),
        body,
    })
}

/// Sends each report to every channel set up in `.env`; returns how many channels were used.
pub async fn deliver(reports: Vec<DailyReport>, pos: &Pos) -> laravel::Result<usize> {
    let emails: Vec<String> = pos
        .report_emails
        .as_deref()
        .unwrap_or_default()
        .split(',')
        .map(str::trim)
        .filter(|email| !email.is_empty())
        .map(str::to_owned)
        .collect();
    let telegram = pos.telegram_bot_token.as_deref().zip(pos.telegram_chat_id.as_deref());

    for report in reports {
        if let Some((token, chat)) = telegram {
            client::post(format!("https://api.telegram.org/bot{token}/sendMessage"))
                .json(serde_json::json!({ "chat_id": chat, "text": report.body }))
                .ensure_successful()
                .await?;
        }

        if !emails.is_empty() {
            mail::to(emails.clone()).send(report).await?;
        }
    }

    Ok(usize::from(!emails.is_empty()) + usize::from(telegram.is_some()))
}
