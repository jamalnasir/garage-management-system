<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\Audited;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'phone', 'role', 'skills', 'commission_rate', 'can_view_reports', 'is_active', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    use Audited;

    public function auditLabel(): string
    {
        return "Staff: {$this->name}";
    }

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    /**
     * The skills offered when adding a technician. Others can be typed in.
     */
    public const SKILLS = [
        'Engine',
        'Gearbox and clutch',
        'Brakes',
        'Suspension and steering',
        'Electrical',
        'Diagnostics',
        'Air conditioning',
        'Tyres and alignment',
        'Bodywork',
        'Paint',
        'Hybrid and electric',
    ];

    protected $attributes = [
        'commission_rate' => 0,
        'can_view_reports' => false,
    ];

    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'skills' => 'array',
            'commission_rate' => 'float',
            'is_active' => 'boolean',
            'can_view_reports' => 'boolean',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function assignedJobCards(): HasMany
    {
        return $this->hasMany(JobCard::class, 'technician_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    /**
     * The standard skills, plus any typed in for someone on the team.
     *
     * @return list<string>
     */
    public static function knownSkills(): array
    {
        return self::query()->whereNotNull('skills')->pluck('skills')
            ->flatten()
            ->merge(self::SKILLS)
            ->unique()
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    public function hasSkill(string $skill): bool
    {
        return in_array($skill, $this->skills ?? [], true);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function scopeTechnicians(Builder $query): void
    {
        $query->where('role', Role::Technician);
    }

    public function isOwner(): bool
    {
        return $this->role === Role::Owner;
    }

    public function isTechnician(): bool
    {
        return $this->role === Role::Technician;
    }

    /**
     * Sign this person out everywhere else: after a password change, a
     * stolen session or "keep me signed in" cookie must stop working.
     */
    public function endOtherSessions(?string $except = null): void
    {
        $this->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $this->id)
                ->when($except, fn ($query) => $query->where('id', '!=', $except))
                ->delete();
        }
    }

    public function hasTwoStep(): bool
    {
        return $this->two_factor_confirmed_at !== null && filled($this->two_factor_secret);
    }

    public function clearTwoStep(): void
    {
        $this->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }

    /**
     * Sign in with a recovery code. Each code works once.
     */
    public function useRecoveryCode(string $code): bool
    {
        $codes = $this->two_factor_recovery_codes ?? [];
        $position = array_search(strtolower(trim($code)), $codes, true);

        if ($position === false) {
            return false;
        }

        unset($codes[$position]);

        $this->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

        return true;
    }

    public function isStorekeeper(): bool
    {
        return $this->role === Role::Storekeeper;
    }

    public function worksFrontDesk(): bool
    {
        return in_array($this->role, [Role::Owner, Role::Advisor], true);
    }
}
