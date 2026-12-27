<?php

namespace App\Http\Controllers;

use App\Models\JobCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class JobCardNoteController extends Controller
{
    public function __invoke(Request $request, JobCard $jobCard): RedirectResponse
    {
        Gate::authorize('work', $jobCard);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $jobCard->addNote($validated['body'], $request->user());

        return redirect()->route('job-cards.show', $jobCard)->with('status', 'Note added.');
    }
}
