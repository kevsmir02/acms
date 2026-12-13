import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { type FormEvent, useEffect } from 'react';
import {
    MemberCombobox,
    type MemberComboboxOption,
} from '@/components/member-combobox';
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
import { returnToDraft } from '@/routes/staff/elections';
import {
    replace as replaceCandidate,
    withdraw as withdrawCandidate,
} from '@/routes/staff/elections/candidates';
import {
    deactivate as deactivatePosition,
    update as updatePosition,
} from '@/routes/staff/elections/positions';
import type {
    ElectionCandidateDetail,
    ElectionPositionDetail,
} from '@/types/election';

export function ReturnToDraftDialog({
    electionId,
    defaultAuthorityReference,
    open,
    onOpenChange,
}: {
    electionId: string;
    defaultAuthorityReference: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({
        authority_reference: defaultAuthorityReference,
        change_reason: '',
    });

    useEffect(() => {
        if (open) {
            form.setData({
                authority_reference: defaultAuthorityReference,
                change_reason: '',
            });
            form.clearErrors();
        }
    }, [open, defaultAuthorityReference]);

    const errors = form.errors as Record<string, string | undefined>;

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(returnToDraft.url(electionId), {
            preserveScroll: true,
            onSuccess: () => {
                onOpenChange(false);
            },
        });
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Return election to draft</DialogTitle>
                    <DialogDescription>
                        Reopen this prepared election for authorized setup or
                        slate revisions. Live voting remains disabled.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSubmit} noValidate className="space-y-4">
                    {errors.election ? (
                        <Alert variant="destructive" role="alert">
                            <AlertDescription>
                                {errors.election}
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    <div className="space-y-2">
                        <Label htmlFor="return_authority_reference">
                            Authority reference
                        </Label>
                        <Input
                            id="return_authority_reference"
                            name="authority_reference"
                            className="h-11 lg:h-9"
                            spellCheck={false}
                            placeholder="e.g., SYN-COMELEC-AMEND-2027-02…"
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
                        <Label htmlFor="return_change_reason">
                            Reason for reopening setup
                        </Label>
                        <Textarea
                            id="return_change_reason"
                            name="change_reason"
                            rows={3}
                            placeholder="Explain the authorized basis for returning this election to draft…"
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
                            Return to draft
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function EditPositionDialog({
    electionId,
    position,
    open,
    onOpenChange,
}: {
    electionId: string;
    position: ElectionPositionDetail | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({
        title: position?.title ?? '',
        seat_count: String(position?.seatCount ?? 1),
        sort_order: String(position?.sortOrder ?? 0),
        authority_reference: position?.authorityReference ?? '',
        change_reason: '',
    });

    useEffect(() => {
        if (open && position) {
            form.setData({
                title: position.title,
                seat_count: String(position.seatCount),
                sort_order: String(position.sortOrder),
                authority_reference: position.authorityReference,
                change_reason: '',
            });
            form.clearErrors();
        }
    }, [open, position]);

    const errors = form.errors as Record<string, string | undefined>;

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!position) {
            return;
        }
        form.patch(
            updatePosition.url({
                election: electionId,
                position: position.id,
            }),
            {
                preserveScroll: true,
                onSuccess: () => {
                    onOpenChange(false);
                },
            },
        );
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Edit approved position</DialogTitle>
                    <DialogDescription>
                        Update the position title, seat count, or display order
                        with an explicit authority reference and change reason.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSubmit} noValidate className="space-y-4">
                    {errors.position || errors.election ? (
                        <Alert variant="destructive" role="alert">
                            <AlertDescription>
                                {errors.position ?? errors.election}
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    <div className="space-y-2">
                        <Label htmlFor="edit_position_title">
                            Position title
                        </Label>
                        <Input
                            id="edit_position_title"
                            name="title"
                            className="h-11 lg:h-9"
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

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="edit_position_seat_count">
                                Approved seats
                            </Label>
                            <Input
                                id="edit_position_seat_count"
                                name="seat_count"
                                type="number"
                                min={1}
                                max={100}
                                className="h-11 tabular-nums lg:h-9"
                                value={form.data.seat_count}
                                onChange={(event) =>
                                    form.setData(
                                        'seat_count',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(errors.seat_count)}
                            />
                            {errors.seat_count ? (
                                <p
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {errors.seat_count}
                                </p>
                            ) : null}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="edit_position_sort_order">
                                Display order
                            </Label>
                            <Input
                                id="edit_position_sort_order"
                                name="sort_order"
                                type="number"
                                min={0}
                                className="h-11 tabular-nums lg:h-9"
                                value={form.data.sort_order}
                                onChange={(event) =>
                                    form.setData(
                                        'sort_order',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(errors.sort_order)}
                            />
                            {errors.sort_order ? (
                                <p
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {errors.sort_order}
                                </p>
                            ) : null}
                        </div>
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="edit_position_authority_reference">
                            Authority reference
                        </Label>
                        <Input
                            id="edit_position_authority_reference"
                            name="authority_reference"
                            className="h-11 lg:h-9"
                            spellCheck={false}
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
                        <Label htmlFor="edit_position_change_reason">
                            Change reason
                        </Label>
                        <Textarea
                            id="edit_position_change_reason"
                            name="change_reason"
                            rows={3}
                            placeholder="Explain the authorized basis for updating this position…"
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
                            Save position changes
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function DeactivatePositionDialog({
    electionId,
    position,
    defaultAuthorityReference,
    open,
    onOpenChange,
}: {
    electionId: string;
    position: ElectionPositionDetail | null;
    defaultAuthorityReference: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({
        authority_reference: defaultAuthorityReference,
        change_reason: '',
    });

    useEffect(() => {
        if (open) {
            form.setData({
                authority_reference: defaultAuthorityReference,
                change_reason: '',
            });
            form.clearErrors();
        }
    }, [open, defaultAuthorityReference]);

    const errors = form.errors as Record<string, string | undefined>;

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!position) {
            return;
        }
        form.post(
            deactivatePosition.url({
                election: electionId,
                position: position.id,
            }),
            {
                preserveScroll: true,
                onSuccess: () => {
                    onOpenChange(false);
                },
            },
        );
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        Deactivate position: {position?.title}
                    </DialogTitle>
                    <DialogDescription>
                        Deactivating preserves history in the audit trail. All
                        active candidates on this position must be withdrawn
                        first.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSubmit} noValidate className="space-y-4">
                    {errors.position || errors.election ? (
                        <Alert variant="destructive" role="alert">
                            <AlertDescription>
                                {errors.position ?? errors.election}
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    <div className="space-y-2">
                        <Label htmlFor="deactivate_position_authority_reference">
                            Authority reference
                        </Label>
                        <Input
                            id="deactivate_position_authority_reference"
                            name="authority_reference"
                            className="h-11 lg:h-9"
                            spellCheck={false}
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
                        <Label htmlFor="deactivate_position_change_reason">
                            Reason for deactivation
                        </Label>
                        <Textarea
                            id="deactivate_position_change_reason"
                            name="change_reason"
                            rows={3}
                            placeholder="Explain the authorized basis for removing this position…"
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
                            onClick={() => onOpenChange(false)}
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
                            Deactivate position
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function ReplaceCandidateDialog({
    electionId,
    candidate,
    memberOptions,
    open,
    onOpenChange,
}: {
    electionId: string;
    candidate: ElectionCandidateDetail | null;
    memberOptions: MemberComboboxOption[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({
        member_id: '',
        display_name: '',
        candidate_code: '',
        approval_source: '',
        authority_reference: '',
        change_reason: '',
    });

    useEffect(() => {
        if (open) {
            form.setData({
                member_id: '',
                display_name: '',
                candidate_code: '',
                approval_source: candidate?.approvalSource ?? '',
                authority_reference: '',
                change_reason: '',
            });
            form.clearErrors();
        }
    }, [open, candidate]);

    const errors = form.errors as Record<string, string | undefined>;

    function handleMemberSelect(memberId: string) {
        form.setData('member_id', memberId);
        if (memberId !== '' && form.data.display_name.trim() === '') {
            const matched = memberOptions.find(
                (option) => option.id === memberId,
            );
            if (matched) {
                form.setData('display_name', matched.fullName);
            }
        }
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!candidate) {
            return;
        }
        form.post(
            replaceCandidate.url({
                election: electionId,
                candidate: candidate.id,
            }),
            {
                preserveScroll: true,
                onSuccess: () => {
                    onOpenChange(false);
                },
            },
        );
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        Replace candidate: {candidate?.displayName}
                    </DialogTitle>
                    <DialogDescription>
                        Supersede this active candidate on{' '}
                        <strong>{candidate?.positionTitle}</strong> with an
                        authorized replacement scoped to this election and
                        position.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSubmit} noValidate className="space-y-4">
                    {errors.candidate || errors.election ? (
                        <Alert variant="destructive" role="alert">
                            <AlertDescription>
                                {errors.candidate ?? errors.election}
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    {memberOptions.length > 0 ? (
                        <div className="space-y-2">
                            <Label htmlFor="replace_member_id">
                                Link ACMS member (optional)
                            </Label>
                            <MemberCombobox
                                id="replace_member_id"
                                options={memberOptions}
                                value={form.data.member_id}
                                onValueChange={handleMemberSelect}
                                allowClear
                                modal
                                placeholder="Select replacement member or leave unlinked…"
                                ariaInvalid={Boolean(errors.member_id)}
                            />
                            {errors.member_id ? (
                                <p
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {errors.member_id}
                                </p>
                            ) : null}
                        </div>
                    ) : null}

                    <div className="space-y-2">
                        <Label htmlFor="replace_display_name">
                            Replacement candidate display name
                        </Label>
                        <Input
                            id="replace_display_name"
                            name="display_name"
                            className="h-11 lg:h-9"
                            placeholder="e.g., Dr. Clara Mendoza…"
                            value={form.data.display_name}
                            onChange={(event) =>
                                form.setData('display_name', event.target.value)
                            }
                            aria-invalid={Boolean(errors.display_name)}
                        />
                        {errors.display_name ? (
                            <p
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {errors.display_name}
                            </p>
                        ) : null}
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="replace_candidate_code">
                                Candidate code (optional)
                            </Label>
                            <Input
                                id="replace_candidate_code"
                                name="candidate_code"
                                className="h-11 lg:h-9"
                                spellCheck={false}
                                placeholder="e.g., SYN-SUB-01…"
                                value={form.data.candidate_code}
                                onChange={(event) =>
                                    form.setData(
                                        'candidate_code',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(errors.candidate_code)}
                            />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="replace_approval_source">
                                Approval source
                            </Label>
                            <Input
                                id="replace_approval_source"
                                name="approval_source"
                                className="h-11 lg:h-9"
                                placeholder="e.g., Synthetic COMELEC Order…"
                                value={form.data.approval_source}
                                onChange={(event) =>
                                    form.setData(
                                        'approval_source',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(errors.approval_source)}
                            />
                            {errors.approval_source ? (
                                <p
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {errors.approval_source}
                                </p>
                            ) : null}
                        </div>
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="replace_authority_reference">
                            Authority reference
                        </Label>
                        <Input
                            id="replace_authority_reference"
                            name="authority_reference"
                            className="h-11 lg:h-9"
                            spellCheck={false}
                            placeholder="e.g., SYN-COMELEC-SUB-2027-03…"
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
                        <Label htmlFor="replace_change_reason">
                            Authorized replacement rationale
                        </Label>
                        <Textarea
                            id="replace_change_reason"
                            name="change_reason"
                            rows={3}
                            placeholder="Describe the authorized substitution basis (minimum 10 characters)…"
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
                            Record replacement
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function WithdrawCandidateDialog({
    electionId,
    candidate,
    open,
    onOpenChange,
}: {
    electionId: string;
    candidate: ElectionCandidateDetail | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({
        authority_reference: '',
        change_reason: '',
    });

    useEffect(() => {
        if (open) {
            form.setData({
                authority_reference: '',
                change_reason: '',
            });
            form.clearErrors();
        }
    }, [open, candidate]);

    const errors = form.errors as Record<string, string | undefined>;

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!candidate) {
            return;
        }
        form.post(
            withdrawCandidate.url({
                election: electionId,
                candidate: candidate.id,
            }),
            {
                preserveScroll: true,
                onSuccess: () => {
                    onOpenChange(false);
                },
            },
        );
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        Withdraw candidate: {candidate?.displayName}
                    </DialogTitle>
                    <DialogDescription>
                        Mark this candidate as withdrawn from{' '}
                        <strong>{candidate?.positionTitle}</strong> and record
                        the authorizing reference in the audit trail.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSubmit} noValidate className="space-y-4">
                    {errors.candidate || errors.election ? (
                        <Alert variant="destructive" role="alert">
                            <AlertDescription>
                                {errors.candidate ?? errors.election}
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    <div className="space-y-2">
                        <Label htmlFor="withdraw_authority_reference">
                            Authority reference
                        </Label>
                        <Input
                            id="withdraw_authority_reference"
                            name="authority_reference"
                            className="h-11 lg:h-9"
                            spellCheck={false}
                            placeholder="e.g., SYN-COMELEC-WD-2027-04…"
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
                        <Label htmlFor="withdraw_change_reason">
                            Authorized withdrawal rationale
                        </Label>
                        <Textarea
                            id="withdraw_change_reason"
                            name="change_reason"
                            rows={3}
                            placeholder="Describe the authorized withdrawal notice (minimum 10 characters)…"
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
                            onClick={() => onOpenChange(false)}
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
                            Withdraw candidate
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
