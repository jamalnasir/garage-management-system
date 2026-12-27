<?php

namespace App\Http\Controllers;

use App\Support\ReportPeriod;
use App\Support\TaxReport;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TaxReportController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('reports.tax', [
            'report' => TaxReport::for(ReportPeriod::fromRequest($request)),
        ]);
    }
}
