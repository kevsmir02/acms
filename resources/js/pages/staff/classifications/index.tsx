import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Plus, Tag } from 'lucide-react';
import { type FormEvent, useRef, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import {
    AlertDialog,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useIsDesktopOrPrint } from '@/hooks/use-is-desktop-or-print';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import { formatManilaDateTime } from '@/lib/format';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { focusFirstError } from '@/lib/form-errors';
import { deactivate, store, update } from '@/routes/staff/classifications';
import { index as staffRosterIndex } from '@/routes/staff/members';
import type { MembershipClassificationItem } from '@/types/classification';

interface StaffClassificationsPageProps {
    classifications: MembershipClassificationItem[];
}

const CLASSIFICATION_FIELD_ORDER = ['name', 'description'] as const;

interface CreateClassificationDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

function CreateClassificationDialog({
    open,
    onOpenChange,
}: CreateClassificationDialogProps) {
    const formRef = useRef<HTMLFormElement | null>(null);
    const form = useForm({
        name: '',
        description: '',
    });

    const { confirmDiscard, bypassNextNavigation } = useUnsavedChangesGuard(
        open && form.isDirty && !form.processing,
        'Discard this unsaved classification?',
    );

    function handleOpenChange(nextOpen: boolean) {
        if (!nextOpen && !confirmDiscard()) {
            return;
        }

        if (!nextOpen) {
            form.reset();
            form.clearErrors();
        }

        onOpenChange(nextOpen);
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        bypassNextNavigation();
        form.post(store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                form.clearErrors();
                onOpenChange(false);
            },
            onError: (errors) => {
                focusFirstError(
                    CLASSIFICATION_FIELD_ORDER,
                    errors,
                    formRef.current,
                );
            },
        });
    }

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Add Classification</DialogTitle>
                    <DialogDescription>
                        Create a new active Membership classification for future
                        enrolments and fee schedules.
                    </DialogDescription>
                </DialogHeader>

                <form
                    ref={formRef}
                    onSubmit={handleSubmit}
                    noValidate
                    className="space-y-4"
                >
                    {form.hasErrors ? (
                        <Alert variant="danger" showIcon>
                            <AlertDescription>
                                Please review and correct the highlighted fields
                                before adding the classification.
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    <div className="space-y-2">
                        <Label htmlFor="new_classification_name">
                            New classification name
                        </Label>
                        <Input
                            id="new_classification_name"
                            name="name"
                            type="text"
                            placeholder="e.g. Emeritus Member"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            aria-invalid={Boolean(form.errors.name)}
                            aria-describedby={
                                form.errors.name
                                    ? 'new_classification_name-error'
                                    : undefined
                            }
                            autoFocus
                        />
                        {form.errors.name ? (
                            <p
                                id="new_classification_name-error"
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {form.errors.name}
                            </p>
                        ) : null}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="new_classification_description">
                            Description (optional)
                        </Label>
                        <Textarea
                            id="new_classification_description"
                            name="description"
                            rows={3}
                            placeholder="Short summary of eligibility or purpose"
                            value={form.data.description}
                            onChange={(event) =>
                                form.setData('description', event.target.value)
                            }
                            aria-invalid={Boolean(form.errors.description)}
                            aria-describedby={
                                form.errors.description
                                    ? 'new_classification_description-error'
                                    : undefined
                            }
                        />
                        {form.errors.description ? (
                            <p
                                id="new_classification_description-error"
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {form.errors.description}
                            </p>
                        ) : null}
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => handleOpenChange(false)}
                            disabled={form.processing}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" loading={form.processing}>
                            Add classification
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

interface EditClassificationDialogProps {
    classification: MembershipClassificationItem;
    onClose: () => void;
}

function EditClassificationDialog({
    classification,
    onClose,
}: EditClassificationDialogProps) {
    const formRef = useRef<HTMLFormElement | null>(null);
    const form = useForm({
        name: classification.name,
        description: classification.description ?? '',
    });

    const { confirmDiscard, bypassNextNavigation } = useUnsavedChangesGuard(
        form.isDirty && !form.processing,
        'Discard unsaved changes to this classification?',
    );

    function handleOpenChange(nextOpen: boolean) {
        if (!nextOpen && !confirmDiscard()) {
            return;
        }

        if (!nextOpen) {
            onClose();
        }
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        bypassNextNavigation();
        form.patch(update.url(classification.id), {
            preserveScroll: true,
            onSuccess: () => {
                onClose();
            },
            onError: (errors) => {
                focusFirstError(
                    CLASSIFICATION_FIELD_ORDER,
                    errors,
                    formRef.current,
                );
            },
        });
    }

    return (
        <Dialog open onOpenChange={handleOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        Edit Classification: {classification.name}
                    </DialogTitle>
                    <DialogDescription>
                        Update the classification label or description.
                        Historical classification records on existing members
                        remain unchanged.
                    </DialogDescription>
                </DialogHeader>

                <form
                    ref={formRef}
                    onSubmit={handleSubmit}
                    noValidate
                    className="space-y-4"
                >
                    {form.hasErrors ? (
                        <Alert variant="danger" showIcon>
                            <AlertDescription>
                                Please review and correct the highlighted
                                classification fields.
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    <div className="space-y-2">
                        <Label htmlFor="edit_classification_name">
                            Classification name
                        </Label>
                        <Input
                            id="edit_classification_name"
                            name="name"
                            type="text"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            aria-invalid={Boolean(form.errors.name)}
                            aria-describedby={
                                form.errors.name
                                    ? 'edit_classification_name-error'
                                    : undefined
                            }
                            autoFocus
                        />
                        {form.errors.name ? (
                            <p
                                id="edit_classification_name-error"
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {form.errors.name}
                            </p>
                        ) : null}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="edit_classification_description">
                            Description
                        </Label>
                        <Textarea
                            id="edit_classification_description"
                            name="description"
                            rows={3}
                            value={form.data.description}
                            onChange={(event) =>
                                form.setData('description', event.target.value)
                            }
                            aria-invalid={Boolean(form.errors.description)}
                            aria-describedby={
                                form.errors.description
                                    ? 'edit_classification_description-error'
                                    : undefined
                            }
                        />
                        {form.errors.description ? (
                            <p
                                id="edit_classification_description-error"
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {form.errors.description}
                            </p>
                        ) : null}
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => handleOpenChange(false)}
                            disabled={form.processing}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" loading={form.processing}>
                            Save changes
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function StaffClassificationsPage({
    classifications,
}: StaffClassificationsPageProps) {
    const page = usePage();
    const { auth } = page.props;
    const canBrowseRoster = auth.account?.canBrowseRoster ?? false;
    const isDesktopOrPrint = useIsDesktopOrPrint(768);
    const pageErrors = page.props.errors as Record<string, string | undefined>;
    const [createDialogOpen, setCreateDialogOpen] = useState(false);
    const [editingId, setEditingId] = useState<string | null>(null);
    const [deactivatingId, setDeactivatingId] = useState<string | null>(null);

    const deactivateForm = useForm({});

    const editingClassification =
        editingId !== null
            ? (classifications.find((item) => item.id === editingId) ?? null)
            : null;
    const deactivatingClassification =
        deactivatingId !== null
            ? (classifications.find((item) => item.id === deactivatingId) ??
              null)
            : null;

    const classificationError =
        (deactivateForm.errors as Record<string, string | undefined>)
            .classification ?? pageErrors.classification;

    function handleConfirmDeactivate() {
        if (!deactivatingClassification) {
            return;
        }

        deactivateForm.post(deactivate.url(deactivatingClassification.id), {
            preserveScroll: true,
            onSuccess: () => {
                setDeactivatingId(null);
            },
        });
    }

    function renderMemberCount(classification: MembershipClassificationItem) {
        if (!canBrowseRoster) {
            return (
                <span className="tabular-nums">
                    {classification.memberCount}
                </span>
            );
        }

        return (
            <Link
                href={staffRosterIndex.url({
                    query: { classification: classification.id },
                })}
                className="font-medium text-primary tabular-nums underline underline-offset-[3px] hover:text-primary-hover"
                aria-label={`View ${classification.memberCount} members in ${classification.name}`}
            >
                {classification.memberCount}
            </Link>
        );
    }

    function renderRowActions(classification: MembershipClassificationItem) {
        return (
            <div className="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    aria-label={`Edit ${classification.name}`}
                    onClick={() => setEditingId(classification.id)}
                >
                    Edit
                </Button>

                {classification.isDefault ? (
                    <span className="text-xs text-muted-foreground">
                        Default cannot be deactivated
                    </span>
                ) : classification.isActive ? (
                    <Button
                        type="button"
                        variant="destructive-outline"
                        size="sm"
                        aria-label={`Deactivate ${classification.name}`}
                        onClick={() => setDeactivatingId(classification.id)}
                    >
                        Deactivate
                    </Button>
                ) : (
                    <span className="text-xs text-muted-foreground">
                        Inactive
                    </span>
                )}
            </div>
        );
    }

    return (
        <StaffWorkspaceLayout
            title="Membership Classifications"
            description="Active classifications appear in new enrolment and fee schedule selectors while deactivated records stay preserved on historical members."
            width="standard"
            actions={
                <Button
                    type="button"
                    size="sm"
                    onClick={() => setCreateDialogOpen(true)}
                >
                    <Plus aria-hidden="true" className="size-4" />
                    Add classification
                </Button>
            }
        >
            <Head title="Membership Classifications" />

            {classificationError ? (
                <Alert variant="danger" showIcon>
                    <AlertDescription>{classificationError}</AlertDescription>
                </Alert>
            ) : null}

            <Card className="overflow-hidden">
                <CardHeader className="border-b border-border">
                    <CardTitle as="h2">Classification Catalogue</CardTitle>
                    <CardDescription>
                        Active classifications appear in new enrolment and fee
                        schedule selectors. Deactivated classifications remain
                        visible on existing and historical member records. The
                        active default classification cannot be deactivated.
                    </CardDescription>
                </CardHeader>
                <CardContent className="p-0">
                    {classifications.length === 0 ? (
                        <div role="status" className="p-4">
                            <EmptyState
                                variant="dashed"
                                icon={Tag}
                                title="No classifications recorded"
                                description="Add a Membership classification to start the catalogue."
                            />
                        </div>
                    ) : isDesktopOrPrint ? (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead scope="col">
                                        Classification
                                    </TableHead>
                                    <TableHead scope="col">Status</TableHead>
                                    <TableHead scope="col">Members</TableHead>
                                    <TableHead scope="col">Created</TableHead>
                                    <TableHead scope="col">
                                        Last Updated
                                    </TableHead>
                                    <TableHead scope="col">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {classifications.map((classification) => (
                                    <TableRow key={classification.id}>
                                        <TableCell className="align-top whitespace-normal">
                                            <div className="font-medium text-foreground">
                                                {classification.name}
                                            </div>
                                            <div className="mt-0.5 text-xs text-muted-foreground">
                                                {classification.description ??
                                                    'No description'}
                                            </div>
                                        </TableCell>
                                        <TableCell className="align-top">
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                <StatusBadge
                                                    role={
                                                        classification.isActive
                                                            ? 'success'
                                                            : 'neutral'
                                                    }
                                                >
                                                    {classification.isActive
                                                        ? 'Active'
                                                        : 'Inactive'}
                                                </StatusBadge>
                                                {classification.isDefault ? (
                                                    <Badge variant="secondary">
                                                        Default
                                                    </Badge>
                                                ) : null}
                                            </div>
                                        </TableCell>
                                        <TableCell className="align-top">
                                            {renderMemberCount(classification)}
                                        </TableCell>
                                        <TableCell className="align-top text-xs whitespace-normal text-muted-foreground tabular-nums">
                                            <div>
                                                {classification.createdAt
                                                    ? formatManilaDateTime(
                                                          classification.createdAt,
                                                      )
                                                    : '—'}
                                            </div>
                                            {classification.legacySourceCreatedAt ? (
                                                <div className="mt-0.5 text-[11px]">
                                                    Legacy:{' '}
                                                    {
                                                        classification.legacySourceCreatedAt
                                                    }
                                                </div>
                                            ) : null}
                                        </TableCell>
                                        <TableCell className="align-top text-xs whitespace-normal text-muted-foreground tabular-nums">
                                            <div>
                                                {classification.updatedAt
                                                    ? formatManilaDateTime(
                                                          classification.updatedAt,
                                                      )
                                                    : '—'}
                                            </div>
                                            {classification.legacySourceUpdatedAt ? (
                                                <div className="mt-0.5 text-[11px]">
                                                    Legacy:{' '}
                                                    {
                                                        classification.legacySourceUpdatedAt
                                                    }
                                                </div>
                                            ) : null}
                                        </TableCell>
                                        <TableCell className="align-top whitespace-normal">
                                            {renderRowActions(classification)}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    ) : (
                        <div className="space-y-3">
                            {classifications.map((classification) => (
                                <article
                                    key={classification.id}
                                    className="space-y-3 rounded-lg border border-border bg-card p-3.5"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div className="min-w-0 space-y-0.5">
                                            <p className="font-medium text-foreground">
                                                {classification.name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {classification.description ??
                                                    'No description'}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <StatusBadge
                                                role={
                                                    classification.isActive
                                                        ? 'success'
                                                        : 'neutral'
                                                }
                                            >
                                                {classification.isActive
                                                    ? 'Active'
                                                    : 'Inactive'}
                                            </StatusBadge>
                                            {classification.isDefault ? (
                                                <Badge variant="secondary">
                                                    Default
                                                </Badge>
                                            ) : null}
                                        </div>
                                    </div>

                                    <div className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                                        <span>Assigned members</span>
                                        <span className="text-sm font-medium text-foreground">
                                            {renderMemberCount(classification)}
                                        </span>
                                    </div>

                                    <div className="border-t border-border/70 pt-2.5">
                                        {renderRowActions(classification)}
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                </CardContent>
            </Card>

            <CreateClassificationDialog
                open={createDialogOpen}
                onOpenChange={setCreateDialogOpen}
            />

            {editingClassification ? (
                <EditClassificationDialog
                    key={editingClassification.id}
                    classification={editingClassification}
                    onClose={() => setEditingId(null)}
                />
            ) : null}

            <AlertDialog
                open={deactivatingClassification !== null}
                onOpenChange={(open) => {
                    if (!open && !deactivateForm.processing) {
                        setDeactivatingId(null);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Deactivate classification?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {deactivatingClassification ? (
                                <>
                                    Deactivating{' '}
                                    <span className="font-medium text-foreground">
                                        {deactivatingClassification.name}
                                    </span>{' '}
                                    removes it from new enrolments and new fee
                                    schedules.{' '}
                                    <span className="tabular-nums">
                                        {deactivatingClassification.memberCount}
                                    </span>{' '}
                                    {deactivatingClassification.memberCount ===
                                    1
                                        ? 'member currently holds'
                                        : 'members currently hold'}{' '}
                                    this classification; existing and historical
                                    member records stay intact.
                                </>
                            ) : null}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={deactivateForm.processing}
                            onClick={() => setDeactivatingId(null)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            loading={deactivateForm.processing}
                            onClick={handleConfirmDeactivate}
                        >
                            Confirm deactivate
                        </Button>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </StaffWorkspaceLayout>
    );
}
