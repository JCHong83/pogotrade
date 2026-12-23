<?php

namespace App\Filament;

use App\Models\AdminAudit;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;

/**
 * Records every model the admin panel creates, changes or deletes, whichever
 * page or action did it. Only the names of changed fields are kept, plus the
 * new value of a few state fields (status, verification, suspension): the
 * audit shows what was done without copying personal data.
 */
class AdminAuditor
{
    /** Fields whose new value is recorded. */
    private const STATE_FIELDS = ['status', 'role', 'verified_at', 'suspended_at', 'claimed_at', 'published_at'];

    /** Changes nobody needs to see. */
    private const IGNORED_FIELDS = ['updated_at', 'remember_token'];

    public static function register(): void
    {
        foreach (['created', 'updated', 'deleted'] as $action) {
            Event::listen("eloquent.{$action}: *", function (string $event, array $payload) use ($action) {
                if ($payload[0] instanceof Model) {
                    self::record($action, $payload[0]);
                }
            });
        }
    }

    public static function record(string $action, Model $model): void
    {
        if ($model instanceof AdminAudit || ! Filament::isServing() || ! Auth::check()) {
            return;
        }

        $changes = null;
        if ($action === 'updated') {
            $fields = array_diff(array_keys($model->getChanges()), self::IGNORED_FIELDS);
            if ($fields === []) {
                return;
            }
            $changes = ['fields' => array_values($fields)];
            foreach (array_intersect($fields, self::STATE_FIELDS) as $field) {
                $value = $model->getAttribute($field);
                $changes['values'][$field] = $value instanceof \BackedEnum ? $value->value : (string) $value;
            }
        }

        AdminAudit::create([
            'user_id' => Auth::id(),
            'action' => $action,
            'subject_type' => class_basename($model),
            'subject_id' => is_numeric($model->getKey()) ? (int) $model->getKey() : null,
            'subject_label' => mb_substr((string) ($model->getAttribute('name') ?? $model->getAttribute('company_name') ?? ''), 0, 255) ?: null,
            'changes' => $changes,
            'ip_address' => request()->ip(),
        ]);
    }
}
