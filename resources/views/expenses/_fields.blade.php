@php
    $expense = $expense ?? null;
    $dateValue = old('date', $expense?->date?->format('Y-m-d') ?? now()->format('Y-m-d'));
@endphp

<div class="grid gap-3 sm:grid-cols-2">
    <div>
        <label for="date" class="label">Tanggal <span class="text-rose-500">*</span></label>
        <input id="date" type="date" name="date" value="{{ $dateValue }}" required max="{{ now()->format('Y-m-d') }}"
               class="input tabular-nums" />
        @error('date')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>

    <div>
        <label for="category" class="label">Kategori <span class="text-rose-500">*</span></label>
        <select id="category" name="category" class="input" required>
            @foreach ($categories as $value => $label)
                <option value="{{ $value }}" @selected(old('category', $expense?->category ?? 'listrik') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @error('category')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>
</div>

<div>
    <label for="description" class="label">Deskripsi <span class="text-rose-500">*</span></label>
    <input id="description" type="text" name="description" value="{{ old('description', $expense?->description) }}" required maxlength="255"
           placeholder="mis. Tagihan listrik Desember" class="input" />
    @error('description')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
</div>

<div class="grid gap-3 sm:grid-cols-2">
    <div>
        <label for="amount" class="label">Jumlah (Rp) <span class="text-rose-500">*</span></label>
        <input id="amount" type="number" name="amount" value="{{ old('amount', $expense?->amount) }}" required min="1" max="1000000000" step="1"
               placeholder="0" class="input tabular-nums" />
        @error('amount')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>

    <div>
        <label for="note" class="label">Catatan</label>
        <input id="note" type="text" name="note" value="{{ old('note', $expense?->note) }}" maxlength="255"
               placeholder="opsional" class="input" />
        @error('note')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>
</div>
