<?php

namespace App\Filters;

use App\Exceptions\ForbiddenException;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Everything in the app belongs to an organisation, so the user must too.
 * Runs after Shield's `session` filter.
 */
class TenantFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (current_org() === null) {
            throw new ForbiddenException('Your account is not linked to any organisation. Please contact your administrator.');
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
