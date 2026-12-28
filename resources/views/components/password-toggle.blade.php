{{-- Tombol lihat/sembunyikan untuk kotak password di elemen `relative` yang sama. --}}
<button type="button" onclick="const field = this.parentElement.querySelector('input'); const show = field.type === 'password'; field.type = show ? 'text' : 'password'; this.setAttribute('aria-pressed', show); this.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password')"
        aria-label="Tampilkan password" aria-pressed="false"
        class="group absolute top-1/2 right-1.5 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded-md text-slate-400 hover:bg-slate-100 hover:text-slate-600">
    <x-icon name="eye" class="h-4 w-4 group-aria-pressed:hidden" />
    <x-icon name="eye-slash" class="hidden h-4 w-4 group-aria-pressed:block" />
</button>
