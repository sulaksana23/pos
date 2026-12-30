@php
    $canSend = auth()->user()->isAdmin();
    $productOptions = $products->map(fn ($product) => [
        'id' => $product->id,
        'label' => "{$product->name} ({$product->sku}), stok ".\App\Support\Money::number($product->stock),
        'stock' => $product->stock,
    ])->values();
@endphp

<x-app-layout title="Kirim Stok">
    <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden">
        <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600"><x-icon name="arrows-right-left" class="h-4 w-4" /></span>
        Kirim Stok
    </h2>
    <p class="mt-0.5 text-xs text-slate-500">{{ $canSend ? "Stok keluar dari {$branch->name} saat dikirim, dan masuk ke cabang tujuan setelah dihitung di sana." : 'Hitung barang yang sampai, lalu terima agar masuk ke stok cabang ini.' }}</p>

    <div class="mt-3 grid items-start gap-3 {{ $canSend ? 'lg:grid-cols-[minmax(0,1fr)_400px]' : '' }}">
        @if (! $canSend)
        @elseif ($destinations->isEmpty())
            <div class="card p-6 text-center text-xs text-slate-500 lg:order-2">
                Baru ada satu cabang. <a href="{{ route('branches.index') }}" class="font-semibold text-cyan-700 underline">Tambah cabang</a> dulu untuk mengirim stok.
            </div>
        @else
            <form method="POST" action="{{ route('stock-transfers.store') }}" class="card space-y-3 p-3.5 lg:order-2"
                  x-data="{ items: @js(old('items', [['product_id' => '', 'qty' => '']])), products: @js($productOptions), stock(id) { return this.products.find(p => String(p.id) === String(id))?.stock } }">
                @csrf
                <div>
                    <label for="to_branch_id" class="label">Cabang tujuan</label>
                    <select id="to_branch_id" name="to_branch_id" required class="input">
                        <option value="">Pilih cabang</option>
                        @foreach ($destinations as $option)
                            <option value="{{ $option->id }}" @selected((string) old('to_branch_id') === (string) $option->id)>{{ $option->name }}</option>
                        @endforeach
                    </select>
                    @error('to_branch_id')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div class="space-y-2">
                    <template x-for="(item, index) in items" :key="index">
                        <div class="flex items-center gap-2">
                            <select :name="'items[' + index + '][product_id]'" x-model="item.product_id" required aria-label="Produk" class="input min-w-0 flex-1">
                                <option value="">Pilih produk</option>
                                <template x-for="option in products" :key="option.id">
                                    <option :value="option.id" x-text="option.label" :selected="String(option.id) === String(item.product_id)"></option>
                                </template>
                            </select>
                            <input type="text" inputmode="numeric" x-number :name="'items[' + index + '][qty]'" x-model="item.qty" required aria-label="Jumlah" placeholder="Jumlah" class="input w-20 shrink-0 tabular-nums" />
                            <button type="button" @click="items.splice(index, 1)" :disabled="items.length === 1" aria-label="Hapus baris" class="flex h-8 w-6 shrink-0 items-center justify-center text-slate-400 transition hover:text-rose-600 disabled:opacity-30"><x-icon name="trash" class="h-3.5 w-3.5" /></button>
                        </div>
                    </template>
                    <button type="button" @click="items.push({ product_id: '', qty: '' })" class="text-[11px] font-semibold text-cyan-700 hover:underline">Tambah produk</button>
                    @foreach ($errors->get('items*') as $messages)
                        <p class="text-[11px] text-rose-600">{{ is_array($messages) ? $messages[0] : $messages }}</p>
                    @endforeach
                </div>
                <input type="text" name="note" maxlength="255" aria-label="Catatan" placeholder="Catatan (opsional)" value="{{ old('note') }}" class="input" />
                <button type="submit" class="btn btn-primary w-full">Kirim stok</button>
            </form>
        @endif

        <div>
            @if ($errors->hasAny(['transfer', 'received', 'received.*']))
                <p class="mb-2 text-xs text-rose-600">{{ $errors->first('transfer') ?: $errors->first('received*') }}</p>
            @endif
            <ul class="card divide-y divide-slate-100 overflow-hidden">
                @forelse ($transfers as $transfer)
                    @php($outgoing = $transfer->from_branch_id === $branch->id)
                    @php([$status, $tone] = ['sent' => ['Di jalan', 'badge-amber'], 'received' => ['Diterima', 'badge-emerald'], 'cancelled' => ['Dibatalkan', 'badge-slate']][$transfer->status])
                    <li class="px-3.5 py-3 text-xs">
                        <div class="flex items-start gap-3">
                            <div class="min-w-0 flex-1">
                                <p class="font-medium text-slate-800">{{ $outgoing ? 'Ke '.$transfer->toBranch->name : 'Dari '.$transfer->fromBranch->name }}</p>
                                <p class="text-slate-600">{{ $transfer->items->map->label()->implode(', ') }}</p>
                                <p class="mt-0.5 text-[11px] text-slate-500 tabular-nums">@waktu($transfer->created_at), {{ $transfer->user->name }}{{ $transfer->note ? ', '.$transfer->note : '' }}</p>
                            </div>
                            <span class="badge {{ $tone }} shrink-0">{{ $status }}</span>
                        </div>

                        @if ($transfer->isOnTheWay() && $outgoing && $canSend)
                            <form method="POST" action="{{ route('stock-transfers.cancel', $transfer) }}" class="mt-2" onsubmit="return confirm('Batalkan kiriman ini? Stoknya kembali ke cabang ini.')">
                                @csrf
                                <button type="submit" class="btn btn-ghost">Batalkan kiriman</button>
                            </form>
                        @elseif ($transfer->isOnTheWay() && ! $outgoing)
                            <form method="POST" action="{{ route('stock-transfers.receive', $transfer) }}" class="mt-3 rounded-lg border border-cyan-200 bg-cyan-50/50 p-3">
                                @csrf
                                <p class="font-semibold text-slate-800">Hitung barang yang sampai</p>
                                <div class="mt-2 space-y-2">
                                    @foreach ($transfer->items as $item)
                                        <label class="flex items-center justify-between gap-3 text-slate-700">
                                            <span class="min-w-0">{{ $item->product_name }} <span class="text-slate-500">(dikirim @angka($item->qty))</span></span>
                                            <input type="text" inputmode="numeric" x-number name="received[{{ $item->id }}]" value="{{ old("received.{$item->id}", $item->qty) }}" required class="input w-20 shrink-0 tabular-nums" />
                                        </label>
                                    @endforeach
                                </div>
                                <button type="submit" class="btn btn-primary mt-3">Terima kiriman</button>
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="px-4 py-10 text-center text-xs text-slate-400">Belum ada kiriman stok.</li>
                @endforelse
            </ul>
            <div class="mt-3">{{ $transfers->links('components.pagination') }}</div>
        </div>
    </div>
</x-app-layout>
