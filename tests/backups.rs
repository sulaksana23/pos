use std::path::Path;

use app::models::{Product, User};
use app::support::backup;
use laravel::model::create;
use laravel::testing::prelude::*;

/// Backups of tests stay out of the shop's own backup folder.
fn with_backup_folders() -> Application {
    let dir = std::env::temp_dir().join(format!("pos-backup-test-{}", std::process::id()));

    app::testing::configure()
        .with_env("POS_BACKUP_PATH", dir.join("main").display().to_string())
        .with_env("POS_BACKUP_COPY_PATH", dir.join("copy").display().to_string())
        .create()
}

#[laravel::test(app = with_backup_folders)]
async fn a_backup_holds_every_table_is_copied_and_restores() -> laravel::Result<()> {
    User::factory().create().await?;
    let tea = create!(Product {
        sku: "TEH",
        name: "Teh 'manis'",
        price: 5_000,
        cost: 2_000,
        stock: 7,
    })
    .await?;

    let path = backup::create().await?;
    let copy = backup::directory()
        .with_file_name("copy")
        .join(Path::new(&path).file_name().unwrap());
    assert_eq!(std::fs::read(&path)?, std::fs::read(copy)?);

    Product::query().filter(Product::id.eq(tea.id)).delete().await?;
    let counts = backup::restore(Path::new(&path)).await?;

    assert_eq!(counts["products"], 1);
    assert_eq!(counts["users"], 1);
    // Tables without rows are in the file too, so a restore empties them.
    assert_eq!(counts["transactions"], 0);
    let restored = Product::find_or_fail(tea.id).await?;
    assert_eq!((restored.name.as_str(), restored.stock), ("Teh 'manis'", 7));

    std::fs::remove_dir_all(backup::directory().parent().unwrap())?;

    Ok(())
}
