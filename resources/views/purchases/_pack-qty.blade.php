{{-- Jumlah per biji yang juga bisa diketik per dus; dipakai di dalam `x-for` sebuah `line`. --}}
<div class="flex items-center gap-1.5">
    <input type="number" min="0" :max="Math.floor(line.{{ $limit }} / sizeOf(line, '{{ $field }}'))" step="1"
           :value="line.{{ $field }} / sizeOf(line, '{{ $field }}')"
           @input="setQty(line, '{{ $field }}', $event.target.value)"
           :aria-label="'{{ $label }} ' + line.name" class="input h-8 w-20 tabular-nums" />
    <select x-show="line.unit_qty > 1" @change="setUnit(line, '{{ $field }}', $event.target.value === 'pack')"
            :aria-label="'Satuan {{ strtolower($label) }} ' + line.name" class="input h-8 w-28">
        <option value="pack" :selected="inPacks(line, '{{ $field }}')" x-text="line.unit_name + ' (' + line.unit_qty + ')'"></option>
        <option value="piece" :selected="!inPacks(line, '{{ $field }}')">Biji</option>
    </select>
</div>
