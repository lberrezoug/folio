<?php

/*
| Folio-specific Livewire settings. Only the keys listed here replace those of the package
| (first-level merge): the "payload" array must therefore stay complete.
*/
return [

    'payload' => [
        'max_size' => 1024 * 1024,
        // 10 by default. The rich text editor sends its content as a tree; placed in
        // a document block (data.blocks.<id>.data.body...), a nested array or list reaches
        // about twenty levels. The request size stays bounded by max_size.
        'max_nesting_depth' => 30,
        'max_calls' => 50,
        'max_components' => 200,
    ],

];
