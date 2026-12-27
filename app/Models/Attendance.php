<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One technician's working day: when they clocked in and out, or why
 * they were not there.
 */
#[Fillable(['day', 'status', 'clocked_in_at', 'clocked_out_at', 'note'])]
class Attendance extends Model
{
    protected function casts(): array
    {
        return [
            'day' => 'date',
            'status' => AttendanceStatus::class,
            'clocked_in_at' => 'datetime',
            'clocked_out_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function scopeBetween(Builder $query, CarbonInterface $from, CarbonInterface $to): void
    {
        $query->whereDate('day', '>=', $from)->whereDate('day', '<=', $to);
    }

    public function scopeAway(Builder $query): void
    {
        $query->whereIn('status', AttendanceStatus::away());
    }

    public static function today(User $user): ?self
    {
        return self::query()->where('user_id', $user->id)->whereDate('day', today())->first();
    }

    public function isClockedIn(): bool
    {
        return $this->status === AttendanceStatus::Present
            && $this->clocked_in_at !== null
            && $this->clocked_out_at === null;
    }

    /**
     * Minutes at work. A day still running counts up to now, but only
     * while it is that day; a clock left running overnight counts nothing
     * until someone enters the time they left.
     */
    public function minutes(): int
    {
        if ($this->status !== AttendanceStatus::Present || $this->clocked_in_at === null) {
            return 0;
        }

        $until = $this->clocked_out_at ?? ($this->day->isToday() ? now() : null);

        return $until === null ? 0 : max(0, (int) $this->clocked_in_at->diffInMinutes($until, absolute: false));
    }

    /**
     * Start the day for someone. Clocking in twice keeps the first time.
     */
    public static function clockIn(User $user): self
    {
        $attendance = self::today($user) ?? (new self(['day' => today()]))->user()->associate($user);

        if ($attendance->status !== AttendanceStatus::Present || $attendance->clocked_in_at === null) {
            $attendance->clocked_in_at = now();
        }

        $attendance->status = AttendanceStatus::Present;
        $attendance->clocked_out_at = null;
        $attendance->save();

        return $attendance;
    }

    /**
     * End the day, and stop any job clock they left running.
     */
    public static function clockOut(User $user): ?self
    {
        $attendance = self::today($user);

        if (! $attendance?->isClockedIn()) {
            return null;
        }

        $attendance->clocked_out_at = now();
        $attendance->save();

        TimeEntry::query()->running()->where('user_id', $user->id)->get()->each->stop();

        return $attendance;
    }
}
