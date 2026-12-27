<?php

namespace App\Http\Controllers;

use App\Enums\JobStatus;
use App\Models\Appointment;
use App\Models\Attendance;
use App\Models\BookingRequest;
use App\Models\Complaint;
use App\Models\Contract;
use App\Models\Equipment;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\Part;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * The front desk's first screen: what is waiting on someone today. The
 * workshop floor starts on the board instead.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        if ($request->user()->cannot('manage-records')) {
            return redirect()->route($request->user()->isStorekeeper() ? 'parts.index' : 'board');
        }

        $byStatus = JobCard::query()->open()
            ->selectRaw('status, count(*) as jobs')
            ->groupBy('status')
            ->pluck('jobs', 'status');

        $unpaid = Invoice::query()->outstanding()
            ->withSum('payments', 'amount')
            ->withSum('creditNotes', 'amount')
            ->get();

        $awaitingAnswer = JobCard::query()
            ->where('status', JobStatus::AwaitingApproval)
            ->with('latestEstimate')
            ->get();

        return view('home', [
            'statuses' => collect(JobStatus::open())->map(fn (JobStatus $status) => [
                'status' => $status,
                'jobs' => (int) ($byStatus[$status->value] ?? 0),
            ]),
            'inWorkshop' => (int) $byStatus->sum(),
            'attention' => $this->attention($byStatus, $unpaid, $awaitingAnswer),
            'appointments' => Appointment::query()
                ->upcoming()
                ->where('scheduled_at', '<', today()->addDay())
                ->with(['vehicle', 'customer'])
                ->orderBy('scheduled_at')
                ->get(),
            'team' => $this->team(),
            'money' => $request->user()->can('manage-staff') ? $this->money($unpaid) : null,
        ]);
    }

    /**
     * One line for each thing that needs someone to act, in the order a
     * front desk would deal with them. Lines with nothing to do are left out.
     *
     * @return Collection<int, array{count: int, text: string, detail: ?string, url: string}>
     */
    private function attention(Collection $byStatus, Collection $unpaid, Collection $awaitingAnswer): Collection
    {
        $late = JobCard::query()->open()->where('promised_at', '<', now())->count();
        $ready = (int) ($byStatus[JobStatus::Ready->value] ?? 0);
        $ranOut = $awaitingAnswer->filter(fn (JobCard $jobCard) => $jobCard->latestEstimate?->isExpired())->count();
        $overdue = $unpaid->filter->isOverdue();
        $requests = BookingRequest::pending()->count();
        $lowStock = Part::lowStock()->count();
        $complaints = Complaint::open()->count();
        $equipment = Equipment::due()->count();
        $contracts = Contract::query()->endingSoon()->count();
        $serviceDue = Vehicle::query()->serviceDue()->whereNull('service_reminded_at')->count();

        return collect([
            [
                'count' => $late,
                'text' => $late === 1 ? 'job is past the time it was promised' : 'jobs are past the time they were promised',
                'detail' => null,
                'url' => route('board'),
            ],
            [
                'count' => $ready,
                'text' => $ready === 1 ? 'vehicle is ready and waiting to be collected' : 'vehicles are ready and waiting to be collected',
                'detail' => null,
                'url' => route('job-cards.index', ['status' => JobStatus::Ready->value]),
            ],
            [
                'count' => $requests,
                'text' => $requests === 1 ? 'online booking request to answer' : 'online booking requests to answer',
                'detail' => null,
                'url' => route('booking-requests.index'),
            ],
            [
                'count' => $awaitingAnswer->count(),
                'text' => $awaitingAnswer->count() === 1 ? "estimate is waiting for the customer's answer" : "estimates are waiting for the customer's answer",
                'detail' => $ranOut > 0 ? "{$ranOut} ran out and should be sent again" : null,
                'url' => route('job-cards.index', ['status' => JobStatus::AwaitingApproval->value]),
            ],
            [
                'count' => $overdue->count(),
                'text' => $overdue->count() === 1 ? 'invoice is overdue' : 'invoices are overdue',
                'detail' => Money::format((int) $overdue->sum->balance()).' in all',
                'url' => route('invoices.index', ['outstanding' => 1]),
            ],
            [
                'count' => $complaints,
                'text' => $complaints === 1 ? 'complaint is open' : 'complaints are open',
                'detail' => null,
                'url' => route('complaints.index'),
            ],
            [
                'count' => $lowStock,
                'text' => $lowStock === 1 ? 'part is low on stock' : 'parts are low on stock',
                'detail' => null,
                'url' => route('parts.index', ['low' => 1]),
            ],
            [
                'count' => $equipment,
                'text' => $equipment === 1 ? 'piece of equipment is due a service or calibration' : 'pieces of equipment are due a service or calibration',
                'detail' => null,
                'url' => route('equipment.index'),
            ],
            [
                'count' => $contracts,
                'text' => $contracts === 1 ? 'maintenance contract ends soon and could be renewed' : 'maintenance contracts end soon and could be renewed',
                'detail' => null,
                'url' => route('contracts.index', ['show' => 'ending']),
            ],
            [
                'count' => $serviceDue,
                'text' => $serviceDue === 1 ? 'vehicle is due a service and its owner has not been told' : 'vehicles are due a service and their owners have not been told',
                'detail' => null,
                'url' => route('service-due.index'),
            ],
        ])->filter(fn (array $line) => $line['count'] > 0)->values();
    }

    /**
     * Each technician with the jobs they hold and what they are on now.
     *
     * @return Collection<int, array{user: User, jobs: int, clockedOn: ?TimeEntry, day: ?Attendance}>
     */
    private function team(): Collection
    {
        $jobs = JobCard::query()->open()
            ->whereNotNull('technician_id')
            ->selectRaw('technician_id, count(*) as jobs')
            ->groupBy('technician_id')
            ->pluck('jobs', 'technician_id');

        $running = TimeEntry::query()->running()->with('jobCard')->get()->keyBy('user_id');
        $days = Attendance::query()->whereDate('day', today())->get()->keyBy('user_id');

        return User::query()->technicians()->where('is_active', true)->orderBy('name')->get()
            ->map(fn (User $user) => [
                'user' => $user,
                'jobs' => (int) ($jobs[$user->id] ?? 0),
                'clockedOn' => $running->get($user->id),
                'day' => $days->get($user->id),
            ]);
    }

    /**
     * @return array<string, int>
     */
    private function money(Collection $unpaid): array
    {
        $sales = fn ($from) => (int) Invoice::query()->sales()
            ->where('issued_at', '>=', $from)
            ->sum(DB::raw('total - tax'));

        return [
            'today' => $sales(today()),
            'week' => $sales(now()->startOfWeek()),
            'month' => $sales(now()->startOfMonth()),
            'received' => (int) Payment::query()->where('paid_at', '>=', today())->sum('amount'),
            'owedByCustomers' => (int) $unpaid->sum->balance(),
            'owedToSuppliers' => Purchase::owed(),
        ];
    }
}
