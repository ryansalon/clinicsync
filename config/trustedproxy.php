<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Configure explicit reverse proxy IPs or CIDR ranges (comma-separated)
    | via TRUSTED_PROXIES. Leaving this null falls back to Laravel's built-in
    | platform detection (Laravel Cloud / Forge / Vapor) without trusting
    | spoofed X-Forwarded-For headers from arbitrary clients.
    |
    */

    'proxies' => env('TRUSTED_PROXIES'),

];
