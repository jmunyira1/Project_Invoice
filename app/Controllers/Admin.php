<?php

namespace App\Controllers;

/**
 * The super admin area. As in the original version it has no features yet.
 */
class Admin extends BaseController
{
    public function index(): string
    {
        return view('admin/dashboard');
    }
}
