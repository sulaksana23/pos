<?php

namespace App\Http\Controllers;

use App\Http\Requests\Expense\ExpenseFilterRequest;
use App\Http\Requests\Expense\ExpenseRequest;
use App\Models\Expense;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    /**
     * Daftar beban operasional dengan filter tanggal dan kategori.
     */
    public function index(ExpenseFilterRequest $request): View
    {
        $validated = $request->validated();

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
    public function store(ExpenseRequest $request): RedirectResponse
    {
        $validated = $request->expenseData();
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
    public function update(ExpenseRequest $request, Expense $expense): RedirectResponse
    {
        $expense->update($request->expenseData());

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
}
