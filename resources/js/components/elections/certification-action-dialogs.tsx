import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { type FormEvent, useEffect } from 'react';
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
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { generateClientIdempotencyKey } from '@/lib/idempotency';
import { supersede as supersedeCertifiedResult } from '@/routes/staff/elections/certification';
import {
    resolve as resolveCertificationHold,
    store as storeCertificationHold,
} from '@/routes/staff/elections/certification/holds';
import type {
    CertifiedElectionResultDetail,
    ElectionCertificationHoldDetail,
    ElectionCertificationPositionOption,
    VoterRollSelectOption,
} from '@/types/election';

export function OpenCertificationHoldDialog({
    electionId,
    defaultAuthorityReference,
    holdTypeOptions,
    positionOptions,
    initialHoldType,
    initialPositionId,
    initialTitle,
    open,
    onOpenChange,
}: {
    electionId: string;
    defaultAuthorityReference: string;
    holdTypeOptions: VoterRollSelectOption[];
    positionOptions: ElectionCertificationPositionOption[];
    initialHoldType?: string;
    initialPositionId?: string;
    initialTitle?: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({
        hold_type: initialHoldType ?? holdTypeOptions[0]?.value ?? 'protest',
        election_position_id: initialPositionId ?? '',
        title: initialTitle ?? '',
        summary: '',
        authority_reference: defaultAuthorityReference,
    });

    useEffect(() => {
        if (open) {
            form.setData({
                hold_type:
                    initialHoldType ?? holdTypeOptions[0]?.value ?? 'protest',
                election_position_id: initialPositionId ?? '',
                title: initialTitle ?? '',
                summary: '',
                authority_reference: defaultAuthorityReference,
            });
            form.clearErrors();
        }
    }, [
        open,
        initialHoldType,
        initialPositionId,
        initialTitle,
        defaultAuthorityReference,
    ]);

    const errors = form.errors as Record<string, string | undefined>;

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(storeCertificationHold.url(electionId), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90svh] overflow-y-auto overscroll-contain">
                <DialogHeader>
                    <DialogTitle>Record certification hold</DialogTitle>
                    <DialogDescription>
                        Hold certification for an unresolved seat-boundary tie,
                        election protest, or pending recount until COMELEC
                        adjudication is recorded (GATE-01).
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSubmit} noValidate className="space-y-4">
                    {errors.hold ? (
                        <Alert variant="destructive" role="alert">
                            <AlertDescription>{errors.hold}</AlertDescription>
                        </Alert>
                    ) : null}

                    <div className="space-y-2">
                        <Label htmlFor="hold_type">Hold type</Label>
                        <NativeSelect
                            id="hold_type"
                            name="hold_type"
                            className="h-11 lg:h-9"
                            value={form.data.hold_type}
                            onChange={(event) =>
                                form.setData('hold_type', event.target.value)
                            }
                            aria-invalid={Boolean(errors.hold_type)}
                        >
                            {holdTypeOptions.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </NativeSelect>
                        {errors.hold_type ? (
                            <p
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {errors.hold_type}
                            </p>
                        ) : null}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="hold_position_id">
                            Affected position{' '}
                            {form.data.hold_type === 'unresolved_tie'
                                ? '(required for tie holds)'
                                : '(optional)'}
                        </Label>
                        <NativeSelect
                            id="hold_position_id"
                            name="election_position_id"
                            className="h-11 lg:h-9"
                            value={form.data.election_position_id}
                            onChange={(event) =>
                                form.setData(
                                    'election_position_id',
                                    event.target.value,
                                )
                            }
                            aria-invalid={Boolean(errors.election_position_id)}
                        >
                            <option value="">Election-wide hold</option>
                            {positionOptions.map((position) => (
                                <option key={position.id} value={position.id}>
                                    {position.title} ({position.seatCount}{' '}
                                    {position.seatCount === 1
                                        ? 'seat'
                                        : 'seats'}
                                    )
                                </option>
                            ))}
                        </NativeSelect>
                        {errors.election_position_id ? (
                            <p
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {errors.election_position_id}
                            </p>
                        ) : null}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="hold_title">Hold docket title</Label>
                        <Input
                            id="hold_title"
                            name="title"
                            className="h-11 lg:h-9"
                            placeholder="e.g., President seat-boundary tie docket…"
                            value={form.data.title}
                            onChange={(event) =>
                                form.setData('title', event.target.value)
                            }
                            aria-invalid={Boolean(errors.title)}
                        />
                        {errors.title ? (
                            <p
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {errors.title}
                            </p>
                        ) : null}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="hold_authority_reference">
                            Docket / authority reference
                        </Label>
                        <Input
                            id="hold_authority_reference"
                            name="authority_reference"
                            className="h-11 lg:h-9"
                            spellCheck={false}
                            placeholder="e.g., SYN-COMELEC-HOLD-2027-01…"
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
                        <Label htmlFor="hold_summary">
                            Basis for certification hold
                        </Label>
                        <Textarea
                            id="hold_summary"
                            name="summary"
                            rows={3}
                            placeholder="Record the tie counts, protest summary, or recount basis without disclosing individual voter choices…"
                            value={form.data.summary}
                            onChange={(event) =>
                                form.setData('summary', event.target.value)
                            }
                            aria-invalid={Boolean(errors.summary)}
                        />
                        {errors.summary ? (
                            <p
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {errors.summary}
                            </p>
                        ) : null}
                    </div>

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
                            type="submit"
                            className="min-h-11 lg:min-h-9"
                            disabled={form.processing}
                        >
                            {form.processing ? (
                                <Loader2
                                    className="size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : null}
                            Record hold
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function ResolveCertificationHoldDialog({
    electionId,
    hold,
    onClose,
}: {
    electionId: string;
    hold: ElectionCertificationHoldDetail | null;
    onClose: () => void;
}) {
    const form = useForm({
        adjudication_authority_reference: '',
        adjudication_disposition: '',
    });

    useEffect(() => {
        if (hold !== null) {
            form.setData({
                adjudication_authority_reference: '',
                adjudication_disposition: '',
            });
            form.clearErrors();
        }
    }, [hold]);

    const errors = form.errors as Record<string, string | undefined>;

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (hold === null) {
            return;
        }

        form.post(
            resolveCertificationHold.url({
                election: electionId,
                hold: hold.id,
            }),
            {
                preserveScroll: true,
                onSuccess: () => onClose(),
            },
        );
    }

    return (
        <Dialog
            open={hold !== null}
            onOpenChange={(next) => {
                if (!next) {
                    onClose();
                }
            }}
        >
            <DialogContent className="max-h-[90svh] overflow-y-auto overscroll-contain">
                <DialogHeader>
                    <DialogTitle>Record COMELEC adjudication</DialogTitle>
                    <DialogDescription>
                        {hold !== null
                            ? `Resolve hold “${hold.title}” (${hold.authorityReference}). Once resolved, this adjudication record becomes immutable.`
                            : 'Record external COMELEC adjudication.'}
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSubmit} noValidate className="space-y-4">
                    {errors.hold ? (
                        <Alert variant="destructive" role="alert">
                            <AlertDescription>{errors.hold}</AlertDescription>
                        </Alert>
                    ) : null}

                    <div className="space-y-2">
                        <Label htmlFor="resolve_adjudication_ref">
                            Adjudication authority reference
                        </Label>
                        <Input
                            id="resolve_adjudication_ref"
                            name="adjudication_authority_reference"
                            className="h-11 lg:h-9"
                            spellCheck={false}
                            placeholder="e.g., SYN-COMELEC-ADJ-2027-01…"
                            value={form.data.adjudication_authority_reference}
                            onChange={(event) =>
                                form.setData(
                                    'adjudication_authority_reference',
                                    event.target.value,
                                )
                            }
                            aria-invalid={Boolean(
                                errors.adjudication_authority_reference,
                            )}
                        />
                        {errors.adjudication_authority_reference ? (
                            <p
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {errors.adjudication_authority_reference}
                            </p>
                        ) : null}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="resolve_adjudication_disposition">
                            External adjudication disposition
                        </Label>
                        <Textarea
                            id="resolve_adjudication_disposition"
                            name="adjudication_disposition"
                            rows={4}
                            placeholder="Summarize the external COMELEC tie-break, recount, or protest ruling under GATE-01…"
                            value={form.data.adjudication_disposition}
                            onChange={(event) =>
                                form.setData(
                                    'adjudication_disposition',
                                    event.target.value,
                                )
                            }
                            aria-invalid={Boolean(
                                errors.adjudication_disposition,
                            )}
                        />
                        {errors.adjudication_disposition ? (
                            <p
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {errors.adjudication_disposition}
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
                            className="min-h-11 lg:min-h-9"
                            disabled={form.processing}
                        >
                            {form.processing ? (
                                <Loader2
                                    className="size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : null}
                            Resolve hold
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function SupersedeCertifiedResultDialog({
    electionId,
    targetResult,
    open,
    onOpenChange,
}: {
    electionId: string;
    targetResult: CertifiedElectionResultDetail;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({
        authority_reference: '',
        supersession_authority_reference: '',
        supersession_reason: '',
        certification_notes: '',
        idempotency_key: generateClientIdempotencyKey('cert-supersede'),
    });

    useEffect(() => {
        if (open) {
            form.setData({
                authority_reference: '',
                supersession_authority_reference: '',
                supersession_reason: '',
                certification_notes: '',
                idempotency_key: generateClientIdempotencyKey('cert-supersede'),
            });
            form.clearErrors();
        }
    }, [open, targetResult.id]);

    const errors = form.errors as Record<string, string | undefined>;

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(
            supersedeCertifiedResult.url({
                election: electionId,
                certifiedResult: targetResult.id,
            }),
            {
                preserveScroll: true,
                onSuccess: () => onOpenChange(false),
            },
        );
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90svh] overflow-y-auto overscroll-contain">
                <DialogHeader>
                    <DialogTitle>
                        Supersede certified result v{targetResult.versionNumber}
                    </DialogTitle>
                    <DialogDescription>
                        Issue a new immutable certified result v
                        {targetResult.versionNumber + 1} linked to v
                        {targetResult.versionNumber}. Version{' '}
                        {targetResult.versionNumber} remains preserved verbatim
                        with its original SHA-256 hash and frozen figures.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSubmit} noValidate className="space-y-4">
                    {errors.supersession || errors.idempotency_key ? (
                        <Alert variant="destructive" role="alert">
                            <AlertDescription>
                                {errors.supersession ?? errors.idempotency_key}
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    <div className="space-y-2">
                        <Label htmlFor="supersede_authority_ref">
                            New certification authority reference
                        </Label>
                        <Input
                            id="supersede_authority_ref"
                            name="authority_reference"
                            className="h-11 lg:h-9"
                            spellCheck={false}
                            placeholder="e.g., SYN-COMELEC-CERT-2027-V2…"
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
                        <Label htmlFor="supersede_order_ref">
                            Supersession authority / order reference
                        </Label>
                        <Input
                            id="supersede_order_ref"
                            name="supersession_authority_reference"
                            className="h-11 lg:h-9"
                            spellCheck={false}
                            placeholder="e.g., SYN-COMELEC-ORDER-2027-02…"
                            value={form.data.supersession_authority_reference}
                            onChange={(event) =>
                                form.setData(
                                    'supersession_authority_reference',
                                    event.target.value,
                                )
                            }
                            aria-invalid={Boolean(
                                errors.supersession_authority_reference,
                            )}
                        />
                        {errors.supersession_authority_reference ? (
                            <p
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {errors.supersession_authority_reference}
                            </p>
                        ) : null}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="supersede_reason">
                            Reason for supersession
                        </Label>
                        <Textarea
                            id="supersede_reason"
                            name="supersession_reason"
                            rows={3}
                            placeholder="Explain the post-adjudication correction, amended frozen roll denominator, or recount order…"
                            value={form.data.supersession_reason}
                            onChange={(event) =>
                                form.setData(
                                    'supersession_reason',
                                    event.target.value,
                                )
                            }
                            aria-invalid={Boolean(errors.supersession_reason)}
                        />
                        {errors.supersession_reason ? (
                            <p
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {errors.supersession_reason}
                            </p>
                        ) : null}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="supersede_notes">
                            Certification notes (optional)
                        </Label>
                        <Textarea
                            id="supersede_notes"
                            name="certification_notes"
                            rows={2}
                            placeholder="Optional official canvass notes for the new certified version…"
                            value={form.data.certification_notes}
                            onChange={(event) =>
                                form.setData(
                                    'certification_notes',
                                    event.target.value,
                                )
                            }
                            aria-invalid={Boolean(errors.certification_notes)}
                        />
                        {errors.certification_notes ? (
                            <p
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {errors.certification_notes}
                            </p>
                        ) : null}
                    </div>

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
                            type="submit"
                            className="min-h-11 lg:min-h-9"
                            disabled={form.processing}
                        >
                            {form.processing ? (
                                <Loader2
                                    className="size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : null}
                            Confirm superseding result v
                            {targetResult.versionNumber + 1}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
