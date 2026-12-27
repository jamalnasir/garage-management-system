<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function index(Request $request): View
    {
        $day = rescue(fn () => CarbonImmutable::parse($request->input('date', 'today')), CarbonImmutable::today(), report: false)->startOfDay();

        return view('attendance.index', [
            'day' => $day,
            'technicians' => User::query()->technicians()->active()->orderBy('name')->get(),
            'attendance' => Attendance::query()->whereDate('day', $day)->get()->keyBy('user_id'),
            'statuses' => AttendanceStatus::cases(),
        ]);
    }

    /**
     * The front desk sets or corrects one technician's day. Choosing
     * "not recorded" clears it.
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isTechnician(), 404);

        $validated = $request->validate([
            'date' => ['required', 'date'],
            'status' => ['nullable', Rule::enum(AttendanceStatus::class)],
            'clocked_in' => ['nullable', 'date_format:H:i', 'required_with:clocked_out'],
            'clocked_out' => ['nullable', 'date_format:H:i', 'after:clocked_in'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'clocked_out.after' => 'The time out must be after the time in.',
            'clocked_in.required_with' => 'Enter the time in as well.',
        ], [
            'clocked_in' => 'time in',
            'clocked_out' => 'time out',
        ]);

        $day = CarbonImmutable::parse($validated['date'])->startOfDay();
        $attendance = Attendance::query()->where('user_id', $user->id)->whereDate('day', $day)->first();

        if (blank($validated['status'] ?? null)) {
            $attendance?->delete();

            return back()->with('status', "{$user->name}'s day was cleared.");
        }

        $status = AttendanceStatus::from($validated['status']);

        if ($status === AttendanceStatus::Present && $day->isFuture()) {
            return back()->withErrors(['status' => 'A day that has not come yet can only be marked as leave or another absence.']);
        }

        $attendance ??= (new Attendance)->user()->associate($user);
        $attendance->fill([
            'day' => $day,
            'status' => $status,
            'clocked_in_at' => $status->isAway() || blank($validated['clocked_in'] ?? null) ? null : $day->setTimeFromTimeString($validated['clocked_in']),
            'clocked_out_at' => $status->isAway() || blank($validated['clocked_out'] ?? null) ? null : $day->setTimeFromTimeString($validated['clocked_out']),
            'note' => $validated['note'] ?? null,
        ]);
        $attendance->recordedBy()->associate($request->user());
        $attendance->save();

        return back()->with('status', "{$user->name}: {$status->label()} on {$day->format('D j M')}.");
    }

    /**
     * A technician starts their own day.
     */
    public function clockIn(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isTechnician(), 403);

        try {
            $attendance = Attendance::clockIn($request->user());
        } catch (UniqueConstraintViolationException) {
            // Two taps at once: the first one clocked them in.
            $attendance = Attendance::today($request->user());
        }

        return back()->with('status', "Clocked in at {$attendance->clocked_in_at->format('H:i')}.");
    }

    public function clockOut(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isTechnician(), 403);

        $attendance = Attendance::clockOut($request->user());

        return back()->with('status', $attendance
            ? 'Clocked out at '.$attendance->clocked_out_at->format('H:i').'. '.TimeEntry::format($attendance->minutes()).' today.'
            : 'You were not clocked in.');
    }
}
