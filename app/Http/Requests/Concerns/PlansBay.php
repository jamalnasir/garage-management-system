<?php

namespace App\Http\Requests\Concerns;

use App\Models\Bay;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * For forms that put work in a bay for a stretch of time. A bay holds one
 * vehicle at a time, so the stretch must not overlap one already planned.
 */
trait PlansBay
{
    /**
     * @return array<string, list<mixed>>
     */
    protected function bayRules(?int $keep = null): array
    {
        return [
            'bay_id' => [
                'nullable', 'integer',
                Rule::exists('bays', 'id')->where(fn ($query) => $query
                    ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $keep))),
            ],
            'planned_hours' => ['nullable', 'numeric', 'min:0.25', 'max:200'],
        ];
    }

    /**
     * Adds an error to the bay field when it is already taken.
     */
    protected function checkBayIsFree(Validator $validator, string $startField, ?int $exceptJobCard = null, ?int $exceptAppointment = null): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        if (! $this->filled(['bay_id', $startField, 'planned_hours'])) {
            return;
        }

        $clash = Bay::find($this->integer('bay_id'))?->clash(
            Carbon::parse($this->input($startField)),
            (float) $this->input('planned_hours'),
            $exceptJobCard,
            $exceptAppointment,
        );

        if ($clash) {
            $validator->errors()->add('bay_id', $clash);
        }
    }
}
