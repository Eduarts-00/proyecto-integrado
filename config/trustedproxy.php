<?php

return [
    'proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))),
        fn (string $proxy) => filter_var(explode('/', $proxy, 2)[0], FILTER_VALIDATE_IP) !== false)),
];
