<div class="grid gap-2.5 sm:grid-cols-2" x-data="{ type: @js(old('type', $voucher->type)) }">
    <div>
        <label for="code" class="label">Kode <span class="text-rose-500">*</span></label>
        <input id="code" type="text" name="code" value="{{ old('code', $voucher->code) }}" required maxlength="32" placeholder="mis. HEMAT10" class="input font-mono uppercase" />
        @error('code')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="name" class="label">Nama promo <span class="text-rose-500">*</span></label>
        <input id="name" type="text" name="name" value="{{ old('name', $voucher->name) }}" required maxlength="100" placeholder="mis. Diskon akhir tahun" class="input" />
        @error('name')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="type" class="label">Jenis potongan</label>
        <select id="type" name="type" x-model="type" class="input">
            <option value="nominal">Nominal (Rp)</option>
            <option value="percent">Persen (%)</option>
        </select>
    </div>
    <div>
        <label for="value" class="label">Nilai <span class="text-rose-500">*</span> <span class="text-slate-400" x-text="type === 'percent' ? '(%)' : '(Rp)'"></span></label>
        <input id="value" type="text" inputmode="numeric" x-number name="value" value="{{ old('value', $voucher->value) }}" required class="input tabular-nums" />
        @error('value')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="min_spend" class="label">Minimal belanja (Rp)</label>
        <input id="min_spend" type="text" inputmode="numeric" x-number name="min_spend" value="{{ old('min_spend', $voucher->min_spend) }}" placeholder="0" class="input tabular-nums" />
    </div>
    <div x-show="type === 'percent'">
        <label for="max_discount" class="label">Maksimal potongan (Rp)</label>
        <input id="max_discount" type="text" inputmode="numeric" x-number name="max_discount" value="{{ old('max_discount', $voucher->max_discount) }}" placeholder="tanpa batas" class="input tabular-nums" />
    </div>
    <div>
        <label for="starts_at" class="label">Berlaku mulai</label>
        <input id="starts_at" type="date" name="starts_at" value="{{ old('starts_at', $voucher->starts_at?->toDateString()) }}" class="input tabular-nums" />
    </div>
    <div>
        <label for="ends_at" class="label">Berlaku sampai</label>
        <input id="ends_at" type="date" name="ends_at" value="{{ old('ends_at', $voucher->ends_at?->toDateString()) }}" class="input tabular-nums" />
        @error('ends_at')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="usage_limit" class="label">Batas pemakaian</label>
        <input id="usage_limit" type="number" name="usage_limit" value="{{ old('usage_limit', $voucher->usage_limit) }}" min="1" step="1" placeholder="tanpa batas" class="input tabular-nums" />
    </div>
    <label class="flex h-9 items-center gap-2 self-end text-xs text-slate-600">
        <input type="hidden" name="is_active" value="0" />
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $voucher->is_active)) class="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600" />
        Aktif
    </label>
</div>
