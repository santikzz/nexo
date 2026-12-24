<?php

namespace App\Services\LinkedIn;

use RuntimeException;

// the code is the http status linkedin answered with
class LinkedInApiException extends RuntimeException
{
    public function tokenInvalid(): bool
    {
        return $this->getCode() === 401;
    }
}
