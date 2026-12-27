<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function __invoke(Request $request): View
    {
        $type = $request->string('type')->value();
        $userId = $request->integer('user') ?: null;
        $term = $request->string('q')->trim()->value();

        return view('audit.index', [
            'entries' => AuditLog::query()
                ->when($type !== '', fn ($query) => $query->where('subject_type', $type))
                ->when($userId, fn ($query) => $query->where('user_id', $userId))
                ->when($term !== '', fn ($query) => $query->whereLike('label', "%{$term}%"))
                ->latest('created_at')
                ->latest('id')
                ->paginate(50)
                ->withQueryString(),
            'types' => AuditLog::query()->distinct()->orderBy('subject_type')->pluck('subject_type'),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'type' => $type,
            'userId' => $userId,
            'term' => $term,
        ]);
    }
}
