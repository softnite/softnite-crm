<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\Import;

/**
 * "Just give me the rows" — used with Excel::toArray(new PlainRows, $file).
 * The first row (headings) is read and handled by the caller (LeadImporter, NumberController).
 */
class PlainRows implements Import {}
