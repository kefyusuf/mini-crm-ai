<?php

namespace App\Services;

use RuntimeException;

final class ExternalAnalysisException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('External analysis unavailable; operator review required.');
    }
}
