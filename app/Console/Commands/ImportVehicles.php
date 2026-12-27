<?php

namespace App\Console\Commands;

use App\Models\VehicleMake;
use App\Support\VehicleCatalogue;
use Illuminate\Console\Command;
use Throwable;

class ImportVehicles extends Command
{
    protected $signature = 'garage:import-vehicles
        {--nhtsa : Also fetch models from the US NHTSA vehicle database}
        {--types=car,mpv,truck : NHTSA vehicle types to fetch: car, mpv, truck, motorcycle, bus}
        {--all-makes : Fetch every make NHTSA lists for those types, not only the ones already in the catalogue}';

    protected $description = 'Fill the vehicle catalogue with makes and models';

    public function handle(): int
    {
        $added = VehicleCatalogue::loadStarterList();

        $this->info("Starter list loaded: {$added} models added.");

        if (! $this->option('nhtsa')) {
            return self::SUCCESS;
        }

        $types = array_intersect(explode(',', $this->option('types')), array_keys(VehicleCatalogue::NHTSA_TYPES));

        foreach ($types as $type) {
            $makes = collect(VehicleCatalogue::nhtsaMakes($type))
                ->when(! $this->option('all-makes'), fn ($makes) => $makes->filter(fn (array $make) => VehicleMake::named($make['name']) !== null));

            $this->line("Fetching {$type} models for {$makes->count()} makes from NHTSA.");

            $added = 0;

            $this->withProgressBar($makes, function (array $make) use ($type, &$added) {
                try {
                    $added += VehicleCatalogue::importFromNhtsa($make['id'], $type);
                } catch (Throwable $exception) {
                    report($exception);
                }

                // NHTSA asks automated clients not to hammer the service.
                usleep(250_000);
            });

            $this->newLine();
            $this->info("{$added} {$type} models added.");
        }

        return self::SUCCESS;
    }
}
