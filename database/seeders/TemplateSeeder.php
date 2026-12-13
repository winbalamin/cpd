<?php

namespace Database\Seeders;

use App\Models\Template;
use Illuminate\Database\Seeder;

class TemplateSeeder extends Seeder
{
    public function run(): void
    {
        /*
         * Geometry measured from the real CGA certificate stations (612x792).
         * Every number here is a point coordinate on the page — change them
         * only when the station artwork changes.
         *
         * `cover` is the box painted white over the station's own value before
         * the new one is drawn. Keep it tight: it must not reach a printed
         * label or the underline it sits on.
         */
        $identity = [
            'serial' => ['x' => 45.7, 'y' => 194.5, 'size' => 10.4, 'bold' => false, 'align' => 'left',
                         'cover' => [38.9, 184.5, 139.8, 198.5]],
            'name'   => ['cx' => 246.5, 'y' => 288.5, 'size' => 13.2, 'bold' => true, 'align' => 'center',
                         'max_width' => 208, 'cover' => [140.0, 274.0, 354.0, 293.0]],
            'pa'     => ['cx' => 464.2, 'y' => 288.5, 'size' => 13.2, 'bold' => true, 'align' => 'center',
                         'cover' => [430.0, 274.0, 500.0, 293.0]],
            'nrc'    => ['cx' => 310.5, 'y' => 341.9, 'size' => 13.2, 'bold' => true, 'align' => 'center',
                         'cover' => [187.0, 328.0, 448.0, 347.0]],
        ];

        Template::updateOrCreate(
            ['slug' => 'letter-double'],
            [
                'name'         => 'Letter — two seminars (Aug/Dec 2026 style)',
                'station_path' => 'storage/app/templates/station_letter_double.pdf',
                'page'         => 0,
                'layout'       => [
                    ...$identity,
                    'entry_x'     => 226.3,
                    'entry_y'     => [431.4, 454.6, 475.0, 498.1],
                    'entry_size'  => 9.3,
                    'entry_bold'  => true,
                    'entry_pitch' => 23.2,
                    'entry_cover' => ['x1' => 222.0, 'x2' => 585.0, 'top' => 10.0, 'bottom' => 4.0],
                    'meta'        => [
                        ['key' => 'time', 'x' => 226.3, 'y' => 525.6, 'size' => 11.3, 'bold' => false,
                         'cover' => [222.0, 514.6, 585.0, 529.6]],
                        ['key' => 'hours', 'x' => 226.3, 'y' => 548.9, 'size' => 11.3, 'bold' => false,
                         'cover' => [222.0, 537.9, 585.0, 552.9]],
                        ['key' => 'date', 'x' => 226.3, 'y' => 569.2, 'size' => 11.3, 'bold' => false,
                         'cover' => [222.0, 558.2, 585.0, 573.2]],
                    ],
                ],
            ]
        );

        Template::updateOrCreate(
            ['slug' => 'letter-single'],
            [
                'name'         => 'Letter — one seminar (Nov 2026 style)',
                'station_path' => 'storage/app/templates/station_letter_single.pdf',
                'page'         => 0,
                'layout'       => [
                    ...$identity,
                    'entry_x'     => 226.3,
                    'entry_y'     => [433.2, 457.6],
                    'entry_size'  => 11.3,
                    'entry_bold'  => false,
                    'entry_pitch' => 24.4,
                    'entry_cover' => ['x1' => 222.0, 'x2' => 585.0, 'top' => 11.0, 'bottom' => 4.0],
                    'meta'        => [
                        ['key' => 'time', 'x' => 226.2, 'y' => 481.8, 'size' => 11.3, 'bold' => false,
                         'cover' => [222.0, 470.8, 585.0, 485.8]],
                        ['key' => 'hours', 'x' => 226.2, 'y' => 505.0, 'size' => 11.3, 'bold' => false,
                         'cover' => [222.0, 494.0, 585.0, 509.0]],
                        ['key' => 'date', 'x' => 226.3, 'y' => 525.4, 'size' => 11.3, 'bold' => false,
                         'cover' => [222.0, 514.4, 585.0, 529.4]],
                    ],
                ],
            ]
        );
    }
}
