import { Head, Link } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowRight,
    CheckCircle2,
    Clock,
    Lock,
    ShieldAlert,
    Vote,
} from 'lucide-react';
import { MemberStandingBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import MemberPortalLayout from '@/layouts/member-portal-layout';
import { formatManilaDateTime } from '@/lib/format';
import { show as showMemberBallot } from '@/routes/member/elections/ballot';
import type {
    MemberElectionsIndexProps,
    MemberElectionSummaryItem,
} from '@/types/election';

function WindowBadge({
    state,
    label,
}: {
    state: MemberElectionSummaryItem['window']['state'];
    label: string;
}) {
    if (state === 'open') {
        return (
            <Badge
                variant="outline"
                className="border-[var(--status-success-border)] bg-[var(--status-success-bg)] text-[var(--status-success-text)]"
            >
                {label}
            </Badge>
        );
    }

    if (state === 'before_open') {
        return (
            <Badge
                variant="outline"
                className="border-[var(--status-warning-border)] bg-[var(--status-warning-bg)] text-[var(--status-warning-text)]"
            >
                {label}
            </Badge>
        );
    }

    return <Badge variant="secondary">{label}</Badge>;
}

export default function MemberElectionsIndexPage({
    member,
    elections,
    liveVotingClearance,
}: MemberElectionsIndexProps) {
    return (
        <MemberPortalLayout
            title="Elections"
            description="Review your voter roll status, confirmation receipts, and isolated synthetic ballot rehearsals."
            width="standard"
        >
            <Head title="Elections" />

            <Alert>
                <ShieldAlert className="size-4" aria-hidden="true" />
                <AlertTitle>
                    {liveVotingClearance.statusLabel} (
                    <span translate="no">
                        {liveVotingClearance.holdReference}
                    </span>
                    )
                </AlertTitle>
                <AlertDescription>
                    {liveVotingClearance.summary} Isolated synthetic rehearsal
                    elections confer no real election authority.
                </AlertDescription>
            </Alert>

            <Card>
                <CardHeader>
                    <CardTitle className="flex flex-wrap items-center gap-2 text-lg">
                        <span className="[overflow-wrap:anywhere]">
                            {member.fullName}
                        </span>
                        <MemberStandingBadge standing={member.standing} />
                    </CardTitle>
                    <CardDescription>
                        Voter eligibility is governed strictly by the current
                        frozen Eligible voter roll for each Election. Private
                        ballot choices are never linked to your Member record.
                    </CardDescription>
                </CardHeader>
            </Card>

            {elections.length === 0 ? (
                <Card>
                    <CardHeader>
                        <CardTitle>No Prepared Elections</CardTitle>
                        <CardDescription>
                            There are currently no prepared elections published
                            for member review.
                        </CardDescription>
                    </CardHeader>
                </Card>
            ) : (
                <div className="space-y-4">
                    {elections.map((election) => {
                        const hasConfirmed = election.participation !== null;
                        const canOpenBallot =
                            election.rehearsalAllowed &&
                            election.eligibility.eligible &&
                            election.window.state === 'open' &&
                            !hasConfirmed;

                        return (
                            <Card key={election.id}>
                                <CardHeader className="space-y-3">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="min-w-0 space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <CardTitle className="text-lg">
                                                    {election.title}
                                                </CardTitle>
                                                {election.isSyntheticRehearsal ? (
                                                    <Badge variant="outline">
                                                        Synthetic Rehearsal
                                                    </Badge>
                                                ) : (
                                                    <Badge variant="secondary">
                                                        Live Voting Disabled
                                                    </Badge>
                                                )}
                                                <WindowBadge
                                                    state={
                                                        election.window.state
                                                    }
                                                    label={
                                                        election.window
                                                            .stateLabel
                                                    }
                                                />
                                            </div>
                                            <CardDescription className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                                <span translate="no">
                                                    {election.electionCode}
                                                </span>
                                                {election.scopeLabel ? (
                                                    <span>
                                                        {election.scopeLabel}
                                                    </span>
                                                ) : null}
                                            </CardDescription>
                                        </div>

                                        <div className="shrink-0">
                                            <Button
                                                asChild
                                                variant={
                                                    canOpenBallot
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                className="min-h-11 md:min-h-9"
                                            >
                                                <Link
                                                    href={showMemberBallot.url(
                                                        election.id,
                                                    )}
                                                >
                                                    {hasConfirmed ? (
                                                        <>
                                                            <CheckCircle2
                                                                className="size-4"
                                                                aria-hidden="true"
                                                            />
                                                            <span>
                                                                View
                                                                confirmation
                                                                receipt
                                                            </span>
                                                        </>
                                                    ) : canOpenBallot ? (
                                                        <>
                                                            <Vote
                                                                className="size-4"
                                                                aria-hidden="true"
                                                            />
                                                            <span>
                                                                Open rehearsal
                                                                ballot
                                                            </span>
                                                            <ArrowRight
                                                                className="size-4"
                                                                aria-hidden="true"
                                                            />
                                                        </>
                                                    ) : (
                                                        <>
                                                            <Lock
                                                                className="size-4"
                                                                aria-hidden="true"
                                                            />
                                                            <span>
                                                                View ballot
                                                                status
                                                            </span>
                                                        </>
                                                    )}
                                                </Link>
                                            </Button>
                                        </div>
                                    </div>
                                </CardHeader>

                                <CardContent className="space-y-3 border-t pt-4 text-sm">
                                    <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                        <div>
                                            <dt className="text-xs font-medium text-muted-foreground">
                                                Voting opens (Asia/Manila)
                                            </dt>
                                            <dd className="mt-0.5 font-medium tabular-nums">
                                                {formatManilaDateTime(
                                                    election.window.opensAt,
                                                )}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs font-medium text-muted-foreground">
                                                Voting closes (Asia/Manila)
                                            </dt>
                                            <dd className="mt-0.5 font-medium tabular-nums">
                                                {formatManilaDateTime(
                                                    election.window.closesAt,
                                                )}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs font-medium text-muted-foreground">
                                                Voter roll status
                                            </dt>
                                            <dd className="mt-0.5 flex items-center gap-1.5 font-medium">
                                                {election.eligibility
                                                    .eligible ? (
                                                    <>
                                                        <CheckCircle2
                                                            className="size-4 shrink-0 text-[var(--status-success-text)]"
                                                            aria-hidden="true"
                                                        />
                                                        <span>
                                                            Admitted on roll v
                                                            {
                                                                election
                                                                    .eligibility
                                                                    .currentVersionNumber
                                                            }
                                                        </span>
                                                    </>
                                                ) : election.eligibility
                                                      .currentVersionNumber ===
                                                  null ? (
                                                    <>
                                                        <Clock
                                                            className="size-4 shrink-0 text-[var(--status-warning-text)]"
                                                            aria-hidden="true"
                                                        />
                                                        <span>
                                                            No frozen roll yet
                                                        </span>
                                                    </>
                                                ) : (
                                                    <>
                                                        <AlertCircle
                                                            className="size-4 shrink-0 text-[var(--status-danger-text)]"
                                                            aria-hidden="true"
                                                        />
                                                        <span>
                                                            Not eligible on roll
                                                            v
                                                            {
                                                                election
                                                                    .eligibility
                                                                    .currentVersionNumber
                                                            }
                                                        </span>
                                                    </>
                                                )}
                                            </dd>
                                        </div>
                                    </dl>

                                    {election.participation ? (
                                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border bg-[var(--status-success-bg)] px-3 py-2 text-xs text-[var(--status-success-text)]">
                                            <span className="font-medium">
                                                Ballot confirmed on{' '}
                                                {formatManilaDateTime(
                                                    election.participation
                                                        .confirmedAt,
                                                )}
                                            </span>
                                            <span
                                                translate="no"
                                                className="font-mono font-semibold"
                                            >
                                                {
                                                    election.participation
                                                        .receiptReference
                                                }
                                            </span>
                                        </div>
                                    ) : null}
                                </CardContent>
                            </Card>
                        );
                    })}
                </div>
            )}
        </MemberPortalLayout>
    );
}
