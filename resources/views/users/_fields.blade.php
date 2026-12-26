@php
    $user = $user ?? null;
    $isEdit = $user !== null;
@endphp

<div>
    <label for="name" class="label">Nama <span class="text-rose-500">*</span></label>
    <input id="name" type="text" name="name" value="{{ old('name', $user?->name) }}" required placeholder="mis. Budi Santoso"
           class="input" />
    @error('name')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
</div>

<div>
    <label for="email" class="label">Email <span class="text-rose-500">*</span></label>
    <input id="email" type="email" name="email" value="{{ old('email', $user?->email) }}" required placeholder="nama@toko.com"
           class="input" />
    @error('email')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
</div>

<div class="grid gap-3 sm:grid-cols-2">
    <div>
        <label for="role" class="label">Peran <span class="text-rose-500">*</span></label>
        <select id="role" name="role" class="input" required>
            <option value="kasir" @selected(old('role', $user?->role ?? 'kasir') === 'kasir')>Kasir</option>
            <option value="admin" @selected(old('role', $user?->role ?? 'kasir') === 'admin')>Admin</option>
        </select>
        @error('role')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>

    <div class="flex items-end">
        <label class="flex w-full cursor-pointer items-center gap-2 rounded-lg border border-slate-200 bg-slate-50/60 px-2.5 py-2">
            <input type="hidden" name="active" value="0" />
            <input id="active" type="checkbox" name="active" value="1"
                   {{ old('active', $user?->active ?? true) ? 'checked' : '' }}
                   class="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600" />
            <span class="text-xs text-slate-700">Akun aktif <span class="text-slate-400">(bisa masuk)</span></span>
        </label>
    </div>
</div>

<div class="grid gap-3 sm:grid-cols-2">
    <div>
        <label for="password" class="label">
            Password
            @if ($isEdit)
                <span class="font-normal text-slate-400">(kosongkan jika tidak diubah)</span>
            @else
                <span class="text-rose-500">*</span>
            @endif
        </label>
        <input id="password" type="password" name="password" {{ $isEdit ? '' : 'required' }} autocomplete="new-password"
               placeholder="Minimal 8 karakter" class="input" />
        @error('password')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="password_confirmation" class="label">Konfirmasi password</label>
        <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password"
               placeholder="Ulangi password" class="input" />
    </div>
</div>

@php($branches = \App\Models\Branch::query()->active()->orderBy('id')->get(['id', 'name']))
@if ($branches->count() > 1)
    <div>
        <label for="branch_id" class="label">Cabang</label>
        <select id="branch_id" name="branch_id" class="input">
            @foreach ($branches as $branch)
                <option value="{{ $branch->id }}" @selected((int) old('branch_id', $user?->branch_id ?? \App\Models\Branch::currentId()) === $branch->id)>{{ $branch->name }}</option>
            @endforeach
        </select>
        <p class="mt-1 text-[11px] text-slate-500">Kasir hanya bekerja di cabang ini. Admin bisa pindah kapan saja.</p>
        @error('branch_id')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>
@endif
