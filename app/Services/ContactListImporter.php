<?php

namespace App\Services;

use App\Models\ContactList;
use RuntimeException;

/**
 * Imports contacts from a CSV or .xlsx file into a saved list.
 *
 * Recognised columns (case-insensitive): Email (required), Name, Phone,
 * Organization. A headerless file whose first cell is an email address is also
 * accepted. Addresses are lower-cased, de-duplicated, and upserted so
 * re-uploading a corrected file does not create duplicates.
 */
class ContactListImporter
{
    private const MAX_ROWS = 10000;

    public function __construct(private readonly XlsxReader $xlsx) {}

    /**
     * @return array{imported: int, added: int, updated: int, invalid: int}
     */
    public function import(ContactList $list, string $path, string $extension): array
    {
        $rows = $this->readRows($path, strtolower($extension));

        if ($rows === []) {
            throw new RuntimeException('The file is empty.');
        }

        if (count($rows) > self::MAX_ROWS + 1) {
            throw new RuntimeException('The file has more than '.number_format(self::MAX_ROWS).' rows.');
        }

        $header = array_map(fn ($h) => strtolower(trim((string) $h)), $rows[0]);

        $find = function (array $names) use ($header): ?int {
            foreach ($names as $name) {
                $index = array_search($name, $header, true);
                if ($index !== false) {
                    return $index;
                }
            }

            return null;
        };

        $iEmail = $find(['email', 'e-mail', 'mail', 'email address', 'e-mail address', 'mail address']);
        $iName = $find(['name', 'full name', 'contact name', 'attendee']);
        $iPhone = $find(['phone', 'mobile', 'phone number', 'contact number']);
        $iOrg = $find(['organization', 'organisation', 'company', 'office', 'institution']);

        if ($iEmail === null) {
            // A plain one-column list with no header row.
            if (filter_var(trim((string) ($rows[0][0] ?? '')), FILTER_VALIDATE_EMAIL)) {
                $iEmail = 0;
                $dataRows = $rows;
            } else {
                throw new RuntimeException('The header row needs an "Email" column (Name, Phone and Organization are optional).');
            }
        } else {
            $dataRows = array_slice($rows, 1);
        }

        $seen = [];
        $valid = [];
        $invalid = 0;

        foreach ($dataRows as $row) {
            $email = strtolower(trim((string) ($row[$iEmail] ?? '')));

            if ($email === '') {
                continue;
            }

            if (strlen($email) > 190 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $invalid++;

                continue;
            }

            if (isset($seen[$email])) {
                continue;
            }
            $seen[$email] = true;

            $valid[$email] = [
                'contact_list_id' => $list->id,
                'email' => $email,
                'name' => $this->clean($row, $iName, 120),
                'phone' => $this->clean($row, $iPhone, 40),
                'organization' => $this->clean($row, $iOrg, 160),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if ($valid === []) {
            throw new RuntimeException('No valid email addresses were found in the file.');
        }

        $existing = $list->contacts()
            ->whereIn('email', array_keys($valid))
            ->pluck('email')
            ->all();

        foreach (array_chunk(array_values($valid), 200) as $chunk) {
            $list->contacts()->upsert(
                $chunk,
                ['contact_list_id', 'email'],
                ['name', 'phone', 'organization', 'updated_at'],
            );
        }

        return [
            'imported' => count($valid),
            'added' => count(array_diff(array_keys($valid), $existing)),
            'updated' => count(array_intersect(array_keys($valid), $existing)),
            'invalid' => $invalid,
        ];
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function readRows(string $path, string $extension): array
    {
        if ($extension === 'xlsx') {
            return $this->xlsx->rows($path);
        }

        if (in_array($extension, ['csv', 'txt'], true)) {
            return $this->readCsv($path);
        }

        throw new RuntimeException('Upload a .csv or .xlsx file (old .xls files must be saved as .xlsx).');
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'r');

        if ($handle === false) {
            throw new RuntimeException('The uploaded file could not be read.');
        }

        $firstLine = (string) fgets($handle);
        $delimiter = ',';
        $best = substr_count($firstLine, ',');

        foreach ([';', "\t"] as $candidate) {
            $count = substr_count($firstLine, $candidate);
            if ($count > $best) {
                $best = $count;
                $delimiter = $candidate;
            }
        }

        rewind($handle);

        $rows = [];

        while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $row = array_map(fn ($value) => trim((string) $value), $row);

            if ($row === [] || (count($row) === 1 && $row[0] === '')) {
                continue;
            }

            $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', $row[0]) ?? $row[0];
            $rows[] = $row;
        }

        fclose($handle);

        return $rows;
    }

    private function clean(array $row, ?int $index, int $max): ?string
    {
        if ($index === null) {
            return null;
        }

        $value = trim(preg_replace('/\s+/', ' ', (string) ($row[$index] ?? '')) ?? '');

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
