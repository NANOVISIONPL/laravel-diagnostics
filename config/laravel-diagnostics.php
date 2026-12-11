<?php

return [
    'cookie_name' => env('ADMIN_TOOLS_COOKIE_NAME', 'adminTools'),
    'admin_field' => 'type',
    'admin_value' => 'admin',
    'info_middleware' => [],
    'csp_enforce' => env('CSP_ENFORCE', true),
    'csp_report_only' => env('CSP_REPORT_ONLY', in_array(env('APP_ENV'), ['local', 'test', 'testing'], true)),
];
