/// Formats a whole number Indonesian style, like `15.000` or `-2.500`.
pub fn number(value: i64) -> String {
    let digits = value.unsigned_abs().to_string();
    let mut grouped = String::with_capacity(digits.len() + digits.len() / 3);

    for (index, digit) in digits.chars().enumerate() {
        if index > 0 && (digits.len() - index).is_multiple_of(3) {
            grouped.push('.');
        }
        grouped.push(digit);
    }

    if value < 0 { format!("-{grouped}") } else { grouped }
}

/// Formats rupiah, like `Rp 15.000` or `- Rp 2.500`.
pub fn rupiah(value: i64) -> String {
    let sign = if value < 0 { "- " } else { "" };

    format!("{sign}Rp {}", number(value.saturating_abs()))
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn it_groups_thousands_with_dots() {
        assert_eq!(rupiah(0), "Rp 0");
        assert_eq!(rupiah(950), "Rp 950");
        assert_eq!(rupiah(15_000), "Rp 15.000");
        assert_eq!(rupiah(1_234_567), "Rp 1.234.567");
        assert_eq!(number(-2_500), "-2.500");
        assert_eq!(rupiah(-2_500), "- Rp 2.500");
    }
}
