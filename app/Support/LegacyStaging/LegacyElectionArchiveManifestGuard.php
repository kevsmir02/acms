<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacyElectionRosterDisposition;
use JsonException;

class LegacyElectionArchiveManifestGuard
{
    public function validateAndLoad(
        ?string $manifestPath,
        string $expectedDatasetId,
    ): ValidatedElectionArchiveManifest {
        $canonicalRoot = $this->resolveApprovedSyntheticRoot();
        $resolvedManifestPath = $this->resolveManifestPath($manifestPath, $canonicalRoot);

        $rawContents = file_get_contents($resolvedManifestPath);

        if ($rawContents === false) {
            throw new LegacyConversionGuardException(
                'Legacy election archive preservation refused: unable to read synthetic archive manifest file.',
            );
        }

        $manifestSha256 = hash('sha256', $rawContents);

        try {
            $decoded = json_decode($rawContents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new LegacyConversionGuardException(
                'Legacy election archive preservation refused: synthetic archive manifest contains invalid JSON.',
            );
        }

        if (! is_array($decoded) || array_is_list($decoded)) {
            throw new LegacyConversionGuardException(
                'Legacy election archive preservation refused: synthetic archive manifest root must be a JSON object.',
            );
        }

        if (($decoded['is_synthetic'] ?? null) !== true) {
            throw new LegacyConversionGuardException(
                'Legacy election archive preservation refused: manifest must explicitly declare is_synthetic = true (GATE-01/GATE-06 hold).',
            );
        }

        $datasetId = $this->requireNonEmptyString($decoded['dataset_id'] ?? null, 'dataset_id', 128);

        if (! str_starts_with($datasetId, 'synthetic-')) {
            throw new LegacyConversionGuardException(
                'Legacy election archive preservation refused: manifest dataset_id must be a synthetic-* identifier.',
            );
        }

        if ($datasetId !== $expectedDatasetId) {
            throw new LegacyConversionGuardException(
                sprintf(
                    'Legacy election archive preservation refused: manifest dataset "%s" does not match batch dataset "%s".',
                    $datasetId,
                    $expectedDatasetId,
                ),
            );
        }

        $sourceLabel = $this->requireNonEmptyString($decoded['source_label'] ?? null, 'source_label', 255);
        $sourceVersion = $this->requireNonEmptyString($decoded['source_version'] ?? null, 'source_version', 64);
        $sourcePlatformLabel = $this->requireNonEmptyString($decoded['source_platform_label'] ?? null, 'source_platform_label', 120);

        $rawElections = $decoded['elections'] ?? null;

        if (! is_array($rawElections) || ! array_is_list($rawElections) || $rawElections === []) {
            throw new LegacyConversionGuardException(
                'Legacy election archive preservation refused: manifest must define a non-empty elections list.',
            );
        }

        $seenStableKeys = [];
        $validatedElections = [];

        foreach ($rawElections as $index => $rawElection) {
            if (! is_array($rawElection) || array_is_list($rawElection)) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy election archive preservation refused: elections[%d] must be a JSON object.', $index),
                );
            }

            if (($rawElection['substitute_current_roster'] ?? false) === true) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy election archive preservation refused: elections[%d] attempted prohibited current roster substitution.', $index),
                );
            }

            if (($rawElection['infer_winner'] ?? false) === true || ($rawElection['certification_inferred'] ?? false) === true) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy election archive preservation refused: elections[%d] attempted prohibited winner or certification inference.', $index),
                );
            }

            if (($rawElection['convert_participation_to_eligibility'] ?? false) === true) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy election archive preservation refused: elections[%d] attempted prohibited eligibility conversion.', $index),
                );
            }

            $stableKey = $this->requireNonEmptyString(
                $rawElection['stable_election_key'] ?? null,
                sprintf('elections[%d].stable_election_key', $index),
                128,
            );

            if (isset($seenStableKeys[$stableKey])) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy election archive preservation refused: duplicate stable_election_key "%s" in manifest.', $stableKey),
                );
            }

            $seenStableKeys[$stableKey] = true;

            $sourceElectionRef = $this->requireNonEmptyString(
                $rawElection['source_election_ref'] ?? null,
                sprintf('elections[%d].source_election_ref', $index),
                128,
            );

            $rawYear = $rawElection['election_year'] ?? null;

            if (! is_int($rawYear) || $rawYear < 1950 || $rawYear > 2100) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy election archive preservation refused: election "%s" has an invalid election_year.', $stableKey),
                );
            }

            $title = $this->requireNonEmptyString(
                $rawElection['title'] ?? null,
                sprintf('elections[%d].title', $index),
                180,
            );

            $rawDisposition = $rawElection['roster_disposition'] ?? null;
            $rosterDisposition = is_string($rawDisposition)
                ? LegacyElectionRosterDisposition::tryFrom(trim($rawDisposition))
                : null;

            if ($rosterDisposition === null) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy election archive preservation refused: election "%s" has invalid roster_disposition.', $stableKey),
                );
            }

            $rosterAbsentReason = $this->optionalTrimmedString($rawElection['roster_absent_reason'] ?? null, 1000);
            $rawRoster = $rawElection['roster'] ?? null;
            $rosterEntries = [];

            if ($rosterDisposition === LegacyElectionRosterDisposition::Absent) {
                if ($rosterAbsentReason === null) {
                    throw new LegacyConversionGuardException(
                        sprintf('Legacy election archive preservation refused: absent-roster election "%s" requires roster_absent_reason.', $stableKey),
                    );
                }

                if ($rawRoster !== null && (! is_array($rawRoster) || $rawRoster !== [])) {
                    throw new LegacyConversionGuardException(
                        sprintf('Legacy election archive preservation refused: absent-roster election "%s" cannot carry roster rows.', $stableKey),
                    );
                }
            } else {
                if ($rosterAbsentReason !== null) {
                    throw new LegacyConversionGuardException(
                        sprintf('Legacy election archive preservation refused: preserved-roster election "%s" must not set roster_absent_reason.', $stableKey),
                    );
                }

                if (! is_array($rawRoster) || ! array_is_list($rawRoster)) {
                    throw new LegacyConversionGuardException(
                        sprintf('Legacy election archive preservation refused: preserved-roster election "%s" requires a roster list.', $stableKey),
                    );
                }

                $seenRosterIds = [];

                foreach ($rawRoster as $rosterIndex => $rawRosterEntry) {
                    if (! is_array($rawRosterEntry) || array_is_list($rawRosterEntry)) {
                        throw new LegacyConversionGuardException(
                            sprintf('Legacy election archive preservation refused: election "%s" roster[%d] must be an object.', $stableKey, $rosterIndex),
                        );
                    }

                    $legacyRosterId = $this->requireNonEmptyString(
                        $rawRosterEntry['legacy_roster_id'] ?? null,
                        sprintf('%s.roster[%d].legacy_roster_id', $stableKey, $rosterIndex),
                        128,
                    );

                    if (isset($seenRosterIds[$legacyRosterId])) {
                        throw new LegacyConversionGuardException(
                            sprintf('Legacy election archive preservation refused: duplicate legacy_roster_id "%s" within election "%s".', $legacyRosterId, $stableKey),
                        );
                    }

                    $seenRosterIds[$legacyRosterId] = true;

                    $rawParticipated = $rawRosterEntry['participated'] ?? null;

                    if ($rawParticipated !== null && ! is_bool($rawParticipated)) {
                        throw new LegacyConversionGuardException(
                            sprintf('Legacy election archive preservation refused: invalid participated flag for roster "%s" in election "%s".', $legacyRosterId, $stableKey),
                        );
                    }

                    $rosterEntries[] = [
                        'legacy_roster_id' => $legacyRosterId,
                        'legacy_member_ref' => $this->optionalTrimmedString($rawRosterEntry['legacy_member_ref'] ?? null, 128),
                        'historical_standing_label' => $this->optionalTrimmedString($rawRosterEntry['historical_standing_label'] ?? null, 120),
                        'participated' => $rawParticipated,
                    ];
                }
            }

            $candidates = $this->parseCandidates($rawElection['candidates'] ?? [], $stableKey);
            $ballots = $this->parseBallots($rawElection['ballots'] ?? [], $stableKey);
            $recordedRepeatedGroups = $this->parseRepeatedGroups($rawElection['recorded_repeated_groups'] ?? [], $stableKey);
            $recordedResults = $this->parseRecordedResults($rawElection['recorded_results'] ?? [], $stableKey);
            $recordedResultSummary = $this->parseSummaryObject($rawElection['recorded_result_summary'] ?? [], $stableKey);

            $validatedElections[] = new ValidatedElectionArchiveEntry(
                stableElectionKey: $stableKey,
                sourceElectionRef: $sourceElectionRef,
                electionYear: $rawYear,
                title: $title,
                rosterDisposition: $rosterDisposition,
                rosterAbsentReason: $rosterAbsentReason,
                roster: $rosterEntries,
                candidates: $candidates,
                ballots: $ballots,
                recordedRepeatedGroups: $recordedRepeatedGroups,
                recordedResults: $recordedResults,
                recordedResultSummary: $recordedResultSummary,
            );
        }

        return new ValidatedElectionArchiveManifest(
            manifestPath: $resolvedManifestPath,
            manifestSha256: $manifestSha256,
            datasetId: $datasetId,
            sourceLabel: $sourceLabel,
            sourceVersion: $sourceVersion,
            sourcePlatformLabel: $sourcePlatformLabel,
            elections: $validatedElections,
        );
    }

    /**
     * @return list<array{legacy_candidate_id: string, legacy_position_code: string|null, legacy_position_title: string|null, candidate_name: string, matched_member_legacy_ref: string|null}>
     */
    private function parseCandidates(mixed $rawCandidates, string $stableKey): array
    {
        if (! is_array($rawCandidates) || ! array_is_list($rawCandidates)) {
            throw new LegacyConversionGuardException(
                sprintf('Legacy election archive preservation refused: election "%s" candidates must be a list.', $stableKey),
            );
        }

        $seen = [];
        $parsed = [];

        foreach ($rawCandidates as $index => $rawCandidate) {
            if (! is_array($rawCandidate) || array_is_list($rawCandidate)) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy election archive preservation refused: election "%s" candidates[%d] must be an object.', $stableKey, $index),
                );
            }

            $candidateId = $this->requireNonEmptyString(
                $rawCandidate['legacy_candidate_id'] ?? null,
                sprintf('%s.candidates[%d].legacy_candidate_id', $stableKey, $index),
                128,
            );

            if (isset($seen[$candidateId])) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy election archive preservation refused: duplicate legacy_candidate_id "%s" within election "%s".', $candidateId, $stableKey),
                );
            }

            $seen[$candidateId] = true;

            $parsed[] = [
                'legacy_candidate_id' => $candidateId,
                'legacy_position_code' => $this->optionalTrimmedString($rawCandidate['legacy_position_code'] ?? null, 128),
                'legacy_position_title' => $this->optionalTrimmedString($rawCandidate['legacy_position_title'] ?? null, 160),
                'candidate_name' => $this->requireNonEmptyString(
                    $rawCandidate['candidate_name'] ?? null,
                    sprintf('%s.candidates[%d].candidate_name', $stableKey, $index),
                    180,
                ),
                'matched_member_legacy_ref' => $this->optionalTrimmedString($rawCandidate['matched_member_legacy_ref'] ?? null, 128),
            ];
        }

        return $parsed;
    }

    /**
     * @return list<array{legacy_ballot_id: string, source_cast_at_raw: string|null, legacy_voter_ref: string|null, selected_candidate_ids: list<string>}>
     */
    private function parseBallots(mixed $rawBallots, string $stableKey): array
    {
        if (! is_array($rawBallots) || ! array_is_list($rawBallots)) {
            throw new LegacyConversionGuardException(
                sprintf('Legacy election archive preservation refused: election "%s" ballots must be a list.', $stableKey),
            );
        }

        $seen = [];
        $parsed = [];

        foreach ($rawBallots as $index => $rawBallot) {
            if (! is_array($rawBallot) || array_is_list($rawBallot)) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy election archive preservation refused: election "%s" ballots[%d] must be an object.', $stableKey, $index),
                );
            }

            $ballotId = $this->requireNonEmptyString(
                $rawBallot['legacy_ballot_id'] ?? null,
                sprintf('%s.ballots[%d].legacy_ballot_id', $stableKey, $index),
                128,
            );

            if (isset($seen[$ballotId])) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy election archive preservation refused: duplicate legacy_ballot_id "%s" within election "%s".', $ballotId, $stableKey),
                );
            }

            $seen[$ballotId] = true;

            $rawSelections = $rawBallot['selected_candidate_ids'] ?? null;

            if (! is_array($rawSelections) || ! array_is_list($rawSelections)) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy election archive preservation refused: ballot "%s" in election "%s" requires selected_candidate_ids list.', $ballotId, $stableKey),
                );
            }

            $selections = [];

            foreach ($rawSelections as $selectionIndex => $rawSelection) {
                $selections[] = $this->requireNonEmptyString(
                    is_int($rawSelection) ? (string) $rawSelection : $rawSelection,
                    sprintf('%s.ballots[%s].selected_candidate_ids[%d]', $stableKey, $ballotId, $selectionIndex),
                    128,
                );
            }

            $parsed[] = [
                'legacy_ballot_id' => $ballotId,
                'source_cast_at_raw' => $this->optionalTrimmedString($rawBallot['source_cast_at_raw'] ?? null, 64),
                'legacy_voter_ref' => $this->optionalTrimmedString($rawBallot['legacy_voter_ref'] ?? null, 128),
                'selected_candidate_ids' => $selections,
            ];
        }

        return $parsed;
    }

    /**
     * @return list<array{group_key: string, group_label: string, repeated_member_ids: list<string>, recorded_count: int, ballot_occurrences_count: int}>
     */
    private function parseRepeatedGroups(mixed $rawGroups, string $stableKey): array
    {
        if (! is_array($rawGroups) || ! array_is_list($rawGroups)) {
            throw new LegacyConversionGuardException(
                sprintf('Legacy election archive preservation refused: election "%s" recorded_repeated_groups must be a list.', $stableKey),
            );
        }

        $seen = [];
        $parsed = [];

        foreach ($rawGroups as $index => $rawGroup) {
            if (! is_array($rawGroup) || array_is_list($rawGroup)) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy election archive preservation refused: election "%s" recorded_repeated_groups[%d] must be an object.', $stableKey, $index),
                );
            }

            $groupKey = $this->requireNonEmptyString(
                $rawGroup['group_key'] ?? null,
                sprintf('%s.recorded_repeated_groups[%d].group_key', $stableKey, $index),
                160,
            );

            if (isset($seen[$groupKey])) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy election archive preservation refused: duplicate repeated group "%s" in election "%s".', $groupKey, $stableKey),
                );
            }

            $seen[$groupKey] = true;

            $rawMembers = $rawGroup['repeated_member_ids'] ?? null;

            if (! is_array($rawMembers) || ! array_is_list($rawMembers) || $rawMembers === []) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy election archive preservation refused: repeated group "%s" in election "%s" requires repeated_member_ids.', $groupKey, $stableKey),
                );
            }

            $memberIds = [];

            foreach ($rawMembers as $memberIndex => $rawMemberId) {
                $memberIds[] = $this->requireNonEmptyString(
                    is_int($rawMemberId) ? (string) $rawMemberId : $rawMemberId,
                    sprintf('%s.recorded_repeated_groups[%s].repeated_member_ids[%d]', $stableKey, $groupKey, $memberIndex),
                    128,
                );
            }

            $recordedCount = $rawGroup['recorded_count'] ?? null;
            $occurrencesCount = $rawGroup['ballot_occurrences_count'] ?? 0;

            if (! is_int($recordedCount) || $recordedCount < 0 || ! is_int($occurrencesCount) || $occurrencesCount < 0) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy election archive preservation refused: repeated group "%s" in election "%s" has invalid counts.', $groupKey, $stableKey),
                );
            }

            $parsed[] = [
                'group_key' => $groupKey,
                'group_label' => $this->requireNonEmptyString(
                    $rawGroup['group_label'] ?? null,
                    sprintf('%s.recorded_repeated_groups[%d].group_label', $stableKey, $index),
                    180,
                ),
                'repeated_member_ids' => $memberIds,
                'recorded_count' => $recordedCount,
                'ballot_occurrences_count' => $occurrencesCount,
            ];
        }

        return $parsed;
    }

    /**
     * @return list<array{result_key: string, legacy_candidate_id: string|null, legacy_position_code: string|null, label: string, recorded_count: int, recorded_source_status: string|null}>
     */
    private function parseRecordedResults(mixed $rawResults, string $stableKey): array
    {
        if (! is_array($rawResults) || ! array_is_list($rawResults)) {
            throw new LegacyConversionGuardException(
                sprintf('Legacy election archive preservation refused: election "%s" recorded_results must be a list.', $stableKey),
            );
        }

        $seen = [];
        $parsed = [];

        foreach ($rawResults as $index => $rawResult) {
            if (! is_array($rawResult) || array_is_list($rawResult)) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy election archive preservation refused: election "%s" recorded_results[%d] must be an object.', $stableKey, $index),
                );
            }

            if (($rawResult['is_inferred_winner'] ?? false) === true) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy election archive preservation refused: election "%s" recorded_results[%d] attempted prohibited winner inference.', $stableKey, $index),
                );
            }

            $resultKey = $this->requireNonEmptyString(
                $rawResult['result_key'] ?? null,
                sprintf('%s.recorded_results[%d].result_key', $stableKey, $index),
                160,
            );

            if (isset($seen[$resultKey])) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy election archive preservation refused: duplicate result_key "%s" in election "%s".', $resultKey, $stableKey),
                );
            }

            $seen[$resultKey] = true;

            $recordedCount = $rawResult['recorded_count'] ?? null;

            if (! is_int($recordedCount) || $recordedCount < 0) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy election archive preservation refused: result "%s" in election "%s" has invalid recorded_count.', $resultKey, $stableKey),
                );
            }

            $parsed[] = [
                'result_key' => $resultKey,
                'legacy_candidate_id' => $this->optionalTrimmedString($rawResult['legacy_candidate_id'] ?? null, 128),
                'legacy_position_code' => $this->optionalTrimmedString($rawResult['legacy_position_code'] ?? null, 128),
                'label' => $this->requireNonEmptyString(
                    $rawResult['label'] ?? null,
                    sprintf('%s.recorded_results[%d].label', $stableKey, $index),
                    180,
                ),
                'recorded_count' => $recordedCount,
                'recorded_source_status' => $this->optionalTrimmedString($rawResult['recorded_source_status'] ?? null, 120),
            ];
        }

        return $parsed;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseSummaryObject(mixed $rawSummary, string $stableKey): array
    {
        if (! is_array($rawSummary) || array_is_list($rawSummary)) {
            throw new LegacyConversionGuardException(
                sprintf('Legacy election archive preservation refused: election "%s" recorded_result_summary must be a JSON object.', $stableKey),
            );
        }

        $sanitized = [];

        foreach ($rawSummary as $key => $value) {
            if (! is_string($key) || trim($key) === '') {
                continue;
            }

            if (is_string($value) || is_int($value) || is_bool($value) || $value === null) {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    private function resolveApprovedSyntheticRoot(): string
    {
        $configuredRoot = config('acms.legacy_election_archives.approved_synthetic_root', database_path('fixtures/legacy/election-archives'));
        $rootString = is_string($configuredRoot) && trim($configuredRoot) !== ''
            ? trim($configuredRoot)
            : database_path('fixtures/legacy/election-archives');

        $canonicalRoot = realpath($rootString);

        if ($canonicalRoot === false || ! is_dir($canonicalRoot)) {
            throw new LegacyConversionGuardException(
                'Legacy election archive preservation refused: approved synthetic archive root directory does not exist.',
            );
        }

        return rtrim($canonicalRoot, DIRECTORY_SEPARATOR);
    }

    private function resolveManifestPath(?string $manifestPath, string $canonicalRoot): string
    {
        $candidate = $manifestPath !== null && trim($manifestPath) !== ''
            ? trim($manifestPath)
            : (string) config(
                'acms.legacy_election_archives.default_synthetic_manifest',
                database_path('fixtures/legacy/election-archives/synthetic-election-archives-v1.json'),
            );

        if (str_contains($candidate, "\0") || str_contains($candidate, '..')) {
            throw new LegacyConversionGuardException(
                'Legacy election archive preservation refused: manifest path traversal is prohibited.',
            );
        }

        $resolved = realpath($candidate);

        if ($resolved === false || ! is_file($resolved) || ! is_readable($resolved)) {
            throw new LegacyConversionGuardException(
                'Legacy election archive preservation refused: synthetic archive manifest file was not found.',
            );
        }

        if (is_link($candidate) || is_link($resolved)) {
            throw new LegacyConversionGuardException(
                'Legacy election archive preservation refused: symlinked archive manifests are prohibited.',
            );
        }

        if (! str_starts_with($resolved, $canonicalRoot.DIRECTORY_SEPARATOR)) {
            throw new LegacyConversionGuardException(
                'Legacy election archive preservation refused: manifest must reside inside the approved synthetic election archives directory.',
            );
        }

        if (strtolower(pathinfo($resolved, PATHINFO_EXTENSION)) !== 'json') {
            throw new LegacyConversionGuardException(
                'Legacy election archive preservation refused: synthetic archive manifest must be a .json file.',
            );
        }

        return $resolved;
    }

    private function requireNonEmptyString(mixed $value, string $field, int $maxLength): string
    {
        if (! is_string($value)) {
            throw new LegacyConversionGuardException(
                sprintf('Legacy election archive preservation refused: "%s" must be a non-empty string.', $field),
            );
        }

        $trimmed = trim($value);

        if ($trimmed === '' || strlen($trimmed) > $maxLength) {
            throw new LegacyConversionGuardException(
                sprintf('Legacy election archive preservation refused: "%s" must be 1 to %d characters.', $field, $maxLength),
            );
        }

        return $trimmed;
    }

    private function optionalTrimmedString(mixed $value, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            throw new LegacyConversionGuardException(
                'Legacy election archive preservation refused: optional string field must be a string or null.',
            );
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        if (strlen($trimmed) > $maxLength) {
            throw new LegacyConversionGuardException(
                sprintf('Legacy election archive preservation refused: optional field exceeds %d characters.', $maxLength),
            );
        }

        return $trimmed;
    }
}
