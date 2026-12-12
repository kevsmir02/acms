import { Head, useForm } from '@inertiajs/react';
import { Loader2, Plus, Sparkles } from 'lucide-react';
import { type FormEvent, useMemo, useRef, useState } from 'react';
import FinanceSetupNav from '@/components/finance-setup-nav';
import { Alert, AlertDescription } from '@/components/ui/alert';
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
import { useIsDesktopOrPrint } from '@/hooks/use-is-desktop-or-print';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { focusFirstError } from '@/lib/form-errors';
import { formatDateOnly } from '@/lib/format';
import { store } from '@/routes/staff/finance/fiscal-years';
import type { FiscalYearItem } from '@/types/finance';

interface StaffFiscalYearsPageProps {
    fiscalYears: FiscalYearItem[];
}

const FISCAL_YEAR_FIELD_ORDER = ['label', 'starts_on', 'ends_on'] as const;

function computeNextSequentialYear(fiscalYears: FiscalYearItem[]): {
    label: string;
    startsOn: string;
    endsOn: string;
} {
    let maxStartYear: number | null = null;

    for (const fy of fiscalYears) {
        const match = /^(\d{4})-/.exec(fy.startsOn);
        if (match !== null) {
            const year = Number.parseInt(match[1], 10);
            if (maxStartYear === null || year > maxStartYear) {
                maxStartYear = year;
            }
        }
    }

    const nextStartYear =
        maxStartYear !== null ? maxStartYear + 1 : new Date().getFullYear();
    const nextEndYear = nextStartYear + 1;

    return {
        label: `FY ${nextStartYear}-${nextEndYear}`,
        startsOn: `${nextStartYear}-06-01`,
        endsOn: `${nextEndYear}-05-31`,
    };
}

interface CreateFiscalYearDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    nextSuggestion: {
        label: string;
        startsOn: string;
        endsOn: string;
    };
}

