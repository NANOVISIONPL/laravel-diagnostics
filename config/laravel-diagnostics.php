<?php

return [
    'cookie_name' => 'adminTools',
    'info_middleware' => [],
    'csp_enforce' => env('CSP_ENFORCE', true),
    'csp_report_only' => env('CSP_REPORT_ONLY', in_array(env('APP_ENV'), ['local', 'test', 'testing'], true)),
];
