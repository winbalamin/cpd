<?php

return [
    // Absolute path to the compiled Rust renderer.
    'renderer' => env('CPD_RENDERER', base_path('renderer/target/release/cpd-render.exe')),

    // Fonts handed to the renderer (TTF paths).
    'fonts' => [
        'regular' => env('CPD_FONT_REGULAR', 'C:/Windows/Fonts/arial.ttf'),
        'bold'    => env('CPD_FONT_BOLD', 'C:/Windows/Fonts/arialbd.ttf'),
    ],

    // Where generated PDFs live, and the public prefix used in exported SQL.
    'disk_path'  => storage_path('app/certificates'),
    'public_url' => env('CPD_PUBLIC_URL', 'https://cpd.meet4u.online/cpdissue/certificates'),

    // Optional second copy for the distribution folder (e.g. the OneDrive
    // ".../2026/12.DEC/certificates" directory the uploader watches).
    'mirror_path' => env('CPD_MIRROR_PATH') ?: null,

    // Single admin login (keep it in .env in production).
    'admin' => [
        'email'    => env('CPD_ADMIN_EMAIL', 'admin@cga.local'),
        'password' => env('CPD_ADMIN_PASSWORD', 'password'),
    ],

    // Certificate file naming, e.g. cpd_202612_007.pdf
    'file_pattern' => 'cpd_%s_%s.pdf',

    // Township catalogue used by the public registration form.
    'nrc_db' => storage_path('app/data/nrcdb.json'),
];
