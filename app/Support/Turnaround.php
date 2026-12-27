<?php

namespace App\Support;

use App\Enums\JobStatus;
use App\Models\JobCard;
use App\Models\JobCardEvent;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * How long vehicles handed back in a period spent in the workshop, and
 * where the time went. A job's stages are rebuilt from the status changes
 * in its history.
 */
class Turnaround
{
    /**
     * @return array{
     *     jobs: int,
     *     toReady: ?float,
     *     collection: ?float,
     *     total: ?float,
     *     promised: int,
     *     onTime: int,
     *     stages: Collection<int, array{status: JobStatus, hours: float, share: int}>,
     *     slowest: Collection<int, array{job: JobCard, hours: float, longest: ?JobStatus, longestHours: float, late: ?float}>,
     *     technicians: Collection<int, array{name: string, jobs: int, hours: float, onTime: ?int}>,
     * }
     */
    public static function for(ReportPeriod $period): array
    {
        $jobs = JobCard::query()
            ->where('status', JobStatus::Delivered)
            ->whereBetween('closed_at', [$period->from, $period->to])
            ->with(['vehicle', 'technician'])
            ->get();

        $events = JobCardEvent::query()
            ->whereIn('job_card_id', $jobs->modelKeys())
            ->where('type', JobCardEvent::STATUS)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->groupBy('job_card_id');

        $rows = $jobs->map(fn (JobCard $job) => self::row($job, $events->get($job->id, collect())));

        $perStage = collect(JobStatus::open())
            ->map(fn (JobStatus $status) => [
                'status' => $status,
                'hours' => $rows->isEmpty() ? 0.0 : (float) $rows->avg(fn (array $row) => $row['stages'][$status->value] ?? 0),
            ])
            ->filter(fn (array $stage) => $stage['hours'] > 0);

        $allStages = $perStage->sum('hours');
        $promised = $rows->whereNotNull('late');

        return [
            'jobs' => $rows->count(),
            'toReady' => $rows->avg('toReady'),
            'collection' => $rows->avg('collection'),
            'total' => $rows->avg('hours'),
            'promised' => $promised->count(),
            'onTime' => $promised->where('late', '<=', 0)->count(),
            'stages' => $perStage
                ->map(fn (array $stage) => [...$stage, 'share' => (int) round($stage['hours'] / $allStages * 100)])
                ->values(),
            'slowest' => $rows->sortByDesc('toReady')->take(5)->values(),
            'technicians' => $rows
                ->filter(fn (array $row) => $row['job']->technician !== null)
                ->groupBy(fn (array $row) => $row['job']->technician_id)
                ->map(function (Collection $rows) {
                    $promised = $rows->whereNotNull('late');

                    return [
                        'name' => $rows->first()['job']->technician->name,
                        'jobs' => $rows->count(),
                        'hours' => (float) $rows->avg('toReady'),
                        'onTime' => $promised->isEmpty() ? null : (int) round($promised->where('late', '<=', 0)->count() / $promised->count() * 100),
                    ];
                })
                ->sortBy('hours')
                ->values(),
        ];
    }

    /**
     * One delivered job: hours from check-in to ready, from ready to
     * collection, in each stage, and how late it was against its promise.
     *
     * @param  Collection<int, JobCardEvent>  $events
     * @return array{job: JobCard, hours: float, toReady: float, collection: float, stages: array<string, float>, longest: ?JobStatus, longestHours: float, late: ?float}
     */
    private static function row(JobCard $job, Collection $events): array
    {
        $stages = [];
        $status = $events->first()?->from_status ?? JobStatus::CheckedIn;
        $since = $job->created_at;
        $readyAt = null;

        foreach ($events as $event) {
            // History imported or back-dated can fall outside the job's own dates.
            $at = $event->created_at->max($job->created_at)->min($job->closed_at);

            $stages[$status->value] = ($stages[$status->value] ?? 0) + self::hoursBetween($since, $at);
            $status = $event->to_status;
            $since = $at;

            if ($status === JobStatus::Ready) {
                $readyAt = $at;
            }
        }

        // With no closing change in the history, the last stage ran until the job closed.
        if ($status->isOpen()) {
            $stages[$status->value] = ($stages[$status->value] ?? 0) + self::hoursBetween($since, $job->closed_at);
        }

        // A job taken straight to Delivered was ready the moment it left.
        $readyAt ??= $job->closed_at;

        $working = array_diff_key($stages, [JobStatus::Ready->value => true]);
        $longest = $working === [] ? null : array_keys($working, max($working))[0];

        return [
            'job' => $job,
            'hours' => self::hoursBetween($job->created_at, $job->closed_at),
            'toReady' => self::hoursBetween($job->created_at, $readyAt),
            'collection' => self::hoursBetween($readyAt, $job->closed_at),
            'stages' => $stages,
            'longest' => $longest === null ? null : JobStatus::from($longest),
            'longestHours' => $longest === null ? 0.0 : $working[$longest],
            'late' => $job->promised_at ? $job->promised_at->diffInMinutes($readyAt, absolute: false) / 60 : null,
        ];
    }

    private static function hoursBetween(CarbonInterface $from, CarbonInterface $to): float
    {
        return max(0, $from->diffInMinutes($to, absolute: false)) / 60;
    }

    /**
     * 0.5 reads as "30 min", 7.25 as "7 h", 60 as "2.5 days".
     */
    public static function span(?float $hours): string
    {
        return match (true) {
            $hours === null => 'No data',
            $hours < 1 => max(1, (int) round($hours * 60)).' min',
            $hours < 48 => round($hours).' h',
            default => (round($hours / 24, 1) + 0).' days',
        };
    }
}
