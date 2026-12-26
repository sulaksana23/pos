@props(['difference'])

@if ($difference === 0)
    <span class="badge badge-emerald">Sesuai</span>
@elseif ($difference > 0)
    <span class="badge badge-amber">Lebih @rupiah($difference)</span>
@else
    <span class="badge badge-rose">Kurang @rupiah(-$difference)</span>
@endif
