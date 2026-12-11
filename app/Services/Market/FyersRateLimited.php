<?php

namespace App\Services\Market;

use RuntimeException;

/** Raised instead of calling Fyers when the data-API budget is used up (or Fyers answered -429). */
class FyersRateLimited extends RuntimeException
{
}
