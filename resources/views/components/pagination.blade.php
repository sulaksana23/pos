@if ($paginator->hasPages())
    <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
        <p class="tabular-nums">
            Menampilkan
            <span class="font-semibold text-slate-700">{{ $paginator->firstItem() }}</span>&ndash;<span class="font-semibold text-slate-700">{{ $paginator->lastItem() }}</span>
            dari <span class="font-semibold text-slate-700">{{ $paginator->total() }}</span>
        </p>

        <div class="flex items-center gap-1">
            @if ($paginator->onFirstPage())
                <span class="flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-300"><x-icon name="chevron-left" class="h-4 w-4" /></span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Sebelumnya"
                   class="flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:border-slate-300 hover:bg-slate-50"><x-icon name="chevron-left" class="h-4 w-4" /></a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="flex h-8 w-8 items-center justify-center text-slate-400">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="flex h-8 min-w-8 items-center justify-center rounded-lg bg-cyan-600 px-2 font-semibold text-white shadow-[0_4px_10px_-4px_rgba(8,145,178,0.7)] tabular-nums">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}"
                               class="flex h-8 min-w-8 items-center justify-center rounded-lg border border-slate-200 bg-white px-2 font-medium text-slate-600 transition hover:border-slate-300 hover:bg-slate-50 tabular-nums">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Berikutnya"
                   class="flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:border-slate-300 hover:bg-slate-50"><x-icon name="chevron-right" class="h-4 w-4" /></a>
            @else
                <span class="flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-300"><x-icon name="chevron-right" class="h-4 w-4" /></span>
            @endif
        </div>
    </div>
@endif
