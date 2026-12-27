<?php

namespace App\Models;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Models\Concerns\Audited;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * One movement in the petty cash tin: money put in, or money taken out
 * for a small purchase.
 */
#[Fillable(['happened_on', 'direction', 'amount', 'description'])]
class CashEntry extends Model
{
    use Audited;

    public function auditLabel(): string
    {
        return 'Petty cash: '.$this->description;
    }

    public const IN = 'in';

    public const OUT = 'out';

    protected function casts(): array
    {
        return [
            'happened_on' => 'date',
        ];
    }

    protected static function booted(): void
    {
        // An entry recorded as an expense takes that expense with it.
        static::deleted(fn (CashEntry $entry) => $entry->expense?->delete());
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function isOut(): bool
    {
        return $this->direction === self::OUT;
    }

    /**
     * Positive for money in, negative for money out.
     */
    public function signed(): int
    {
        return $this->isOut() ? -$this->amount : $this->amount;
    }

    /**
     * What is in the tin, or was at the start of the given day.
     */
    public static function balance(?CarbonInterface $before = null): int
    {
        return (int) self::query()
            ->when($before, fn ($query) => $query->whereDate('happened_on', '<', $before))
            ->sum(DB::raw("case when direction = 'out' then -amount else amount end"));
    }

    /**
     * Take money out. With a category it is also recorded as an expense
     * paid in cash, so it does not have to be typed in twice.
     *
     * @param  array{happened_on: string, amount: int, description: string}  $details
     */
    public static function spend(array $details, ?ExpenseCategory $category = null, ?User $by = null): self
    {
        return DB::transaction(function () use ($details, $category, $by) {
            $entry = new self([...$details, 'direction' => self::OUT]);
            $entry->recordedBy()->associate($by);

            if ($category) {
                $expense = new Expense([
                    'spent_on' => $details['happened_on'],
                    'category' => $category,
                    'description' => $details['description'],
                    'amount' => $details['amount'],
                    'tax' => 0,
                    'method' => PaymentMethod::Cash,
                ]);
                $expense->recordedBy()->associate($by);
                $expense->save();

                $entry->expense()->associate($expense);
            }

            $entry->save();

            return $entry;
        });
    }
}
