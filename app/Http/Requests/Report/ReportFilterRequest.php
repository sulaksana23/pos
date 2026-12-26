<?php

namespace App\Http\Requests\Report;

use App\Support\StoreClock;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * Validasi filter rentang tanggal laporan.
 */
class ReportFilterRequest extends FormRequest
{
    /**
     * Otorisasi ditangani middleware `admin` di route.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ];
    }

    /**
     * Rentang tanggal dari query, default bulan berjalan, maksimal 1 tahun agar laporan tetap cepat.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function dateRange(): array
    {
        $validated = $this->validated();

        $from = ! empty($validated['from'])
            ? Carbon::parse($validated['from'])->startOfDay()
            : StoreClock::today()->startOfMonth();

        $to = ! empty($validated['to'])
            ? Carbon::parse($validated['to'])->startOfDay()
            : StoreClock::today();

        if ($from->gt($to)) {
            [$from, $to] = [$to->copy(), $from->copy()];
        }

        if ($from->lt($to->copy()->subDays(365))) {
            $from = $to->copy()->subDays(365);
        }

        return [$from, $to];
    }
}
