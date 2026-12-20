<?php

declare(strict_types=1);

return [
    /*
     | Where exports are assembled before they go to a disk, and where uploaded
     | and remote files are copied for reading. null uses the system temp directory.
     */
    'temp_path' => null,

    /*
     | Rows a query export reads at a time.
     */
    'chunk_size' => 1000,

    /*
     | Freeze the heading row of exports that have headings.
     */
    'freeze_headings' => true,

    /*
     | How the headings of an import become array keys with WithHeadingRow:
     | 'slug' turns "Unit Price" into "unit_price", 'none' keeps the text.
     */
    'heading_formatter' => 'slug',

    /*
     | Options of CSV exports.
     */
    'csv' => [
        'delimiter' => ',',
        'enclosure' => '"',
        'bom' => true,
        // Prefix cells that start with = + - @ so a spreadsheet does not run them as formulas.
        'escape_formulas' => true,
    ],

    /*
     | PDF exports need dskripchenko/php-pdf. 'paper' is used for sheets that
     | set no paper size: 'A4' or 'Letter'.
     */
    'pdf' => [
        'paper' => 'A4',
    ],
];
