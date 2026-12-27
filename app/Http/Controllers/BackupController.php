<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Support\Backup;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupController extends Controller
{
    public function index(): View
    {
        return view('backups.index', [
            'backups' => Backup::all(),
            'keepDays' => (int) config('garage.backup_keep_days'),
        ]);
    }

    public function store(): RedirectResponse
    {
        $files = Backup::run();

        AuditLog::record(AuditLog::CREATED, 'Backup', null, 'Backup '.$files[0]);

        return redirect()->route('backups.index')->with('status', 'Backup made. Download it and keep a copy somewhere other than this server.');
    }

    public function show(string $backup): BinaryFileResponse
    {
        $path = Backup::path($backup);

        abort_if($path === null, 404);

        AuditLog::record(AuditLog::UPDATED, 'Backup', null, "Downloaded backup {$backup}");

        return response()->download($path);
    }
}
