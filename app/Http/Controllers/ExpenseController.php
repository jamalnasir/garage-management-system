<?php

namespace App\Http\Controllers;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Http\Requests\ExpenseRequest;
use App\Models\Expense;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseController extends Controller
{
    /**
     * One month at a time, with a total per category.
     */
    public function index(Request $request): View
    {
        $month = rescue(
            fn () => CarbonImmutable::createFromFormat('!Y-m', $request->string('month')->value()),
            CarbonImmutable::now()->startOfMonth(),
            report: false,
        );

        $expenses = Expense::query()
            ->whereBetween('spent_on', [$month->startOfMonth(), $month->endOfMonth()])
            ->latest('spent_on')
            ->latest('id')
            ->get();

        return view('expenses.index', [
            'month' => $month,
            'expenses' => $expenses,
            'byCategory' => $expenses->groupBy(fn (Expense $expense) => $expense->category->value)->map->sum('amount')->sortDesc(),
        ]);
    }

    public function create(): View
    {
        return view('expenses.create', $this->form(new Expense(['spent_on' => today(), 'method' => PaymentMethod::Cash])));
    }

    public function store(ExpenseRequest $request): RedirectResponse
    {
        $expense = new Expense($request->expense());
        $expense->recordedBy()->associate($request->user());
        $expense->receipt_path = $request->file('receipt')?->store('receipts', 'local');
        $expense->save();

        return redirect()
            ->route('expenses.index', ['month' => $expense->spent_on->format('Y-m')])
            ->with('status', 'Expense recorded.');
    }

    public function edit(Expense $expense): View
    {
        return view('expenses.edit', $this->form($expense));
    }

    public function update(ExpenseRequest $request, Expense $expense): RedirectResponse
    {
        $expense->fill($request->expense());

        if ($request->hasFile('receipt')) {
            if ($expense->receipt_path) {
                Storage::disk('local')->delete($expense->receipt_path);
            }

            $expense->receipt_path = $request->file('receipt')->store('receipts', 'local');
        }

        $expense->save();

        return redirect()
            ->route('expenses.index', ['month' => $expense->spent_on->format('Y-m')])
            ->with('status', 'Expense updated.');
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $month = $expense->spent_on->format('Y-m');

        $expense->delete();

        return redirect()->route('expenses.index', ['month' => $month])->with('status', 'Expense removed.');
    }

    public function receipt(Expense $expense): StreamedResponse
    {
        abort_unless($expense->receipt_path && Storage::disk('local')->exists($expense->receipt_path), 404);

        return Storage::disk('local')->response($expense->receipt_path);
    }

    /**
     * @return array<string, mixed>
     */
    private function form(Expense $expense): array
    {
        return [
            'expense' => $expense,
            'categories' => ExpenseCategory::cases(),
            'methods' => array_filter(PaymentMethod::cases(), fn (PaymentMethod $method) => $method !== PaymentMethod::Online),
        ];
    }
}
