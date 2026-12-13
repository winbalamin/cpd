<?php

namespace App\Services;

use App\Models\Attendee;
use App\Models\Seminar;

/**
 * Turns a seminar + attendee into the flat list of text fields the Rust
 * renderer draws. All geometry comes from the template's layout JSON, so a new
 * station PDF only needs a new layout — no code change.
 */
class CertificateLayout
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function fields(Seminar $seminar, Attendee $attendee): array
    {
        $layout = $seminar->template->layout;
        $fields = [];

        // --- identity block -------------------------------------------------
        $fields[] = $this->field($layout['serial'], $attendee->serial);

        $fields[] = $this->field(
            $layout['name'],
            mb_strtoupper($attendee->name)
        );

        $fields[] = $this->field($layout['pa'], $attendee->pa ?: '-');

        $fields[] = $this->field($layout['nrc'], $attendee->nrc);

        // --- seminar block --------------------------------------------------
        // A month can hold several Title/Speaker pairs; they fill the station's
        // value rows in order and spill past the last slot at a fixed pitch.
        $lines = [];
        foreach ($seminar->entries as $entry) {
            $lines[] = $entry->title;
            $lines[] = $entry->speaker;
        }

        $slots  = $layout['entry_y'];
        $pitch  = $layout['entry_pitch'] ?? 23.2;
        $last   = end($slots);
        $span   = $layout['entry_cover'] ?? null;

        foreach ($lines as $i => $text) {
            $y = $slots[$i] ?? ($last + $pitch * ($i - count($slots) + 1));

            $field = [
                'text'  => $text,
                'x'     => $layout['entry_x'],
                'y'     => $y,
                'size'  => $layout['entry_size'],
                'bold'  => $layout['entry_bold'],
                'align' => 'left',
            ];

            if ($span) {
                $field['cover'] = [
                    $span['x1'],
                    $y - $span['top'],
                    $span['x2'],
                    $y + $span['bottom'],
                ];
            }

            $fields[] = $field;
        }

        // --- time / hours / date -------------------------------------------
        $metaValues = [
            'time'  => $seminar->time_text,
            'hours' => $seminar->cpd_hours_text,
            'date'  => $seminar->certificateDate(),
        ];

        foreach ($layout['meta'] as $meta) {
            $fields[] = $this->field($meta, $metaValues[$meta['key']] ?? '');
        }

        return $fields;
    }

    /**
     * Normalises a layout anchor into a renderer field.
     *
     * @param  array<string, mixed>  $anchor
     * @return array<string, mixed>
     */
    private function field(array $anchor, string $text): array
    {
        $field = [
            'text'  => $text,
            'y'     => (float) $anchor['y'],
            'size'  => (float) $anchor['size'],
            'bold'  => (bool) ($anchor['bold'] ?? false),
            'align' => $anchor['align'] ?? 'left',
        ];

        if (($anchor['align'] ?? 'left') === 'center') {
            $field['cx'] = (float) $anchor['cx'];
        } else {
            $field['x'] = (float) $anchor['x'];
        }

        if (! empty($anchor['max_width'])) {
            $field['max_width'] = (float) $anchor['max_width'];
        }

        if (! empty($anchor['cover'])) {
            $field['cover'] = array_map('floatval', $anchor['cover']);
        } elseif (empty($anchor['no_cover'])) {
            // No measured box for this template: cover roughly where the text
            // sits so the station's own value cannot show through.
            $size = (float) $anchor['size'];
            $y    = (float) $anchor['y'];

            $field['cover'] = ($anchor['align'] ?? 'left') === 'center'
                ? [$field['cx'] - (($anchor['max_width'] ?? 120) / 2) - 4, $y - $size * 0.9,
                   $field['cx'] + (($anchor['max_width'] ?? 120) / 2) + 4, $y + $size * 0.3]
                : [$field['x'] - 7, $y - $size * 0.9, $field['x'] + 94, $y + $size * 0.3];
        }

        return $field;
    }
}
