<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Lang;

class AdminAuditLog extends Model
{
    protected $fillable = [
        'admin_id',
        'action',
        'subject_type',
        'subject_id',
        'changes',
        'reason',
        'ip',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
        ];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }

    public function actionLabel(): string
    {
        return self::labelForAction($this->action);
    }

    public static function labelForAction(string $action): string
    {
        $candidates = ['mypolka.admin.audit.actions.'.$action];

        if (str_starts_with($action, 'admin.')) {
            $candidates[] = 'mypolka.admin.audit.actions.'.substr($action, 6);
        }

        foreach ($candidates as $key) {
            if (Lang::has($key)) {
                return __($key);
            }
        }

        return $action;
    }

    public function subjectLabel(): string
    {
        if (! $this->subject_type) {
            return '—';
        }

        $label = match ($this->subject_type) {
            User::class => __('mypolka.admin.audit.subjects.user'),
            Seller::class => __('mypolka.admin.audit.subjects.store'),
            SubscriptionPlan::class => __('mypolka.admin.audit.subjects.plan'),
            Setting::class => __('mypolka.admin.audit.subjects.setting'),
            Admin::class => __('mypolka.admin.audit.subjects.admin'),
            default => class_basename($this->subject_type),
        };

        return $label.' #'.$this->subject_id;
    }
}
