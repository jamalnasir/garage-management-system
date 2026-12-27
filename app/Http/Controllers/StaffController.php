<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\StaffRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class StaffController extends Controller
{
    public function index(): View
    {
        return view('staff.index', [
            'staff' => User::query()->orderByDesc('is_active')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('staff.create', [
            'user' => new User(['role' => Role::Technician, 'is_active' => true]),
            'roles' => Role::cases(),
            'skills' => User::knownSkills(),
        ]);
    }

    public function store(StaffRequest $request): RedirectResponse
    {
        $user = User::create($request->validated());

        return redirect()->route('staff.index')->with('status', "{$user->name} added.");
    }

    public function edit(User $user): View
    {
        return view('staff.edit', [
            'user' => $user,
            'roles' => Role::cases(),
            'skills' => User::knownSkills(),
        ]);
    }

    public function update(StaffRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        if ($this->wouldRemoveLastOwner($user, $data)) {
            return back()->withInput()->withErrors([
                'role' => 'The garage needs at least one active owner.',
            ]);
        }

        $user->update($data);

        // A new password, or a deactivated account, ends that person's sign-ins.
        if (isset($data['password']) || ! $user->is_active) {
            $user->endOtherSessions($user->is($request->user()) ? $request->session()->getId() : null);
        }

        return redirect()->route('staff.index')->with('status', "{$user->name} updated.");
    }

    private function wouldRemoveLastOwner(User $user, array $data): bool
    {
        if (! $user->isOwner() || ! $user->is_active) {
            return false;
        }

        $staysOwner = $data['role'] === Role::Owner->value && $data['is_active'];

        if ($staysOwner) {
            return false;
        }

        return User::query()
            ->active()
            ->where('role', Role::Owner)
            ->whereKeyNot($user->id)
            ->doesntExist();
    }
}
