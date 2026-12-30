<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\Product;
use App\Models\User;
use App\Services\DatabaseBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class DatabaseBackupTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().'/pos-backup-test-'.uniqid();
        config(['pos.backup_path' => $this->directory]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    private function makeProduct(string $sku, string $name): Product
    {
        return Product::create([
            'sku' => $sku,
            'name' => $name,
            'price' => 10000,
            'cost' => 5000,
            'stock' => 10,
            'stock_alert' => 2,
            'is_active' => true,
        ]);
    }

    public function test_tables_are_ordered_parent_before_child(): void
    {
        $tables = app(DatabaseBackup::class)->tables();

        $this->assertNotContains('migrations', $tables);
        $this->assertNotContains('sessions', $tables);
        $this->assertLessThan(array_search('transactions', $tables), array_search('users', $tables));
        $this->assertLessThan(array_search('transaction_items', $tables), array_search('transactions', $tables));
    }

    public function test_backup_and_restore_roundtrip(): void
    {
        $this->makeProduct('KP-001', 'Kopi Susu');
        Customer::factory()->create(['name' => 'Siti', 'points' => 7]);

        $this->artisan('pos:backup')->assertSuccessful();
        $backup = app(DatabaseBackup::class)->list()[0];

        Product::query()->delete();
        $this->makeProduct('XX-999', 'Produk Baru Setelah Backup');
        Customer::query()->update(['points' => 0]);

        $this->artisan('pos:restore', ['file' => $backup['name'], '--force' => true])->assertSuccessful();

        $this->assertSame(['Kopi Susu'], Product::pluck('name')->all());
        $this->assertSame(7, Customer::sole()->points);
        $this->assertCount(2, app(DatabaseBackup::class)->list(), 'Backup pengaman dibuat sebelum restore.');
    }

    public function test_each_backup_is_copied_to_the_second_folder(): void
    {
        config(['pos.backup_copy_path' => $this->directory.'/salinan']);

        $this->artisan('pos:backup')->assertSuccessful();
        $name = app(DatabaseBackup::class)->list()[0]['name'];

        $this->assertFileEquals("{$this->directory}/{$name}", "{$this->directory}/salinan/{$name}");
    }

    public function test_a_failed_copy_does_not_fail_the_backup(): void
    {
        File::ensureDirectoryExists($this->directory);
        File::put($this->directory.'/bukan-folder', '');
        config(['pos.backup_copy_path' => $this->directory.'/bukan-folder/salinan']);

        $this->artisan('pos:backup')->assertSuccessful();

        $this->assertCount(1, app(DatabaseBackup::class)->list());
    }

    public function test_prune_keeps_latest_files(): void
    {
        File::ensureDirectoryExists($this->directory);

        foreach (['20261201-000000', '20261202-000000', '20261203-000000'] as $stamp) {
            File::put("{$this->directory}/backup-{$stamp}.json.gz", gzencode('{}'));
        }

        $this->assertSame(1, app(DatabaseBackup::class)->prune(2));
        $this->assertSame(
            ['backup-20261203-000000.json.gz', 'backup-20261202-000000.json.gz'],
            array_column(app(DatabaseBackup::class)->list(), 'name'),
        );
    }

    public function test_restore_rejects_invalid_file(): void
    {
        File::ensureDirectoryExists($this->directory);
        File::put("{$this->directory}/backup-20261201-000000.json.gz", 'bukan gzip');

        $this->artisan('pos:restore', ['file' => 'backup-20261201-000000.json.gz', '--force' => true])->assertFailed();
    }

    public function test_admin_can_create_and_download_backup_but_kasir_cannot(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('backups.store'))->assertRedirect(route('backups.index'));
        $name = app(DatabaseBackup::class)->list()[0]['name'];

        $this->actingAs($admin)->get(route('backups.index'))->assertOk()->assertSee($name);
        $this->actingAs($admin)->get(route('backups.download', $name))->assertOk()->assertDownload($name);

        $kasir = User::factory()->create();
        $this->actingAs($kasir)->get(route('backups.index'))->assertForbidden();
        $this->actingAs($kasir)->get(route('backups.download', $name))->assertForbidden();
    }

    public function test_backup_is_scheduled_daily(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('pos:backup')->assertSuccessful();
    }

    public function test_old_backups_get_table_ids_and_a_superadmin(): void
    {
        $owner = User::factory()->admin()->create();
        User::factory()->admin()->create();
        $table = DiningTable::create(['number' => '1', 'is_active' => true]);

        $backups = app(DatabaseBackup::class);
        $this->artisan('pos:backup')->assertSuccessful();
        $path = $this->directory.'/'.$backups->list()[0]['name'];
        $data = json_decode((string) gzdecode((string) File::get($path)), true);
        $data['tables']['dining_tables'] = array_map(fn (array $row) => array_diff_key($row, ['uuid' => 1]), $data['tables']['dining_tables']);
        File::put($path, gzencode((string) json_encode($data)));

        $this->artisan('pos:restore', ['file' => basename($path), '--force' => true])->assertSuccessful();

        $this->assertNotNull($table->fresh()?->uuid);
        $this->assertSame([User::ROLE_SUPERADMIN, User::ROLE_ADMIN], User::orderBy('id')->pluck('role')->all());
        $this->assertTrue($owner->fresh()->isSuperadmin());
    }
}
