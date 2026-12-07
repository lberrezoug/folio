<?php

/*
 * Hardened dompdf configuration for quotes, proformas and invoices.
 * PDFs are rendered from escaped Blade views; the logo is embedded there
 * as a data URI. No network access, no local file outside the fonts,
 * no PHP or JavaScript in the document.
 */
return [
    'show_warnings' => false,

    'public_path' => null,

    'convert_entities' => true,

    'options' => [
        'font_dir' => storage_path('fonts'),

        'font_cache' => storage_path('fonts'),

        'temp_dir' => sys_get_temp_dir(),

        'chroot' => realpath(base_path()),

        // Only the embedded logo (data URI) is accepted: no file://, no http(s)://.
        'allowed_protocols' => [
            'data://' => ['rules' => []],
        ],

        'artifactPathValidation' => null,

        'log_output_file' => null,

        'enable_font_subsetting' => true,

        'pdf_backend' => 'CPDF',

        'default_media_type' => 'print',

        'default_paper_size' => 'a4',

        'default_paper_orientation' => 'portrait',

        // DejaVu Sans, shipped with dompdf, covers French accents.
        'default_font' => 'dejavu sans',

        'dpi' => 96,

        'enable_php' => false,

        'enable_javascript' => false,

        'enable_remote' => false,

        'allowed_remote_hosts' => null,

        'font_height_ratio' => 1.1,

        'enable_html5_parser' => true,
    ],
];
