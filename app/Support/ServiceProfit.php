<?php

namespace App\Support;

use App\Enums\ItemKind;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use Illuminate\Support\Collection;

/**
 * What each service on the price list brought in over a period: its
 * labour, the parts sold with it, and what those parts cost.
 */
class ServiceProfit
{
    /**
     * Rows are in order of profit. Work that did not come from the price
     * list is gathered into one last row with no service.
     *
     * @return Collection<int, array{name: string, listed: bool, jobs: int, hours: float, labour: int, parts: int, cost: int, profit: int, margin: ?int}>
     */
    public static function for(ReportPeriod $period): Collection
    {
        $items = InvoiceItem::query()
            ->whereHas('invoice', fn ($query) => $query
                ->where('kind', '!=', Invoice::EXCESS)
                ->whereBetween('issued_at', [$period->from, $period->to]))
            ->with('service:id,name')
            ->get();

        return $items
            ->groupBy(fn (InvoiceItem $item) => $item->service?->id ?? 0)
            ->map(function (Collection $lines, int $serviceId) {
                $labour = (int) $lines->where('kind', ItemKind::Labour)->sum('total');
                $parts = (int) $lines->where('kind', ItemKind::Part)->sum('total');
                $cost = (int) $lines->sum('cost');
                $sales = $labour + $parts;

                return [
                    'name' => $serviceId === 0 ? 'Work not from the price list' : $lines->first()->service->name,
                    'listed' => $serviceId !== 0,
                    'jobs' => $lines->unique('invoice_id')->count(),
                    'hours' => (float) $lines->sum('hours'),
                    'labour' => $labour,
                    'parts' => $parts,
                    'cost' => $cost,
                    'profit' => $sales - $cost,
                    'margin' => $sales > 0 ? (int) round(($sales - $cost) / $sales * 100) : null,
                ];
            })
            ->sortBy([['listed', 'desc'], ['profit', 'desc']])
            ->values();
    }
}
