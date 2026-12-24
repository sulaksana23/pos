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
}
