<?php

namespace App\Http\Middleware;

// Laravel 13 起 VerifyCsrfToken 改名為 PreventRequestForgery（舊名仍可用但已 deprecated）
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array
     */
    protected $except = [
        //
    ];
}
