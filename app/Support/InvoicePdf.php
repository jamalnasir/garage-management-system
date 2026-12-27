<?php

namespace App\Support;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as Document;

class InvoicePdf
{
    public static function make(Invoice $invoice): Document
    {
        $invoice->loadMissing(['customer', 'jobCard.vehicle', 'jobCard.customer', 'items', 'payments', 'creditNotes']);

        // Without subsetting the whole font is embedded and a one-page
        // invoice weighs close to a megabyte.
        return Pdf::loadView('pdf.invoice', ['invoice' => $invoice])
            ->setOption('enable_font_subsetting', true);
    }
}
