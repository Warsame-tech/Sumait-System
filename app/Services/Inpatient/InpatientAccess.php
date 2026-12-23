<?php

namespace App\Services\Inpatient;

use App\Models\AccountingAuditLog;
use App\Models\User;
use App\Services\PermissionService;

class InpatientAccess
{
    public static function authorize(User $user, string $page, string $ability = 'can_view'): void
    {
        abort_unless(app(PermissionService::class)->can($user, 'inpatient.'.$page.'.index', $ability), 403);
    }

    public static function audit(User $user, string $action, $record, array $after): void
    {
        AccountingAuditLog::create(['module' => 'inpatient', 'action' => $action, 'record_type' => get_class($record), 'record_id' => $record->id, 'user_id' => $user->id, 'after_data' => $after]);
    }
}
