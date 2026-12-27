<?php

namespace App\Http\Controllers;

use App\Enums\JobStatus;
use App\Models\Customer;
use App\Support\FleetOverview;
use App\Support\Money;
use App\Support\ReportPeriod;
use App\Support\Statement;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FleetController extends Controller
{
    public function index(): View
    {
        $fleets = Customer::query()
            ->fleets()
            ->withCount([
                'vehicles',
                'vehicles as due_count' => fn ($query) => $query->whereDate('next_service_on', '<=', today()),
                'jobCards as open_count' => fn ($query) => $query->whereIn('status', JobStatus::open()),
            ])
            ->orderBy('name')
            ->get();

        return view('fleets.index', [
            'fleets' => $fleets->map(fn (Customer $fleet) => ['fleet' => $fleet, 'statement' => Statement::for($fleet)]),
        ]);
    }

    public function show(Request $request, Customer $customer): View
    {
        abort_unless($customer->is_fleet, 404);

        return view('fleets.show', [
            'fleet' => $customer,
            'overview' => FleetOverview::for($customer, ReportPeriod::fromRequest($request)),
            'statement' => Statement::for($customer),
        ]);
    }

    /**
     * The fleet page as a spreadsheet, for the customer's fleet manager.
     */
    public function export(Request $request, Customer $customer): StreamedResponse
    {
        abort_unless($customer->is_fleet, 404);

        $overview = FleetOverview::for($customer, ReportPeriod::fromRequest($request));
        $period = $overview->period;
        $filename = 'fleet-'.str($customer->name)->slug().'-'.$period->from->format('Y-m-d').'-to-'.$period->to->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($overview) {
            $out = fopen('php://output', 'w');

            // A byte-order mark makes Excel read the file as UTF-8.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Unit', 'Registration', 'Vehicle', 'Driver', 'Driver phone', 'Now', 'Last visit', 'Next service due', 'Invoices in period', 'Invoiced in period']);

            foreach ($overview->rows as $row) {
                $vehicle = $row['vehicle'];

                fputcsv($out, array_map($this->safe(...), [
                    $vehicle->fleet_number,
                    $vehicle->registration,
                    $vehicle->title,
                    $vehicle->driver_name,
                    $vehicle->driver_phone,
                    $row['open'] ? $row['open']->status->label() : 'On the road',
                    $row['lastVisit']?->closed_at?->toDateString(),
                    $vehicle->next_service_on?->toDateString(),
                    $row['visits'],
                    Money::toInput($row['spend']),
                ]));
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Stops a spreadsheet from running a cell as a formula.
     */
    private function safe(mixed $value): mixed
    {
        // A plain number such as -12.50 is left alone; anything else that
        // starts like a formula is turned into text.
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) && ! preg_match('/^-?\d+([.,]\d+)?$/', $value)
            ? "'".$value
            : $value;
    }
}
