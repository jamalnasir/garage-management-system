<?php

namespace Database\Seeders;

use App\Enums\ExpenseCategory;
use App\Enums\ItemKind;
use App\Enums\JobStatus;
use App\Enums\PaymentMethod;
use App\Enums\Rating;
use App\Models\Appointment;
use App\Models\BookingRequest;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Inspection;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardEvent;
use App\Models\JobCardItem;
use App\Models\Part;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\QualityCheck;
use App\Models\Service;
use App\Models\Supplier;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Checklist;
use App\Support\VehicleCatalogue;
use Database\Factories\JobCardItemFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Sample data for local development. Never run this against a live
 * garage: every account it creates uses the password "password".
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $owner = User::factory()->owner()->create([
            'name' => 'Sam Rivera',
            'email' => 'owner@garage.test',
        ]);

        $advisor = User::factory()->create([
            'name' => 'Noor Hassan',
            'email' => 'advisor@garage.test',
        ]);

        User::factory()->storekeeper()->create([
            'name' => 'Grace Mwangi',
            'email' => 'parts@garage.test',
        ]);

        $technicians = collect(['Imran Sheikh', 'Daniel Okoro', 'Bilal Ahmed'])
            ->map(fn (string $name, int $i) => User::factory()->technician()->create([
                'name' => $name,
                'email' => 'tech'.($i + 1).'@garage.test',
            ]));

        VehicleCatalogue::loadStarterList();

        $this->stockTheShelves($advisor);
        $this->writePriceList();
        $this->keepTheBooks($advisor);

        $vehicles = Customer::factory()
            ->count(32)
            ->create()
            ->flatMap(fn (Customer $customer) => Vehicle::factory()
                ->count(fake()->boolean(25) ? 2 : 1)
                ->for($customer)
                ->create());

        $onTheFloor = [
            JobStatus::CheckedIn->value => 3,
            JobStatus::Diagnosing->value => 2,
            JobStatus::AwaitingApproval->value => 2,
            JobStatus::AwaitingParts->value => 1,
            JobStatus::InProgress->value => 3,
            JobStatus::QualityCheck->value => 1,
            JobStatus::Ready->value => 2,
        ];

        $queue = $vehicles->shuffle();

        foreach ($onTheFloor as $status => $count) {
            foreach ($queue->splice(0, $count) as $vehicle) {
                $this->openJobCard($vehicle, JobStatus::from($status), $advisor, $technicians->random());
            }
        }

        foreach ($queue->take(9) as $vehicle) {
            $this->openJobCard($vehicle, JobStatus::Delivered, $owner, $technicians->random(), daysAgo: fake()->numberBetween(1, 26));
        }

        $this->openAccount($advisor);
        $this->handleClaim($advisor);

        BookingRequest::create([
            'name' => 'Priya Nair',
            'phone' => '+15550104477',
            'email' => 'priya.nair@example.com',
            'registration' => 'KLM 4821',
            'make' => 'Hyundai',
            'model' => 'Tucson',
            'preferred_at' => today()->addDays(2)->setTime(10, 0),
            'reason' => 'Full service and a rattle from the rear when braking',
        ]);

        $this->bookAppointments($queue->slice(9)->values(), $advisor);
    }

    private function openJobCard(Vehicle $vehicle, JobStatus $status, User $openedBy, User $technician, int $daysAgo = 0): void
    {
        $openedAt = now()->subDays($daysAgo)->subHours(fake()->numberBetween(1, 30));

        $jobCard = JobCard::factory()
            ->for($vehicle)
            ->state([
                'customer_id' => $vehicle->customer_id,
                'opened_by' => $openedBy->id,
                'technician_id' => $status === JobStatus::CheckedIn ? null : $technician->id,
                'promised_at' => $status->isOpen() ? now()->addHours(fake()->numberBetween(-5, 60))->minute(0) : null,
                'created_at' => $openedAt,
            ])
            ->create();

        $jobCard->events()->forceCreate([
            'user_id' => $openedBy->id,
            'type' => JobCardEvent::OPENED,
            'to_status' => JobStatus::CheckedIn,
            'created_at' => $openedAt,
        ]);

        $jobCard->moveTo($status, $technician);

        $this->inspect($jobCard, $status, $technician);
        $this->priceWork($jobCard, $status, $openedBy);

        if (in_array($status, [JobStatus::Ready, JobStatus::Delivered], true)) {
            $check = (new QualityCheck)->jobCard()->associate($jobCard);
            $check->results = collect(Checklist::quality())->map(fn (string $label) => ['label' => $label, 'result' => QualityCheck::OK])->all();
            $check->checkedBy()->associate($openedBy);
            $check->passed_at = now();
            $check->save();
        }
    }

    private function priceWork(JobCard $jobCard, JobStatus $status, User $advisor): void
    {
        if (in_array($status, [JobStatus::CheckedIn, JobStatus::Diagnosing], true)) {
            return;
        }

        $labour = JobCardItem::factory()->labour()->for($jobCard)->state(['hours' => fake()->randomElement([0.5, 1, 1.5, 2])]);
        $parts = JobCardItem::factory()->part()->count(fake()->numberBetween(1, 2))->for($jobCard);

        if ($status === JobStatus::AwaitingApproval) {
            $labour->create();
            $parts->create();

            return;
        }

        $labour->approved()->create();
        $parts->approved()->create();

        $this->logTime($jobCard, $status);

        // Jobs past the approval stage have had their parts fitted.
        $jobCard->items()->where('kind', ItemKind::Part)->get()->each(function (JobCardItem $item) use ($advisor) {
            $item->part()->associate(Part::firstWhere('name', $item->description));
            $item->issue($advisor);
        });

        if ($status !== JobStatus::Delivered) {
            return;
        }

        $invoice = Invoice::issueFor($jobCard, $advisor);

        // Back-date the paperwork to when the job was really done.
        $finished = $jobCard->created_at->addDay();
        $invoice->forceFill(['issued_at' => $finished])->save();
        $jobCard->forceFill(['closed_at' => $finished])->save();

        $invoice->payments()->create([
            'amount' => fake()->boolean(75) ? $invoice->total : intdiv($invoice->total, 2),
            'method' => fake()->randomElement([PaymentMethod::Cash, PaymentMethod::Card, PaymentMethod::BankTransfer]),
            'paid_at' => $finished,
            'received_by' => $advisor->id,
        ]);
    }

    private function stockTheShelves(User $advisor): void
    {
        $suppliers = Supplier::factory()->count(2)->create();

        $lines = collect(JobCardItemFactory::PARTS)
            ->map(fn (int $price, string $name) => Part::factory()->create([
                'name' => $name,
                'supplier_id' => $suppliers->random()->id,
                'location' => 'Rack '.fake()->randomElement(['A', 'B', 'C']).', shelf '.fake()->numberBetween(1, 4),
                'sell_price' => $price,
                'reorder_level' => 4,
            ]))
            ->values()
            ->map(fn (Part $part, int $i) => [
                'part_id' => $part->id,
                'quantity' => (float) [14, 20, 9, 12, 5, 16][$i % 6],
                'unit_cost' => (int) round($part->sell_price * 0.7, -1),
            ]);

        Purchase::receive(
            [
                'supplier_id' => $suppliers->first()->id,
                'reference' => 'SI-'.fake()->numerify('#####'),
                'received_on' => now()->subDays(12)->toDateString(),
            ],
            $lines->all(),
            $advisor,
        );
    }

    /**
     * Vehicles not in the workshop: some booked in, some due a service.
     *
     * @param  Collection<int, Vehicle>  $vehicles
     */
    private function bookAppointments(Collection $vehicles, User $advisor): void
    {
        $slots = [
            now()->addHours(2)->minute(0),
            today()->addDay()->setTime(9, 30),
            today()->addDay()->setTime(14, 0),
            today()->addDays(3)->setTime(11, 0),
        ];

        foreach ($slots as $i => $slot) {
            if ($vehicle = $vehicles->get($i)) {
                Appointment::factory()->for($vehicle)->create([
                    'customer_id' => $vehicle->customer_id,
                    'booked_by' => $advisor->id,
                    'scheduled_at' => $slot,
                ]);
            }
        }

        foreach ($vehicles->slice(count($slots)) as $i => $vehicle) {
            $vehicle->update(['next_service_on' => today()->addDays(($i - 5) * 4)]);
        }
    }

    /**
     * Jobs past check-in have a recorded condition and a finished
     * inspection with a couple of findings.
     */
    private function inspect(JobCard $jobCard, JobStatus $status, User $technician): void
    {
        if ($status === JobStatus::CheckedIn) {
            return;
        }

        $jobCard->update([
            'fuel_level' => fake()->numberBetween(1, 4),
            'damage_marks' => fake()->boolean(60) ? [['x' => fake()->numberBetween(25, 75), 'y' => fake()->numberBetween(10, 90)]] : null,
        ]);

        if ($status === JobStatus::Diagnosing) {
            return;
        }

        $inspection = Inspection::startFor($jobCard, $technician);

        $findings = [
            'Front brake pads and discs' => [Rating::Critical, 'Pads are down to 2 mm. They should be replaced before the car is driven far.'],
            'Tyre tread and pressure, including spare' => [Rating::Attention, 'Front tyres are close to the legal limit. Plan to replace them within two months.'],
            'Air filter' => [Rating::Attention, 'Filter is clogged with dust.'],
            'Battery and charging' => [Rating::Attention, 'Battery tests weak and may not start the car in cold weather.'],
        ];

        $reported = collect($findings)->random(fake()->numberBetween(1, 3), preserveKeys: true);

        foreach ($inspection->items as $item) {
            [$rating, $note] = $reported[$item->label] ?? [Rating::Good, null];

            $item->update(['rating' => $rating, 'note' => $note]);
        }

        $inspection->forceFill(['completed_at' => $jobCard->created_at->addHours(2)])->save();
    }

    private function writePriceList(): void
    {
        $services = [
            ['Oil and filter change', 0.5, 2500, ['Engine oil 5W-30, 4 litres' => 1, 'Oil filter' => 1]],
            ['Front brake pad replacement', 1.5, 6000, ['Front brake pad set' => 1]],
            ['Battery replacement', 0.5, 2000, ['Battery 60Ah' => 1]],
            ['Coolant flush', 1, 4000, ['Coolant, 2 litres' => 2]],
            ['Wheel alignment', 1, 4500, []],
            ['Diagnostic check', 0.5, 3500, []],
        ];

        foreach ($services as [$name, $hours, $price, $parts]) {
            $service = Service::create(['name' => $name, 'hours' => $hours, 'price' => $price]);

            foreach ($parts as $partName => $quantity) {
                $service->parts()->attach(Part::firstWhere('name', $partName), ['quantity' => $quantity]);
            }
        }
    }

    /**
     * Give jobs that have been worked on some time on the clock.
     */
    private function logTime(JobCard $jobCard, JobStatus $status): void
    {
        if ($jobCard->technician_id === null || $status === JobStatus::AwaitingParts) {
            return;
        }

        $started = $jobCard->created_at->addHours(3);
        $minutes = fake()->numberBetween(35, 150);

        $entry = new TimeEntry;
        $entry->jobCard()->associate($jobCard);
        $entry->user()->associate($jobCard->technician_id);
        $entry->started_at = $started;
        $entry->ended_at = $started->addMinutes($minutes);
        $entry->minutes = $minutes;
        $entry->save();
    }

    /**
     * A fleet customer on 30-day terms with one overdue invoice, one not
     * yet due, and a job in progress with a deposit on it.
     */
    private function openAccount(User $advisor): void
    {
        $fleet = Customer::factory()->create([
            'name' => 'Northside Couriers Ltd',
            'email' => 'accounts@northside-couriers.test',
            'payment_terms_days' => 30,
        ]);

        foreach ([45, 10] as $daysAgo) {
            $jobCard = JobCard::factory()
                ->for(Vehicle::factory()->for($fleet))
                ->status(JobStatus::Delivered)
                ->create(['customer_id' => $fleet->id, 'opened_by' => $advisor->id, 'created_at' => now()->subDays($daysAgo + 1)]);

            JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['hours' => 1.5]);

            Invoice::issueFor($jobCard, $advisor)->forceFill([
                'issued_at' => now()->subDays($daysAgo),
                'due_on' => today()->subDays($daysAgo)->addDays(30),
            ])->save();
        }

        $open = JobCard::where('status', JobStatus::AwaitingParts)->first();

        $open?->deposits()->create([
            'job_card_id' => $open->id,
            'amount' => 5000,
            'method' => PaymentMethod::Card,
            'paid_at' => now()->subDay(),
            'received_by' => $advisor->id,
        ]);
    }

    /**
     * An order on its way, an unpaid supplier bill and a month of overheads.
     */
    private function keepTheBooks(User $advisor): void
    {
        $battery = Part::firstWhere('name', 'Battery 60Ah');

        PurchaseOrder::raise(
            ['supplier_id' => $battery->supplier_id, 'expected_on' => today()->addDays(2), 'notes' => 'Please deliver before noon.'],
            [['part_id' => $battery->id, 'quantity' => 6.0, 'unit_cost' => $battery->cost_price]],
            $advisor,
        )->markSent();

        $expenses = [
            [1, ExpenseCategory::Rent, 'Workshop rent', 'Harbour Estates', 120000, PaymentMethod::BankTransfer],
            [3, ExpenseCategory::Utilities, 'Electricity', 'City Power', 18400, PaymentMethod::BankTransfer],
            [9, ExpenseCategory::Tools, 'Torque wrench and socket set', 'Toolbox Direct', 14250, PaymentMethod::Card],
            [14, ExpenseCategory::Supplies, 'Rags, gloves and brake cleaner', null, 4600, PaymentMethod::Cash],
            [20, ExpenseCategory::Wages, 'Wages, three technicians', null, 360000, PaymentMethod::BankTransfer],
        ];

        foreach ($expenses as [$day, $category, $description, $paidTo, $amount, $method]) {
            $expense = new Expense([
                'spent_on' => today()->startOfMonth()->addDays(min($day, today()->day) - 1),
                'category' => $category,
                'description' => $description,
                'paid_to' => $paidTo,
                'amount' => $amount,
                'method' => $method,
            ]);
            $expense->recordedBy()->associate($advisor);
            $expense->save();
        }
    }

    /**
     * An insurer, one claim already invoiced with the excess still owed,
     * and a warranty return in the workshop.
     */
    private function handleClaim(User $advisor): void
    {
        $insurer = Customer::factory()->create([
            'name' => 'Northern Mutual Insurance',
            'email' => 'claims@northern-mutual.test',
            'payment_terms_days' => 45,
            'is_insurer' => true,
        ]);

        $claim = JobCard::factory()
            ->status(JobStatus::Delivered)
            ->create([
                'opened_by' => $advisor->id,
                'complaint' => 'Rear bumper and tailgate damaged in a collision.',
                'insurer_id' => $insurer->id,
                'claim_number' => 'CLM-'.fake()->numerify('######'),
                'excess' => 25000,
                'created_at' => now()->subDays(6),
            ]);

        JobCardItem::factory()->labour()->approved()->for($claim)->create([
            'description' => 'Repair and repaint rear bumper and tailgate',
            'hours' => 9,
            'unit_price' => 92000,
        ]);

        Invoice::issueFor($claim, $advisor);

        $earlier = Invoice::query()->sales()->where('kind', Invoice::STANDARD)->oldest('id')->first();

        if ($earlier) {
            JobCard::factory()
                ->for($earlier->jobCard->vehicle)
                ->status(JobStatus::Diagnosing)
                ->create([
                    'customer_id' => $earlier->jobCard->customer_id,
                    'opened_by' => $advisor->id,
                    'complaint' => 'Same noise is back after last visit.',
                    'warranty_invoice_id' => $earlier->id,
                ]);
        }
    }
}
