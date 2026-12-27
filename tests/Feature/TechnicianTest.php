<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\JobStatus;
use App\Models\Attendance;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\Capacity;
use App\Support\ReportPeriod;
use App\Support\TechnicianFigures;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TechnicianTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A Wednesday.
        $this->travelTo('2027-03-10 08:00');
    }

    public function test_skills_and_commission_are_set_on_the_staff_form(): void
    {
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)->get('/staff/create')->assertOk()->assertSee('Brakes')->assertSee('Commission on labour');

        $this->actingAs($owner)
            ->post('/staff', [
                'name' => 'Imran Sheikh',
                'email' => 'imran@example.test',
                'role' => 'technician',
                'is_active' => '1',
                'password' => 'a-long-password',
                'skills' => ['Brakes', 'Electrical'],
                'skills_other' => 'Diesel injection,  Brakes, ',
                'commission_rate' => '7.5',
            ])
            ->assertSessionHasNoErrors();

        $technician = User::firstWhere('email', 'imran@example.test');

        $this->assertSame(['Brakes', 'Electrical', 'Diesel injection'], $technician->skills);
        $this->assertSame(7.5, $technician->commission_rate);
        $this->assertContains('Diesel injection', User::knownSkills());

        // Unticking everything clears the list, and an empty rate means none.
        $this->actingAs($owner)
            ->put("/staff/{$technician->id}", ['name' => 'Imran Sheikh', 'email' => 'imran@example.test', 'role' => 'technician', 'is_active' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertSame([], $technician->refresh()->skills);
        $this->assertSame(0.0, $technician->commission_rate);

        $this->actingAs($owner)
            ->put("/staff/{$technician->id}", ['name' => 'Imran Sheikh', 'email' => 'imran@example.test', 'role' => 'technician', 'commission_rate' => '120'])
            ->assertSessionHasErrors('commission_rate');
    }

    public function test_a_technician_clocks_in_and_out_for_the_day(): void
    {
        $technician = User::factory()->technician()->create();
        $jobCard = JobCard::factory()->assignedTo($technician)->create();

        $this->actingAs($technician)->get('/board')->assertOk()->assertSee('Start my day');

        $this->actingAs($technician)->post('/attendance/clock-in')->assertRedirect();
        $this->travelTo('2027-03-10 08:30');
        $this->actingAs($technician)->post('/attendance/clock-in');

        $attendance = Attendance::sole();

        $this->assertSame('08:00', $attendance->clocked_in_at->format('H:i'));
        $this->assertTrue($attendance->isClockedIn());
        $this->actingAs($technician)->get('/board')->assertSee('End my day');

        $jobCard->clockOn($technician);
        $this->travelTo('2027-03-10 16:30');

        $this->actingAs($technician)->post('/attendance/clock-out')->assertSessionHas('status', 'Clocked out at 16:30. 8 h 30 min today.');

        $this->assertSame(510, $attendance->refresh()->minutes());
        $this->assertFalse(TimeEntry::sole()->isRunning());
        $this->actingAs($technician)->get('/board')->assertSee('Clock back in');
    }

    public function test_only_technicians_clock_in_and_only_the_front_desk_edits_attendance(): void
    {
        $technician = User::factory()->technician()->create();

        $this->actingAs(User::factory()->create())->post('/attendance/clock-in')->assertForbidden();
        $this->actingAs($technician)->get('/attendance')->assertForbidden();
        $this->actingAs($technician)->get('/technicians')->assertForbidden();
        $this->actingAs($technician)->put("/attendance/{$technician->id}", ['date' => '2027-03-10', 'status' => 'present'])->assertForbidden();

        $advisor = User::factory()->create();
        $this->actingAs($advisor)->put("/attendance/{$advisor->id}", ['date' => '2027-03-10', 'status' => 'present'])->assertNotFound();
        $this->actingAs($advisor)->get("/technicians/{$advisor->id}")->assertNotFound();
    }

    public function test_the_front_desk_corrects_a_day_marks_leave_ahead_and_clears_a_mistake(): void
    {
        $advisor = User::factory()->create();
        $technician = User::factory()->technician()->create();

        $this->actingAs($advisor)
            ->put("/attendance/{$technician->id}", ['date' => '2027-03-09', 'status' => 'present', 'clocked_in' => '08:15', 'clocked_out' => '17:00', 'note' => 'Forgot to clock in'])
            ->assertSessionHasNoErrors();

        $day = Attendance::sole();
        $this->assertSame(525, $day->minutes());
        $this->assertTrue($day->recordedBy->is($advisor));

        $this->actingAs($advisor)
            ->put("/attendance/{$technician->id}", ['date' => '2027-03-09', 'status' => 'present', 'clocked_in' => '17:00', 'clocked_out' => '08:00'])
            ->assertSessionHasErrors('clocked_out');

        // Leave next week; a future day cannot be "at work".
        $this->actingAs($advisor)
            ->put("/attendance/{$technician->id}", ['date' => '2027-03-15', 'status' => 'leave', 'clocked_in' => '08:00', 'note' => 'Family wedding'])
            ->assertSessionHasNoErrors();
        $this->actingAs($advisor)
            ->put("/attendance/{$technician->id}", ['date' => '2027-03-16', 'status' => 'present'])
            ->assertSessionHasErrors('status');

        $leave = Attendance::query()->whereDate('day', '2027-03-15')->sole();
        $this->assertSame(AttendanceStatus::Leave, $leave->status);
        $this->assertNull($leave->clocked_in_at);

        $this->actingAs($advisor)->get('/attendance?date=2027-03-15')->assertOk()->assertSee('On leave')->assertSee('Family wedding');

        $this->actingAs($advisor)->put("/attendance/{$technician->id}", ['date' => '2027-03-15', 'status' => ''])->assertSessionHasNoErrors();
        $this->assertSame(1, Attendance::count());
    }

    public function test_a_technician_on_leave_takes_their_hours_out_of_the_planner(): void
    {
        config(['garage.workday_hours' => 8, 'garage.booking_closed_days' => '7']);

        [$first] = User::factory()->technician()->count(3)->create();
        $first->attendances()->create(['day' => '2027-03-11', 'status' => AttendanceStatus::Leave]);
        $first->attendances()->create(['day' => '2027-03-12', 'status' => AttendanceStatus::Present]);

        $days = Capacity::days(CarbonImmutable::parse('2027-03-10'), 3);

        $this->assertSame(24.0, $days['2027-03-10']['available']);
        $this->assertSame(16.0, $days['2027-03-11']['available']);
        $this->assertSame(1, $days['2027-03-11']['away']);
        $this->assertSame(24.0, $days['2027-03-12']['available']);

        $this->actingAs(User::factory()->create())->get('/planner?date=2027-03-11')->assertOk()->assertSee('1 away on this day');
    }

    public function test_figures_cover_hours_billing_comebacks_and_commission(): void
    {
        config(['garage.require_quality_check' => false]);

        $technician = User::factory()->technician()->create(['commission_rate' => 10, 'skills' => ['Brakes']]);
        $other = User::factory()->technician()->create();

        $technician->attendances()->create(['day' => '2027-03-10', 'status' => AttendanceStatus::Present, 'clocked_in_at' => '2027-03-10 08:00', 'clocked_out_at' => '2027-03-10 16:00']);
        $technician->attendances()->create(['day' => '2027-03-09', 'status' => AttendanceStatus::Sick]);

        $jobCard = JobCard::factory()->assignedTo($technician)->create();
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 20000, 'hours' => 3]);
        JobCardItem::factory()->part()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 5000]);

        $entry = $jobCard->clockOn($technician);
        $this->travelTo('2027-03-10 12:00');
        $entry->stop();

        $invoice = Invoice::issueFor($jobCard);
        $jobCard->moveTo(JobStatus::Delivered);

        // The work fails and comes back to someone else: it still counts against the first technician.
        JobCard::factory()->assignedTo($other)->create(['warranty_invoice_id' => $invoice->id]);

        $rows = TechnicianFigures::for(ReportPeriod::preset('month'), collect([$technician, $other]))->keyBy(fn ($row) => $row['user']->id);
        $row = $rows[$technician->id];

        $this->assertSame(480, $row['attended']);
        $this->assertSame(1, $row['daysPresent']);
        $this->assertSame(1, $row['daysAway']);
        $this->assertSame(240, $row['worked']);
        $this->assertSame(50, $row['utilisation']);
        $this->assertSame(3.0, $row['billed']);
        $this->assertSame(75, $row['efficiency']);
        $this->assertSame(20000, $row['labour']);
        $this->assertSame(2000, $row['commission']);
        $this->assertSame(1, $row['delivered']);
        $this->assertSame(1, $row['comebacks']);

        $this->assertSame(0, $rows[$other->id]['comebacks']);
        $this->assertSame(0, $rows[$other->id]['commission']);
        $this->assertNull($rows[$other->id]['utilisation']);
    }

    public function test_the_technicians_page_hides_money_from_advisors_and_filters_by_skill(): void
    {
        $brakes = User::factory()->technician()->create(['name' => 'Bilal Ahmed', 'skills' => ['Brakes'], 'commission_rate' => 5]);
        User::factory()->technician()->create(['name' => 'Daniel Okoro', 'skills' => ['Electrical']]);
        User::factory()->technician()->inactive()->create(['name' => 'Gone Away']);

        $this->actingAs(User::factory()->create())
            ->get('/technicians')
            ->assertOk()
            ->assertSee('Bilal Ahmed')
            ->assertSee('Daniel Okoro')
            ->assertDontSee('Gone Away')
            ->assertDontSee('Commission')
            ->assertDontSee('Labour invoiced');

        $this->actingAs(User::factory()->owner()->create())
            ->get('/technicians?skill=Brakes&period=week')
            ->assertOk()
            ->assertSee('Commission')
            ->assertSee('at 5%')
            ->assertViewHas('rows', fn ($rows) => $rows->sole()['user']->is($brakes));

        $this->actingAs(User::factory()->create())->get('/technicians?skill=Nonsense')->assertOk()->assertViewHas('skill', null);
    }

    public function test_the_timesheet_lists_each_day_of_the_week(): void
    {
        $technician = User::factory()->technician()->create(['skills' => ['Diagnostics'], 'commission_rate' => 10]);
        $jobCard = JobCard::factory()->assignedTo($technician)->create();

        $technician->attendances()->create(['day' => '2027-03-08', 'status' => AttendanceStatus::Present, 'clocked_in_at' => '2027-03-08 08:00', 'clocked_out_at' => '2027-03-08 17:00']);
        $technician->attendances()->create(['day' => '2027-03-09', 'status' => AttendanceStatus::Sick, 'note' => 'Flu']);
        $technician->attendances()->create(['day' => '2027-03-01', 'status' => AttendanceStatus::Present, 'clocked_in_at' => '2027-03-01 08:00', 'clocked_out_at' => '2027-03-01 12:00']);

        $entry = new TimeEntry;
        $entry->jobCard()->associate($jobCard);
        $entry->user()->associate($technician);
        $entry->forceFill(['started_at' => '2027-03-08 09:00', 'ended_at' => '2027-03-08 11:30', 'minutes' => 150])->save();

        $response = $this->actingAs(User::factory()->create())->get("/technicians/{$technician->id}");

        $response->assertOk()
            ->assertSee('Timesheet for 8 Mar to 14 Mar 2027')
            ->assertSee('Off sick')
            ->assertSee('Flu')
            ->assertSee($jobCard->number)
            ->assertSee('Diagnostics')
            ->assertDontSee('Commission at 10%')
            ->assertViewHas('totals', ['attended' => 540, 'worked' => 150]);

        $this->actingAs(User::factory()->owner()->create())
            ->get("/technicians/{$technician->id}?week=2027-03-03")
            ->assertOk()
            ->assertSee('Timesheet for 1 Mar to 7 Mar 2027')
            ->assertSee('Commission at 10%')
            ->assertViewHas('totals', ['attended' => 240, 'worked' => 0]);
    }

    public function test_a_day_left_running_overnight_counts_nothing_until_corrected(): void
    {
        $technician = User::factory()->technician()->create();
        $technician->attendances()->create(['day' => '2027-03-09', 'status' => AttendanceStatus::Present, 'clocked_in_at' => '2027-03-09 08:00']);

        $this->assertSame(0, Attendance::sole()->minutes());

        $this->actingAs(User::factory()->create())
            ->get("/technicians/{$technician->id}")
            ->assertOk()
            ->assertSee('Not clocked out');

        $this->actingAs(User::factory()->create())->get('/attendance?date=2027-03-09')->assertOk()->assertSee('Did not clock out');
        $this->actingAs(User::factory()->create())->get('/')->assertOk()->assertSee('Not clocked in');
    }
}
