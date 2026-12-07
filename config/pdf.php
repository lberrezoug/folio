<?php

return [

    /*
    | Multi-page document engine (proposals...). A single driver today: mPDF,
    | in pure PHP, which runs on shared hosting. Accounting PDFs (invoices, quotes)
    | remain rendered by dompdf and do not go through this setting.
    */
    'driver' => env('PDF_DRIVER') ?: 'mpdf',

    // Static TTF fonts embedded in the documents (see resources/fonts/LICENCES.md).
    'fonts_path' => resource_path('fonts'),

    // mPDF working directory: writable, never served, outside the private disk (neither exported nor backed up).
    'temp_path' => storage_path('framework/mpdf'),

];
