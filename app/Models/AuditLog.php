<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * One line in the record of who changed what. It keeps the person's name
 * and a description of the thing, so it still reads after either is gone.
 */
#[Fillable(['action', 'subject_type', 'subject_id', 'label', 'changes'])]
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    public const CREATED = 'created';

    public const UPDATED = 'updated';

    public const DELETED = 'deleted';

    protected function casts(): array
    {
        return [
            'changes' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  array<string, array{0: mixed, 1: mixed}>  $changes  attribute => [before, after]
     */
    public static function record(string $action, string $type, ?int $id, string $label, array $changes = []): self
    {
        $entry = new self([
            'action' => $action,
            'subject_type' => $type,
            'subject_id' => $id,
            'label' => $label,
            'changes' => $changes ?: null,
        ]);

        $user = Auth::user();

        $entry->user()->associate($user);
        $entry->user_name = $user?->name;
        $entry->ip = app()->runningInConsole() ? null : request()->ip();
        $entry->save();

        return $entry;
    }

    public function verb(): string
    {
        return match ($this->action) {
            self::CREATED => 'added',
            self::DELETED => 'removed',
            default => 'changed',
        };
    }
}
