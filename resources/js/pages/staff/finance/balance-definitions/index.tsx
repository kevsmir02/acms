import { Head, useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import FinanceSetupNav from '@/components/finance-setup-nav';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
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
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import {
    deactivate,
    store,
    update,
} from '@/routes/staff/finance/balance-definitions';
import type { BalanceDefinitionItem } from '@/types/finance';

interface StaffBalanceDefinitionsPageProps {
    balanceDefinitions: BalanceDefinitionItem[];
}

interface EditBalanceDefinitionFormProps {
    balanceDefinition: BalanceDefinitionItem;
    onCancel: () => void;
    onSaved: () => void;
}

function EditBalanceDefinitionForm({
    balanceDefinition,
    onCancel,
    onSaved,
}: EditBalanceDefinitionFormProps) {
    const form = useForm({
        title: balanceDefinition.title,
        description: balanceDefinition.description ?? '',
    });

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.patch(update.url(balanceDefinition.id), {
            preserveScroll: true,
            onSuccess: () => {
                onSaved();
            },
        });
    }

    return (
        <Card>
            <CardHeader>
                <CardTitle className="text-lg">
                    Edit Balance Definition: {balanceDefinition.title}
                </CardTitle>
                <CardDescription>
                    Update the category title or description. Existing encoded
                    member historical balances remain intact.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form onSubmit={handleSubmit} noValidate className="space-y-4">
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
                                role="alert"
                                className="text-sm text-destructive"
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
                            rows={2}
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
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {form.errors.description}
                            </p>
                        ) : null}
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? (
                                <Loader2
                                    className="mr-1.5 size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : null}
                            Save changes
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onCancel}
                            disabled={form.processing}
                        >
                            Cancel
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}

