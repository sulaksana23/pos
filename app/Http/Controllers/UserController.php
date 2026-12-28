<?php

namespace App\Http\Controllers;

use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Http\Requests\User\UserFilterRequest;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    /**
     * Daftar pengguna aplikasi.
     */
    public function index(UserFilterRequest $request): View
    {
        $validated = $request->validated();

        $users = User::query()
            ->with('branch')
            ->withCount('transactions')
            ->when(! empty($validated['q']), function ($query) use ($validated) {
                $term = '%'.$validated['q'].'%';
                $query->where(fn ($inner) => $inner->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->when(! empty($validated['role']), fn ($query) => $query->where('role', $validated['role']))
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        $summary = [
            'total' => User::count(),
            'admin' => User::whereIn('role', [User::ROLE_ADMIN, User::ROLE_SUPERADMIN])->count(),
            'kasir' => User::where('role', User::ROLE_KASIR)->count(),
            'inactive' => User::where('active', false)->count(),
        ];

        return view('users.index', compact('users', 'summary'));
    }

    /**
     * Form tambah pengguna.
     */
    public function create(): View
    {
        return view('users.create');
    }

    /**
     * Simpan pengguna baru.
     */
    public function store(StoreUserRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => $validated['role'],
            'active' => $request->isActive(),
            'branch_id' => $validated['branch_id'] ?? Branch::currentId(),
            'commission_bps' => (int) round(($validated['commission_percent'] ?? 0) * 100),
            'monthly_target' => (int) ($validated['monthly_target'] ?? 0),
        ]);

        ActivityLog::record('user.create', "Tambah pengguna {$user->name} ({$user->role})", $user, [
            'email' => $user->email,
            'role' => $user->role,
        ]);

        return redirect()->route('users.index')->with('success', 'Pengguna berhasil ditambahkan.');
    }

    /**
     * Form edit pengguna.
     */
    public function edit(Request $request, User $user): View
    {
        self::refuseSuperadmin($request, $user);

        return view('users.edit', ['user' => $user]);
    }

    /**
     * Perbarui pengguna.
     */
    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $validated = $request->validated();
        $active = $request->isActive();

        self::refuseSuperadmin($request, $user);

        if ($user->id === $request->user()->id && ($validated['role'] !== $user->role || ! $active)) {
            throw ValidationException::withMessages([
                'role' => 'Anda tidak dapat menurunkan peran atau menonaktifkan akun sendiri.',
            ]);
        }

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'active' => $active,
            'branch_id' => $validated['branch_id'] ?? $user->branch_id,
            'commission_bps' => isset($validated['commission_percent']) ? (int) round($validated['commission_percent'] * 100) : $user->commission_bps,
            'monthly_target' => $validated['monthly_target'] ?? $user->monthly_target,
        ]);

        if (! empty($validated['password'])) {
            $user->password = $validated['password'];
        }

        $changes = collect($user->getDirty())
            ->except(['updated_at'])
            ->keys()
            ->all();
        $original = collect($user->getOriginal())->only(['name', 'email', 'role', 'active', 'branch_id', 'commission_bps', 'monthly_target'])->all();

        $user->save();

        if ($changes !== []) {
            ActivityLog::record('user.update', "Ubah pengguna {$user->name}", $user, [
                'changed' => $changes,
                'before' => collect($original)->only($changes)->all(),
                'after' => collect($user->only(['name', 'email', 'role', 'active', 'branch_id', 'commission_bps', 'monthly_target']))->only($changes)->all(),
            ]);
        }

        return redirect()->route('users.index')->with('success', 'Pengguna berhasil diperbarui.');
    }

    /**
     * Hapus pengguna yang belum punya transaksi.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return redirect()->route('users.index')->with('error', 'Anda tidak dapat menghapus akun sendiri.');
        }

        self::refuseSuperadmin($request, $user);

        if ($user->transactions()->exists()) {
            return redirect()->route('users.index')->with(
                'error',
                "Pengguna {$user->name} sudah punya transaksi. Nonaktifkan saja agar tidak bisa masuk."
            );
        }

        ActivityLog::record('user.delete', "Hapus pengguna {$user->name}", null, [
            'email' => $user->email,
            'role' => $user->role,
        ]);

        $user->delete();

        return redirect()->route('users.index')->with('success', 'Pengguna berhasil dihapus.');
    }

    /**
     * Akun superadmin hanya boleh disentuh superadmin.
     */
    private static function refuseSuperadmin(Request $request, User $user): void
    {
        abort_if($user->isSuperadmin() && ! $request->user()->isSuperadmin(), 403, 'Hanya superadmin yang boleh mengubah akun superadmin.');
    }
}
