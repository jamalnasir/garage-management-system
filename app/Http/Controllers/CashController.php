<?php

namespace App\Http\Controllers;

use App\Enums\ExpenseCategory;
use App\Models\CashEntry;
use App\Support\Money;
use App\Support\ReportPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The petty cash book: what went into the tin, what came out, and what
 * should be in it now.
 */
class CashController extends Controller
{
    public function index(Request $request): View
    {
        $period = ReportPeriod::fromRequest($request);
        $opening = CashEntry::balance($period->from);

        $running = $opening;
        $entries = CashEntry::query()
            ->whereDate('happened_on', '>=', $period->from)
            ->whereDate('happened_on', '<=', $period->to)
            ->with(['recordedBy', 'expense'])
            ->orderBy('happened_on')
            ->orderBy('id')
            ->get()
            ->map(function (CashEntry $entry) use (&$running) {
                $running += $entry->signed();

                return ['entry' => $entry, 'balance' => $running];
            });

        return view('cash.index', [
            'period' => $period,
            'opening' => $opening,
            'entries' => $entries->reverse()->values(),
            'in' => (int) $entries->sum(fn (array $row) => $row['entry']->isOut() ? 0 : $row['entry']->amount),
            'out' => (int) $entries->sum(fn (array $row) => $row['entry']->isOut() ? $row['entry']->amount : 0),
            'balance' => CashEntry::balance(),
            'categories' => ExpenseCategory::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'direction' => ['required', Rule::in([CashEntry::IN, CashEntry::OUT])],
            'happened_on' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'description' => ['required', 'string', 'max:255'],
            'category' => ['nullable', Rule::enum(ExpenseCategory::class)],
        ], attributes: [
            'happened_on' => 'date',
            'description' => $request->input('direction') === CashEntry::IN ? 'where it came from' : 'what it was for',
        ]);

        $details = [
            'happened_on' => $validated['happened_on'],
            'amount' => Money::fromInput($validated['amount']),
            'description' => $validated['description'],
        ];

        if ($validated['direction'] === CashEntry::OUT) {
            if ($details['amount'] > CashEntry::balance()) {
                return back()->withInput()->withErrors([
                    'amount' => 'There is only '.Money::format(CashEntry::balance()).' in petty cash. Record the money put in first.',
                ]);
            }

            CashEntry::spend($details, ExpenseCategory::tryFrom($validated['category'] ?? ''), $request->user());

            return redirect()->route('cash.index')->with('status', Money::format($details['amount']).' taken out of petty cash'.(filled($validated['category'] ?? null) ? ' and recorded as an expense.' : '.'));
        }

        $entry = new CashEntry([...$details, 'direction' => CashEntry::IN]);
        $entry->recordedBy()->associate($request->user());
        $entry->save();

        return redirect()->route('cash.index')->with('status', Money::format($details['amount']).' put into petty cash.');
    }

    public function destroy(CashEntry $cashEntry): RedirectResponse
    {
        $cashEntry->delete();

        return redirect()->route('cash.index')->with('status', 'Entry removed'.($cashEntry->expense_id ? ', along with its expense.' : '.'));
    }
}
