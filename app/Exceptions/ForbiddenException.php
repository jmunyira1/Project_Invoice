<?php

namespace App\Exceptions;

use CodeIgniter\Exceptions\HTTPExceptionInterface;
use RuntimeException;

/**
 * Stops a request the user may not make. Shown as errors/html/error_403.php.
 */
class ForbiddenException extends RuntimeException implements HTTPExceptionInterface
{
    public function __construct(string $message = 'You do not have permission to do that.')
    {
        parent::__construct($message, 403);
    }
}
