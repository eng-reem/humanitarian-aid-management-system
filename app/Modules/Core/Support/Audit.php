<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Records who did what. The channel (web or api) is detected from the request,
 * so Actions do not need to know which controller called them.
 * Never pass personal data in $properties.
 */
class Audit
{
    public static function record(string $action, ?Model $subject = null, array $properties = [], ?int $userId = null): void
    {
        $request = request();

        AuditLog::create([
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'channel' => $request && $request->is('api/*') ? 'api' : 'web',
            'properties' => $properties ?: null,
            'ip' => $request?->ip(),
        ]);
    }
}
