import { Printer } from 'lucide-react';
import type { ReactNode } from 'react';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type {
    ElectionLiveVotingClearance,
    ElectionReportDenominator,
    ElectionReportElectionMeta,
    ElectionReportGovernance,
    ElectionReportWindowMeta,
} from '@/types/election';

interface ElectionReportShellProps {
    reportCode: string;
    reportTitle: string;
    election: ElectionReportElectionMeta;
    window: ElectionReportWindowMeta;
    denominator: ElectionReportDenominator;
    governance: ElectionReportGovernance;
    liveVotingClearance: ElectionLiveVotingClearance;
    canPrint: boolean;
    printButtonLabel?: string;
    headerBadges?: ReactNode;
    toolbarActions?: ReactNode;
    printFooterTotals: string;
    children: ReactNode;
}

export default function ElectionReportShell({
    reportCode,
    reportTitle,
    election,
    window: electionWindow,
    denominator,
    governance,
    liveVotingClearance,
    canPrint,
    printButtonLabel = 'Print report',
    headerBadges,
    toolbarActions,
    printFooterTotals,
    children,
}: ElectionReportShellProps) {
    function handlePrint() {
        window.print();
    }

    return (
        <div data-acms-report-print="" className="space-y-6 print:space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-3 print:hidden">
                <div className="flex flex-wrap items-center gap-2">
                    <StatusBadge
                        role={
                            electionWindow.isClosed
                                ? 'neutral'
                                : electionWindow.state === 'open'
                                  ? 'information'
                                  : 'warning'
                        }
                    >
                        {electionWindow.stateLabel}
                    </StatusBadge>
                    <StatusBadge role="neutral">
                        {liveVotingClearance.statusLabel} (
                        <span translate="no">
                            {liveVotingClearance.holdReference}
                        </span>
                        )
                    </StatusBadge>
                    {election.isSyntheticRehearsal ? (
                        <Badge variant="secondary">
                            Synthetic Rehearsal Only
                        </Badge>
                    ) : null}
                    {headerBadges}
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    {toolbarActions}
                    {canPrint ? (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="min-h-11 lg:min-h-9"
                            onClick={handlePrint}
                        >
                            <Printer className="size-4" aria-hidden="true" />
                            {printButtonLabel}
                        </Button>
                    ) : null}
                </div>
            </div>

            <section
                aria-label="Election report header and authoritative denominator"
                data-print-avoid-break=""
                className="rounded-lg border bg-card p-5 text-card-foreground shadow-xs print:rounded-none print:border-0 print:border-b print:border-black print:bg-white print:p-0 print:pb-3 print:shadow-none"
            >
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="space-y-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge variant="outline" translate="no">
                                {reportCode}
                            </Badge>
                            <span className="text-xs font-medium tracking-wide text-muted-foreground uppercase print:text-black">
                                Angeles City Medical Society · Scoped Election
                                Report ({governance.adrReference})
                            </span>
                        </div>
                        <h2 className="text-xl font-semibold tracking-tight text-foreground print:text-black">
                            {reportTitle} — {election.title}
                        </h2>
                        <p className="text-xs text-muted-foreground print:text-black">
                            Code:{' '}
                            <span translate="no" className="font-mono">
                                {election.electionCode}
                            </span>
                            {election.scopeLabel
                                ? ` · Scope: ${election.scopeLabel}`
                                : ''}
                            {' · '}Authority:{' '}
                            <span translate="no">
                                {election.authorityReference}
                            </span>{' '}
                            ({election.authoritySource})
                        </p>
                    </div>

                    <div className="text-left text-xs text-muted-foreground sm:text-right print:text-right print:text-black">
                        <div>
                            Status:{' '}
                            <strong>
                                {governance.certificationStatusLabel}
                            </strong>
                        </div>
                        <div className="tabular-nums">
                            Generated:{' '}
                            <strong>{governance.generatedAtManila}</strong>
                        </div>
                    </div>
                </div>

                <dl className="mt-4 grid gap-3 border-t pt-3 text-xs sm:grid-cols-2 lg:grid-cols-3 print:grid-cols-3 print:border-black/30">
                    <div>
                        <dt className="font-medium text-muted-foreground print:text-black">
                            Voting Window ({governance.timezone})
                        </dt>
                        <dd className="mt-0.5 text-foreground tabular-nums print:text-black">
                            {electionWindow.opensAtManila} to{' '}
                            {electionWindow.closesAtManila}
                        </dd>
                    </div>

                    <div>
                        <dt className="font-medium text-muted-foreground print:text-black">
                            Authoritative Roll Version &amp; Source
                        </dt>
                        <dd className="mt-0.5 text-foreground print:text-black">
                            {denominator.hasAuthoritativeRoll &&
                            denominator.versionNumber !== null ? (
                                <>
                                    <strong className="tabular-nums">
                                        Frozen Roll v{denominator.versionNumber}
                                    </strong>{' '}
                                    ({denominator.listSource ?? 'Unattributed'}{' '}
                                    ·{' '}
                                    <span translate="no" className="font-mono">
                                        {denominator.authorityReference ?? '—'}
                                    </span>
                                    )
                                </>
                            ) : (
                                <span>
                                    No frozen current Eligible voter roll
                                </span>
                            )}
                        </dd>
                    </div>

                    <div>
                        <dt className="font-medium text-muted-foreground print:text-black">
                            Denominator Composition
                        </dt>
                        <dd className="mt-0.5 text-foreground tabular-nums print:text-black">
                            {denominator.admittedCount} admitted
                            {denominator.hasAuthoritativeRoll
                                ? ` · ${denominator.heldUnresolvedCount} held excluded · ${denominator.removedCount} removed excluded`
                                : ' (empty denominator)'}
                            {denominator.frozenVersionsCount > 1
                                ? ` · ${denominator.frozenVersionsCount} frozen versions recorded`
                                : ''}
                        </dd>
                    </div>
                </dl>

                <p className="mt-3 text-xs text-muted-foreground print:text-black">
                    {governance.separationNotice}
                </p>
            </section>

            <Alert data-print-avoid-break="">
                <AlertTitle>
                    Authority &amp; Governance Hold (
                    <span translate="no">{governance.holdReference}</span>)
                </AlertTitle>
                <AlertDescription>
                    {governance.audienceAndFormulaNotice}
                </AlertDescription>
            </Alert>

            {children}

            <footer
                data-print-avoid-break=""
                className="rounded-lg border bg-card px-5 py-3 text-xs text-muted-foreground print:rounded-none print:border-0 print:border-t print:border-black print:bg-white print:px-0 print:pt-3 print:text-black"
            >
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <span>
                        {reportCode} · {election.electionCode} ·{' '}
                        {denominator.hasAuthoritativeRoll &&
                        denominator.versionNumber !== null
                            ? `Authoritative Roll v${denominator.versionNumber}`
                            : 'No Frozen Roll'}
                    </span>
                    <span className="font-medium text-foreground tabular-nums print:text-black">
                        {printFooterTotals}
                    </span>
                </div>
                <div className="mt-1 tabular-nums">
                    Generated {governance.generatedAtManila} (UTC:{' '}
                    {governance.generatedAtUtc}) ·{' '}
                    {governance.certificationStatusLabel}
                </div>
                <p className="mt-1.5 border-t pt-1.5 text-foreground print:border-black/30 print:text-black">
                    {governance.audienceAndFormulaNotice}
                </p>
            </footer>
        </div>
    );
}
