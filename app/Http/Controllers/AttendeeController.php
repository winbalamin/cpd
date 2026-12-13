<?php

namespace App\Http\Controllers;

use App\Models\Attendee;
use App\Models\Seminar;
use App\Services\SerialAllocator;
use App\Services\XlsxReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class AttendeeController extends Controller
{
    public function __construct(private readonly SerialAllocator $serials)
    {
    }

    public function store(Request $request, Seminar $seminar): RedirectResponse
    {
        $data = $request->validate([
            'name'  => ['required', 'string', 'max:120'],
            'nrc'   => ['required', 'string', 'max:40'],
            'pa'    => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:190'],
        ]);

        $seminar->attendees()->create([
            ...$data,
            'serial' => $this->serials->next($seminar),
            'status' => 'pending',
        ]);

        return back()->with('status', 'Attendee added.');
    }

    public function update(Request $request, Attendee $attendee): RedirectResponse
    {
        $data = $request->validate([
            'name'  => ['required', 'string', 'max:120'],
            'nrc'   => ['required', 'string', 'max:40'],
            'pa'    => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:190'],
        ]);

        $attendee->update($data);

        // A correction invalidates the issued PDF, so mark it for re-issue.
        if ($attendee->status === 'issued') {
            $attendee->update(['status' => 'pending']);
        }

        return back()->with('status', 'Attendee updated — re-issue to refresh the certificate.');
    }

    public function destroy(Attendee $attendee): RedirectResponse
    {
        $attendee->delete();

        return back()->with('status', 'Attendee removed.');
    }

    /**
     * Imports a CPD master list (.xlsx). Expects the legacy header row:
     * Serial | Name | NRC | PA | Email | Month ...
     */
    public function import(Request $request, Seminar $seminar, XlsxReader $reader): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:20480'],
        ]);

        try {
            $path = $request->file('file')->getRealPath();

            // Registration exports carry several sheets; the attendee table is
            // the one called "cpd" when it exists.
            $names = $reader->sheetNames($path);
            $rows = $reader->rows($path, in_array('cpd', $names, true) ? 'cpd' : null);
        } catch (Throwable $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        if (count($rows) < 2) {
            return back()->withErrors(['file' => 'The workbook looks empty.']);
        }

        $header = array_map(fn ($h) => strtolower(trim($h)), $rows[0]);
        $col = fn (string $name) => array_search($name, $header, true);

        $iName = $col('name');
        $iNrc  = $col('nrc');
        $iPa   = $col('pa');
        $iMail = $col('email');

        if ($iName === false || $iNrc === false) {
            return back()->withErrors(['file' => 'Expected at least Name and NRC columns.']);
        }

        $created = 0;
        $skipped = 0;

        foreach (array_slice($rows, 1) as $row) {
            $name = trim($row[$iName] ?? '');
            $nrc  = trim($row[$iNrc] ?? '');

            if ($name === '' || $nrc === '') {
                $skipped++;
                continue;
            }

            $exists = $seminar->attendees()
                ->where('name', $name)
                ->where('nrc', $nrc)
                ->exists();

            if ($exists) {
                $skipped++;
                continue;
            }

            $pa = $iPa !== false ? trim($row[$iPa] ?? '') : '';

            $seminar->attendees()->create([
                'serial' => $this->serials->next($seminar),
                'name'   => $name,
                'nrc'    => $nrc,
                'pa'     => ($pa === '' || $pa === '-') ? null : $pa,
                'email'  => $iMail !== false ? (trim($row[$iMail] ?? '') ?: null) : null,
                'status' => 'pending',
            ]);

            $created++;
        }

        return back()->with('status', "Imported {$created} attendees ({$skipped} skipped).");
    }
}
