<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AdminAuditLog;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AuditController extends Controller
{
    public function index(Request $request): View
    {
        $actions = AdminAuditLog::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action')
            ->values();
        $filters = $request->validate([
            'admin_id' => ['nullable', 'integer', Rule::exists('admins', 'id')],
            'action' => ['nullable', 'string', Rule::in($actions->all())],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $logs = AdminAuditLog::query()
            ->with('admin')
            ->when($filters['admin_id'] ?? null, fn ($query, $adminId) => $query
                ->where('admin_id', $adminId))
            ->when($filters['action'] ?? null, fn ($query, $action) => $query
                ->where('action', $action))
            ->when($filters['date_from'] ?? null, fn ($query, $date) => $query
                ->whereDate('created_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($query, $date) => $query
                ->whereDate('created_at', '<=', $date))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('pages.admin.audit.index', [
            'title' => __('mypolka.admin.audit.title'),
            'logs' => $logs,
            'filters' => $filters,
            'admins' => Admin::query()->orderBy('name')->get(),
            'actions' => $actions,
            'catalog' => $actions->mapWithKeys(fn (string $action): array => [
                $action => AdminAuditLog::labelForAction($action),
            ]),
        ]);
    }

    public function show(AdminAuditLog $log): View
    {
        return view('pages.admin.audit.show', [
            'title' => __('mypolka.admin.audit.showTitle', ['id' => $log->id]),
            'log' => $log->load('admin'),
        ]);
    }
}
