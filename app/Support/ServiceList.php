<?php

namespace App\Support;

use App\Models\Service;
use Illuminate\Support\Facades\DB;

/**
 * A starter price list: the jobs most garages do, grouped by category.
 * It has no prices, because those are the garage's own, so everything it
 * adds stays off estimates until a price is set.
 */
class ServiceList
{
    /**
     * @return array<string, list<string>> category => service names
     */
    public static function starter(): array
    {
        return json_decode(file_get_contents(database_path('data/service-list.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * How many services on the starter list the garage does not have yet.
     */
    public static function missing(): int
    {
        $existing = Service::query()->pluck('name')->map(fn (string $name) => mb_strtolower($name));

        return collect(self::starter())->flatten()
            ->reject(fn (string $name) => $existing->contains(mb_strtolower($name)))
            ->count();
    }

    /**
     * Add what is missing. A service the garage already has keeps its
     * price, and only gains the category if it had none.
     *
     * @return int how many services were added
     */
    public static function load(): int
    {
        return DB::transaction(function () {
            $existing = Service::query()->get()->keyBy(fn (Service $service) => mb_strtolower($service->name));
            $added = 0;

            foreach (self::starter() as $category => $names) {
                foreach ($names as $name) {
                    $service = $existing->get(mb_strtolower($name));

                    if ($service === null) {
                        Service::create(['name' => $name, 'category' => $category, 'price' => 0, 'is_active' => false]);
                        $added++;
                    } elseif ($service->category === null) {
                        $service->update(['category' => $category]);
                    }
                }
            }

            return $added;
        });
    }
}
