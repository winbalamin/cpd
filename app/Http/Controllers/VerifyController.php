<?php

namespace App\Http\Controllers;

use App\Models\Attendee;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VerifyController extends Controller
{
    public function index(): View
    {
        return view('verify.index', ['attendee' => null, 'searched' => false]);
    }

    public function show(Request $request): View
    {
        $data = $request->validate([
            'serial' => ['required', 'string', 'max:20'],
        ]);

        $attendee = Attendee::with('seminar.entries')
            ->where('serial', trim($data['serial']))
            ->where('status', 'issued')
            ->first();

        return view('verify.index', [
            'attendee' => $attendee,
            'searched' => true,
            'serial'   => $data['serial'],
        ]);
    }
}
