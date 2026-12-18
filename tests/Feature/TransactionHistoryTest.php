<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TransactionHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function makeTransaction(User $user, array $attributes = [], array $items = []): Transaction
    {
        $base = [
            'receipt_no' => 'TRX-20261217-0001',
            'user_id' => $user->id,
            'subtotal' => 36000,
            'discount' => 0,
            'tax_rate' => 0,
            'tax' => 0,
            'total' => 36000,
            'cash' => 50000,
            'change' => 14000,
        ];
        $attributes = array_merge($base, $attributes);
        $attributes['subtotal'] ??= $attributes['total'];

        $transaction = Transaction::create($attributes);

        if ($items === []) {
            $items = [[
                'product_id' => Product::create([
                    'sku' => 'KP-'.$transaction->receipt_no,
                    'name' => 'Kopi Susu',
                    'price' => 18000,
                    'cost' => 9000,
                    'stock' => 10,
                ])->id,
                'product_name' => 'Kopi Susu',
                'price' => 18000,
                'cost' => 9000,
                'qty' => 2,
                'subtotal' => 36000,
            ]];
        }

        foreach ($items as $item) {
            $transaction->items()->create($item);
        }

        return $transaction;
    }

    public function test_kasir_only_sees_their_own_transactions(): void
    {
        $kasir = User::factory()->create(['name' => 'Kasir A']);
        $other = User::factory()->create(['name' => 'Kasir B']);

        $own = $this->makeTransaction($kasir, ['receipt_no' => 'TRX-OWN-0001']);
        $foreign = $this->makeTransaction($other, ['receipt_no' => 'TRX-FOREIGN-0001']);

        $this->actingAs($kasir)->get(route('transactions.index'))
            ->assertOk()
            ->assertSee('TRX-OWN-0001')
            ->assertDontSee('TRX-FOREIGN-0001');

        $this->actingAs($kasir)->get(route('transactions.show', $own))->assertOk();
        $this->actingAs($kasir)->get(route('transactions.receipt', $own))->assertOk();

        $this->actingAs($kasir)->get(route('transactions.show', $foreign))->assertForbidden();
        $this->actingAs($kasir)->get(route('transactions.receipt', $foreign))->assertForbidden();
    }

    public function test_admin_sees_all_transactions_and_details(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create(['name' => 'Kasir A']);
        $transaction = $this->makeTransaction($kasir, ['receipt_no' => 'TRX-ALL-0001']);

        $this->actingAs($admin)->get(route('transactions.index'))
            ->assertOk()
            ->assertSee('TRX-ALL-0001')
            ->assertSee('Kasir A');

        $this->actingAs($admin)->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('Kopi Susu')
            ->assertSee('36.000');

        $this->actingAs($admin)->get(route('transactions.receipt', $transaction))
            ->assertOk()
            ->assertSee('TRX-ALL-0001')
            ->assertSee('Kopi Susu')
            ->assertSee('50.000');
    }

    public function test_transactions_can_be_filtered_by_receipt_and_date(): void
    {
        $admin = User::factory()->admin()->create();

        $old = $this->makeTransaction($admin, ['receipt_no' => 'TRX-OLD-0001']);
        $old->created_at = Carbon::parse('2026-11-01 10:00:00');
        $old->save();

        $new = $this->makeTransaction($admin, ['receipt_no' => 'TRX-NEW-0001']);
        $new->created_at = Carbon::parse('2026-12-17 10:00:00');
        $new->save();

        $this->actingAs($admin)->get(route('transactions.index', ['q' => 'NEW']))
            ->assertOk()
            ->assertSee('TRX-NEW-0001')
            ->assertDontSee('TRX-OLD-0001');

        $this->actingAs($admin)->get(route('transactions.index', [
            'from' => '2026-11-01',
            'to' => '2026-11-30',
        ]))
            ->assertOk()
            ->assertSee('TRX-OLD-0001')
            ->assertDontSee('TRX-NEW-0001');
    }

    public function test_transaction_filter_summary_totals_follow_filter(): void
    {
        $admin = User::factory()->admin()->create();
        $first = $this->makeTransaction($admin, ['receipt_no' => 'TRX-A-0001']);
        $first->created_at = Carbon::parse('2026-12-01 09:00:00');
        $first->save();

        $second = $this->makeTransaction($admin, [
            'receipt_no' => 'TRX-B-0001',
            'total' => 18000,
            'cash' => 20000,
            'change' => 2000,
        ]);
        $second->created_at = Carbon::parse('2026-12-17 09:00:00');
        $second->save();

        $response = $this->actingAs($admin)->get(route('transactions.index', [
            'from' => '2026-12-17',
            'to' => '2026-12-17',
        ]));

        $response->assertOk()
            ->assertSee('TRX-B-0001')
            ->assertDontSee('TRX-A-0001')
            ->assertViewHas('summary', fn (array $summary) => $summary['count'] === 1
                && $summary['total'] === 18000
                && $summary['items'] === 2);
    }
}
