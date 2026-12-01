<?php

namespace App\Modules\Demo\Application;

use RuntimeException;
use Throwable;

final class DemoBatchRetirementException extends RuntimeException
{
    /** @param array<string,array<string,int|bool>> $completed */
    public function __construct(public readonly array $completed, Throwable $previous)
    {
        parent::__construct('Demo retirement stopped after a domain transaction; completed categories: '.json_encode($completed, JSON_THROW_ON_ERROR).'. Rerun safely to continue.', previous: $previous);
    }
}
