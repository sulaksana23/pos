<x-filament-widgets::widget class="fi-wi-dashboard-hero">
    <div class="dash-hero">
        <div class="relative flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="min-w-0">
                <p class="text-[11px] font-medium uppercase tracking-widest text-white/70">{{ $date }}</p>
                <h2 class="mt-1 text-xl font-bold tracking-tight text-white sm:text-2xl">
                    {{ $greeting }}{{ $name ? ', '.$name : '' }}
                </h2>
                <p class="mt-1 text-sm text-white/80">
                    Hari ini <span class="font-semibold text-white">{{ $todayTrx }} transaksi</span>
                    &middot; <span class="font-semibold text-white">Rp {{ number_format($todayRevenue, 0, ',', '.') }}</span>
                </p>
            </div>

            <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
                @foreach ($actions as $a)
                    <a href="{{ $a['url'] }}" wire:navigate
                       @class([
                           'dash-hero-btn',
                           'dash-hero-btn-primary' => $a['primary'] ?? false,
                       ])>
                        <x-filament::icon :icon="$a['icon']" class="h-4 w-4 shrink-0" />
                        <span>{{ $a['label'] }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    </div>
</x-filament-widgets::widget>
