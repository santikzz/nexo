<?php

namespace App\Services\Meta;

use RuntimeException;

class MetaApiException extends RuntimeException
{
    // meta error code 190: the token expired or the grant was revoked
    public function tokenInvalid(): bool
    {
        return $this->getCode() === 190;
    }

    // app, user or business use case (80xxx) throttling
    public function rateLimited(): bool
    {
        $code = $this->getCode();

        return in_array($code, [4, 17, 32, 613], true) || ($code >= 80000 && $code < 80100);
    }

    // errors that must stop a sync instead of skipping one metric
    public function fatal(): bool
    {
        return $this->tokenInvalid() || $this->rateLimited();
    }
}
