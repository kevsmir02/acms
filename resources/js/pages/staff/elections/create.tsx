import { Head, Link, useForm } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import { type FormEvent, useRef } from 'react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import {
    index as electionsIndex,
    store as storeElection,
} from '@/routes/staff/elections';
import type { StaffElectionCreateProps } from '@/types/election';

interface CreateElectionFormData {
    election_code: string;
    title: string;
    scope_label: string;
    authority_source: string;
    authority_reference: string;
    voting_opens_at: string;
    voting_closes_at: string;
    ballot_min_selections: string;
    ballot_max_selections: string;
    is_synthetic_rehearsal: boolean;
    setup_notes: string;
}

export default function StaffElectionCreatePage({
    liveVotingClearance,
    canConfigureSyntheticRehearsal = false,
}: StaffElectionCreateProps) {
    const electionCodeRef = useRef<HTMLInputElement | null>(null);
    const titleRef = useRef<HTMLInputElement | null>(null);
    const scopeLabelRef = useRef<HTMLInputElement | null>(null);
    const authoritySourceRef = useRef<HTMLInputElement | null>(null);
    const authorityReferenceRef = useRef<HTMLInputElement | null>(null);
    const votingOpensAtRef = useRef<HTMLInputElement | null>(null);
    const votingClosesAtRef = useRef<HTMLInputElement | null>(null);
    const ballotMinRef = useRef<HTMLInputElement | null>(null);
    const ballotMaxRef = useRef<HTMLInputElement | null>(null);
    const setupNotesRef = useRef<HTMLTextAreaElement | null>(null);

    const form = useForm<CreateElectionFormData>({
        election_code: '',
        title: '',
        scope_label: '',
        authority_source: '',
        authority_reference: '',
        voting_opens_at: '',
        voting_closes_at: '',
        ballot_min_selections: '1',
        ballot_max_selections: '15',
        is_synthetic_rehearsal: false,
        setup_notes: '',
    });

    const { bypassNextNavigation, resetBypass } = useUnsavedChangesGuard(
        form.isDirty && !form.processing,
    );

    function focusFirstError(validationErrors: Record<string, string>) {
        const orderedRefs: Array<{
            key: string;
            element: HTMLElement | null;
        }> = [
            { key: 'election_code', element: electionCodeRef.current },
            { key: 'title', element: titleRef.current },
            { key: 'scope_label', element: scopeLabelRef.current },
            { key: 'authority_source', element: authoritySourceRef.current },
            {
                key: 'authority_reference',
                element: authorityReferenceRef.current,
            },
            { key: 'voting_opens_at', element: votingOpensAtRef.current },
            { key: 'voting_closes_at', element: votingClosesAtRef.current },
            { key: 'ballot_min_selections', element: ballotMinRef.current },
            { key: 'ballot_max_selections', element: ballotMaxRef.current },
            { key: 'setup_notes', element: setupNotesRef.current },
        ];

        for (const entry of orderedRefs) {
            if (validationErrors[entry.key] && entry.element) {
                entry.element.focus();
                break;
            }
        }
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(storeElection.url(), {
            onBefore: () => {
                bypassNextNavigation();
            },
            onError: (validationErrors) => {
                resetBypass();
                focusFirstError(validationErrors);
            },
            onCancel: () => {
                resetBypass();
            },
            onFinish: () => {
                resetBypass();
            },
        });
    }

    const errors = form.errors as Record<string, string | undefined>;
    const hasErrors = Object.keys(errors).length > 0;

    return (
        <StaffWorkspaceLayout
            title="Set up Election"
            description="Create a distinct election in draft status. Positions, seat counts, and approved candidates are added explicitly after creation without inferred jurisdiction or schedules."
            width="focused"
            breadcrumbs={[
                { label: 'Elections', href: electionsIndex.url() },
                { label: 'Set up Election' },
            ]}
            actions={
                <Button asChild variant="ghost" size="sm">
                    <Link href={electionsIndex.url()}>
                        <ChevronLeft className="size-4" aria-hidden="true" />
                        Back to Elections
                    </Link>
                </Button>
            }
        >
            <Head title="Set up Election" />

            <Alert variant="authority" showIcon>
                <AlertTitle>
                    {liveVotingClearance.statusLabel} (
                    <span translate="no">
                        {liveVotingClearance.holdReference}
                    </span>
                    )
                </AlertTitle>
                <AlertDescription>
                    {liveVotingClearance.summary}
                </AlertDescription>
            </Alert>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Election Identity, Authority, and Window
                    </CardTitle>
                    <CardDescription>
                        Enter a unique election code independent of calendar
                        year so multiple elections can share the same year or
                        voting date.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form
                        onSubmit={handleSubmit}
                        noValidate
                        className="space-y-5"
                    >
                        {hasErrors ? (
                            <Alert variant="danger" showIcon role="alert">
                                <AlertDescription>
                                    Please review and correct the highlighted
                                    election setup fields.
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="election_code">
                                    Election code
                                </Label>
                                <Input
                                    ref={electionCodeRef}
                                    id="election_code"
                                    name="election_code"
                                    className="h-11 lg:h-9"
                                    spellCheck={false}
                                    autoComplete="off"
                                    placeholder="e.g., SYN-2027-LOCAL…"
                                    value={form.data.election_code}
                                    onChange={(event) =>
                                        form.setData(
                                            'election_code',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(errors.election_code)}
                                    aria-describedby={
                                        errors.election_code
                                            ? 'election_code-hint election_code-error'
                                            : 'election_code-hint'
                                    }
                                />
                                <p
                                    id="election_code-hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    Unique identifier for this election,
                                    independent of calendar or fiscal year.
                                </p>
                                {errors.election_code ? (
                                    <p
                                        id="election_code-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.election_code}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="scope_label">
                                    Scope label (optional)
                                </Label>
                                <Input
                                    ref={scopeLabelRef}
                                    id="scope_label"
                                    name="scope_label"
                                    className="h-11 lg:h-9"
                                    autoComplete="off"
                                    placeholder="Operator-supplied context label…"
                                    value={form.data.scope_label}
                                    onChange={(event) =>
                                        form.setData(
                                            'scope_label',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(errors.scope_label)}
                                    aria-describedby={
                                        errors.scope_label
                                            ? 'scope_label-hint scope_label-error'
                                            : 'scope_label-hint'
                                    }
                                />
                                <p
                                    id="scope_label-hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    Descriptive text only. ACMS never infers
                                    voting jurisdiction or seats from this
                                    label.
                                </p>
                                {errors.scope_label ? (
                                    <p
                                        id="scope_label-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.scope_label}
                                    </p>
                                ) : null}
                            </div>
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="title">Election title</Label>
                            <Input
                                ref={titleRef}
                                id="title"
                                name="title"
                                className="h-11 lg:h-9"
                                autoComplete="off"
                                placeholder="e.g., Synthetic Chapter Officers Election 2027…"
                                value={form.data.title}
                                onChange={(event) =>
                                    form.setData('title', event.target.value)
                                }
                                required
                                aria-invalid={Boolean(errors.title)}
                                aria-describedby={
                                    errors.title ? 'title-error' : undefined
                                }
                            />
                            {errors.title ? (
                                <p
                                    id="title-error"
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {errors.title}
                                </p>
                            ) : null}
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="authority_source">
                                    Authorizing source
                                </Label>
                                <Input
                                    ref={authoritySourceRef}
                                    id="authority_source"
                                    name="authority_source"
                                    className="h-11 lg:h-9"
                                    autoComplete="off"
                                    placeholder="e.g., Synthetic COMELEC Notice 2027-01…"
                                    value={form.data.authority_source}
                                    onChange={(event) =>
                                        form.setData(
                                            'authority_source',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        errors.authority_source,
                                    )}
                                    aria-describedby={
                                        errors.authority_source
                                            ? 'authority_source-error'
                                            : undefined
                                    }
                                />
                                {errors.authority_source ? (
                                    <p
                                        id="authority_source-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.authority_source}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="authority_reference">
                                    Authority reference
                                </Label>
                                <Input
                                    ref={authorityReferenceRef}
                                    id="authority_reference"
                                    name="authority_reference"
                                    className="h-11 lg:h-9"
                                    spellCheck={false}
                                    autoComplete="off"
                                    placeholder="e.g., SYN-COMELEC-RES-2027-01…"
                                    value={form.data.authority_reference}
                                    onChange={(event) =>
                                        form.setData(
                                            'authority_reference',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        errors.authority_reference,
                                    )}
                                    aria-describedby={
                                        errors.authority_reference
                                            ? 'authority_reference-error'
                                            : undefined
                                    }
                                />
                                {errors.authority_reference ? (
                                    <p
                                        id="authority_reference-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.authority_reference}
                                    </p>
                                ) : null}
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="voting_opens_at">
                                    Voting opens (Asia/Manila)
                                </Label>
                                <Input
                                    ref={votingOpensAtRef}
                                    id="voting_opens_at"
                                    name="voting_opens_at"
                                    type="datetime-local"
                                    className="h-11 tabular-nums lg:h-9"
                                    value={form.data.voting_opens_at}
                                    onChange={(event) =>
                                        form.setData(
                                            'voting_opens_at',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        errors.voting_opens_at,
                                    )}
                                    aria-describedby={
                                        errors.voting_opens_at
                                            ? 'voting_opens_at-error'
                                            : undefined
                                    }
                                />
                                {errors.voting_opens_at ? (
                                    <p
                                        id="voting_opens_at-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.voting_opens_at}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="voting_closes_at">
                                    Voting closes (Asia/Manila)
                                </Label>
                                <Input
                                    ref={votingClosesAtRef}
                                    id="voting_closes_at"
                                    name="voting_closes_at"
                                    type="datetime-local"
                                    className="h-11 tabular-nums lg:h-9"
                                    value={form.data.voting_closes_at}
                                    onChange={(event) =>
                                        form.setData(
                                            'voting_closes_at',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        errors.voting_closes_at,
                                    )}
                                    aria-describedby={
                                        errors.voting_closes_at
                                            ? 'voting_closes_at-error'
                                            : undefined
                                    }
                                />
                                {errors.voting_closes_at ? (
                                    <p
                                        id="voting_closes_at-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.voting_closes_at}
                                    </p>
                                ) : null}
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="ballot_min_selections">
                                    Minimum ballot selections
                                </Label>
                                <Input
                                    ref={ballotMinRef}
                                    id="ballot_min_selections"
                                    name="ballot_min_selections"
                                    type="number"
                                    min={0}
                                    max={500}
                                    className="h-11 tabular-nums lg:h-9"
                                    value={form.data.ballot_min_selections}
                                    onChange={(event) =>
                                        form.setData(
                                            'ballot_min_selections',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        errors.ballot_min_selections,
                                    )}
                                    aria-describedby={
                                        errors.ballot_min_selections
                                            ? 'ballot_min_selections-error'
                                            : undefined
                                    }
                                />
                                {errors.ballot_min_selections ? (
                                    <p
                                        id="ballot_min_selections-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.ballot_min_selections}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="ballot_max_selections">
                                    Maximum ballot selections
                                </Label>
                                <Input
                                    ref={ballotMaxRef}
                                    id="ballot_max_selections"
                                    name="ballot_max_selections"
                                    type="number"
                                    min={1}
                                    max={500}
                                    className="h-11 tabular-nums lg:h-9"
                                    value={form.data.ballot_max_selections}
                                    onChange={(event) =>
                                        form.setData(
                                            'ballot_max_selections',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        errors.ballot_max_selections,
                                    )}
                                    aria-describedby={
                                        errors.ballot_max_selections
                                            ? 'ballot_max_selections-error'
                                            : undefined
                                    }
                                />
                                {errors.ballot_max_selections ? (
                                    <p
                                        id="ballot_max_selections-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.ballot_max_selections}
                                    </p>
                                ) : null}
                            </div>
                        </div>

                        {canConfigureSyntheticRehearsal ? (
                            <label
                                className={`flex min-h-11 cursor-pointer items-start gap-3 rounded-md border p-3 transition-colors focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-ring ${
                                    form.data.is_synthetic_rehearsal
                                        ? 'border-primary bg-accent shadow-[inset_0_0_0_1px_var(--primary)]'
                                        : 'border-border bg-sunken hover:bg-muted/60'
                                }`}
                            >
                                <input
                                    type="checkbox"
                                    id="is_synthetic_rehearsal"
                                    name="is_synthetic_rehearsal"
                                    checked={form.data.is_synthetic_rehearsal}
                                    onChange={(event) =>
                                        form.setData(
                                            'is_synthetic_rehearsal',
                                            event.target.checked,
                                        )
                                    }
                                    className="mt-0.5 size-4 shrink-0 accent-primary"
                                />
                                <span className="space-y-0.5 text-sm">
                                    <span className="block font-medium text-foreground">
                                        Mark as isolated synthetic ballot
                                        rehearsal
                                    </span>
                                    <span className="block text-xs text-muted-foreground">
                                        Available only in non-production
                                        rehearsal environments. Live production
                                        voting remains disabled under GATE-01.
                                    </span>
                                </span>
                            </label>
                        ) : null}

                        <div className="space-y-2">
                            <Label htmlFor="setup_notes">
                                Setup notes (optional)
                            </Label>
                            <Textarea
                                ref={setupNotesRef}
                                id="setup_notes"
                                name="setup_notes"
                                rows={3}
                                placeholder="Optional operational context or authority conditions…"
                                value={form.data.setup_notes}
                                onChange={(event) =>
                                    form.setData(
                                        'setup_notes',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(errors.setup_notes)}
                                aria-describedby={
                                    errors.setup_notes
                                        ? 'setup_notes-error'
                                        : undefined
                                }
                            />
                            {errors.setup_notes ? (
                                <p
                                    id="setup_notes-error"
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {errors.setup_notes}
                                </p>
                            ) : null}
                        </div>

                        <div className="flex flex-wrap items-center gap-3 border-t border-border pt-4">
                            <Button
                                type="submit"
                                className="min-h-11 lg:min-h-9"
                                loading={form.processing}
                            >
                                Create draft election
                            </Button>

                            <Button
                                asChild
                                variant="outline"
                                className="min-h-11 lg:min-h-9"
                            >
                                <Link href={electionsIndex.url()}>Cancel</Link>
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
