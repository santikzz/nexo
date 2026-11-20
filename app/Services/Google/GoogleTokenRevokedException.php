<?php

namespace App\Services\Google;

use Exception;

// the user revoked our access from their google account; the connection has
// been marked revoked and jobs must not retry.
class GoogleTokenRevokedException extends Exception {}
