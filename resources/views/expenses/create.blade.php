<x-app-layout title="Catat Beban">
    <div class="mx-auto max-w-xl">
        <a href="{{ route('expenses.index') }}" class="inline-flex items-center gap-1 text-xs font-medium text-slate-500 transition hover:text-slate-800">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
            </svg>
            Kembali ke daftar beban
        </a>

        <form method="POST" action="{{ route('expenses.store') }}" class="card mt-2.5">
            <div class="card-head">
                <div>
                    <h2 class="card-title flex items-center gap-1.5"><x-icon name="plus-circle" class="h-4 w-4 shrink-0 text-slate-400" /> Catat Beban Operasional</h2>
                    <p class="mt-0.5 text-[11px] text-slate-400">Listrik, sewa, gaji, bahan baku, dan pengeluaran operasional lain.</p>
                </div>
            </div>
            <div class="space-y-3 p-4">
                @csrf
                @include('expenses._fields')
            </div>
            <div class="flex items-center gap-2 border-t border-slate-100 px-4 py-3">
                <button type="submit" class="btn btn-primary"><x-icon name="check" /> Simpan Beban</button>
                <a href="{{ route('expenses.index') }}" class="btn btn-ghost"><x-icon name="x-mark" /> Batal</a>
            </div>
        </form>
    </div>
</x-app-layout>
