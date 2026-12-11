import { Head, router, useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { ObligationList } from '@/components/obligation-list';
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
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { formatPhpCurrency } from '@/lib/money';
import {
    index as assessmentsIndex,
    store as storeDuesAssessment,
} from '@/routes/staff/finance/assessments';
import { store as storeHistoricalBalance } from '@/routes/staff/finance/balances';
import type { MembershipClassificationOption } from '@/types/classification';
import type {
    AssessmentMemberOption,
    BalanceDefinitionItem,
    FeeScheduleItem,
    ObligationItem,
    ProvenanceSourceOption,
} from '@/types/finance';

interface StaffFinanceAssessmentsPageProps {
    obligations: ObligationItem[];
    feeScheduleOptions: FeeScheduleItem[];
    balanceDefinitionOptions: BalanceDefinitionItem[];
    classificationOptions: MembershipClassificationOption[];
    memberOptions: AssessmentMemberOption[];
    provenanceSources: ProvenanceSourceOption[];
    filters: {
        status: string | null;
        kind: string | null;
        needsReview: boolean;
    };
}

interface DuesAssessmentFormData {
    fee_schedule_id: string;
    target_mode: 'individual' | 'batch' | 'cohort';
    member_id: string;
    member_ids: string[];
    membership_classification_id: string;
}

interface HistoricalBalanceFormData {
    member_id: string;
    balance_definition_id: string;
    amount_owed: string;
    covered_period_label: string;
    provenance_source: string;
    provenance_notes: string;
    assigned_at: string;
    assigned_date_unknown: boolean;
}

export default function StaffFinanceAssessmentsPage({
    obligations,
    feeScheduleOptions,
    balanceDefinitionOptions,
    classificationOptions,
    memberOptions,
    provenanceSources,
    filters,
}: StaffFinanceAssessmentsPageProps) {
    const assessmentForm = useForm<DuesAssessmentFormData>({
        fee_schedule_id: feeScheduleOptions[0]?.id ?? '',
        target_mode: 'individual',
        member_id: memberOptions[0]?.id ?? '',
        member_ids: [],
        membership_classification_id:
            feeScheduleOptions[0]?.membershipClassificationId ??
            classificationOptions[0]?.id ??
            '',
    });

    const balanceForm = useForm<HistoricalBalanceFormData>({
        member_id: memberOptions[0]?.id ?? '',
        balance_definition_id: balanceDefinitionOptions[0]?.id ?? '',
        amount_owed: '',
        covered_period_label: '',
        provenance_source: provenanceSources[0]?.value ?? 'paper_record',
        provenance_notes: '',
        assigned_at: '',
        assigned_date_unknown: false,
    });

    const selectedSchedule =
        feeScheduleOptions.find(
            (item) => item.id === assessmentForm.data.fee_schedule_id,
        ) ?? null;

    function handleScheduleChange(scheduleId: string) {
        const schedule = feeScheduleOptions.find(
            (item) => item.id === scheduleId,
        );
        assessmentForm.setData({
            ...assessmentForm.data,
            fee_schedule_id: scheduleId,
            membership_classification_id:
                schedule?.membershipClassificationId ??
                assessmentForm.data.membership_classification_id,
        });
    }

    function toggleBatchMember(memberId: string) {
        const exists = assessmentForm.data.member_ids.includes(memberId);
        const nextIds = exists
            ? assessmentForm.data.member_ids.filter((id) => id !== memberId)
            : [...assessmentForm.data.member_ids, memberId];
        assessmentForm.setData('member_ids', nextIds);
    }

    function handleAssessmentSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        assessmentForm.transform((data) => ({
            fee_schedule_id: data.fee_schedule_id,
            target_mode: data.target_mode,
            member_id:
                data.target_mode === 'individual' ? data.member_id : null,
            member_ids: data.target_mode === 'batch' ? data.member_ids : null,
            membership_classification_id:
                data.target_mode === 'cohort'
                    ? data.membership_classification_id || null
                    : null,
        }));
        assessmentForm.post(storeDuesAssessment.url(), {
            preserveScroll: true,
            onSuccess: () => {
                assessmentForm.setData('member_ids', []);
            },
        });
    }

    function handleBalanceSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        balanceForm.transform((data) => ({
            ...data,
            assigned_at: data.assigned_date_unknown ? null : data.assigned_at,
        }));
        balanceForm.post(storeHistoricalBalance.url(), {
            preserveScroll: true,
            onSuccess: () => {
                balanceForm.reset(
                    'amount_owed',
                    'covered_period_label',
                    'provenance_notes',
                    'assigned_at',
                    'assigned_date_unknown',
                );
                balanceForm.setData({
                    ...balanceForm.data,
                    amount_owed: '',
                    covered_period_label: '',
                    provenance_notes: '',
                    assigned_date_unknown: false,
                    assigned_at: '',
                });
            },
        });
    }

    function applyFilter(next: {
        status?: string | null;
        kind?: string | null;
        needsReview?: boolean;
    }) {
        const mergedStatus =
            next.status !== undefined ? next.status : filters.status;
        const mergedKind = next.kind !== undefined ? next.kind : filters.kind;
        const mergedNeedsReview =
            next.needsReview !== undefined
                ? next.needsReview
                : filters.needsReview;

        const query: Record<string, string> = {};
        if (mergedStatus) {
            query.status = mergedStatus;
        }
        if (mergedKind) {
            query.kind = mergedKind;
        }
        if (mergedNeedsReview) {
            query.needs_review = '1';
        }

        router.get(
            assessmentsIndex.url({ query }),
            {},
            { preserveScroll: true },
        );
    }

    const assessmentErrors = assessmentForm.errors as Record<
        string,
        string | undefined
    >;
    const balanceErrors = balanceForm.errors as Record<
        string,
        string | undefined
    >;

    return (
        <AppLayout title="Assessments & Balances">
            <Head title="Assessments & Balances" />

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">
                            Assign Dues Assessment
                        </CardTitle>
                        <CardDescription>
                            Assign an active fee schedule to an individual
                            member, a selected batch, or an active membership
                            classification cohort atomically with zero prefilled
                            paid state.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={handleAssessmentSubmit}
                            noValidate
                            className="space-y-4"
                        >
                            {Object.keys(assessmentErrors).length > 0 ? (
                                <Alert variant="destructive" role="alert">
                                    <AlertDescription>
                                        {assessmentErrors.assessment ??
                                            assessmentErrors.fee_schedule_id ??
                                            assessmentErrors.membership_classification_id ??
                                            assessmentErrors.member_id ??
                                            assessmentErrors.member_ids ??
                                            'Please review the assessment assignment fields.'}
                                    </AlertDescription>
                                </Alert>
                            ) : null}

                            <div className="space-y-1.5">
                                <Label htmlFor="assign_fee_schedule_id">
                                    Active fee schedule
                                </Label>
                                <NativeSelect
                                    id="assign_fee_schedule_id"
                                    value={assessmentForm.data.fee_schedule_id}
                                    onChange={(event) =>
                                        handleScheduleChange(event.target.value)
                                    }
                                    required
                                >
                                    {feeScheduleOptions.length === 0 ? (
                                        <option value="">
                                            No active fee schedules available
                                        </option>
                                    ) : null}
                                    {feeScheduleOptions.map((schedule) => (
                                        <option
                                            key={schedule.id}
                                            value={schedule.id}
                                        >
                                            {schedule.name} (
                                            {formatPhpCurrency(
                                                schedule.nominalTotal,
                                            )}
                                            )
                                            {schedule.fiscalYearLabel
                                                ? ` — ${schedule.fiscalYearLabel}`
                                                : ''}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>

                            {selectedSchedule ? (
                                <div className="rounded-md bg-muted/40 p-3 text-xs">
                                    <div className="font-medium text-foreground">
                                        Schedule Snapshot Preview:{' '}
                                        {formatPhpCurrency(
                                            selectedSchedule.nominalTotal,
                                        )}
                                    </div>
                                    <ul className="mt-1 space-y-0.5 text-muted-foreground">
                                        {selectedSchedule.components.map(
                                            (component) => (
                                                <li
                                                    key={component.id}
                                                    className="flex justify-between"
                                                >
                                                    <span>
                                                        {component.label}
                                                        {component.isExempt
                                                            ? ' (Exempt)'
                                                            : ''}
                                                    </span>
                                                    <span className="tabular-nums">
                                                        {formatPhpCurrency(
                                                            component.amount,
                                                        )}
                                                    </span>
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                </div>
                            ) : null}

                            <div className="space-y-1.5">
                                <Label htmlFor="assign_target_mode">
                                    Assignment scope
                                </Label>
                                <NativeSelect
                                    id="assign_target_mode"
                                    value={assessmentForm.data.target_mode}
                                    onChange={(event) =>
                                        assessmentForm.setData(
                                            'target_mode',
                                            event.target.value as
                                                | 'individual'
                                                | 'batch'
                                                | 'cohort',
                                        )
                                    }
                                >
                                    <option value="individual">
                                        Individual Member
                                    </option>
                                    <option value="batch">
                                        Selected Batch of Members
                                    </option>
                                    <option value="cohort">
                                        Active Classification Cohort
                                    </option>
                                </NativeSelect>
                            </div>

                            {assessmentForm.data.target_mode ===
                            'individual' ? (
                                <div className="space-y-1.5">
                                    <Label htmlFor="assign_member_id">
                                        Target member
                                    </Label>
                                    <NativeSelect
                                        id="assign_member_id"
                                        value={assessmentForm.data.member_id}
                                        onChange={(event) =>
                                            assessmentForm.setData(
                                                'member_id',
                                                event.target.value,
                                            )
                                        }
                                        required
                                    >
                                        {memberOptions.map((member) => (
                                            <option
                                                key={member.id}
                                                value={member.id}
                                            >
                                                {member.fullName} (
                                                {
                                                    member.membershipClassification
                                                }
                                                )
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </div>
                            ) : null}

                            {assessmentForm.data.target_mode === 'batch' ? (
                                <fieldset className="space-y-2">
                                    <legend className="text-sm font-medium">
                                        Select members for batch assignment
                                    </legend>
                                    <div className="max-h-44 space-y-1.5 overflow-y-auto rounded-md border p-2">
                                        {memberOptions.map((member) => (
                                            <label
                                                key={member.id}
                                                className="flex items-center gap-2 text-xs"
                                            >
                                                <input
                                                    type="checkbox"
                                                    checked={assessmentForm.data.member_ids.includes(
                                                        member.id,
                                                    )}
                                                    onChange={() =>
                                                        toggleBatchMember(
                                                            member.id,
                                                        )
                                                    }
                                                />
                                                <span>
                                                    {member.fullName} —{' '}
                                                    {
                                                        member.membershipClassification
                                                    }
                                                </span>
                                            </label>
                                        ))}
                                    </div>
                                </fieldset>
                            ) : null}

                            {assessmentForm.data.target_mode === 'cohort' ? (
                                <div className="space-y-1.5">
                                    <Label htmlFor="assign_classification_id">
                                        Active membership classification cohort
                                    </Label>
                                    <NativeSelect
                                        id="assign_classification_id"
                                        value={
                                            assessmentForm.data
                                                .membership_classification_id
                                        }
                                        onChange={(event) =>
                                            assessmentForm.setData(
                                                'membership_classification_id',
                                                event.target.value,
                                            )
                                        }
                                        required
                                    >
                                        {classificationOptions.map(
                                            (classification) => (
                                                <option
                                                    key={classification.id}
                                                    value={classification.id}
                                                >
                                                    {classification.name}
                                                </option>
                                            ),
                                        )}
                                    </NativeSelect>
                                </div>
                            ) : null}

                            <Button
                                type="submit"
                                disabled={assessmentForm.processing}
                            >
                                {assessmentForm.processing ? (
                                    <Loader2
                                        className="mr-1.5 size-4 animate-spin"
                                        aria-hidden="true"
                                    />
                                ) : null}
                                Assign dues assessment
                            </Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">
                            Encode Historical Balance
                        </CardTitle>
                        <CardDescription>
                            Record a per-member historical balance with exact
                            amount owed, covered period label, and paper/archive
                            provenance without inventing component splits.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={handleBalanceSubmit}
                            noValidate
                            className="space-y-4"
                        >
                            {Object.keys(balanceErrors).length > 0 ? (
                                <Alert variant="destructive" role="alert">
                                    <AlertDescription>
                                        {balanceErrors.amount_owed ??
                                            balanceErrors.assigned_at ??
                                            balanceErrors.balance_definition_id ??
                                            balanceErrors.covered_period_label ??
                                            balanceErrors.provenance_source ??
                                            'Please review the historical balance fields.'}
                                    </AlertDescription>
                                </Alert>
                            ) : null}

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="balance_member_id">
                                        Member
                                    </Label>
                                    <NativeSelect
                                        id="balance_member_id"
                                        value={balanceForm.data.member_id}
                                        onChange={(event) =>
                                            balanceForm.setData(
                                                'member_id',
                                                event.target.value,
                                            )
                                        }
                                        required
                                    >
                                        {memberOptions.map((member) => (
                                            <option
                                                key={member.id}
                                                value={member.id}
                                            >
                                                {member.fullName}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="balance_definition_id">
                                        Balance definition
                                    </Label>
                                    <NativeSelect
                                        id="balance_definition_id"
                                        value={
                                            balanceForm.data
                                                .balance_definition_id
                                        }
                                        onChange={(event) =>
                                            balanceForm.setData(
                                                'balance_definition_id',
                                                event.target.value,
                                            )
                                        }
                                        required
                                    >
                                        {balanceDefinitionOptions.length ===
                                        0 ? (
                                            <option value="">
                                                No active balance definitions
                                            </option>
                                        ) : null}
                                        {balanceDefinitionOptions.map(
                                            (definition) => (
                                                <option
                                                    key={definition.id}
                                                    value={definition.id}
                                                >
                                                    {definition.title}
                                                </option>
                                            ),
                                        )}
                                    </NativeSelect>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="balance_amount_owed">
                                        Historical amount owed (PHP)
                                    </Label>
                                    <Input
                                        id="balance_amount_owed"
                                        placeholder="1500.00"
                                        value={balanceForm.data.amount_owed}
                                        onChange={(event) =>
                                            balanceForm.setData(
                                                'amount_owed',
                                                event.target.value,
                                            )
                                        }
                                        required
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="balance_covered_period">
                                        Covered period label
                                    </Label>
                                    <Input
                                        id="balance_covered_period"
                                        placeholder="Pre-2024 Paper Ledger"
                                        value={
                                            balanceForm.data
                                                .covered_period_label
                                        }
                                        onChange={(event) =>
                                            balanceForm.setData(
                                                'covered_period_label',
                                                event.target.value,
                                            )
                                        }
                                        required
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="balance_provenance_source">
                                        Provenance source
                                    </Label>
                                    <NativeSelect
                                        id="balance_provenance_source"
                                        value={
                                            balanceForm.data.provenance_source
                                        }
                                        onChange={(event) =>
                                            balanceForm.setData(
                                                'provenance_source',
                                                event.target.value,
                                            )
                                        }
                                        required
                                    >
                                        {provenanceSources.map((source) => (
                                            <option
                                                key={source.value}
                                                value={source.value}
                                            >
                                                {source.label}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="balance_assigned_at">
                                        Original assignment date/time
                                        (Asia/Manila)
                                    </Label>
                                    <Input
                                        id="balance_assigned_at"
                                        name="assigned_at"
                                        type="datetime-local"
                                        value={balanceForm.data.assigned_at}
                                        disabled={
                                            balanceForm.data
                                                .assigned_date_unknown
                                        }
                                        onChange={(event) =>
                                            balanceForm.setData(
                                                'assigned_at',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            balanceErrors.assigned_at,
                                        )}
                                        aria-describedby={
                                            balanceErrors.assigned_at
                                                ? 'balance_assigned_at-hint balance_assigned_at-error'
                                                : 'balance_assigned_at-hint'
                                        }
                                    />
                                    <p
                                        id="balance_assigned_at-hint"
                                        className="text-xs text-muted-foreground"
                                    >
                                        Enter the historical assignment date and
                                        time in Asia/Manila, or mark unknown
                                        below.
                                    </p>
                                    {balanceErrors.assigned_at ? (
                                        <p
                                            id="balance_assigned_at-error"
                                            className="text-xs text-destructive"
                                        >
                                            {balanceErrors.assigned_at}
                                        </p>
                                    ) : null}
                                </div>
                            </div>

                            <label className="flex items-center gap-2 text-xs text-foreground">
                                <input
                                    type="checkbox"
                                    checked={
                                        balanceForm.data.assigned_date_unknown
                                    }
                                    onChange={(event) =>
                                        balanceForm.setData({
                                            ...balanceForm.data,
                                            assigned_date_unknown:
                                                event.target.checked,
                                            assigned_at: '',
                                        })
                                    }
                                />
                                Original assignment date unknown (never
                                fabricate timestamp)
                            </label>

                            <div className="space-y-1.5">
                                <Label htmlFor="balance_provenance_notes">
                                    Provenance reference notes (optional)
                                </Label>
                                <Textarea
                                    id="balance_provenance_notes"
                                    value={balanceForm.data.provenance_notes}
                                    onChange={(event) =>
                                        balanceForm.setData(
                                            'provenance_notes',
                                            event.target.value,
                                        )
                                    }
                                    rows={2}
                                />
                            </div>

                            <Button
                                type="submit"
                                disabled={balanceForm.processing}
                            >
                                {balanceForm.processing ? (
                                    <Loader2
                                        className="mr-1.5 size-4 animate-spin"
                                        aria-hidden="true"
                                    />
                                ) : null}
                                Record historical balance
                            </Button>
                        </form>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <CardTitle className="text-lg">
                                Obligations Register
                            </CardTitle>
                            <CardDescription>
                                Authoritative Amount owed records with immutable
                                original snapshots, Q17 review flags, and
                                attributable revision history.
                            </CardDescription>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant={
                                    filters.needsReview ? 'default' : 'outline'
                                }
                                onClick={() =>
                                    applyFilter({
                                        needsReview: !filters.needsReview,
                                    })
                                }
                            >
                                {filters.needsReview
                                    ? 'Showing Needs Review Only'
                                    : 'Filter: Needs Review'}
                            </Button>
                            <NativeSelect
                                aria-label="Filter by status"
                                value={filters.status ?? ''}
                                onChange={(event) =>
                                    applyFilter({
                                        status: event.target.value || null,
                                    })
                                }
                            >
                                <option value="">All statuses</option>
                                <option value="active">Active</option>
                                <option value="voided">Voided</option>
                            </NativeSelect>
                            <NativeSelect
                                aria-label="Filter by obligation kind"
                                value={filters.kind ?? ''}
                                onChange={(event) =>
                                    applyFilter({
                                        kind: event.target.value || null,
                                    })
                                }
                            >
                                <option value="">All kinds</option>
                                <option value="annual_dues">Annual Dues</option>
                                <option value="new_member">New Member</option>
                                <option value="special_assessment">
                                    Special Assessment
                                </option>
                                <option value="historical_balance">
                                    Historical Balance
                                </option>
                            </NativeSelect>
                        </div>
                    </div>
                </CardHeader>
                <CardContent>
                    <ObligationList
                        obligations={obligations}
                        canManage={true}
                        showMemberLink={true}
                        emptyMessage="No obligations match the current filter."
                    />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
