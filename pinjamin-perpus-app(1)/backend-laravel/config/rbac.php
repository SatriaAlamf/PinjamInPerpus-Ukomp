<?php

/*
|--------------------------------------------------------------------------
| Tester bypass
|--------------------------------------------------------------------------
|
| The `tester` legacy role used to grant full staff and member access. That
| is a testing convenience only and must never be active in production.
| Keep it enabled in local/testing/staging, disabled in production.
|
*/

$isProduction = env('APP_ENV', 'production') === 'production';

return [

    'tester_enabled' => env('RBAC_TESTER_ENABLED') === null
        ? !$isProduction
        : filter_var(env('RBAC_TESTER_ENABLED'), FILTER_VALIDATE_BOOL),

];
