<?php

/**
 * PHP only accepts files that really came with an HTTP request. For the tests,
 * let CodeIgniter's upload class accept any file (its calls to these functions
 * find these ones first).
 */

namespace CodeIgniter\HTTP\Files;

function is_uploaded_file(string $filename): bool
{
    return is_file($filename);
}

function move_uploaded_file(string $from, string $to): bool
{
    return rename($from, $to);
}
