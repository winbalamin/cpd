<?php

namespace App\Http\Controllers;

use App\Models\Attendee;
use App\Models\Seminar;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $seminars = Seminar::withCount([
            'attendees',
            'attendees as issued_count' => fn ($q) => $q->where('status', 'issued'),
        ])
            ->with('entries')
            ->orderByDesc('event_date')
            ->limit(12)
            ->get();

        $stats = [
            'seminars'  => Seminar::count(),
            'attendees' => Attendee::count(),
            'issued'    => Attendee::where('status', 'issued')->count(),
            'pending'   => Attendee::where('status', 'pending')->count(),
            'failed'    => Attendee::where('status', 'failed')->count(),
        ];

        return view('dashboard', [
            'seminars' => $seminars,
            'stats'    => $stats,
            'storage'  => $this->storageSummary(),
        ]);
    }

    /**
     * Cached PDF footprint plus free space on the volume holding them.
     *
     * @return array{files:int,bytes:int,free:?int,total:?int}
     */
    private function storageSummary(): array
    {
        $path  = config('cpd.disk_path');
        $files = 0;
        $bytes = 0;

        if (is_dir($path)) {
            foreach (new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)
            ) as $file) {
                if ($file->isFile() && strtolower($file->getExtension()) === 'pdf') {
                    $files++;
                    $bytes += $file->getSize();
                }
            }
        }

        $free  = @disk_free_space($path) ?: null;
        $total = @disk_total_space($path) ?: null;

        return [
            'files' => $files,
            'bytes' => $bytes,
            'free'  => $free,
            'total' => $total,
        ];
    }
}
