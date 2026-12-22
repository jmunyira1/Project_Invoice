<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Slows down password guessing: at most 10 submissions of the login,
 * registration and login-link forms per minute from one address.
 */
class AuthThrottleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! $request->is('post')) {
            return;
        }

        $throttler = service('throttler');

        if ($throttler->check('auth-' . md5($request->getIPAddress()), 10, MINUTE) === false) {
            return redirect()->back()->with('error', lang('Auth.throttled', [$throttler->getTokenTime()]));
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
