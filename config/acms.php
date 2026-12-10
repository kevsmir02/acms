<?php

return [
    'synthetic_fixtures' => [
        'enabled' => filter_var(env('ACMS_ALLOW_SYNTHETIC_FIXTURES', false), FILTER_VALIDATE_BOOLEAN),
        'allowed_environments' => ['local', 'testing', 'staging'],
        'allowed_databases' => array_values(array_filter(array_map(
            static fn (string $name): string => trim($name),
            explode(',', (string) env('ACMS_SYNTHETIC_FIXTURE_DATABASES', '')),
        ))),
    ],
];