export default function StaffBalanceDefinitionsPage({
    balanceDefinitions,
}: StaffBalanceDefinitionsPageProps) {
    const [editingId, setEditingId] = useState<string | null>(null);
    const [confirmingDeactivateId, setConfirmingDeactivateId] = useState<
        string | null
    >(null);

    const createForm = useForm({
        title: '',
        description: '',
    });

    const deactivateForm = useForm({});

    const editingDefinition =
        editingId !== null
            ? (balanceDefinitions.find((item) => item.id === editingId) ?? null)
            : null;

    function handleCreateSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        createForm.post(store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                createForm.reset();
            },
        });
    }

    function handleConfirmDeactivate(definitionId: string) {
        deactivateForm.post(deactivate.url(definitionId), {
            preserveScroll: true,
            onSuccess: () => {
                setConfirmingDeactivateId(null);
            },
        });
    }

    return (
        <AppLayout title="Balance Definitions">
            <Head title="Balance Definitions" />

            <FinanceSetupNav />

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Add Balance Definition
                    </CardTitle>
                    <CardDescription>
                        Create a reusable historical balance category for
                        encoding per-member paper or legacy arrears.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form
                        onSubmit={handleCreateSubmit}
                        noValidate
                        className="space-y-4"
                    >
                        {createForm.hasErrors ? (
                            <Alert variant="destructive" role="alert">
                                <AlertDescription>
                                    Please review and correct the highlighted
                                    fields before adding the balance definition.
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="new_balance_definition_title">
                                    New balance definition title
                                </Label>
                                <Input
                                    id="new_balance_definition_title"
                                    name="title"
                                    type="text"
                                    placeholder="e.g. Pre-2024 Unpaid Annual Dues"
                                    value={createForm.data.title}
                                    onChange={(event) =>
                                        createForm.setData(
                                            'title',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        createForm.errors.title,
                                    )}
                                    aria-describedby={
                                        createForm.errors.title
                                            ? 'new_balance_definition_title-error'
                                            : undefined
                                    }
                                />
                                {createForm.errors.title ? (
                                    <p
                                        id="new_balance_definition_title-error"
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {createForm.errors.title}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="new_balance_definition_description">
                                    Description (optional)
                                </Label>
                                <Input
                                    id="new_balance_definition_description"
                                    name="description"
                                    type="text"
                                    placeholder="Short summary of when to use this balance category"
                                    value={createForm.data.description}
                                    onChange={(event) =>
                                        createForm.setData(
                                            'description',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        createForm.errors.description,
                                    )}
                                    aria-describedby={
                                        createForm.errors.description
                                            ? 'new_balance_definition_description-error'
                                            : undefined
                                    }
                                />
                                {createForm.errors.description ? (
                                    <p
                                        id="new_balance_definition_description-error"
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {createForm.errors.description}
                                    </p>
                                ) : null}
                            </div>
                        </div>

                        <div>
                            <Button
                                type="submit"
                                disabled={createForm.processing}
                            >
                                {createForm.processing ? (
                                    <Loader2
                                        className="mr-1.5 size-4 animate-spin"
                                        aria-hidden="true"
                                    />
                                ) : null}
                                Add balance definition
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>

            {editingDefinition ? (
                <EditBalanceDefinitionForm
                    key={editingDefinition.id}
                    balanceDefinition={editingDefinition}
                    onCancel={() => setEditingId(null)}
                    onSaved={() => setEditingId(null)}
                />
            ) : null}

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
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
                        <div
                            role="status"
                            className="rounded-lg border border-dashed px-6 py-10 text-center"
                        >
                            <h2 className="text-base font-semibold text-foreground">
                                No balance definitions recorded
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Add a Balance definition above to start the
                                historical balance catalogue.
                            </p>
                        </div>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead scope="col">Title</TableHead>
                                    <TableHead scope="col">Status</TableHead>
                                    <TableHead scope="col">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {balanceDefinitions.map((definition) => {
                                    const isConfirmingDeactivate =
                                        confirmingDeactivateId ===
                                        definition.id;

                                    return (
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
                                                <Badge
                                                    variant={
                                                        definition.isActive
                                                            ? 'secondary'
                                                            : 'outline'
                                                    }
                                                >
                                                    {definition.isActive
                                                        ? 'Active'
                                                        : 'Inactive'}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="align-top whitespace-normal">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() => {
                                                            setConfirmingDeactivateId(
                                                                null,
                                                            );
                                                            setEditingId(
                                                                definition.id,
                                                            );
                                                        }}
                                                    >
                                                        Edit
                                                    </Button>

                                                    {definition.isActive ? (
                                                        isConfirmingDeactivate ? (
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                <Button
                                                                    type="button"
                                                                    variant="destructive"
                                                                    size="sm"
                                                                    disabled={
                                                                        deactivateForm.processing
                                                                    }
                                                                    onClick={() =>
                                                                        handleConfirmDeactivate(
                                                                            definition.id,
                                                                        )
                                                                    }
                                                                >
                                                                    {deactivateForm.processing ? (
                                                                        <Loader2
                                                                            className="mr-1.5 size-4 animate-spin"
                                                                            aria-hidden="true"
                                                                        />
                                                                    ) : null}
                                                                    Confirm
                                                                    deactivate
                                                                </Button>
                                                                <Button
                                                                    type="button"
                                                                    variant="outline"
                                                                    size="sm"
                                                                    disabled={
                                                                        deactivateForm.processing
                                                                    }
                                                                    onClick={() =>
                                                                        setConfirmingDeactivateId(
                                                                            null,
                                                                        )
                                                                    }
                                                                >
                                                                    Cancel
                                                                </Button>
                                                            </div>
                                                        ) : (
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() => {
                                                                    setEditingId(
                                                                        null,
                                                                    );
                                                                    setConfirmingDeactivateId(
                                                                        definition.id,
                                                                    );
                                                                }}
                                                            >
                                                                Deactivate
                                                            </Button>
                                                        )
                                                    ) : (
                                                        <span className="text-xs text-muted-foreground">
                                                            Inactive
                                                        </span>
                                                    )}
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    )}
                </CardContent>
            </Card>
        </AppLayout>
    );
}
