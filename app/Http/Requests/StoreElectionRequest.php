<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Support\Elections\ElectionWindowParser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreElectionRequest extends FormRequest
{
    private ?CarbonImmutable $parsedOpensAt = null;

    private ?CarbonImmutable $parsedClosesAt = null;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->hasPermission(Permission::ManageElectionSetup);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'election_code' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string', 'max:180'],
            'scope_label' => ['nullable', 'string', 'max:120'],
            'authority_source' => ['required', 'string', 'max:255'],
            'authority_reference' => ['required', 'string', 'max:255'],
            'voting_opens_at' => ['required', 'string', 'max:64'],
            'voting_closes_at' => ['required', 'string', 'max:64'],
            'setup_notes' => ['nullable', 'string', 'max:2000'],
            'ballot_min_selections' => ['nullable', 'integer', 'min:0', 'max:100'],
            'ballot_max_selections' => ['nullable', 'integer', 'min:1', 'max:100'],
            'is_synthetic_rehearsal' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'election_code.required' => 'Enter a unique election code.',
            'title.required' => 'Enter the election title.',
            'authority_source.required' => 'Enter the authorizing source for this election.',
            'authority_reference.required' => 'Enter the authority or resolution reference.',
            'voting_opens_at.required' => 'Enter when the voting window opens.',
            'voting_closes_at.required' => 'Enter when the voting window closes.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach (['election_code', 'title', 'authority_source', 'authority_reference'] as $field) {
                $value = $this->input($field);
                if (is_string($value) && trim($value) === '') {
                    $validator->errors()->add($field, 'This field cannot be blank.');
                }
            }

            $parser = app(ElectionWindowParser::class);
            $rawOpens = $this->input('voting_opens_at');
            $rawCloses = $this->input('voting_closes_at');

            $opensAt = is_string($rawOpens) ? $parser->parseToUtc($rawOpens) : null;
            $closesAt = is_string($rawCloses) ? $parser->parseToUtc($rawCloses) : null;

            if (is_string($rawOpens) && trim($rawOpens) !== '' && $opensAt === null) {
                $validator->errors()->add('voting_opens_at', 'Enter a valid voting open date and time.');
            }

            if (is_string($rawCloses) && trim($rawCloses) !== '' && $closesAt === null) {
                $validator->errors()->add('voting_closes_at', 'Enter a valid voting close date and time.');
            }

            if ($opensAt !== null && $closesAt !== null && ! $closesAt->greaterThan($opensAt)) {
                $validator->errors()->add('voting_closes_at', 'Voting close time must be later than the voting open time.');
            }

            $this->parsedOpensAt = $opensAt;
            $this->parsedClosesAt = $closesAt;

            $minSelections = $this->ballotMinSelections();
            $maxSelections = $this->ballotMaxSelections();

            if ($minSelections > $maxSelections) {
                $validator->errors()->add('ballot_min_selections', 'Minimum ballot selections cannot exceed maximum ballot selections.');
            }
        });
    }

    public function electionCode(): string
    {
        return trim((string) $this->string('election_code'));
    }

    public function electionTitle(): string
    {
        return trim((string) $this->string('title'));
    }

    public function scopeLabel(): ?string
    {
        $value = $this->input('scope_label');

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }

    public function authoritySource(): string
    {
        return trim((string) $this->string('authority_source'));
    }

    public function authorityReference(): string
    {
        return trim((string) $this->string('authority_reference'));
    }

    public function setupNotes(): ?string
    {
        $value = $this->input('setup_notes');

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }

    public function votingOpensAt(): CarbonImmutable
    {
        return $this->parsedOpensAt
            ?? app(ElectionWindowParser::class)->parseToUtc((string) $this->string('voting_opens_at'))
            ?? CarbonImmutable::now('UTC');
    }

    public function votingClosesAt(): CarbonImmutable
    {
        return $this->parsedClosesAt
            ?? app(ElectionWindowParser::class)->parseToUtc((string) $this->string('voting_closes_at'))
            ?? CarbonImmutable::now('UTC');
    }

    public function ballotMinSelections(): int
    {
        $raw = $this->input('ballot_min_selections');

        return ($raw === null || $raw === '') ? 1 : (int) $this->integer('ballot_min_selections');
    }

    public function ballotMaxSelections(): int
    {
        $raw = $this->input('ballot_max_selections');

        return ($raw === null || $raw === '') ? 15 : (int) $this->integer('ballot_max_selections');
    }

    public function isSyntheticRehearsal(): bool
    {
        return $this->boolean('is_synthetic_rehearsal');
    }
}
