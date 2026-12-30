use laravel::config::Section;
use laravel::numeric::Decimal;

#[derive(Debug, Clone, Section)]
pub struct Pos {
    /// The tax (PPN) percentage the cashier screen starts with; cashiers may change it per sale.
    #[env("POS_TAX_RATE", default = Decimal::from(0))]
    pub tax_rate: Decimal,

    /// Opens public registration even after the first (admin) account exists.
    #[env("POS_ALLOW_REGISTRATION", default = false)]
    pub allow_registration: bool,

    /// Shop time zone until one is chosen on the settings screen.
    #[env("POS_TIMEZONE", default = "Asia/Makassar".to_owned())]
    pub timezone: String,

    /// Hour of the daily automatic backup, in HH:MM shop time.
    #[env("POS_BACKUP_TIME", default = "23:30".to_owned())]
    pub backup_time: String,

    /// How many recent backup files to keep.
    #[env("POS_BACKUP_KEEP", default = 14)]
    pub backup_keep: i64,

    /// Directory holding backup files; defaults to storage/app/backups.
    #[env("POS_BACKUP_PATH")]
    pub backup_path: Option<String>,

    /// A second folder, such as a mounted cloud drive, that gets a copy of every backup.
    #[env("POS_BACKUP_COPY_PATH")]
    pub backup_copy_path: Option<String>,

    /// Shop time (HH:MM) when the end-of-day report goes out.
    #[env("POS_REPORT_TIME", default = "21:00".to_owned())]
    pub report_time: String,

    /// Comma-separated addresses that receive the daily report by email.
    #[env("POS_REPORT_EMAILS")]
    pub report_emails: Option<String>,

    /// Telegram bot token and chat id that receive the daily report.
    #[env("POS_TELEGRAM_BOT_TOKEN")]
    pub telegram_bot_token: Option<String>,

    #[env("POS_TELEGRAM_CHAT_ID")]
    pub telegram_chat_id: Option<String>,

    /// Midtrans server key; set it to make QRIS payments with a generated code.
    #[env("POS_MIDTRANS_SERVER_KEY")]
    pub midtrans_server_key: Option<String>,

    /// Uses Midtrans production instead of its sandbox.
    #[env("POS_MIDTRANS_PRODUCTION", default = false)]
    pub midtrans_production: bool,
}
