<?php

namespace App\Http\Controllers;

use App\Enums\Approval;
use App\Models\JobCard;
use App\Support\Totals;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * A proforma invoice: the estimate laid out like an invoice, for customers
 * who must arrange payment or get approval before the work is done. It is
 * not a sale and is never counted in the figures.
 */
class ProformaController extends Controller
{
    public function __invoke(JobCard $jobCard): Response|RedirectResponse
    {
        $jobCard->load(['customer', 'vehicle', 'items', 'deposits', 'insurer', 'latestEstimate']);

        $lines = $jobCard->items->where('approval', '!==', Approval::Declined)->values();

        if ($lines->isEmpty()) {
            return back()->withErrors(['estimate' => 'There is nothing on the estimate to put on a proforma invoice.']);
        }

        return Pdf::loadView('pdf.proforma', [
            'jobCard' => $jobCard,
            'lines' => $lines,
            'totals' => Totals::of($lines),
            'deposits' => (int) $jobCard->deposits->sum('amount'),
        ])
            ->setOption('enable_font_subsetting', true)
            ->stream("Proforma-{$jobCard->number}.pdf");
    }
}