function CreateFiscalYearDialog({
    open,
    onOpenChange,
    nextSuggestion,
}: CreateFiscalYearDialogProps) {
    const formRef = useRef<HTMLFormElement | null>(null);
    const form = useForm({
        label: '',
        starts_on: '',
        ends_on: '',
    });

    const { confirmDiscard, bypassNextNavigation } = useUnsavedChangesGuard(
        open && form.isDirty && !form.processing,
        'Discard this unsaved fiscal year?',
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

    function handleStartDateChange(value: string) {
        form.setData((previous) => {
            const match = /^(\d{4})-06-01$/.exec(value);

            if (match === null) {
                return { ...previous, starts_on: value };
            }

            const startYear = Number.parseInt(match[1], 10);
            const endYear = startYear + 1;

            return {
                starts_on: value,
                ends_on:
                    previous.ends_on === ''
                        ? `${endYear}-05-31`
                        : previous.ends_on,
                label:
                    previous.label.trim() === ''
                        ? `FY ${startYear}-${endYear}`
                        : previous.label,
            };
        });
    }

    function applyNextSuggestion() {
        form.setData({
            label: nextSuggestion.label,
            starts_on: nextSuggestion.startsOn,
            ends_on: nextSuggestion.endsOn,
        });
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
                    FISCAL_YEAR_FIELD_ORDER,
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
                    <DialogTitle>Add Fiscal Year</DialogTitle>
                    <DialogDescription>
                        Define an ACMS Fiscal year spanning June 1 through May
                        31 of the following calendar year.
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
                                Please review and correct the highlighted fiscal
                                year fields.
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border/70 bg-muted/30 px-3 py-2 text-xs">
                        <span className="text-muted-foreground">
                            Next sequential period:{' '}
                            <strong className="font-medium text-foreground">
                                {nextSuggestion.label}
                            </strong>
                        </span>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={applyNextSuggestion}
                        >
                            <Sparkles
                                aria-hidden="true"
                                className="mr-1.5 size-3.5"
                            />
                            Quick-fill {nextSuggestion.label}
                        </Button>
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="fiscal_year_label">
                            Fiscal year label
                        </Label>
                        <Input
                            id="fiscal_year_label"
                            name="label"
                            type="text"
                            placeholder={`e.g. ${nextSuggestion.label}`}
                            value={form.data.label}
                            onChange={(event) =>
                                form.setData('label', event.target.value)
                            }
                            aria-invalid={Boolean(form.errors.label)}
                            aria-describedby={
                                form.errors.label
                                    ? 'fiscal_year_label-error'
                                    : undefined
                            }
                            autoFocus
                        />
                        {form.errors.label ? (
                            <p
                                id="fiscal_year_label-error"
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {form.errors.label}
                            </p>
                        ) : null}
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="fiscal_year_starts_on">
                                Start date (June 1)
                            </Label>
                            <Input
                                id="fiscal_year_starts_on"
                                name="starts_on"
                                type="date"
                                value={form.data.starts_on}
                                onChange={(event) =>
                                    handleStartDateChange(event.target.value)
                                }
                                aria-invalid={Boolean(form.errors.starts_on)}
                                aria-describedby={
                                    form.errors.starts_on
                                        ? 'fiscal_year_starts_on-error'
                                        : undefined
                                }
                            />
                            {form.errors.starts_on ? (
                                <p
                                    id="fiscal_year_starts_on-error"
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {form.errors.starts_on}
                                </p>
                            ) : null}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="fiscal_year_ends_on">
                                End date (May 31)
                            </Label>
                            <Input
                                id="fiscal_year_ends_on"
                                name="ends_on"
                                type="date"
                                value={form.data.ends_on}
                                onChange={(event) =>
                                    form.setData('ends_on', event.target.value)
                                }
                                aria-invalid={Boolean(form.errors.ends_on)}
                                aria-describedby={
                                    form.errors.ends_on
                                        ? 'fiscal_year_ends_on-error'
                                        : undefined
                                }
                            />
                            {form.errors.ends_on ? (
                                <p
                                    id="fiscal_year_ends_on-error"
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {form.errors.ends_on}
                                </p>
                            ) : null}
                        </div>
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
                            Add fiscal year
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function StaffFiscalYearsPage({
    fiscalYears,
}: StaffFiscalYearsPageProps) {
    const isDesktopOrPrint = useIsDesktopOrPrint(640);
    const [createDialogOpen, setCreateDialogOpen] = useState(false);

    const nextSuggestion = useMemo(
        () => computeNextSequentialYear(fiscalYears),
        [fiscalYears],
    );

    return (
        <StaffWorkspaceLayout
            title="Fiscal Years"
            description="Define unique June 1 through May 31 ACMS fiscal years used by fee schedules and annual dues assessments."
            width="standard"
            actions={
                <Button
                    type="button"
                    size="sm"
                    onClick={() => setCreateDialogOpen(true)}
                >
                    <Plus aria-hidden="true" className="size-4" />
                    Add fiscal year
                </Button>
            }
        >
            <Head title="Fiscal Years" />

            <FinanceSetupNav />

            <Card>
                <CardHeader>
                    <CardTitle as="h2" className="text-base">
                        Fiscal Year Catalogue
                    </CardTitle>
                    <CardDescription>
                        Each Fiscal year defines a unique June 1 through May 31
                        society dues period.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {fiscalYears.length === 0 ? (
                        <div className="rounded-lg border border-dashed px-6 py-10 text-center">
                            <h3 className="text-base font-semibold text-foreground">
                                No fiscal years recorded
                            </h3>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Add a June 1 to May 31 Fiscal year to link
                                annual fee schedules and dues assessments.
                            </p>
                        </div>
                    ) : isDesktopOrPrint ? (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead scope="col">Label</TableHead>
                                    <TableHead scope="col">
                                        Start Date
                                    </TableHead>
                                    <TableHead scope="col">End Date</TableHead>
                                    <TableHead
                                        scope="col"
                                        className="text-right"
                                    >
                                        Fee Schedules
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {fiscalYears.map((fiscalYear) => (
                                    <TableRow key={fiscalYear.id}>
                                        <TableCell className="font-medium text-foreground">
                                            {fiscalYear.label}
                                        </TableCell>
                                        <TableCell
                                            title={fiscalYear.startsOn}
                                            className="tabular-nums"
                                        >
                                            {formatDateOnly(
                                                fiscalYear.startsOn,
                                            )}
                                        </TableCell>
                                        <TableCell
                                            title={fiscalYear.endsOn}
                                            className="tabular-nums"
                                        >
                                            {formatDateOnly(fiscalYear.endsOn)}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {fiscalYear.feeScheduleCount}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    ) : (
                        <div className="space-y-3">
                            {fiscalYears.map((fiscalYear) => (
                                <article
                                    key={fiscalYear.id}
                                    className="space-y-2 rounded-lg border border-border bg-card p-3.5"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <p className="font-medium text-foreground">
                                            {fiscalYear.label}
                                        </p>
                                        <span className="text-xs text-muted-foreground tabular-nums">
                                            {fiscalYear.feeScheduleCount}{' '}
                                            {fiscalYear.feeScheduleCount === 1
                                                ? 'schedule'
                                                : 'schedules'}
                                        </span>
                                    </div>
                                    <p className="text-xs text-muted-foreground tabular-nums">
                                        {formatDateOnly(fiscalYear.startsOn)} –{' '}
                                        {formatDateOnly(fiscalYear.endsOn)}
                                    </p>
                                </article>
                            ))}
                        </div>
                    )}
                </CardContent>
            </Card>

            <CreateFiscalYearDialog
                open={createDialogOpen}
                onOpenChange={setCreateDialogOpen}
                nextSuggestion={nextSuggestion}
            />
        </StaffWorkspaceLayout>
    );
}
