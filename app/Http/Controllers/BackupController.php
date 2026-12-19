<?php

namespace App\Http\Controllers;

use App\Models\Backup;
use App\Services\BackupService;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Phase 7 Backups admin. Backups live on the private disk; downloads and
 * restores go through these authorized routes only and are audited.
 * Restore (backups.restore — Super Admin / Hospital Administrator) needs
 * an explicit typed confirmation and always takes a safety backup first.
 */
class BackupController extends Controller
{
    public function __construct(private BackupService $backups) {}

    public function index(): View
    {
        return view('backups.index', [
            'backups' => $this->backups->list(),
            'status' => $this->backups->status(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        try {
            $backup = $this->backups->create('manual', $request->user());
        } catch (\Throwable $e) {
            return back()->with('error', 'Backup failed: '.$e->getMessage());
        }

        return back()->with('success', "Backup created — {$backup->filename} · ".$backup->sizeLabel()." · {$backup->file_count} file(s).");
    }

    public function download(Backup $backup): StreamedResponse
    {
        $path = $this->backups->absolutePath($backup);
        abort_unless(file_exists($path), 404, 'Backup file not found on disk.');

        AuditLogger::log('backup.downloaded', $backup, "Backup downloaded: {$backup->filename}");

        return response()->streamDownload(function () use ($path) {
            $stream = fopen($path, 'rb');
            while (! feof($stream)) {
                echo fread($stream, 8192);
            }
            fclose($stream);
        }, $backup->filename, ['Content-Type' => 'application/zip']);
    }

    public function restoreForm(Backup $backup): View
    {
        return view('backups.restore', ['backup' => $backup]);
    }

    public function restore(Request $request, Backup $backup): RedirectResponse
    {
        $data = $request->validate([
            'confirm_text' => ['required', 'string'],
        ]);

        if (trim($data['confirm_text']) !== 'RESTORE') {
            return back()->withErrors(['confirm_text' => 'Please type RESTORE exactly to confirm this restore.'])->withInput();
        }

        try {
            $safety = $this->backups->restore($backup, $request->user());
        } catch (\Throwable $e) {
            return back()->with('error', 'Restore failed: '.$e->getMessage());
        }

        return redirect()->route('backups.index')
            ->with('success', "Backup {$backup->filename} restored. A safety backup ({$safety->filename}) of the previous state was saved first.");
    }
}
