<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Enums\Rating;
use App\Models\Inspection;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class InspectionTest extends TestCase
{
    use RefreshDatabase;

    /** A one-pixel PNG: enough to pass for a real photo without an image library. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_the_check_in_report_records_condition_photos_and_a_signature(): void
    {
        $jobCard = JobCard::factory()->create();

        $this->actingAs(User::factory()->create())
            ->put("/job-cards/{$jobCard->number}/check-in", [
                'fuel_level' => '2',
                'odometer' => '84210',
                'check_in_notes' => 'Engine light already on.',
                'damage_marks' => json_encode([['x' => 31.26, 'y' => 12], ['x' => 250, 'y' => -4], ['nonsense' => true]]),
                'signature' => 'data:image/png;base64,'.self::PNG,
                'photos' => [$this->photo('front.png'), $this->photo('rear.png')],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $jobCard->refresh();

        $this->assertSame(2, $jobCard->fuel_level);
        $this->assertEquals([['x' => 31.3, 'y' => 12], ['x' => 100, 'y' => 0]], $jobCard->damage_marks);
        $this->assertNotNull($jobCard->customer_signed_at);
        $this->assertSame(2, $jobCard->photos()->where('kind', Photo::CHECK_IN)->count());
        $this->assertSame(1, $jobCard->photos()->where('kind', Photo::SIGNATURE)->count());

        $jobCard->photos->each(fn (Photo $photo) => Storage::disk('local')->assertExists($photo->path));

        $this->get("/job-cards/{$jobCard->number}")->assertOk()->assertSee('Engine light already on.');
        $this->get("/job-cards/{$jobCard->number}/check-in")->assertOk();
    }

    public function test_only_images_are_accepted_as_photos(): void
    {
        $jobCard = JobCard::factory()->create();

        $this->actingAs(User::factory()->create())
            ->put("/job-cards/{$jobCard->number}/check-in", [
                'photos' => [UploadedFile::fake()->createWithContent('notes.php', '<?php echo 1;')],
                'signature' => 'data:text/html;base64,PGI+',
            ])
            ->assertSessionHasErrors(['photos.0', 'signature']);

        $this->assertSame(0, Photo::count());
    }

    public function test_photos_are_private_and_removing_one_deletes_the_file(): void
    {
        $jobCard = JobCard::factory()->create();
        $advisor = User::factory()->create()->fresh();

        $this->actingAs($advisor)->put("/job-cards/{$jobCard->number}/check-in", ['photos' => [$this->photo()]]);

        $photo = Photo::sole();

        $this->get("/photos/{$photo->id}")->assertOk();
        $this->delete("/photos/{$photo->id}")->assertRedirect();

        Storage::disk('local')->assertMissing($photo->path);
        $this->assertSame(0, Photo::count());

        auth()->logout();

        $this->get("/photos/{$photo->id}")->assertRedirect('/login');
    }

    public function test_an_inspection_starts_from_the_garage_checklist(): void
    {
        config(['garage.inspection_items' => "Brakes\n\n  Tyres  \nBrakes\nBattery"]);

        $technician = User::factory()->technician()->create();
        $jobCard = JobCard::factory()->assignedTo($technician)->create();

        $this->actingAs($technician)
            ->post("/job-cards/{$jobCard->number}/inspection")
            ->assertRedirect(route('job-cards.inspection.edit', $jobCard));

        $this->assertSame(['Brakes', 'Tyres', 'Battery'], $jobCard->inspection->items->pluck('label')->all());

        $this->actingAs($technician)->post("/job-cards/{$jobCard->number}/inspection");
        $this->assertSame(1, Inspection::count());

        $this->get("/job-cards/{$jobCard->number}/inspection")->assertOk()->assertSee('Tyres');
    }

    public function test_a_technician_cannot_inspect_someone_elses_job(): void
    {
        $jobCard = JobCard::factory()->create();

        $this->actingAs(User::factory()->technician()->create())
            ->post("/job-cards/{$jobCard->number}/inspection")
            ->assertForbidden();
    }

    public function test_an_inspection_cannot_be_finished_until_every_point_is_rated(): void
    {
        config(['garage.inspection_items' => "Brakes\nTyres"]);

        $advisor = User::factory()->create();
        $jobCard = JobCard::factory()->create();
        $inspection = Inspection::startFor($jobCard);
        [$brakes, $tyres] = $inspection->items;

        $this->actingAs($advisor)
            ->put("/job-cards/{$jobCard->number}/inspection", [
                'finish' => '1',
                'items' => [$brakes->id => ['rating' => 'critical', 'note' => 'Pads at 2 mm.']],
            ])
            ->assertSessionHasErrors('inspection');

        $this->assertFalse($inspection->refresh()->isComplete());
        $this->assertSame(Rating::Critical, $brakes->refresh()->rating);

        $this->actingAs($advisor)
            ->put("/job-cards/{$jobCard->number}/inspection", [
                'finish' => '1',
                'items' => [
                    $brakes->id => ['rating' => 'critical', 'note' => 'Pads at 2 mm.', 'photos' => [$this->photo()]],
                    $tyres->id => ['rating' => 'good'],
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue($inspection->refresh()->isComplete());
        $this->assertSame(1, $brakes->photos()->count());
        $this->assertStringContainsString('1 critical, 0 need attention, 1 good', $jobCard->events()->first()->body);
    }

    public function test_the_customer_sees_findings_and_photos_on_the_estimate_page(): void
    {
        config(['garage.inspection_items' => "Brakes\nTyres\nBattery"]);

        $jobCard = JobCard::factory()->status(JobStatus::AwaitingApproval)->create();
        JobCardItem::factory()->for($jobCard)->create();
        $inspection = Inspection::startFor($jobCard);
        [$brakes, $tyres, $battery] = $inspection->items;

        $brakes->update(['rating' => Rating::Critical, 'note' => 'Pads worn to the metal.']);
        $tyres->update(['rating' => Rating::Attention, 'note' => 'Front tyres near the limit.']);
        $battery->update(['rating' => Rating::Good, 'note' => 'Internal note that stays internal.']);

        $photo = $jobCard->photos()->create([
            'kind' => Photo::INSPECTION,
            'inspection_item_id' => $brakes->id,
            'path' => $this->photo()->store("job-cards/{$jobCard->id}", 'local'),
        ]);

        $url = URL::signedRoute('estimates.show', $jobCard);

        $this->get($url)->assertOk()->assertDontSee('What we found');

        $inspection->forceFill(['completed_at' => now()])->save();

        $this->get($url)
            ->assertOk()
            ->assertSee('What we found')
            ->assertSeeInOrder(['Pads worn to the metal.', 'Front tyres near the limit.'])
            ->assertDontSee('Internal note that stays internal.')
            ->assertSee('shared/photos/'.$photo->id);

        $this->get($photo->customerUrl())->assertOk();
        $this->get("/shared/photos/{$photo->id}")->assertForbidden();
        $this->get("/photos/{$photo->id}")->assertRedirect('/login');
    }

    private function photo(string $name = 'photo.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(self::PNG));
    }
}
