<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TimeEntry extends Model
{
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeRunning(Builder $query): void
    {
        $query->whereNull('ended_at');
    }

    public function isRunning(): bool
    {
        return $this->ended_at === null;
    }

    /**
     * Minutes worked. A running entry counts up to now.
     */
    public function worked(): int
    {
        return $this->minutes ?? (int) $this->started_at->diffInMinutes(now());
    }

    public function stop(): void
    {
        if (! $this->isRunning()) {
            return;
        }

        $this->ended_at = now();
        $this->minutes = (int) $this->started_at->diffInMinutes($this->ended_at);
        $this->save();
    }

    /**
     * 95 minutes reads as "1 h 35 min".
     */
    public static function format(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return match (true) {
            $hours === 0 => "{$rest} min",
            $rest === 0 => "{$hours} h",
            default => "{$hours} h {$rest} min",
        };
    }
}
