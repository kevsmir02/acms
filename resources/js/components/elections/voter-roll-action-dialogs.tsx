import { router, useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import {
    destroy as destroyVoterRollEntry,
    remove as removeVoterRollEntry,
} from '@/routes/staff/elections/voter-roll/entries';
import { freeze as freezeVoterRollVersion } from '@/routes/staff/elections/voter-roll/versions';
import type {
    ElectionVoterRollEntryDetail,
    ElectionVoterRollVersionDetail,
} from '@/types/election';

export function RemoveVoterRollEntryDialog({
    electionId,
    versionId,
    entry,
    defaultAuthorityReference,
    onClose,
}: {
    electionId: string;
    versionId: string;
    entry: ElectionVoterRollEntryDetail | null;
    defaultAuthorityReference: string;
    onClose: () => void;
}) {
    const form = useForm({
        authority_reference: defaultAuthorityReference,
        change_reason: '',
    });

    useEffect(() => {
        if (entry) {
            form.setData({
                authority_reference: defaultAuthorityReference,
                change_reason: '',
            });
            form.clearErrors();
        }
    }, [entry, defaultAuthorityReference]);

    const errors = form.errors as Record<string, string | undefined>;

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!entry) {
            return;
        }

        form.post(
            removeVoterRollEntry.url({
                election: electionId,
                version: versionId,
                entry: entry.id,
            }),
            {
                preserveScroll: true,
                onSuccess: () => onClose(),
            },
        );
    }

    return (
        <Dialog
            open={entry !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Remove voter from draft roll</DialogTitle>
                    <DialogDescription>
                        Mark{' '}
                        <span className="font-medium text-foreground">
                            {entry?.memberFullName ?? 'this voter'}
                        </span>{' '}
                        as removed on this draft version. Prior frozen roll
                        versions remain preserved and unmodified.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSubmit} noValidate className="space-y-4">
                    {errors.roll || errors.entry ? (
                        <Alert variant="destructive" role="alert">
                            <AlertDescription>
                                {errors.roll ?? errors.entry}
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    <div className="space-y-2">
                        <Label htmlFor="remove_entry_authority_reference">
                            Removal authority reference
                        </Label>
                        <Input
                            id="remove_entry_authority_reference"
                            name="authority_reference"
                            className="h-11 lg:h-9"
                            spellCheck={false}
                            placeholder="e.g., SYN-LCOM-REMOVE-2027-02…"
                            value={form.data.authority_reference}
                            onChange={(event) =>
                                form.setData(
                                    'authority_reference',
                                    event.target.value,
                                )
                            }
                            aria-invalid={Boolean(errors.authority_reference)}
                        />
                        {errors.authority_reference ? (
                            <p
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {errors.authority_reference}
                            </p>
                        ) : null}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="remove_entry_change_reason">
                            Authorized removal rationale
                        </Label>
                        <Textarea
                            id="remove_entry_change_reason"
                            name="change_reason"
                            rows={3}
                            placeholder="Document why this voter is removed in this roll version…"
                            value={form.data.change_reason}
                            onChange={(event) =>
                                form.setData(
                                    'change_reason',
                                    event.target.value,
                                )
                            }
                            aria-invalid={Boolean(errors.change_reason)}
                        />
                        {errors.change_reason ? (
                            <p
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {errors.change_reason}
                            </p>
                        ) : null}
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 lg:min-h-9"
                            onClick={onClose}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            variant="destructive"
                            className="min-h-11 lg:min-h-9"
                            disabled={form.processing}
                        >
                            {form.processing ? (
                                <Loader2
                                    className="size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : null}
                            Record removal
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function DiscardDraftEntryDialog({
    electionId,
    versionId,
    entry,
    defaultAuthorityReference,
    onClose,
}: {
    electionId: string;
    versionId: string;
    entry: ElectionVoterRollEntryDetail | null;
    defaultAuthorityReference: string;
    onClose: () => void;
}) {
    const form = useForm({
        authority_reference: defaultAuthorityReference,
        change_reason: '',
    });

    useEffect(() => {
        if (entry) {
            form.setData({
                authority_reference: defaultAuthorityReference,
                change_reason: '',
            });
            form.clearErrors();
        }
    }, [entry, defaultAuthorityReference]);

    const errors = form.errors as Record<string, string | undefined>;

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!entry) {
            return;
        }

        form.delete(
            destroyVoterRollEntry.url({
                election: electionId,
                version: versionId,
                entry: entry.id,
            }),
            {
                preserveScroll: true,
                onSuccess: () => onClose(),
            },
        );
    }

    const entryLabel =
        entry?.memberFullName ??
        entry?.unresolvedIdentityLabel ??
        entry?.legacyIdentityCandidateLabel ??
        'this draft entry';

    return (
        <Dialog
            open={entry !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Discard draft roll entry</DialogTitle>
                    <DialogDescription>
                        Remove{' '}
                        <span className="font-medium text-foreground">
                            {entryLabel}
                        </span>{' '}
                        from this open draft roll. This action is recorded in
                        the immutable voter roll audit trail.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSubmit} noValidate className="space-y-4">
                    {errors.roll || errors.entry ? (
                        <Alert variant="destructive" role="alert">
                            <AlertDescription>
                                {errors.roll ?? errors.entry}
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    <div className="space-y-2">
                        <Label htmlFor="discard_entry_authority_reference">
                            Authority reference
                        </Label>
                        <Input
                            id="discard_entry_authority_reference"
                            name="authority_reference"
                            className="h-11 lg:h-9"
                            spellCheck={false}
                            placeholder="e.g., SYN-LCOM-RESOLVE-2027-02…"
                            value={form.data.authority_reference}
                            onChange={(event) =>
                                form.setData(
                                    'authority_reference',
                                    event.target.value,
                                )
                            }
                            aria-invalid={Boolean(errors.authority_reference)}
                        />
                        {errors.authority_reference ? (
                            <p
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {errors.authority_reference}
                            </p>
                        ) : null}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="discard_entry_change_reason">
                            Reason for discarding draft entry
                        </Label>
                        <Textarea
                            id="discard_entry_change_reason"
                            name="change_reason"
                            rows={3}
                            placeholder="Document why this draft line or hold is being discarded…"
                            value={form.data.change_reason}
                            onChange={(event) =>
                                form.setData(
                                    'change_reason',
                                    event.target.value,
                                )
                            }
                            aria-invalid={Boolean(errors.change_reason)}
                        />
                        {errors.change_reason ? (
                            <p
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {errors.change_reason}
                            </p>
                        ) : null}
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 lg:min-h-9"
                            onClick={onClose}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            variant="destructive"
                            className="min-h-11 lg:min-h-9"
                            disabled={form.processing}
                        >
                            {form.processing ? (
                                <Loader2
                                    className="size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : null}
                            Discard draft entry
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function FreezeVoterRollDialog({
    electionId,
    version,
    open,
    onOpenChange,
}: {
    electionId: string;
    version: ElectionVoterRollVersionDetail;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const [freezing, setFreezing] = useState(false);

    function handleFreeze() {
        setFreezing(true);
        router.post(
            freezeVoterRollVersion.url({
                election: electionId,
                version: version.id,
            }),
            {},
            {
                preserveScroll: true,
                onSuccess: () => onOpenChange(false),
                onFinish: () => setFreezing(false),
            },
        );
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        Freeze Eligible voter roll v{version.versionNumber}
                    </DialogTitle>
                    <DialogDescription>
                        Freezing permanently locks version{' '}
                        {version.versionNumber} as the current authoritative
                        roll snapshot. Any earlier frozen version stays intact
                        in version history, and live voting remains disabled
                        pending GATE-01 clearance.
                    </DialogDescription>
                </DialogHeader>

                <dl className="grid grid-cols-2 gap-3 rounded-lg border bg-muted/30 p-3 text-sm tabular-nums">
                    <div>
                        <dt className="text-xs text-muted-foreground">
                            Admitted voters
                        </dt>
                        <dd className="font-semibold">
                            {version.liveMetrics.admittedCount}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-xs text-muted-foreground">
                            Approved exempt
                        </dt>
                        <dd className="font-semibold">
                            {version.liveMetrics.exemptCount}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-xs text-muted-foreground">
                            Held / unresolved (no access)
                        </dt>
                        <dd className="font-semibold">
                            {version.liveMetrics.heldUnresolvedCount}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-xs text-muted-foreground">
                            Removed voters (no access)
                        </dt>
                        <dd className="font-semibold">
                            {version.liveMetrics.removedCount}
                        </dd>
                    </div>
                </dl>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 lg:min-h-9"
                        onClick={() => onOpenChange(false)}
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        className="min-h-11 lg:min-h-9"
                        disabled={freezing}
                        onClick={handleFreeze}
                    >
                        {freezing ? (
                            <Loader2
                                className="size-4 animate-spin"
                                aria-hidden="true"
                            />
                        ) : null}
                        Confirm freeze v{version.versionNumber}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
