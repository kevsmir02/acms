<?php

return [
    'default' => env('FILESYSTEM_DISK', 'local'),

    'disks' => [
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],
        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim((string) env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],
        'payment_proofs' => [
            'driver' => 'local',
            'root' => storage_path('app/private/payment-proofs'),
            'serve' => false,
            'throw' => true,
            'report' => false,
        ],
        'pma_remittance_filings' => [
            'driver' => 'local',
            'root' => storage_path('app/private/pma-remittance-filings'),
            'serve' => false,
            'throw' => true,
            'report' => false,
        ],
        'cogs_certificates' => [
            'driver' => 'local',
            'root' => storage_path('app/private/cogs-certificates'),
            'serve' => false,
            'throw' => true,
            'report' => false,
        ],
        'historical_cogs_artifacts' => [
            'driver' => 'local',
            'root' => storage_path('app/private/historical-cogs-artifacts'),
            'serve' => false,
            'throw' => true,
            'report' => false,
        ],
        'legacy_media' => [
            'driver' => 'local',
            'root' => storage_path('app/private/legacy-media'),
            'serve' => false,
            'throw' => true,
            'report' => false,
        ],
        'legacy_election_archives' => [
            'driver' => 'local',
            'root' => storage_path('app/private/legacy-election-archives'),
            'serve' => false,
            'throw' => true,
            'report' => false,
        ],
        'rehearsal_recovery_bundles' => [
            'driver' => 'local',
            'root' => storage_path('app/private/rehearsal-recovery-bundles'),
            'serve' => false,
            'throw' => true,
            'report' => false,
        ],
        'election_candidate_photos' => [
            'driver' => 'local',
            'root' => storage_path('app/private/election-candidate-photos'),
            'serve' => false,
            'throw' => true,
            'report' => false,
        ],
    ],

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],
];
