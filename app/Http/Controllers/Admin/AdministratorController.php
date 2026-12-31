<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Services\Admin\AdminAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdministratorController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));

        $admins = Admin::query()
            ->with('role')
            ->when($search !== '', function ($query) use ($search): void {
                $needle = '%'.$search.'%';

                $query->where(function ($query) use ($needle): void {
                    $query->where('name', 'like', $needle)
                        ->orWhere('email', 'like', $needle);
                });
            })
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('pages.admin.admins.index', [
            'title' => __('mypolka.admin.admins.title'),
            'admins' => $admins,
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        return view('pages.admin.admins.create', [
            'title' => __('mypolka.admin.admins.createTitle'),
            'admin' => new Admin(['is_active' => true]),
            'roles' => AdminRole::query()->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request, AdminAuditLogger $audit): RedirectResponse
    {
        if ($request->filled('email')) {
            $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('admins', 'email')],
            'role_id' => ['required', 'integer', Rule::exists('admin_roles', 'id')],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'is_active' => ['required', 'boolean'],
        ]);
        $admin = Admin::query()->create($data);
        $audit->log($request->user('admin'), 'admin.admins.create', $admin, [
            'email' => $admin->email,
            'role_id' => $admin->role_id,
            'is_active' => $admin->is_active,
        ], null, $request);

        return redirect()
            ->route('admin.admins.index')
            ->with('status', __('mypolka.admin.admins.created'));
    }

    public function edit(Admin $admin): View
    {
        return view('pages.admin.admins.edit', [
            'title' => __('mypolka.admin.admins.editTitle'),
            'admin' => $admin->load('role'),
            'roles' => AdminRole::query()->orderBy('id')->get(),
        ]);
    }

    public function update(Request $request, Admin $admin, AdminAuditLogger $audit): RedirectResponse
    {
        if ($request->filled('email')) {
            $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('admins', 'email')->ignore($admin->id)],
            'role_id' => ['required', 'integer', Rule::exists('admin_roles', 'id')],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'is_active' => ['required', 'boolean'],
        ]);
        $currentAdmin = $request->user('admin');
        $newRole = AdminRole::query()->findOrFail($data['role_id']);
        $requestedActive = (bool) $data['is_active'];

        if ($currentAdmin?->is($admin) && ! $requestedActive) {
            return back()->with('error', __('mypolka.admin.admins.cannotDeactivateSelf'));
        }

        if (
            $admin->isSuperAdmin()
            && $newRole->code !== 'super_admin'
            && $this->superAdminCount() <= 1
        ) {
            return back()->with('error', __('mypolka.admin.admins.cannotDemoteLastSuperAdmin'));
        }

        if (
            $admin->isActiveSuperAdmin()
            && ! $requestedActive
            && $this->activeSuperAdminCount() <= 1
        ) {
            return back()->with('error', __('mypolka.admin.admins.cannotDeactivateLastSuperAdmin'));
        }

        $before = $this->snapshot($admin);
        $password = $data['password'] ?? null;
        unset($data['password']);
        $admin->fill($data);

        if ($password !== null && $password !== '') {
            $admin->password = $password;
        }

        $admin->save();
        $after = $this->snapshot($admin->fresh('role'));
        $audit->log($request->user('admin'), 'admin.admins.update', $admin, [
            'old' => $before,
            'new' => $after,
        ], null, $request);

        return redirect()
            ->route('admin.admins.index')
            ->with('status', __('mypolka.admin.admins.updated'));
    }

    public function destroy(Request $request, Admin $admin, AdminAuditLogger $audit): RedirectResponse
    {
        $currentAdmin = $request->user('admin');

        if ($currentAdmin?->is($admin)) {
            return back()->with('error', __('mypolka.admin.admins.cannotDeleteSelf'));
        }

        if ($admin->isSuperAdmin() && $this->superAdminCount() <= 1) {
            return back()->with('error', __('mypolka.admin.admins.cannotDeleteLastSuperAdmin'));
        }

        $snapshot = $this->snapshot($admin);
        $admin->delete();
        $audit->log($request->user('admin'), 'admin.admins.delete', null, [
            'admin' => $snapshot,
        ], null, $request);

        return redirect()
            ->route('admin.admins.index')
            ->with('status', __('mypolka.admin.admins.deleted'));
    }

    private function activeSuperAdminCount(): int
    {
        return Admin::query()
            ->where('is_active', true)
            ->whereHas('role', fn ($query) => $query->where('code', 'super_admin'))
            ->count();
    }

    private function superAdminCount(): int
    {
        return Admin::query()
            ->whereHas('role', fn ($query) => $query->where('code', 'super_admin'))
            ->count();
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Admin $admin): array
    {
        return [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => $admin->role?->code,
            'is_active' => $admin->is_active,
            'last_login_at' => $admin->last_login_at?->toIso8601String(),
        ];
    }
}
