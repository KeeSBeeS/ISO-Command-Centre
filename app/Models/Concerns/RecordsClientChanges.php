<?php

namespace App\Models\Concerns;

use App\Models\ClientChange;
use Illuminate\Support\Facades\Schema;

/**
 * Writes every add, edit, delete and restore of a client record to
 * `client_changes`, with who did it and the old and new values. This runs on
 * the model itself, so no screen can change a record without leaving a trace.
 */
trait RecordsClientChanges
{
    /** Fields never worth recording. */
    private static array $ignoredChangeFields = ['updated_at', 'created_at', 'deleted_at'];

    public static function bootRecordsClientChanges(): void
    {
        static::created(fn ($model) => $model->recordClientChange('added'));
        static::updated(function ($model) {
            // A restore also fires "updated"; the restored event records it.
            if ($model->wasChanged('deleted_at')) {
                return;
            }
            $changes = [];
            foreach ($model->getChanges() as $field => $new) {
                if (! in_array($field, self::$ignoredChangeFields, true)) {
                    $changes[$field] = [$model->getOriginal($field), $new];
                }
            }
            if ($changes !== []) {
                $model->recordClientChange('edited', $changes);
            }
        });
        static::deleted(fn ($model) => $model->recordClientChange('deleted'));
        static::restored(fn ($model) => $model->recordClientChange('restored'));
    }

    abstract public function changeSubjectType(): string;

    abstract public function changeSubjectLabel(): string;

    abstract public function changeCustomerId(): ?int;

    private function recordClientChange(string $action, ?array $changes = null): void
    {
        if (! Schema::hasTable('client_changes')) {
            return;
        }

        $user = auth()->user();
        ClientChange::create([
            'customer_id' => $this->changeCustomerId(),
            'subject_type' => $this->changeSubjectType(),
            'subject_id' => $this->getKey(),
            'subject_label' => mb_substr($this->changeSubjectLabel(), 0, 255),
            'action' => $action,
            'changes' => $changes,
            'user_id' => $user?->getKey(),
            'user_name' => $user?->name,
            'ip' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
