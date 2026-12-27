<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Support\Str;

/**
 * Keeps a record in the audit log whenever the model is added, changed or
 * removed. A model says what to call itself with auditLabel(), and can
 * leave attributes out with $auditExcept.
 */
trait Audited
{
    public static function bootAudited(): void
    {
        static::created(fn ($model) => $model->audit(AuditLog::CREATED));

        static::updated(function ($model) {
            $changes = $model->auditChanges();

            if ($changes !== []) {
                $model->audit(AuditLog::UPDATED, $changes);
            }
        });

        static::deleted(fn ($model) => $model->audit(AuditLog::DELETED));
    }

    /**
     * What the record is called in the log, such as "Invoice INV-00012".
     */
    abstract public function auditLabel(): string;

    private function audit(string $action, array $changes = []): void
    {
        AuditLog::record($action, Str::headline(class_basename($this)), $this->getKey(), $this->auditLabel(), $changes);
    }

    /**
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    private function auditChanges(): array
    {
        $skip = ['updated_at', 'created_at', 'remember_token', ...($this->auditExcept ?? [])];
        $secret = ['password', 'two_factor_secret', 'two_factor_recovery_codes'];
        $changes = [];

        foreach (array_keys($this->getChanges()) as $attribute) {
            if (in_array($attribute, $skip, true)) {
                continue;
            }

            $changes[$attribute] = in_array($attribute, $secret, true)
                ? ['(hidden)', '(changed)']
                : [$this->auditValue($this->getOriginal($attribute)), $this->auditValue($this->getAttribute($attribute))];
        }

        return $changes;
    }

    private function auditValue(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i'),
            is_array($value) => implode(', ', array_map('strval', $value)),
            default => $value,
        };
    }
}
