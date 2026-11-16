<?php

namespace App\Integrations;

use RuntimeException;

/** Zoho Books' daily API limit is (nearly) used: stop for today, the rest goes on the next run. */
class ZohoBudgetUsed extends RuntimeException {}
