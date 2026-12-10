# Batch 2 payment proof, operational reporting, and decline parity decisions

Project-owner decisions approved on December 11, 2026 for Batch 2 ([PR #24](https://github.com/kevsmir02/acms/pull/24), Specs [#8](https://github.com/kevsmir02/acms/issues/8), [#9](https://github.com/kevsmir02/acms/issues/9), and [#10](https://github.com/kevsmir02/acms/issues/10)) establish the synthetic-fixture baseline below.

## Approved project-owner decisions

1. **Payment proof formats (`#8`, `#10`).** New payment proof submissions accept content-validated JPEG, PNG, WebP, and PDF files on private storage with authorized streaming, validation, and rollback cleanup. GIF is excluded from new uploads. Any recovered historical GIF artifacts must be preserved during future migration, with authorized read-only presentation deferred to migration implementation.
2. **Monthly operational report populations (`#9`).** Monthly operational reports (`FR-01`–`FR-03`) include both Dues assessments and Historical balances while keeping them clearly distinguishable, compute exact monetary totals, apply the confirmed F8 date bases in `Asia/Manila`, preserve `FR-03`'s explicit current-state framing (not historical month-end outstanding balances), and surface undated historical records through reconciliation without fabricating dates. Official PMA remittance reporting and the Q28 accounting breakdown remain outside scope.
3. **Review-attempt aggregation (`#9`).** `FR-01` includes all submission and replacement attempts within the selected period, separates attempt counts from distinct submission counts, and identifies recorded attempt amounts strictly as submission activity rather than recognized collections. `FR-02` derives recognized collections exclusively from confirmed payments and payment allocations so repeated or replaced proofs never inflate collections.

## Provisional UAT behavior (not permanently confirmed client policy)

4. **Structured declines and decline-before-replacement (`#8`).** The implemented structured decline reason taxonomy, optional notes, and decline-before-replacement workflow are provisionally accepted for UAT only. Client UAT feedback is required on the decline reason taxonomy and on whether members should be permitted to replace incorrect proofs while a submission is still awaiting review. Keep the current workflow unchanged until that feedback is obtained and reconciled.

## Mandatory pre-conversion verification requirement

5. **Historical submission chronology (`#10`).** The `missing_submission_timestamp` staging detector currently accepts nonempty, non-sentinel legacy payment dates as chronology evidence and does not cover historical balance assignments. Legacy payment dates must not automatically establish authoritative submission timestamps; chronology detection must be extended and validated across all relevant source collections before operational data conversion.
