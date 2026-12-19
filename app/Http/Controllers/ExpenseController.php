<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    /**
     * Daftar beban operasional dengan filter tanggal dan kategori.
     */
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:64'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'category' => ['nullable', Rule::in(array_keys(Expense::CATEGORIES))],
            'method' => ['nullable', Rule::in(array_keys(Expense::PAYMENT_METHODS))],
        ]);

        $from = ! empty($validated['from']) ? Carbon::parse($validated['from'])->startOfDay() : null;
        $to = ! empty($validated['to']) ? Carbon::parse($validated['to'])->endOfDay() : null;

        if ($from && $to && $from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        $base = Expense::query()
            ->when(! empty($validated['q']), fn ($query) => $query->where('description', 'like', '%'.$validated['q'].'%'))
            ->when($from, fn ($query) => $query->whereDate('date', '>=', $from->toDateString()))
            ->when($to, fn ($query) => $query->whereDate('date', '<=', $to->toDateString()))
            ->when(! empty($validated['category']), fn ($query) => $query->where('category', $validated['category']))
            ->when(! empty($validated['method']), fn ($query) => $query->where('payment_method', $validated['method']));

        $summary = [
            'count' => (clone $base)->count(),
            'total' => (int) (clone $base)->sum('amount'),
            'cash' => (int) (clone $base)->where('payment_method', 'cash')->sum('amount'),
        ];
        $summary['non_cash'] = $summary['total'] - $summary['cash'];

        $expenses = $base->with('user')->orderByDesc('date')->orderByDesc('id')->paginate(15)->withQueryString();

        return view('expenses.index', compact('expenses', 'summary', 'from', 'to'));
    }

    /**
     * Form tambah beban.
     */
    public function create(): View
    {
        $categories = Expense::CATEGORIES;

        return view('expenses.create', compact('categories'));
    }

    /**
     * Simpan beban baru.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request);
        $validated['user_id'] = $request->user()->id;

        Expense::create($validated);

        return redirect()->route('expenses.index')->with('success', 'Beban operasional berhasil dicatat.');
    }

    /**
     * Form edit beban.
     */
    public function edit(Expense $expense): View
    {
        $categories = Expense::CATEGORIES;

        return view('expenses.edit', compact('expense', 'categories'));
    }

    /**
     * Perbarui beban.
     */
    public function update(Request $request, Expense $expense): RedirectResponse
    {
        $expense->update($this->validated($request));

        return redirect()->route('expenses.index')->with('success', 'Beban operasional berhasil diperbarui.');
    }

    /**
     * Hapus beban.
     */
    public function destroy(Expense $expense): RedirectResponse
    {
        $expense->delete();

        return redirect()->route('expenses.index')->with('success', 'Beban operasional berhasil dihapus.');
    }

    /**
     * @return array{date: string, category: string, description: string, amount: int, payment_method: string, note: ?string}
     */
    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'date' => ['required', 'date'],
            'category' => ['required', Rule::in(array_keys(Expense::CATEGORIES))],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'payment_method' => ['nullable', Rule::in(array_keys(Expense::PAYMENT_METHODS))],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        return [
            'date' => Carbon::parse($validated['date'])->toDateString(),
            'category' => $validated['category'],
            'description' => trim($validated['description']),
            'amount' => (int) $validated['amount'],
            'payment_method' => $validated['payment_method'] ?? 'cash',
            'note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
        ];
    }
}
