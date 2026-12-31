<?php

namespace App\Services\Admin;

use App\Models\Admin;
use App\Models\AdminAuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AdminAuditLogger
{
    /**
     * @param  array<string, mixed>  $changes
     */
    public function log(
        Admin $admin,
        string $action,
        ?Model $subject = null,
        array $changes = [],
        ?string $reason = null,
        ?Request $request = null,
    ): AdminAuditLog {
        $request ??= request();

        return AdminAuditLog::query()->create([
            'admin_id' => $admin->id,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'changes' => $changes === [] ? null : $changes,
            'reason' => $reason,
            'ip' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null
                ? Str::limit((string) $request->userAgent(), 500, '')
                : null,
        ]);
    }
}
