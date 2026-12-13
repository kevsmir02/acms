<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('election_voter_roll_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('election_id')
                ->constrained('elections')
                ->restrictOnDelete();
            $table->unsignedBigInteger('election_voter_roll_version_id');
            $table->foreignId('member_id')
                ->nullable()
                ->constrained('members')
                ->restrictOnDelete();
            $table->foreignId('legacy_identity_candidate_id')
                ->nullable()
                ->constrained('legacy_identity_candidates')
                ->restrictOnDelete();
            $table->string('entry_status', 32);
            $table->string('admission_basis', 48);
            $table->boolean('grants_roll_eligibility')->default(false);
            $table->string('source_reference', 255);
            $table->string('authority_reference', 255);
            $table->string('unresolved_identity_label', 255)->nullable();
            $table->string('unresolved_identifier_reference', 128)->nullable();
            $table->string('contact_channel_status', 32)->default('not_assessed');
            $table->string('exception_evidence', 1000)->nullable();
            $table->string('exception_authority_reference', 255)->nullable();
            $table->string('change_reason', 1000)->nullable();
            $table->unsignedBigInteger('previous_entry_id')->nullable();
            $table->foreignId('recorded_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignId('updated_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['election_id', 'id'], 'election_voter_roll_entries_election_id_id_unique');
            $table->index(['election_voter_roll_version_id', 'entry_status'], 'election_voter_roll_entries_version_status_idx');
            $table->index(['election_id', 'member_id'], 'election_voter_roll_entries_election_member_idx');
            $table->index('previous_entry_id', 'election_voter_roll_entries_previous_entry_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_entries
            ADD CONSTRAINT election_voter_roll_entries_version_same_election_fk
            FOREIGN KEY (election_id, election_voter_roll_version_id)
            REFERENCES election_voter_roll_versions (election_id, id)
            ON DELETE RESTRICT
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_entries
            ADD CONSTRAINT election_voter_roll_entries_previous_same_election_fk
            FOREIGN KEY (election_id, previous_entry_id)
            REFERENCES election_voter_roll_entries (election_id, id)
            ON DELETE RESTRICT
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX election_voter_roll_entries_unique_admitted_member_per_version
            ON election_voter_roll_entries (election_voter_roll_version_id, member_id)
            WHERE entry_status = 'admitted' AND member_id IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX election_voter_roll_entries_unique_member_decision_per_version
            ON election_voter_roll_entries (election_voter_roll_version_id, member_id)
            WHERE entry_status IN ('admitted', 'removed') AND member_id IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_entries
            ADD CONSTRAINT election_voter_roll_entries_status_basis_and_eligibility_check
            CHECK (
                (
                    entry_status = 'admitted'
                    AND admission_basis IN ('approved_roll_list', 'newly_admitted', 'approved_exempt')
                    AND member_id IS NOT NULL
                    AND grants_roll_eligibility = true
                )
                OR (
                    entry_status = 'held_unresolved'
                    AND admission_basis IN ('disputed_eligibility', 'duplicate_identity', 'unmatched_identity', 'contact_channel_hold')
                    AND grants_roll_eligibility = false
                    AND change_reason IS NOT NULL
                    AND BTRIM(change_reason) <> ''
                    AND (
                        member_id IS NOT NULL
                        OR legacy_identity_candidate_id IS NOT NULL
                        OR (unresolved_identity_label IS NOT NULL AND BTRIM(unresolved_identity_label) <> '')
                    )
                )
                OR (
                    entry_status = 'removed'
                    AND admission_basis = 'removed_from_roll'
                    AND member_id IS NOT NULL
                    AND grants_roll_eligibility = false
                    AND change_reason IS NOT NULL
                    AND BTRIM(change_reason) <> ''
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_entries
            ADD CONSTRAINT election_voter_roll_entries_exempt_evidence_check
            CHECK (
                admission_basis <> 'approved_exempt'
                OR (
                    exception_evidence IS NOT NULL
                    AND BTRIM(exception_evidence) <> ''
                    AND exception_authority_reference IS NOT NULL
                    AND BTRIM(exception_authority_reference) <> ''
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_entries
            ADD CONSTRAINT election_voter_roll_entries_contact_channel_status_check
            CHECK (contact_channel_status IN ('not_assessed', 'member_verified', 'unverified', 'secretary_managed'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_entries
            ADD CONSTRAINT election_voter_roll_entries_source_reference_non_blank_check
            CHECK (BTRIM(source_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_entries
            ADD CONSTRAINT election_voter_roll_entries_authority_reference_non_blank_check
            CHECK (BTRIM(authority_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_entries
            ADD CONSTRAINT election_voter_roll_entries_optional_text_non_blank_check
            CHECK (
                (unresolved_identity_label IS NULL OR BTRIM(unresolved_identity_label) <> '')
                AND (unresolved_identifier_reference IS NULL OR BTRIM(unresolved_identifier_reference) <> '')
                AND (exception_evidence IS NULL OR BTRIM(exception_evidence) <> '')
                AND (exception_authority_reference IS NULL OR BTRIM(exception_authority_reference) <> '')
                AND (change_reason IS NULL OR BTRIM(change_reason) <> '')
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_entries
            ADD CONSTRAINT election_voter_roll_entries_previous_not_self_check
            CHECK (previous_entry_id IS NULL OR previous_entry_id <> id)
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_frozen_election_voter_roll_entry_mutation()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            DECLARE
                target_version_id bigint;
                version_status varchar(32);
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    target_version_id := OLD.election_voter_roll_version_id;
                ELSE
                    target_version_id := NEW.election_voter_roll_version_id;
                END IF;

                SELECT status INTO version_status
                FROM election_voter_roll_versions
                WHERE id = target_version_id;

                IF version_status = 'frozen' THEN
                    RAISE EXCEPTION 'Entries belonging to a frozen election voter roll version are immutable.';
                END IF;

                IF TG_OP = 'UPDATE' AND OLD.election_voter_roll_version_id IS DISTINCT FROM NEW.election_voter_roll_version_id THEN
                    SELECT status INTO version_status
                    FROM election_voter_roll_versions
                    WHERE id = OLD.election_voter_roll_version_id;

                    IF version_status = 'frozen' THEN
                        RAISE EXCEPTION 'Entries belonging to a frozen election voter roll version cannot be moved.';
                    END IF;
                END IF;

                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;

                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER election_voter_roll_entries_frozen_immutability_trigger
            BEFORE INSERT OR UPDATE OR DELETE ON election_voter_roll_entries
            FOR EACH ROW
            EXECUTE FUNCTION prevent_frozen_election_voter_roll_entry_mutation();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS election_voter_roll_entries_frozen_immutability_trigger ON election_voter_roll_entries;
            DROP FUNCTION IF EXISTS prevent_frozen_election_voter_roll_entry_mutation();
        SQL);

        Schema::dropIfExists('election_voter_roll_entries');
    }
};
