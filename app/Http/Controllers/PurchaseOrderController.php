<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePurchaseOrderRequest;
use App\Mail\PurchaseOrderSent;
use App\Models\Part;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class PurchaseOrderController extends Controller
{
    public function index(Request $request): View
    {
        $all = $request->boolean('all');

        return view('purchase-orders.index', [
            'all' => $all,
            'orders' => PurchaseOrder::query()
                ->with('supplier')
                ->withCount('items')
                ->unless($all, fn ($query) => $query->open())
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
        ]);
    }

    /**
     * Choosing a supplier fills the order with the parts of theirs that
     * are running low, at a quantity that brings each back to twice its
     * reorder level.
     */
    public function create(Request $request): View
    {
        $supplier = Supplier::find($request->integer('supplier'));

        $suggested = $supplier
            ? Part::query()->lowStock()->where('supplier_id', $supplier->id)->orderBy('name')->get()
                ->map(fn (Part $part) => [
                    'part_id' => $part->id,
                    'quantity' => max(1, $part->reorder_level * 2 - $part->on_hand),
                    'unit_cost' => number_format($part->cost_price / 100, 2, '.', ''),
                ])
                ->all()
            : [];

        return view('purchase-orders.create', [
            'suppliers' => Supplier::orderBy('name')->get(),
            'parts' => Part::query()->active()->orderBy('name')->get(),
            'supplier' => $supplier,
            'suggested' => $suggested,
        ]);
    }

    public function store(StorePurchaseOrderRequest $request): RedirectResponse
    {
        $order = PurchaseOrder::raise(
            $request->safe()->only(['supplier_id', 'expected_on', 'notes']),
            $request->lines(),
            $request->user(),
        );

        return redirect()->route('purchase-orders.show', $order)->with('status', "Order {$order->number} saved as a draft.");
    }

    public function show(PurchaseOrder $purchaseOrder): View
    {
        $purchaseOrder->load(['supplier', 'createdBy', 'items.part', 'delivery']);

        return view('purchase-orders.show', ['order' => $purchaseOrder]);
    }

    public function pdf(PurchaseOrder $purchaseOrder): Response
    {
        $purchaseOrder->load(['supplier', 'items.part']);

        return Pdf::loadView('pdf.purchase-order', ['order' => $purchaseOrder])
            ->setOption('enable_font_subsetting', true)
            ->stream("{$purchaseOrder->number}.pdf");
    }

    /**
     * Send the order to the supplier by email, or just mark it as sent
     * when it was phoned through.
     */
    public function send(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        abort_unless($purchaseOrder->isOpen(), 409);

        $purchaseOrder->load(['supplier', 'items.part']);

        $byEmail = $request->boolean('email');

        if ($byEmail && blank($purchaseOrder->supplier->email)) {
            return back()->withErrors(['order' => 'This supplier has no email address on record.']);
        }

        if ($byEmail) {
            Mail::to($purchaseOrder->supplier->email)->send(new PurchaseOrderSent($purchaseOrder));
        }

        $purchaseOrder->markSent();

        return back()->with('status', $byEmail
            ? "Order emailed to {$purchaseOrder->supplier->email}."
            : 'Order marked as sent.');
    }

    public function cancel(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        abort_unless($purchaseOrder->isOpen(), 409);

        $purchaseOrder->cancel();

        return back()->with('status', "Order {$purchaseOrder->number} cancelled.");
    }
}
