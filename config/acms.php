<?php

$parseList = static fn (string $value): array => array_values(array_filter(array_map(
    static fn (string $item): string => trim($item),
    explode(',', $value),
), static fn (string $item): bool => $item !== ''));

$parseIntList = static fn (string $value): array => array_values(array_filter(array_map(
    static fn (string $item): int => (int) trim($item),
    array_filter(explode(',', $value), static fn (string $item): bool => trim($item) !== '' && ctype_digit(trim($item))),
), static fn (int $port): bool => $port > 0));

return [
    'synthetic_fixtures' => [
        'enabled' => filter_var(env('ACMS_ALLOW_SYNTHETIC_FIXTURES', false), FILTER_VALIDATE_BOOLEAN),
        'allowed_environments' => ['local', 'testing', 'staging'],
        'allowed_connections' => ['pgsql'],
        'allowed_hosts' => $parseList((string) env('ACMS_SYNTHETIC_FIXTURE_HOSTS', '127.0.0.1,localhost')),
        'allowed_ports' => $parseIntList((string) env('ACMS_SYNTHETIC_FIXTURE_PORTS', '')),
        'allowed_databases' => $parseList((string) env('ACMS_SYNTHETIC_FIXTURE_DATABASES', '')),
        'allowed_usernames' => $parseList((string) env('ACMS_SYNTHETIC_FIXTURE_USERNAMES', '')),
    ],
    'legacy_staging' => [
        'approved_synthetic_root' => database_path('fixtures/legacy'),
        'default_synthetic_manifest' => database_path('fixtures/legacy/synthetic-legacy-v1.json'),
    ],
    'legacy_media' => [
        'disk' => env('ACMS_LEGACY_MEDIA_DISK', 'legacy_media'),
        'max_size_bytes' => (int) env('ACMS_LEGACY_MEDIA_MAX_SIZE_BYTES', 10 * 1024 * 1024),
        'approved_synthetic_root' => database_path('fixtures/legacy/media'),
        'default_synthetic_manifest' => database_path('fixtures/legacy/media/synthetic-legacy-media-v1.json'),
    ],
    'legacy_election_archives' => [
        'disk' => env('ACMS_LEGACY_ELECTION_ARCHIVES_DISK', 'legacy_election_archives'),
        'approved_synthetic_root' => database_path('fixtures/legacy/election-archives'),
        'default_synthetic_manifest' => database_path('fixtures/legacy/election-archives/synthetic-election-archives-v1.json'),
    ],
    'test_database' => [
        'allow_destructive' => filter_var(env('ACMS_ALLOW_DESTRUCTIVE_TEST_DB', false), FILTER_VALIDATE_BOOLEAN),
        'allowed_environments' => ['testing'],
        'allowed_connections' => ['pgsql'],
        'allowed_hosts' => $parseList((string) env('ACMS_TEST_DB_ALLOWED_HOSTS', '')),
        'allowed_ports' => $parseIntList((string) env('ACMS_TEST_DB_ALLOWED_PORTS', '')),
        'allowed_databases' => $parseList((string) env('ACMS_TEST_DB_ALLOWED_DATABASES', '')),
        'allowed_usernames' => $parseList((string) env('ACMS_TEST_DB_ALLOWED_USERNAMES', '')),
    ],
    'payment_proofs' => [
        'disk' => env('ACMS_PAYMENT_PROOFS_DISK', 'payment_proofs'),
        'max_size_bytes' => (int) env('ACMS_PAYMENT_PROOF_MAX_SIZE_BYTES', 10 * 1024 * 1024),
    ],
    'pma_remittance_filings' => [
        'disk' => env('ACMS_PMA_REMITTANCE_FILINGS_DISK', 'pma_remittance_filings'),
        'max_size_bytes' => (int) env('ACMS_PMA_REMITTANCE_FILING_MAX_SIZE_BYTES', 15 * 1024 * 1024),
    ],
    'returned_control_batches' => [
        'max_size_bytes' => (int) env('ACMS_RETURNED_CONTROL_BATCH_MAX_SIZE_BYTES', 2 * 1024 * 1024),
        'max_tabs' => (int) env('ACMS_RETURNED_CONTROL_BATCH_MAX_TABS', 50),
        'max_rows' => (int) env('ACMS_RETURNED_CONTROL_BATCH_MAX_ROWS', 2000),
    ],
    'cogs_certificates' => [
        'disk' => env('ACMS_COGS_CERTIFICATES_DISK', 'cogs_certificates'),
        'max_size_bytes' => (int) env('ACMS_COGS_CERTIFICATE_MAX_SIZE_BYTES', 5 * 1024 * 1024),
    ],
    'historical_cogs' => [
        'disk' => env('ACMS_HISTORICAL_COGS_DISK', 'historical_cogs_artifacts'),
        'max_size_bytes' => (int) env('ACMS_HISTORICAL_COGS_MAX_SIZE_BYTES', 10 * 1024 * 1024),
        'approved_synthetic_root' => database_path('fixtures/legacy/historical-cogs'),
        'default_synthetic_manifest' => database_path('fixtures/legacy/historical-cogs/synthetic-historical-cogs-v1.json'),
        'member_portal_visibility_gate_06_approved' => false,
    ],
    'account_activation' => [
        'token_ttl_minutes' => max(5, (int) env('ACMS_ACCOUNT_ACTIVATION_TTL_MINUTES', 60)),
        'live_delivery_authorized' => filter_var(env('ACMS_GATE_05_LIVE_ACTIVATION_AUTHORIZED', false), FILTER_VALIDATE_BOOLEAN),
    ],
    'account_recovery' => [
        'token_ttl_minutes' => max(5, (int) env('ACMS_ACCOUNT_RECOVERY_TTL_MINUTES', 60)),
    ],
    'account_assistance' => [
        'token_ttl_minutes' => max(5, (int) env('ACMS_ASSISTED_ACCOUNT_TTL_MINUTES', 30)),
        'max_evidence_age_hours' => max(1, (int) env('ACMS_ASSISTED_ACCOUNT_MAX_EVIDENCE_AGE_HOURS', 24)),
    ],
    'elections' => [
        'live_voting_enabled' => false,
        'synthetic_ballot_rehearsal_enabled' => filter_var(
            env('ACMS_ELECTIONS_SYNTHETIC_BALLOT_REHEARSAL_ENABLED', false),
            FILTER_VALIDATE_BOOLEAN,
        ),
        'synthetic_ballot_allowed_environments' => ['local', 'testing'],
        'default_max_ballot_selections' => 15,
    ],
    'migration_rehearsal' => [
        'bundles_disk' => env('ACMS_REHEARSAL_BUNDLES_DISK', 'rehearsal_recovery_bundles'),
        'approved_synthetic_root' => database_path('fixtures/legacy'),
        'default_final_delta_manifest' => database_path('fixtures/legacy/synthetic-legacy-final-delta-v1.json'),
        'private_object_disks' => [
            'legacy_media',
            'historical_cogs_artifacts',
            'legacy_election_archives',
            'payment_proofs',
            'cogs_certificates',
            'pma_remittance_filings',
        ],
        'proposed_limits' => [
            'max_recovery_duration_seconds' => max(1, (int) env('ACMS_PROPOSED_MAX_RTO_SECONDS', 300)),
            'max_rpo_seconds' => max(0, (int) env('ACMS_PROPOSED_MAX_RPO_SECONDS', 0)),
            'max_cutover_downtime_seconds' => max(1, (int) env('ACMS_PROPOSED_MAX_DOWNTIME_SECONDS', 900)),
        ],
        'live_cutover_authorized' => false,
        'reverse_transfer_release_authority_approved' => false,
    ],
];
