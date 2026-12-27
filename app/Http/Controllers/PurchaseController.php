<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Http\Requests\StorePurchaseRequest;
use App\Models\Part;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PurchaseController extends Controller
{
    public function index(Request $request): View
    {
        $unpaid = $request->boolean('unpaid');

        return view('purchases.index', [
            'unpaid' => $unpaid,
            'owed' => Purchase::owed(),
            'purchases' => Purchase::query()
                ->with('supplier')
                ->withCount('items')
                ->when($unpaid, fn ($query) => $query->unpaid())
                ->latest('received_on')
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
        ]);
    }

    /**
     * A delivery can be recorded on its own or against a purchase order,
     * in which case the form starts with what was ordered.
     */
    public function create(Request $request): View
    {
        $order = PurchaseOrder::query()
            ->open()
            ->with('items')
            ->firstWhere('number', $request->string('order')->value());

        return view('purchases.create', [
            'suppliers' => Supplier::orderBy('name')->get(),
            'parts' => Part::query()->active()->orderBy('name')->get(),
            'supplierId' => $order?->supplier_id ?? ($request->integer('supplier') ?: null),
            'order' => $order,
            'ordered' => $order
                ? $order->items->map(fn ($item) => [
                    'part_id' => $item->part_id,
                    'quantity' => $item->quantity + 0,
                    'unit_cost' => number_format($item->unit_cost / 100, 2, '.', ''),
                ])->all()
                : [],
        ]);
    }

    public function store(StorePurchaseRequest $request): RedirectResponse
    {
        $order = PurchaseOrder::query()->open()->find($request->integer('purchase_order_id'));

        $purchase = Purchase::receive(
            [
                ...$request->safe()->only(['supplier_id', 'reference', 'received_on', 'notes']),
                'purchase_order_id' => $order?->id,
            ],
            $request->lines(),
            $request->user(),
        );

        return redirect()->route('purchases.show', $purchase)->with('status', 'Delivery recorded. Stock levels are updated.');
    }

    public function pay(Request $request, Purchase $purchase): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'paid_by' => ['required', Rule::enum(PaymentMethod::class)->except(PaymentMethod::Online)],
            'reference' => ['nullable', 'string', 'max:255'],
        ], attributes: ['paid_on' => 'payment date', 'paid_by' => 'payment method']);

        // With no amount given, the payment clears the bill.
        $amount = filled($validated['amount'] ?? null) ? Money::fromInput($validated['amount']) : $purchase->amountOwed();

        if ($amount === 0 || $amount > $purchase->amountOwed()) {
            return back()->withInput()->withErrors([
                'amount' => $purchase->amountOwed() === 0
                    ? 'This bill has nothing left to pay.'
                    : 'That is more than the '.Money::format($purchase->amountOwed()).' still owed on this bill.',
            ]);
        }

        $purchase->pay([
            'amount' => $amount,
            'method' => $validated['paid_by'],
            'paid_on' => $validated['paid_on'],
            'reference' => $validated['reference'] ?? null,
        ], $request->user());

        return redirect()->route('purchases.show', $purchase)->with('status', $purchase->isPaid()
            ? 'Bill paid in full.'
            : Money::format($amount).' paid. '.Money::format($purchase->amountOwed()).' is still owed.');
    }

    public function unpay(Purchase $purchase, SupplierPayment $payment): RedirectResponse
    {
        abort_unless($payment->purchase_id === $purchase->id, 404);

        $purchase->unpay($payment);

        return redirect()->route('purchases.show', $purchase)->with('status', 'Payment removed.');
    }

    public function show(Purchase $purchase): View
    {
        $purchase->load(['supplier', 'receivedBy', 'items.part', 'purchaseOrder', 'returns.part', 'returns.user', 'payments.recordedBy']);

        return view('purchases.show', ['purchase' => $purchase]);
    }
}
