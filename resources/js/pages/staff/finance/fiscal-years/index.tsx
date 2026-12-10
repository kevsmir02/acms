import { Head, useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import type { FormEvent } from 'react';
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
import AppLayout from '@/layouts/app-layout';
import { store } from '@/routes/staff/finance/fiscal-years';
import type { FiscalYearItem } from '@/types/finance';

interface StaffFiscalYearsPageProps {
    fiscalYears: FiscalYearItem[];
}

export default function StaffFiscalYearsPage({
    fiscalYears,
}: StaffFiscalYearsPageProps) {
    const createForm = useForm({
        label: '',
        starts_on: '',
        ends_on: '',
    });

    function handleStartDateChange(value: string) {
        createForm.setData('starts_on', value);

        const match = /^(\d{4})-06-01$/.exec(value);

        if (match !== null) {
            const startYear = Number.parseInt(match[1], 10);
            const endYear = startYear + 1;

            if (createForm.data.ends_on === '') {
                createForm.setData('ends_on', `${endYear}-05-31`);
            }

            if (createForm.data.label.trim() === '') {
                createForm.setData('label', `FY ${startYear}-${endYear}`);
            }
        }
    }

    function handleCreateSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        createForm.post(store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                createForm.reset();
            },
        });
    }

    return (
        <AppLayout title="Fiscal Years">
            <Head title="Fiscal Years" />

            <FinanceSetupNav />

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">Add Fiscal Year</CardTitle>
                    <CardDescription>
                        Define an ACMS Fiscal year spanning June 1 through May
                        31 of the following calendar year.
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
                                    fiscal year fields.
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div className="space-y-2">
                                <Label htmlFor="fiscal_year_label">
                                    Fiscal year label
                                </Label>
                                <Input
                                    id="fiscal_year_label"
                                    name="label"
                                    type="text"
                                    placeholder="e.g. FY 2026-2027"
                                    value={createForm.data.label}
                                    onChange={(event) =>
                                        createForm.setData(
                                            'label',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        createForm.errors.label,
                                    )}
                                    aria-describedby={
                                        createForm.errors.label
                                            ? 'fiscal_year_label-error'
                                            : undefined
                                    }
                                />
                                {createForm.errors.label ? (
                                    <p
                                        id="fiscal_year_label-error"
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {createForm.errors.label}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="fiscal_year_starts_on">
                                    Start date (June 1)
                                </Label>
                                <Input
                                    id="fiscal_year_starts_on"
                                    name="starts_on"
                                    type="date"
                                    value={createForm.data.starts_on}
                                    onChange={(event) =>
                                        handleStartDateChange(
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        createForm.errors.starts_on,
                                    )}
                                    aria-describedby={
                                        createForm.errors.starts_on
                                            ? 'fiscal_year_starts_on-error'
                                            : undefined
                                    }
                                />
                                {createForm.errors.starts_on ? (
                                    <p
                                        id="fiscal_year_starts_on-error"
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {createForm.errors.starts_on}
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
                                    value={createForm.data.ends_on}
                                    onChange={(event) =>
                                        createForm.setData(
                                            'ends_on',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        createForm.errors.ends_on,
                                    )}
                                    aria-describedby={
                                        createForm.errors.ends_on
                                            ? 'fiscal_year_ends_on-error'
                                            : undefined
                                    }
                                />
                                {createForm.errors.ends_on ? (
                                    <p
                                        id="fiscal_year_ends_on-error"
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {createForm.errors.ends_on}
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
                                Add fiscal year
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Fiscal Year Catalogue
                    </CardTitle>
                    <CardDescription>
                        Each Fiscal year defines a unique June 1 through May 31
                        society dues period.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {fiscalYears.length === 0 ? (
                        <div
                            role="status"
                            className="rounded-lg border border-dashed px-6 py-10 text-center"
                        >
                            <h2 className="text-base font-semibold text-foreground">
                                No fiscal years recorded
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Add a June 1 to May 31 Fiscal year above to link
                                annual fee schedules and dues assessments.
                            </p>
                        </div>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead scope="col">Label</TableHead>
                                    <TableHead scope="col">
                                        Start Date
                                    </TableHead>
                                    <TableHead scope="col">End Date</TableHead>
                                    <TableHead scope="col">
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
                                        <TableCell>
                                            {fiscalYear.startsOn}
                                        </TableCell>
                                        <TableCell>
                                            {fiscalYear.endsOn}
                                        </TableCell>
                                        <TableCell>
                                            {fiscalYear.feeScheduleCount}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </CardContent>
            </Card>
        </AppLayout>
    );
}
