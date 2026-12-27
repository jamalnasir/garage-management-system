<?php

namespace App\Http\Controllers;

use App\Models\Photo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PhotoController extends Controller
{
    /**
     * Used both by signed-in staff and, through a signed link, by the
     * customer reading their health check. Staff see a photo only if they
     * work on its job or run the front desk; the customer's link is signed.
     */
    public function show(Request $request, Photo $photo): StreamedResponse
    {
        if ($request->user() && ! $request->hasValidSignature()) {
            abort_unless($request->user()->can('manage-records') || $request->user()->can('work', $photo->jobCard), 403);
        }

        abort_unless(Storage::disk('local')->exists($photo->path), 404);

        return Storage::disk('local')->response($photo->path, headers: [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function destroy(Photo $photo): RedirectResponse
    {
        Gate::authorize('work', $photo->jobCard);

        abort_if($photo->kind === Photo::SIGNATURE, 403);

        // Check-in photos are the record of how the vehicle arrived.
        abort_if($photo->kind === Photo::CHECK_IN && Gate::denies('manage-records'), 403);

        $photo->delete();
        $photo->jobCard->log('A '.($photo->kind === Photo::CHECK_IN ? 'check-in' : 'inspection').' photo was removed.', request()->user());

        return back()->with('status', 'Photo removed.');
    }
}
