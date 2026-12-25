use laravel::http::File;
use laravel::inertia::{self, Page, props};
use laravel::prelude::*;
use serde_json::{Value, json};

use crate::models::{ActivityLog, User};
use crate::support::backup;

fn human_size(bytes: u64) -> String {
    if bytes >= 1_048_576 {
        format!("{:.1} MB", bytes as f64 / 1_048_576.0)
    } else if bytes >= 1024 {
        format!("{:.1} KB", bytes as f64 / 1024.0)
    } else {
        format!("{bytes} B")
    }
}

fn file_name(path: &str) -> String {
    std::path::Path::new(path)
        .file_name()
        .map(|name| name.to_string_lossy().to_string())
        .unwrap_or_else(|| path.to_owned())
}

pub async fn index() -> laravel::Result<Page> {
    let backups: Vec<Value> = backup::list()
        .into_iter()
        .map(|file| {
            json!({
                "name": file.name,
                "size": file.size,
                "size_label": human_size(file.size),
                "created_at": file.created_at_label(),
            })
        })
        .collect();

    Ok(inertia::render(
        "Backups/Index",
        props! {
            backups,
            keep => backup::keep() as i64,
            time => backup::time(),
        },
    ))
}

pub async fn store(Authenticated(user): Authenticated<User>) -> laravel::Result<Redirect> {
    let path = backup::create().await?;
    backup::prune(backup::keep());
    let name = file_name(&path);

    ActivityLog::record(
        Some(user.id),
        None,
        "backup.create",
        format!("Buat backup {name}"),
        None,
        None,
    )
    .await?;

    inertia::flash("success", format!("Backup {name} berhasil dibuat."))?;

    Ok(Redirect::to("/backups"))
}

pub async fn download(Authenticated(user): Authenticated<User>, name: String) -> laravel::Result<File> {
    let Some(path) = backup::find(&name) else {
        laravel::abort!(404);
    };

    ActivityLog::record(
        Some(user.id),
        None,
        "backup.download",
        format!("Unduh backup {name}"),
        None,
        None,
    )
    .await?;

    Ok(File::download(path.to_string_lossy().to_string()).content_type("application/gzip"))
}
