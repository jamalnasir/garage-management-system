<?php

namespace App\Http\Controllers\Portal;

use App\Enums\Approval;
use App\Enums\JobStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\CustomerInvoiceController;
use App\Mail\EstimateReady;
use App\Models\BookingRequest;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\Vehicle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        /** @var Customer $customer */
        $customer = $request->attributes->get('customer');

        $openJobs = $customer->jobCards()
            ->open()
            ->with(['vehicle', 'items'])
            ->oldest()
            ->get();

        return view('portal.home', [
            'customer' => $customer,
            'openJobs' => $openJobs,
            'estimates' => $openJobs->filter(fn (JobCard $job) => $job->status === JobStatus::AwaitingApproval
                && $job->items->contains('approval', Approval::Pending)),
            'invoices' => $customer->invoices()
                ->outstanding()
                ->with('jobCard.vehicle')
                ->withSum('payments', 'amount')
                ->withSum('creditNotes', 'amount')
                ->orderBy('issued_at')
                ->get(),
            'appointments' => $customer->appointments()->upcoming()->with('vehicle')->orderBy('scheduled_at')->get(),
            'requests' => BookingRequest::query()->pending()->where('customer_id', $customer->id)->orderBy('preferred_at')->get(),
            'vehicles' => $customer->vehicles()
                ->with(['contracts' => fn ($query) => $query->active()->with('services')])
                ->orderBy('registration')
                ->get(),
        ]);
    }

    /**
     * One vehicle's finished jobs, newest first.
     */
    public function vehicle(Request $request, Vehicle $vehicle): View
    {
        abort_unless($vehicle->customer_id === $request->attributes->get('customer')->id, 404);

        return view('portal.vehicle', [
            'vehicle' => $vehicle,
            'jobs' => $vehicle->jobCards()
                ->where('status', JobStatus::Delivered)
                ->with(['invoices' => fn ($query) => $query->where('customer_id', $vehicle->customer_id)->with('items')])
                ->latest('closed_at')
                ->get(),
        ]);
    }

    /**
     * Estimates and invoices have their own customer pages, reached by a
     * signed link. These send a signed-in customer to their own.
     */
    public function estimate(Request $request, JobCard $jobCard): RedirectResponse
    {
        abort_unless($jobCard->customer_id === $request->attributes->get('customer')->id, 404);

        return redirect()->to(EstimateReady::link($jobCard));
    }

    public function invoice(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_unless($invoice->customer_id === $request->attributes->get('customer')->id, 404);

        return redirect()->to(CustomerInvoiceController::link($invoice));
    }
}
