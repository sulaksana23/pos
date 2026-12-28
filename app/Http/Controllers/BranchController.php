<?php

namespace App\Http\Controllers;

use App\Http\Middleware\UseBranch;
use App\Http\Requests\Branch\BranchRequest;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Setting;
use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BranchController extends Controller
{
    /**
     * Daftar cabang beserta form tambah, atau form ubah bila `edit` diisi.
     */
    public function index(Request $request): View
    {
        return view('branches.index', [
            'branches' => Branch::orderBy('id')->get(),
            'staff' => User::where('active', true)->groupBy('branch_id')->selectRaw('branch_id, COUNT(*) as total')->pluck('total', 'branch_id'),
            'editing' => Branch::find($request->integer('edit')),
            'businessTypes' => Branch::BUSINESS_TYPES,
            'timezones' => Setting::TIMEZONES,
        ]);
    }

    public function store(BranchRequest $request): RedirectResponse
    {
        $branch = Branch::create(array_filter($request->safe()->except('is_active'), filled(...)));

        ActivityLog::record('branch.create', "Tambah cabang {$branch->name}", $branch);

        return redirect()->route('branches.index')->with('success', "{$branch->name} ditambahkan.");
    }

    public function update(BranchRequest $request, Branch $branch): RedirectResponse
    {
        $active = $request->boolean('is_active', true);

        if (! $active && $branch->id === Branch::MAIN) {
            throw ValidationException::withMessages(['is_active' => 'Cabang pertama tidak bisa dinonaktifkan.']);
        }

        if (! $active && User::where('branch_id', $branch->id)->where('active', true)->exists()) {
            throw ValidationException::withMessages(['is_active' => 'Pindahkan dulu pengguna aktif di cabang ini ke cabang lain.']);
        }

        $expecting = StockTransfer::query()
            ->onTheWay()
            ->where(fn ($query) => $query->where('from_branch_id', $branch->id)->orWhere('to_branch_id', $branch->id))
            ->exists();

        if (! $active && $expecting) {
            throw ValidationException::withMessages(['is_active' => 'Masih ada kiriman stok cabang ini yang belum diterima.']);
        }

        $branch->update([
            ...$request->validated(),
            'is_active' => $active,
            'business_type' => $request->validated('business_type') ?? $branch->business_type,
        ]);

        ActivityLog::record('branch.update', "Ubah cabang {$branch->name}", $branch);

        return redirect()->route('branches.index')->with('success', 'Cabang diperbarui.');
    }

    /**
     * Pindahkan superadmin ke cabang lain sampai ia berpindah lagi atau keluar.
     */
    public function switch(Request $request, Branch $branch): RedirectResponse
    {
        abort_unless($branch->is_active, 404);

        $request->session()->put(UseBranch::CHOSEN, $branch->id);

        return redirect()->route('dashboard')->with('success', "Sekarang membuka {$branch->name}.");
    }
}
