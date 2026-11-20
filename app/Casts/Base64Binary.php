<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Stores raw binary (encryption blobs) as base64 text. The vault stores keys,
 * nonces and ciphertext as raw bytes, which Postgres rejects as text parameters
 * (invalid UTF-8). base64 keeps the column portable across SQLite and Postgres
 * without a driver-specific binary binding.
 */
class Base64Binary implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return base64_decode($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return base64_encode($value);
    }
}
