<?php

namespace App\Support;

use App\Enums\VehicleType;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The garage's list of makes, models and versions. It starts from a list
 * shipped with the application, can be topped up from the public vehicle
 * database of the US road-safety agency (NHTSA), and learns any make or
 * model typed on a vehicle that it did not know.
 */
class VehicleCatalogue
{
    private const NHTSA = 'https://vpic.nhtsa.dot.gov/api/vehicles';

    /**
     * NHTSA's vehicle types and what they are called here. Its "truck"
     * is mostly light pickups.
     */
    public const NHTSA_TYPES = [
        'car' => VehicleType::Car,
        'mpv' => VehicleType::Suv,
        'truck' => VehicleType::Pickup,
        'motorcycle' => VehicleType::Motorcycle,
        'bus' => VehicleType::Bus,
    ];

    /**
     * Add a make and model if they are not known yet. A known model keeps
     * the type it already has.
     */
    public static function learn(string $make, string $model, ?VehicleType $type = null): VehicleModel
    {
        $make = VehicleMake::findOrAdd($make);

        $known = $make->models()->whereRaw('lower(name) = ?', [mb_strtolower(trim($model))])->first();

        if ($known) {
            if ($known->vehicle_type === null && $type !== null) {
                $known->update(['vehicle_type' => $type]);
            }

            return $known;
        }

        return $make->models()->create(['name' => trim($model), 'vehicle_type' => $type]);
    }

    /**
     * Load the list shipped with the application. Safe to run again.
     *
     * @return int how many models were added
     */
    public static function loadStarterList(): int
    {
        $before = VehicleModel::count();
        $list = json_decode(file_get_contents(database_path('data/vehicle-catalogue.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach ($list as $make => $types) {
            foreach ($types as $type => $models) {
                foreach ($models as $model) {
                    self::learn($make, $model, VehicleType::from($type));
                }
            }
        }

        return VehicleModel::count() - $before;
    }

    /**
     * Add every model NHTSA lists for one make and vehicle type.
     *
     * @return int how many models were added
     */
    public static function importFromNhtsa(int $makeId, string $nhtsaType): int
    {
        $response = Http::timeout(30)->retry(2, 1000)
            ->get(self::NHTSA."/GetModelsForMakeIdYear/makeId/{$makeId}/vehicletype/{$nhtsaType}", ['format' => 'json']);

        if ($response->failed()) {
            throw new RuntimeException("NHTSA did not return models for make {$makeId}.");
        }

        $before = VehicleModel::count();

        foreach ($response->json('Results', []) as $row) {
            if (filled($row['Make_Name'] ?? null) && filled($row['Model_Name'] ?? null)) {
                self::learn(self::tidy($row['Make_Name']), trim($row['Model_Name']), self::NHTSA_TYPES[$nhtsaType]);
            }
        }

        return VehicleModel::count() - $before;
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public static function nhtsaMakes(string $nhtsaType): array
    {
        $response = Http::timeout(30)->retry(2, 1000)
            ->get(self::NHTSA."/GetMakesForVehicleType/{$nhtsaType}", ['format' => 'json']);

        if ($response->failed()) {
            throw new RuntimeException('NHTSA did not return its list of makes.');
        }

        return collect($response->json('Results', []))
            ->map(fn (array $row) => ['id' => (int) $row['MakeId'], 'name' => self::tidy($row['MakeName'])])
            ->all();
    }

    /**
     * Look a VIN up with NHTSA. Works best for vehicles built for North
     * America; for others it often knows only the maker.
     *
     * @return array<string, string|int|null>|null null when nothing useful came back
     */
    public static function decodeVin(string $vin): ?array
    {
        $response = Http::timeout(10)->get(self::NHTSA.'/DecodeVinValues/'.rawurlencode($vin), ['format' => 'json']);

        $row = $response->json('Results.0');

        if ($response->failed() || blank($row['Make'] ?? null)) {
            return null;
        }

        $fuel = mb_strtolower((string) ($row['FuelTypePrimary'] ?? ''));
        $electrified = mb_strtolower((string) ($row['ElectrificationLevel'] ?? ''));
        $body = mb_strtolower(($row['BodyClass'] ?? '').' '.($row['VehicleType'] ?? ''));
        $gearbox = mb_strtolower((string) ($row['TransmissionStyle'] ?? ''));

        $engine = collect([
            filled($row['DisplacementL'] ?? null) ? number_format((float) $row['DisplacementL'], 1).' L' : null,
            filled($row['EngineCylinders'] ?? null) ? $row['EngineCylinders'].' cylinder' : null,
            filled($row['Trim'] ?? null) ? $row['Trim'] : null,
        ])->filter()->implode(', ');

        return [
            'make' => self::tidy($row['Make']),
            'model' => filled($row['Model'] ?? null) ? trim($row['Model']) : null,
            'year' => is_numeric($row['ModelYear'] ?? null) ? (int) $row['ModelYear'] : null,
            'version' => $engine ?: null,
            'vehicle_type' => match (true) {
                str_contains($body, 'motorcycle') => VehicleType::Motorcycle->value,
                str_contains($body, 'pickup') => VehicleType::Pickup->value,
                str_contains($body, 'van') => VehicleType::Van->value,
                str_contains($body, 'bus') => VehicleType::Bus->value,
                str_contains($body, 'sport utility'), str_contains($body, 'multipurpose') => VehicleType::Suv->value,
                str_contains($body, 'truck') => VehicleType::Truck->value,
                str_contains($body, 'passenger car'), str_contains($body, 'sedan'), str_contains($body, 'hatchback') => VehicleType::Car->value,
                default => null,
            },
            'fuel_type' => match (true) {
                str_contains($electrified, 'phev'), str_contains($electrified, 'plug-in') => 'plug_in_hybrid',
                str_contains($electrified, 'bev'), $fuel === 'electric' => 'electric',
                str_contains($electrified, 'hybrid'), str_contains($electrified, 'hev') => 'hybrid',
                str_contains($fuel, 'diesel') => 'diesel',
                str_contains($fuel, 'gasoline'), str_contains($fuel, 'petrol') => 'petrol',
                str_contains($fuel, 'natural gas'), str_contains($fuel, 'lpg'), str_contains($fuel, 'propane') => 'gas',
                default => null,
            },
            'transmission' => match (true) {
                str_contains($gearbox, 'manual') && ! str_contains($gearbox, 'automated') => 'manual',
                $gearbox !== '' => 'automatic',
                default => null,
            },
        ];
    }

    /**
     * NHTSA shouts its make names. Short ones (BMW, GMC, KTM) are
     * initials and stay as they are.
     */
    public static function tidy(string $name): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));

        if ($name !== mb_strtoupper($name) || mb_strlen($name) <= 3) {
            return $name;
        }

        return preg_replace_callback('/[\p{L}\']+/u', fn (array $word) => mb_strlen($word[0]) <= 2
            ? $word[0]
            : mb_convert_case($word[0], MB_CASE_TITLE), $name);
    }
}
