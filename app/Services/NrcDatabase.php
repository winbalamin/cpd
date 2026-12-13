<?php

namespace App\Services;

use RuntimeException;

/**
 * Myanmar NRC township catalogue (state number → township codes).
 *
 * Backed by `storage/app/data/nrcdb.json`, the list the old AGM app used:
 *   { "12": ["DaGaSa", "MaYaKa", …], "9": [...], … }
 * A full NRC reads `12/MaYaKa(N)011159` — state / township / type / serial.
 */
class NrcDatabase
{
    /** @var array<int, array<int, string>>|null */
    private ?array $data = null;

    /**
     * Types printed in brackets. N (နိုင်) and P (ပြု) cover almost every
     * certificate issued so far; the rest are here so the form is complete.
     *
     * @return array<string, string> code => label
     */
    public function types(): array
    {
        return [
            'N'   => 'N — နိုင်',
            'P'   => 'P — ပြု',
            'E'   => 'E — ဧည့်',
            'T'   => 'T — သ',
            'C'   => 'C — စိ',
            'Ei'  => 'Ei — အိ',
        ];
    }

    /**
     * NRC state numbers with the names people recognise.
     *
     * @return array<int, string> number => "12 — ရန်ကုန်တိုင်း"
     */
    public function states(): array
    {
        return array_keys($this->data());
    }

    /**
     * State numbers as the registration form shows them — just "1", "2", … "14".
     * The Myanmar state names are kept for reference but are not printed in the
     * dropdown, so the field stays narrow and matches how NRCs are written.
     *
     * @return array<int, string> number => display label
     */
    public function stateLabels(): array
    {
        $out = [];
        foreach ($this->states() as $state) {
            $out[$state] = (string) $state;
        }

        return $out;
    }

    /**
     * @return array<int, string> number => Myanmar state name
     */
    public function stateNames(): array
    {
        return [
            1  => 'ကချင်ပြည်နယ်',
            2  => 'ကယားပြည်နယ်',
            3  => 'ကရင်ပြည်နယ်',
            4  => 'ချင်းပြည်နယ်',
            5  => 'စစ်ကိုင်းတိုင်း',
            6  => 'တနင်္သာရီတိုင်း',
            7  => 'ပဲခူးတိုင်း',
            8  => 'မကွေးတိုင်း',
            9  => 'မန္တလေးတိုင်း',
            10 => 'မွန်ပြည်နယ်',
            11 => 'ရခိုင်ပြည်နယ်',
            12 => 'ရန်ကုန်တိုင်း',
            13 => 'ရှမ်းပြည်နယ်',
            14 => 'ဧရာဝတီတိုင်း',
        ];
    }

    /**
     * @return array<int, string> township codes for one state
     */
    public function townships(int|string $state): array
    {
        return $this->data()[(int) $state] ?? [];
    }

    /**
     * @return array<int, array{state: int, townships: array<int, string>}>
     */
    public function all(): array
    {
        $out = [];
        foreach ($this->data() as $state => $townships) {
            $out[] = ['state' => $state, 'townships' => $townships];
        }

        return $out;
    }

    public function isValid(string $state, string $township): bool
    {
        return in_array($township, $this->townships($state), true);
    }

    /** `12/MaYaKa(N)011159` */
    public function format(string $state, string $township, string $type, string $number): string
    {
        return sprintf('%s/%s(%s)%s', $state, $township, $type, str_pad($number, 6, '0', STR_PAD_LEFT));
    }

    /**
     * Splits a stored NRC back into its parts; null when it does not parse.
     *
     * @return array{state: string, township: string, type: string, number: string}|null
     */
    public function parse(?string $nrc): ?array
    {
        if (! $nrc || ! preg_match('#^(\d{1,2})/([A-Za-z]+)\((\w+)\)(\d+)$#', trim($nrc), $m)) {
            return null;
        }

        return ['state' => $m[1], 'township' => $m[2], 'type' => $m[3], 'number' => $m[4]];
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function data(): array
    {
        if ($this->data !== null) {
            return $this->data;
        }

        $path = config('cpd.nrc_db');
        if (! is_file($path)) {
            throw new RuntimeException("NRC database not found: {$path}");
        }

        $raw = json_decode((string) file_get_contents($path), true);
        if (! is_array($raw)) {
            throw new RuntimeException('NRC database is not valid JSON.');
        }

        $out = [];
        foreach ($raw as $state => $townships) {
            if (! is_array($townships)) {
                continue;
            }
            $out[(int) $state] = array_values(array_filter($townships, 'is_string'));
        }

        ksort($out);

        return $this->data = $out;
    }
}
