<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;

class ScopedThrottleRequests extends ThrottleRequests
{
    /** @param Request $request */
    protected function resolveRequestSignature($request): string
    {
        $route = $request->route();
        // Use the route template, not report IDs or query strings that an attacker can rotate.
        $operation = $route instanceof Route ? $route->uri() : '';

        return hash('sha256', parent::resolveRequestSignature($request)."\n".$request->method()."\n".$operation);
    }
}
