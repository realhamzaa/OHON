<?php

namespace App\Modules\Distribution\Services;

use RuntimeException;

class PreviousAssistanceRequired extends RuntimeException
{
    public function __construct(public readonly array $history) {}
}
