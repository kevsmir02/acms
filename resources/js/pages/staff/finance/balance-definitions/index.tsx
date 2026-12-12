import { Head, useForm } from '@inertiajs/react';
import { Loader2, Plus } from 'lucide-react';
import { type FormEvent, useRef, useState } from 'react';
import FinanceSetupNav from '@/components/finance-setup-nav';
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
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { focusFirstError } from '@/lib/form-errors';
import {
    deactivate,
    store,
    update,
} from '@/routes/staff/finance/balance-definitions';
import type { BalanceDefinitionItem } from '@/types/finance';

interface StaffBalanceDefinitionsPageProps {
    balanceDefinitions: BalanceDefinitionItem[];
}

const BALANCE_DEFINITION_FIELD_ORDER = ['title', 'description'] as const;

interface CreateBalanceDefinitionDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

function CreateBalanceDefinitionDialog({
    open,
    onOpenChange,
}: CreateBalanceDefinitionDialogProps) {
    const formRef = useRef<HTMLFormElement | null>(null);
    const form = useForm({
        title: '',
        description: '',
    });

    const { confirmDiscard, bypassNextNavigation } = useUnsavedChangesGuard(
        open && form.isDirty && !form.processing,
        'Discard this unsaved balance definition?',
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
                    BALANCE_DEFINITION_FIELD_ORDER,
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
                    <DialogTitle>Add Balance Definition</DialogTitle>
                    <DialogDescription>
                        Create a reusable historical balance category for
                        encoding per-member paper or legacy arrears.
                    </DialogDescription>
                </DialogHeader>

                <form
                    ref={formRef}
                    onSubmit={handleSubmit}
                    noValidate
                    className="space-y-4"
                >
                    {form.hasErrors ? (
                        <Alert variant="destructive" role="alert">
                            <AlertDescription>
                                Please review and correct the highlighted fields
                                before adding the balance definition.
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    <div className="space-y-2">
                        <Label htmlFor="new_balance_definition_title">
                            New balance definition title
                        </Label>
                        <Input
                            id="new_balance_definition_title"
                            name="title"
                            type="text"
                            placeholder="e.g. Pre-2024 Unpaid Annual Dues"
                            value={form.data.title}
                            onChange={(event) =>
                                form.setData('title', event.target.value)
                            }
                            aria-invalid={Boolean(form.errors.title)}
                            aria-describedby={
                                form.errors.title
                                    ? 'new_balance_definition_title-error'
                                    : undefined
                            }
                            autoFocus
                        />
                        {form.errors.title ? (
                            <p
                                id="new_balance_definition_title-error"
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {form.errors.title}
                            </p>
                        ) : null}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="new_balance_definition_description">
                            Description (optional)
                        </Label>
                        <Textarea
                            id="new_balance_definition_description"
                            name="description"
                            rows={3}
                            placeholder="Short summary of when to use this balance category"
                            value={form.data.description}
                            onChange={(event) =>
                                form.setData('description', event.target.value)
                            }
                            aria-invalid={Boolean(form.errors.description)}
                            aria-describedby={
                                form.errors.description
                                    ? 'new_balance_definition_description-error'
                                    : undefined
                            }
                        />
                        {form.errors.description ? (
                            <p
                                id="new_balance_definition_description-error"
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
                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? (
                                <Loader2
                                    className="mr-1.5 size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : null}
                            Add balance definition
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

interface EditBalanceDefinitionDialogProps {
    balanceDefinition: BalanceDefinitionItem;
    onClose: () => void;
}

function EditBalanceDefinitionDialog({
    balanceDefinition,
    onClose,
}: EditBalanceDefinitionDialogProps) {
    const formRef = useRef<HTMLFormElement | null>(null);
    const form = useForm({
        title: balanceDefinition.title,
        description: balanceDefinition.description ?? '',
    });

    const { confirmDiscard, bypassNextNavigation } = useUnsavedChangesGuard(
        form.isDirty && !form.processing,
        'Discard unsaved changes to this balance definition?',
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
        form.patch(update.url(balanceDefinition.id), {
            preserveScroll: true,
            onSuccess: () => {
                onClose();
            },
            onError: (errors) => {
                focusFirstError(
                    BALANCE_DEFINITION_FIELD_ORDER,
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
                        Edit Balance Definition: {balanceDefinition.title}
                    </DialogTitle>
                    <DialogDescription>
                        Update the category title or description. Existing
                        encoded member historical balances remain intact.
                    </DialogDescription>
                </DialogHeader>

                <form
                    ref={formRef}
                    onSubmit={handleSubmit}
                    noValidate
                    className="space-y-4"
                >
                    {form.hasErrors ? (
                        <Alert variant="destructive" role="alert">
                            <AlertDescription>
                                Please review and correct the highlighted
                                balance definition fields.
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    <div className="space-y-2">
                        <Label htmlFor="edit_balance_definition_title">
                            Balance definition title
                        </Label>
                        <Input
                            id="edit_balance_definition_title"
                            name="title"
                            type="text"
                            value={form.data.title}
                            onChange={(event) =>
                                form.setData('title', event.target.value)
                            }
                            aria-invalid={Boolean(form.errors.title)}
                            aria-describedby={
                                form.errors.title
                                    ? 'edit_balance_definition_title-error'
                                    : undefined
                            }
                            autoFocus
                        />
                        {form.errors.title ? (
                            <p
                                id="edit_balance_definition_title-error"
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {form.errors.title}
                            </p>
                        ) : null}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="edit_balance_definition_description">
                            Description
                        </Label>
                        <Textarea
                            id="edit_balance_definition_description"
                            name="description"
                            rows={3}
                            value={form.data.description}
                            onChange={(event) =>
                                form.setData('description', event.target.value)
                            }
                            aria-invalid={Boolean(form.errors.description)}
                            aria-describedby={
                                form.errors.description
                                    ? 'edit_balance_definition_description-error'
                                    : undefined
                            }
                        />
                        {form.errors.description ? (
                            <p
                                id="edit_balance_definition_description-error"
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
                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? (
                                <Loader2
                                    className="mr-1.5 size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : null}
                            Save changes
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function StaffBalanceDefinitionsPage({
    balanceDefinitions,
}: StaffBalanceDefinitionsPageProps) {
    const isDesktopOrPrint = useIsDesktopOrPrint(640);
    const [createDialogOpen, setCreateDialogOpen] = useState(false);
    const [editingId, setEditingId] = useState<string | null>(null);
    const [deactivatingId, setDeactivatingId] = useState<string | null>(null);

    const deactivateForm = useForm({});

    const editingDefinition =
        editingId !== null
            ? (balanceDefinitions.find((item) => item.id === editingId) ?? null)
            : null;
    const deactivatingDefinition =
        deactivatingId !== null
            ? (balanceDefinitions.find((item) => item.id === deactivatingId) ??
              null)
            : null;

    function handleConfirmDeactivate() {
        if (!deactivatingDefinition) {
            return;
        }

        deactivateForm.post(deactivate.url(deactivatingDefinition.id), {
            preserveScroll: true,
            onSuccess: () => {
                setDeactivatingId(null);
            },
        });
    }

    function renderActions(definition: BalanceDefinitionItem) {
        return (
            <div className="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    aria-label={`Edit ${definition.title}`}
                    onClick={() => setEditingId(definition.id)}
                >
                    Edit
                </Button>

                {definition.isActive ? (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        aria-label={`Deactivate ${definition.title}`}
                        className="border-destructive/40 text-destructive hover:bg-destructive/10 hover:text-destructive"
                        onClick={() => setDeactivatingId(definition.id)}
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
            title="Balance Definitions"
            description="Maintain reusable categories for encoding per-member paper or legacy historical balances."
            width="standard"
            actions={
                <Button
                    type="button"
                    size="sm"
                    onClick={() => setCreateDialogOpen(true)}
                >
                    <Plus aria-hidden="true" className="size-4" />
                    Add balance definition
                </Button>
            }
        >
            <Head title="Balance Definitions" />

            <FinanceSetupNav />

            <Card>
                <CardHeader>
                    <CardTitle as="h2" className="text-base">
                        Balance Definition Catalogue
                    </CardTitle>
                    <CardDescription>
                        Active definitions are available when encoding new
                        historical balances. Deactivating a definition is
                        non-destructive and preserves existing member records.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {balanceDefinitions.length === 0 ? (
                        <div className="rounded-lg border border-dashed px-6 py-10 text-center">
                            <h3 className="text-base font-semibold text-foreground">
                                No balance definitions recorded
                            </h3>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Add a Balance definition to start the historical
                                balance catalogue.
                            </p>
                        </div>
                    ) : isDesktopOrPrint ? (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead scope="col">Title</TableHead>
                                    <TableHead scope="col">Status</TableHead>
                                    <TableHead scope="col">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {balanceDefinitions.map((definition) => (
                                    <TableRow key={definition.id}>
                                        <TableCell className="align-top whitespace-normal">
                                            <div className="font-medium text-foreground">
                                                {definition.title}
                                            </div>
                                            <div className="mt-0.5 text-xs text-muted-foreground">
                                                {definition.description ??
                                                    'No description'}
                                            </div>
                                        </TableCell>
                                        <TableCell className="align-top">
                                            <StatusBadge
                                                role={
                                                    definition.isActive
                                                        ? 'success'
                                                        : 'neutral'
                                                }
                                            >
                                                {definition.isActive
                                                    ? 'Active'
                                                    : 'Inactive'}
                                            </StatusBadge>
                                        </TableCell>
                                        <TableCell className="align-top whitespace-normal">
                                            {renderActions(definition)}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    ) : (
                        <div className="space-y-3">
                            {balanceDefinitions.map((definition) => (
                                <article
                                    key={definition.id}
                                    className="space-y-3 rounded-lg border border-border bg-card p-3.5"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div className="min-w-0 space-y-0.5">
                                            <p className="font-medium text-foreground">
                                                {definition.title}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {definition.description ??
                                                    'No description'}
                                            </p>
                                        </div>
                                        <StatusBadge
                                            role={
                                                definition.isActive
                                                    ? 'success'
                                                    : 'neutral'
                                            }
                                        >
                                            {definition.isActive
                                                ? 'Active'
                                                : 'Inactive'}
                                        </StatusBadge>
                                    </div>
                                    <div className="border-t border-border/70 pt-2.5">
                                        {renderActions(definition)}
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                </CardContent>
            </Card>

            <CreateBalanceDefinitionDialog
                open={createDialogOpen}
                onOpenChange={setCreateDialogOpen}
            />

            {editingDefinition ? (
                <EditBalanceDefinitionDialog
                    key={editingDefinition.id}
                    balanceDefinition={editingDefinition}
                    onClose={() => setEditingId(null)}
                />
            ) : null}

            <AlertDialog
                open={deactivatingDefinition !== null}
                onOpenChange={(open) => {
                    if (!open && !deactivateForm.processing) {
                        setDeactivatingId(null);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Deactivate balance definition?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {deactivatingDefinition ? (
                                <>
                                    Deactivating{' '}
                                    <span className="font-medium text-foreground">
                                        {deactivatingDefinition.title}
                                    </span>{' '}
                                    removes it from new historical balance
                                    selectors. Previously encoded member
                                    balances remain unchanged.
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
                            disabled={deactivateForm.processing}
                            onClick={handleConfirmDeactivate}
                        >
                            {deactivateForm.processing ? (
                                <Loader2
                                    className="mr-1.5 size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : null}
                            Confirm deactivate
                        </Button>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </StaffWorkspaceLayout>
    );
}
