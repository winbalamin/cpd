<?php

namespace App\Console\Commands;

use App\Models\Seminar;
use App\Models\Template;
use App\Services\SerialAllocator;
use App\Services\XlsxReader;
use Illuminate\Console\Command;
use Throwable;

/**
 * Imports a CPD master list (.xlsx) into a seminar.
 *
 * php artisan cpd:import "2026/12.DEC/cpd_12_2026.xlsx" \
 *     --code=202612 --date=2026-12-13 --month=2026-DEC \
 *     --time="From 8:30 AM to 12:30 PM" --hours="4 Hours" \
 *     --template=letter-double \
 *     --entry="IFRS For SME Part-2|U Moe Kyaw (Secretary-CGA)" \
 *     --entry="Geopolitics and Geoeconomics ; implication for Myanmar|Dr. Maung Aung"
 */
class ImportCpdList extends Command
{
    protected $signature = 'cpd:import
        {file : Path to the .xlsx master list}
        {--code= : Seminar code (YYYYMM)}
        {--date= : Event date (Y-m-d)}
        {--month= : Month label, e.g. 2026-DEC}
        {--time= : Time text printed on the certificate}
        {--hours= : CPD hours text}
        {--template=letter-double : Template slug}
        {--sheet= : Worksheet name (default: "cpd" when present, else the first)}
        {--entry=* : Title|Speaker, repeatable}';

    protected $description = 'Create/update a seminar and import its attendee list';

    public function handle(XlsxReader $reader, SerialAllocator $serials): int
    {
        $code = (string) $this->option('code');
        if (! preg_match('/^\d{6}$/', $code)) {
            $this->error('--code must be six digits, e.g. 202612');

            return self::FAILURE;
        }

        $template = Template::where('slug', $this->option('template'))->first();
        if (! $template) {
            $this->error('Unknown template slug. Seed the templates first: php artisan db:seed');

            return self::FAILURE;
        }

        $seminar = Seminar::updateOrCreate(
            ['code' => $code],
            [
                'template_id'     => $template->id,
                'month_label'     => $this->option('month') ?: substr($code, 0, 4) . '-' . substr($code, 4),
                'event_date'      => $this->option('date') ?: now()->toDateString(),
                'time_text'       => $this->option('time') ?: 'From 8:00 AM to 12:00 PM',
                'cpd_hours_text'  => $this->option('hours') ?: '4 Hours',
                'status'          => 'active',
            ]
        );

        // Public registration link, e.g. /register/2026-dec
        if (! $seminar->slug) {
            $seminar->slug = Seminar::makeSlug($seminar->month_label, $seminar->code);
            $seminar->save();
        }

        $entries = $this->option('entry');
        if ($entries) {
            $seminar->entries()->delete();
            foreach ($entries as $i => $pair) {
                [$title, $speaker] = array_pad(explode('|', $pair, 2), 2, '');
                $seminar->entries()->create([
                    'position' => $i,
                    'title'    => trim($title),
                    'speaker'  => trim($speaker),
                ]);
            }
        }

        try {
            $file = $this->argument('file');
            $sheet = $this->option('sheet');

            if (! $sheet) {
                $names = $reader->sheetNames($file);
                $sheet = in_array('cpd', $names, true) ? 'cpd' : null;
            }

            $rows = $reader->rows($file, $sheet);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (count($rows) < 2) {
            $this->error('Workbook is empty.');

            return self::FAILURE;
        }

        $header = array_map(fn ($h) => strtolower(trim($h)), $rows[0]);
        $col = fn (string $n) => array_search($n, $header, true);

        $iName = $col('name');
        $iNrc  = $col('nrc');
        $iPa   = $col('pa');
        $iMail = $col('email');

        if ($iName === false || $iNrc === false) {
            $this->error('Expected at least "Name" and "NRC" columns.');

            return self::FAILURE;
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

            $exists = $seminar->attendees()->where('name', $name)->where('nrc', $nrc)->exists();
            if ($exists) {
                $skipped++;

                continue;
            }

            $pa = $iPa !== false ? trim($row[$iPa] ?? '') : '';

            $seminar->attendees()->create([
                'serial' => $serials->next($seminar),
                'name'   => $name,
                'nrc'    => $nrc,
                // A dash is how the lists record "no PA number".
                'pa'     => ($pa === '' || $pa === '-') ? null : $pa,
                'email'  => $iMail !== false ? (trim($row[$iMail] ?? '') ?: null) : null,
                'status' => 'pending',
            ]);

            $created++;
        }

        $this->info("Seminar {$code}: {$created} imported, {$skipped} skipped.");
        $this->line("Next: php artisan cpd:issue {$code}");

        return self::SUCCESS;
    }
}
