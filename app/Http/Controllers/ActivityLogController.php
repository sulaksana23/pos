<?php

namespace App\Http\Controllers;

use App\Http\Requests\ActivityLog\ActivityLogFilterRequest;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    /**
     * Daftar audit log aksi sensitif dengan filter aksi, pengguna, dan tanggal.
     */
    public function index(ActivityLogFilterRequest $request): View
    {
        $validated = $request->validated();

        $logs = ActivityLog::query()
            ->with('user:id,name')
            ->when($validated['action'] ?? null, fn ($query, $action) => $query->where('action', $action))
            ->when($validated['user_id'] ?? null, fn ($query, $userId) => $query->where('user_id', $userId))
            ->when($validated['from'] ?? null, fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($validated['to'] ?? null, fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->latest('created_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('activity-logs.index', [
            'logs' => $logs,
            'actions' => ActivityLog::ACTIONS,
            'users' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }
}
