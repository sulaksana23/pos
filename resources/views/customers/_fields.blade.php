<div>
    <label for="name" class="label">Nama <span class="text-rose-500">*</span></label>
    <input id="name" type="text" name="name" value="{{ old('name', $customer?->name) }}" required maxlength="100" class="input" />
    @error('name')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
</div>
<div>
    <label for="phone" class="label">No. HP</label>
    <input id="phone" type="tel" name="phone" value="{{ old('phone', $customer?->phone) }}" maxlength="30" placeholder="mis. 081234567890" class="input tabular-nums" />
    @error('phone')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
</div>
<div>
    <label for="email" class="label">Email</label>
    <input id="email" type="email" name="email" value="{{ old('email', $customer?->email) }}" maxlength="255" class="input" />
    @error('email')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
</div>
<div>
    <label for="note" class="label">Catatan</label>
    <input id="note" type="text" name="note" value="{{ old('note', $customer?->note) }}" maxlength="255" placeholder="mis. alergi kacang" class="input" />
    @error('note')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
</div>
@if (auth()->user()->isAdmin())
    <div>
        <label for="credit_limit" class="label">Batas kasbon (Rp)</label>
        <input id="credit_limit" type="number" name="credit_limit" value="{{ old('credit_limit', $customer?->credit_limit) }}" min="0" max="1000000000" step="1" placeholder="Kosongkan bila tidak dibatasi" class="input tabular-nums" />
        @error('credit_limit')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>
@endif
