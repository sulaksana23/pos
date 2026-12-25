use std::path::Path;

use laravel::console::{Console, command};

use crate::support::backup;

/// Back up all POS data to storage/app/backups (.json.gz).
#[command("pos:backup")]
pub async fn backup_database(
    /// Number of newest backup files to keep (defaults to POS_BACKUP_KEEP).
    #[arg(long)]
    keep: Option<i64>,
    console: &mut Console,
) -> laravel::Result<()> {
    let path = backup::create().await?;
    let keep = keep.map(|value| value.max(1) as usize).unwrap_or_else(backup::keep);
    let pruned = backup::prune(keep);
    let size = std::fs::metadata(&path).map(|meta| meta.len()).unwrap_or(0);

    console.info(format!(
        "Backup dibuat: {} ({:.1} KB)",
        filename(&path),
        size as f64 / 1024.0,
    ));

    if pruned > 0 {
        console.line(format!("{pruned} backup lama dihapus (menyimpan {keep} terbaru)."));
    }

    Ok(())
}

/// Restore POS data from a backup file (replaces all current data).
#[command("pos:restore")]
pub async fn restore_database(
    /// Backup file name in storage/app/backups or a full path.
    file: String,
    /// Run without confirmation.
    #[arg(long)]
    force: bool,
    console: &mut Console,
) -> laravel::Result<u8> {
    let candidate = Path::new(&file);
    let path = if candidate.is_file() {
        Some(candidate.to_path_buf())
    } else {
        backup::find(&file)
    };

    let Some(path) = path else {
        console.error(format!("File backup {file} tidak ditemukan."));

        return Ok(1);
    };

    if !force {
        let confirmed = console
            .confirm(format!(
                "Semua data saat ini akan DIGANTI dengan isi backup {}. Lanjutkan?",
                filename(&path.to_string_lossy()),
            ))
            .default(false)
            .await?;

        if !confirmed {
            console.line("Dibatalkan.");

            return Ok(1);
        }
    }

    let safety = backup::create().await?;
    console.line(format!("Backup pengaman dibuat: {}", filename(&safety)));

    match backup::restore(&path).await {
        Ok(counts) => {
            let tables = counts.len();
            let rows: usize = counts.values().sum();
            console.success(format!("Restore selesai: {tables} tabel, {rows} baris."));

            Ok(0)
        }
        Err(error) => {
            console.error(error.to_string());

            Ok(1)
        }
    }
}

fn filename(path: &str) -> &str {
    Path::new(path)
        .file_name()
        .and_then(|name| name.to_str())
        .unwrap_or(path)
}
