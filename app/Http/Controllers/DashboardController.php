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

        return view('dashboard', compact('seminars', 'stats'));
    }
}
