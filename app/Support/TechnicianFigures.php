<?php

namespace App\Support;

use App\Enums\AttendanceStatus;
use App\Enums\ItemKind;
use App\Enums\JobStatus;
use App\Models\Attendance;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What each technician did in a period: hours at work, hours on jobs,
 * hours and labour billed, jobs handed back, and the commission earned.
 */
class TechnicianFigures
{
    /**
     * @param  Collection<int, User>  $technicians
     * @return Collection<int, array{
     *     user: User,
     *     attended: int,
     *     daysPresent: int,
     *     daysAway: int,
     *     worked: int,
     *     billed: float,
     *     labour: int,
     *     delivered: int,
     *     comebacks: int,
     *     utilisation: ?int,
     *     efficiency: ?int,
     *     commission: int,
     * }>
     */
    public static function for(ReportPeriod $period, Collection $technicians): Collection
    {
        $ids = $technicians->pluck('id')->all();

        $attendance = Attendance::query()
            ->whereIn('user_id', $ids)
            ->between($period->from, $period->to)
            ->get()
            ->groupBy('user_id');

        $entries = TimeEntry::query()
            ->whereIn('user_id', $ids)
            ->whereBetween('started_at', [$period->from, $period->to])
            ->get()
            ->groupBy('user_id');

        $invoices = Invoice::query()
            ->sales()
            ->whereBetween('issued_at', [$period->from, $period->to])
            ->whereHas('jobCard', fn ($query) => $query->whereIn('technician_id', $ids))
            ->with('jobCard:id,technician_id')
            ->withSum(['items as labour_total' => fn ($query) => $query->where('kind', ItemKind::Labour)], 'total')
            ->withSum('items as hours_billed', 'hours')
            ->get()
            ->groupBy(fn (Invoice $invoice) => $invoice->jobCard->technician_id);

        $delivered = JobCard::query()
            ->where('status', JobStatus::Delivered)
            ->whereBetween('closed_at', [$period->from, $period->to])
            ->whereIn('technician_id', $ids)
            ->selectRaw('technician_id, count(*) as jobs')
            ->groupBy('technician_id')
            ->pluck('jobs', 'technician_id');

        // A comeback counts against whoever did the work that failed.
        $comebacks = JobCard::query()
            ->whereNotNull('warranty_invoice_id')
            ->whereBetween('created_at', [$period->from, $period->to])
            ->with('warrantyInvoice.jobCard:id,technician_id')
            ->get()
            ->countBy(fn (JobCard $job) => $job->warrantyInvoice?->jobCard?->technician_id);

        return $technicians->map(function (User $user) use ($attendance, $entries, $invoices, $delivered, $comebacks) {
            $days = $attendance->get($user->id, collect());
            $attended = (int) $days->sum(fn (Attendance $day) => $day->minutes());
            $worked = (int) $entries->get($user->id, collect())->sum(fn (TimeEntry $entry) => $entry->worked());
            $billed = (float) $invoices->get($user->id, collect())->sum('hours_billed');
            $labour = (int) $invoices->get($user->id, collect())->sum('labour_total');

            return [
                'user' => $user,
                'attended' => $attended,
                'daysPresent' => $days->where('status', AttendanceStatus::Present)->count(),
                'daysAway' => $days->filter(fn (Attendance $day) => $day->status->isAway())->count(),
                'worked' => $worked,
                'billed' => $billed,
                'labour' => $labour,
                'delivered' => (int) ($delivered[$user->id] ?? 0),
                'comebacks' => (int) ($comebacks[$user->id] ?? 0),
                'utilisation' => $attended > 0 ? (int) round($worked / $attended * 100) : null,
                'efficiency' => $worked > 0 && $billed > 0 ? (int) round($billed / ($worked / 60) * 100) : null,
                'commission' => (int) round($labour * $user->commission_rate / 100),
            ];
        })->values();
    }
}
