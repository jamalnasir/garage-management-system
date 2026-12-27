<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['results', 'notes'])]
class QualityCheck extends Model
{
    public const OK = 'ok';

    public const PROBLEM = 'problem';

    public const NOT_APPLICABLE = 'na';

    protected function casts(): array
    {
        return [
            'results' => 'array',
            'passed_at' => 'datetime',
        ];
    }

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function isPassed(): bool
    {
        return $this->passed_at !== null;
    }
}
