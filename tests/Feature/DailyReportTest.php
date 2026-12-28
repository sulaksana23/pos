<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Models\User;
use App\Services\DailyReportService;
use App\Support\StoreClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DailyReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['pos.report_emails' => null, 'pos.telegram_bot_token' => null, 'pos.telegram_chat_id' => null]);
        Http::preventStrayRequests();
    }

    public function test_each_branch_gets_its_own_summary(): void
    {
        Branch::factory()->create(['name' => 'Cabang Ubud']);
        $product = Product::create(['sku' => 'KP-1', 'name' => 'Kopi', 'price' => 10000, 'cost' => 4000, 'stock' => 6, 'stock_alert' => 5, 'is_active' => true]);
        $this->actingAs(User::factory()->create())->postJson(route('kasir.store'), ['items' => [['product_id' => $product->id, 'qty' => 2]], 'cash' => 20000])->assertOk();

        [$main, $ubud] = app(DailyReportService::class)->compose(StoreClock::today());

        $this->assertStringContainsString('Omzet: Rp 20.000', $main['body']);
        $this->assertStringContainsString('Laba kotor: Rp 12.000', $main['body']);
        $this->assertStringContainsString('- Kopi (sisa 4)', $main['body']);
        $this->assertStringContainsString('Cabang Ubud', $ubud['subject']);
        $this->assertStringContainsString('Omzet: Rp 0', $ubud['body']);
        $this->assertSame(Branch::MAIN, Branch::currentId());
    }

    public function test_the_command_needs_somewhere_to_send(): void
    {
        $this->artisan('pos:daily-report')->assertFailed();
        $this->artisan('pos:daily-report', ['--date' => 'kemarin'])->assertFailed();
    }

    public function test_the_command_sends_to_telegram_and_email(): void
    {
        config(['pos.telegram_bot_token' => 'token', 'pos.telegram_chat_id' => '42', 'pos.report_emails' => 'pemilik@example.com, kasir@example.com']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);

        $this->artisan('pos:daily-report', ['--date' => '2026-12-20'])->assertSuccessful();

        Http::assertSent(fn (Request $request) => $request['chat_id'] === '42' && str_contains($request['text'], '2026-12-20'));
        $messages = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $this->assertCount(2, $messages->first()->getOriginalMessage()->getTo());
    }
}
