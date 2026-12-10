import { Head, useForm, usePage } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { type FormEvent, useState } from 'react';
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
import { deactivate, store, update } from '@/routes/staff/classifications';
import type { MembershipClassificationItem } from '@/types/classification';

interface StaffClassificationsPageProps {
    classifications: MembershipClassificationItem[];
}

interface EditClassificationFormProps {
    classification: MembershipClassificationItem;
    onCancel: () => void;
    onSaved: () => void;
}

function EditClassificationForm({
    classification,
    onCancel,
    onSaved,
}: EditClassificationFormProps) {
    const form = useForm({
        name: classification.name,
        description: classification.description ?? '',
    });

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.patch(update.url(classification.id), {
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
                    Edit Classification: {classification.name}
                </CardTitle>
                <CardDescription>
                    Update the classification label or description. Historical
                    classification records on existing members remain unchanged.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form onSubmit={handleSubmit} noValidate className="space-y-4">
                    {form.hasErrors ? (
                        <Alert variant="destructive" role="alert">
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
                                role="alert"
                                className="text-sm text-destructive"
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
                            rows={2}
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

export default function StaffClassificationsPage({
    classifications,
}: StaffClassificationsPageProps) {
    const page = usePage();
    const pageErrors = page.props.errors as Record<string, string | undefined>;
    const [editingId, setEditingId] = useState<string | null>(null);
    const [confirmingDeactivateId, setConfirmingDeactivateId] = useState<
        string | null
    >(null);

    const createForm = useForm({
        name: '',
        description: '',
    });

    const deactivateForm = useForm({});

    const editingClassification =
        editingId !== null
            ? (classifications.find((item) => item.id === editingId) ?? null)
            : null;

    const classificationError =
        (deactivateForm.errors as Record<string, string | undefined>)
            .classification ?? pageErrors.classification;

    function handleCreateSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        createForm.post(store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                createForm.reset();
            },
        });
    }

    function handleConfirmDeactivate(classificationId: string) {
        deactivateForm.post(deactivate.url(classificationId), {
            preserveScroll: true,
            onSuccess: () => {
                setConfirmingDeactivateId(null);
            },
        });
    }

    return (
        <AppLayout title="Membership Classifications">
            <Head title="Membership Classifications" />

            {classificationError ? (
                <Alert variant="destructive" role="alert">
                    <AlertDescription>{classificationError}</AlertDescription>
                </Alert>
            ) : null}

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Add Classification
                    </CardTitle>
                    <CardDescription>
                        Create a new active Membership classification for future
                        enrolments and fee schedules.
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
                                    fields before adding the classification.
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="new_classification_name">
                                    New classification name
                                </Label>
                                <Input
                                    id="new_classification_name"
                                    name="name"
                                    type="text"
                                    placeholder="e.g. Emeritus Member"
                                    value={createForm.data.name}
                                    onChange={(event) =>
                                        createForm.setData(
                                            'name',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        createForm.errors.name,
                                    )}
                                    aria-describedby={
                                        createForm.errors.name
                                            ? 'new_classification_name-error'
                                            : undefined
                                    }
                                />
                                {createForm.errors.name ? (
                                    <p
                                        id="new_classification_name-error"
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {createForm.errors.name}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="new_classification_description">
                                    Description (optional)
                                </Label>
                                <Input
                                    id="new_classification_description"
                                    name="description"
                                    type="text"
                                    placeholder="Short summary of eligibility or purpose"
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
                                            ? 'new_classification_description-error'
                                            : undefined
                                    }
                                />
                                {createForm.errors.description ? (
                                    <p
                                        id="new_classification_description-error"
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
                                Add classification
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>

            {editingClassification ? (
                <EditClassificationForm
                    key={editingClassification.id}
                    classification={editingClassification}
                    onCancel={() => setEditingId(null)}
                    onSaved={() => setEditingId(null)}
                />
            ) : null}

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Classification Catalogue
                    </CardTitle>
                    <CardDescription>
                        Active classifications appear in new enrolment and fee
                        schedule selectors. Deactivated classifications remain
                        visible on existing and historical member records. The
                        active default classification cannot be deactivated.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {classifications.length === 0 ? (
                        <div
                            role="status"
                            className="rounded-lg border border-dashed px-6 py-10 text-center"
                        >
                            <h2 className="text-base font-semibold text-foreground">
                                No classifications recorded
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Add a Membership classification above to start
                                the catalogue.
                            </p>
                        </div>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead scope="col">
                                        Classification
                                    </TableHead>
                                    <TableHead scope="col">Status</TableHead>
                                    <TableHead scope="col">Members</TableHead>
                                    <TableHead scope="col">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {classifications.map((classification) => {
                                    const isConfirmingDeactivate =
                                        confirmingDeactivateId ===
                                        classification.id;

                                    return (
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
                                                    <Badge
                                                        variant={
                                                            classification.isActive
                                                                ? 'secondary'
                                                                : 'outline'
                                                        }
                                                    >
                                                        {classification.isActive
                                                            ? 'Active'
                                                            : 'Inactive'}
                                                    </Badge>
                                                    {classification.isDefault ? (
                                                        <Badge variant="default">
                                                            Default
                                                        </Badge>
                                                    ) : null}
                                                </div>
                                            </TableCell>
                                            <TableCell className="align-top">
                                                {classification.memberCount}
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
                                                                classification.id,
                                                            );
                                                        }}
                                                    >
                                                        Edit
                                                    </Button>

                                                    {classification.isDefault ? (
                                                        <span className="text-xs text-muted-foreground">
                                                            Default cannot be
                                                            deactivated
                                                        </span>
                                                    ) : classification.isActive ? (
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
                                                                            classification.id,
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
                                                                        classification.id,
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
