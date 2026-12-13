import { Head, Link, router, useForm, useHttp } from '@inertiajs/react';
import { ClipboardList, Loader2, Plus, Search } from 'lucide-react';
import { type FormEvent, useEffect, useMemo, useRef, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import {
    FilterToolbar,
    SearchFilterInput,
    filterControlClass,
} from '@/components/filter-toolbar';
import { MemberCombobox } from '@/components/member-combobox';
import { MetricStrip } from '@/components/metric-strip';
import { ObligationList } from '@/components/obligation-list';
import { PaginationBar } from '@/components/pagination-bar';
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
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { formatCurrencyNbsp } from '@/lib/format';
import { focusFirstError } from '@/lib/form-errors';
import {
    index as assessmentsIndex,
    preview as previewDuesAssessment,
    store as storeDuesAssessment,
} from '@/routes/staff/finance/assessments';
import { store as storeHistoricalBalance } from '@/routes/staff/finance/balances';
import type { MembershipClassificationOption } from '@/types/classification';
import type {
    AssessmentMemberOption,
    AssessmentRegisterSummary,
    BalanceDefinitionItem,
    DuesAssessmentPreview,
    FeeScheduleItem,
    ObligationItem,
    ProvenanceSourceOption,
} from '@/types/finance';
import type { PaginationMeta } from '@/types/member';

interface StaffFinanceAssessmentsPageProps {
    obligations: ObligationItem[];
    pagination: PaginationMeta;
    summary: AssessmentRegisterSummary;
    feeScheduleOptions: FeeScheduleItem[];
    balanceDefinitionOptions: BalanceDefinitionItem[];
    classificationOptions: MembershipClassificationOption[];
    memberOptions: AssessmentMemberOption[];
    provenanceSources: ProvenanceSourceOption[];
    filters: {
        search: string;
        status: string | null;
        kind: string | null;
        needsReview: boolean;
    };
    assignPrefill?: {
        feeScheduleId: string | null;
        targetMode: 'individual' | 'batch' | 'cohort' | null;
        openAssign: boolean;
    };
}

interface DuesAssessmentFormData {
    fee_schedule_id: string;
    target_mode: 'individual' | 'batch' | 'cohort';
    member_id: string;
    member_ids: string[];
    membership_classification_id: string;
    preview_fingerprint: string;
    confirmed_preview: boolean;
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

type ActiveCreationDialog = 'assign' | 'balance' | null;

export default function StaffFinanceAssessmentsPage({
    obligations,
    pagination,
    summary,
    feeScheduleOptions,
    balanceDefinitionOptions,
    classificationOptions,
    memberOptions,
    provenanceSources,
    filters,
    assignPrefill,
}: StaffFinanceAssessmentsPageProps) {
    const prefilledSchedule =
        assignPrefill?.feeScheduleId !== null &&
        assignPrefill?.feeScheduleId !== undefined
            ? (feeScheduleOptions.find(
                  (item) => item.id === assignPrefill.feeScheduleId,
              ) ?? null)
            : null;
    const [activeDialog, setActiveDialog] = useState<ActiveCreationDialog>(
        assignPrefill?.openAssign && prefilledSchedule !== null
            ? 'assign'
            : null,
    );
    const [preview, setPreview] = useState<DuesAssessmentPreview | null>(null);
    const [batchSearch, setBatchSearch] = useState('');

    const [filterSearch, setFilterSearch] = useState(filters.search);
    const [filterStatus, setFilterStatus] = useState(filters.status ?? '');
    const [filterKind, setFilterKind] = useState(filters.kind ?? '');

    const assignFormRef = useRef<HTMLFormElement | null>(null);
    const balanceFormRef = useRef<HTMLFormElement | null>(null);

    useEffect(() => {
        setFilterSearch(filters.search);
        setFilterStatus(filters.status ?? '');
        setFilterKind(filters.kind ?? '');
    }, [filters.search, filters.status, filters.kind]);

    const previewHttp = useHttp<
        {
            fee_schedule_id: string;
            target_mode: 'batch' | 'cohort';
            member_ids: string[] | null;
            membership_classification_id: string | null;
        },
        DuesAssessmentPreview
    >({
        fee_schedule_id: feeScheduleOptions[0]?.id ?? '',
        target_mode: 'cohort',
        member_ids: null,
        membership_classification_id:
            feeScheduleOptions[0]?.membershipClassificationId ??
            classificationOptions[0]?.id ??
            '',
    });

    const initialAssessmentData = (): DuesAssessmentFormData => ({
        fee_schedule_id:
            prefilledSchedule?.id ?? feeScheduleOptions[0]?.id ?? '',
        target_mode: assignPrefill?.targetMode ?? 'individual',
        member_id: memberOptions[0]?.id ?? '',
        member_ids: [],
        membership_classification_id:
            prefilledSchedule?.membershipClassificationId ??
            feeScheduleOptions[0]?.membershipClassificationId ??
            classificationOptions[0]?.id ??
            '',
        preview_fingerprint: '',
        confirmed_preview: false,
    });

    const initialBalanceData = (): HistoricalBalanceFormData => ({
        member_id: memberOptions[0]?.id ?? '',
        balance_definition_id: balanceDefinitionOptions[0]?.id ?? '',
        amount_owed: '',
        covered_period_label: '',
        provenance_source: provenanceSources[0]?.value ?? 'paper_record',
        provenance_notes: '',
        assigned_at: '',
        assigned_date_unknown: false,
    });

    const assessmentForm = useForm<DuesAssessmentFormData>(
        initialAssessmentData(),
    );
    const balanceForm =
        useForm<HistoricalBalanceFormData>(initialBalanceData());

    const isDialogDirty =
        (activeDialog === 'assign' && assessmentForm.isDirty) ||
        (activeDialog === 'balance' && balanceForm.isDirty);

    const { confirmDiscard, bypassNextNavigation } = useUnsavedChangesGuard(
        isDialogDirty,
        'You have unsaved assessment or balance entries. Leave without saving?',
    );

    const groupedFeeSchedules = useMemo(() => {
        const groups = new Map<string, FeeScheduleItem[]>();

        for (const schedule of feeScheduleOptions) {
            const label = schedule.fiscalYearLabel ?? 'Other Schedules';
            const existing = groups.get(label);

            if (existing) {
                existing.push(schedule);
            } else {
                groups.set(label, [schedule]);
            }
        }

        return Array.from(groups.entries());
    }, [feeScheduleOptions]);

    const filteredBatchMembers = useMemo(() => {
        const normalized = batchSearch.trim().toLowerCase();

        if (normalized === '') {
            return memberOptions;
        }

        return memberOptions.filter((member) => {
            const haystack = [
                member.fullName,
                member.pmaNumber ?? '',
                member.prcNumber ?? '',
                member.membershipClassification,
            ]
                .join(' ')
                .toLowerCase();

            return haystack.includes(normalized);
        });
    }, [memberOptions, batchSearch]);

    const selectedSchedule =
        feeScheduleOptions.find(
            (item) => item.id === assessmentForm.data.fee_schedule_id,
        ) ?? null;

    function openAssignDialog() {
        const defaults = initialAssessmentData();
        assessmentForm.setData(defaults);
        assessmentForm.setDefaults(defaults);
        assessmentForm.clearErrors();
        previewHttp.clearErrors();
        setPreview(null);
        setBatchSearch('');
        setActiveDialog('assign');
    }

    function openBalanceDialog() {
        const defaults = initialBalanceData();
        balanceForm.setData(defaults);
        balanceForm.setDefaults(defaults);
        balanceForm.clearErrors();
        setActiveDialog('balance');
    }

    function requestCloseDialog() {
        if (!confirmDiscard()) {
            return;
        }

        setActiveDialog(null);
    }

    function invalidatePreview() {
        setPreview(null);
        previewHttp.clearErrors();
        assessmentForm.clearErrors();
    }

    function handleScheduleChange(scheduleId: string) {
        const schedule = feeScheduleOptions.find(
            (item) => item.id === scheduleId,
        );
        invalidatePreview();
        assessmentForm.setData({
            ...assessmentForm.data,
            fee_schedule_id: scheduleId,
            membership_classification_id:
                schedule?.membershipClassificationId ??
                assessmentForm.data.membership_classification_id,
            preview_fingerprint: '',
            confirmed_preview: false,
        });
    }

    function handleTargetModeChange(
        targetMode: 'individual' | 'batch' | 'cohort',
    ) {
        invalidatePreview();
        assessmentForm.setData({
            ...assessmentForm.data,
            target_mode: targetMode,
            preview_fingerprint: '',
            confirmed_preview: false,
        });
    }

    function handleClassificationChange(classificationId: string) {
        invalidatePreview();
        assessmentForm.setData({
            ...assessmentForm.data,
            membership_classification_id: classificationId,
            preview_fingerprint: '',
            confirmed_preview: false,
        });
    }

    function toggleBatchMember(memberId: string) {
        const exists = assessmentForm.data.member_ids.includes(memberId);
        const nextIds = exists
            ? assessmentForm.data.member_ids.filter((id) => id !== memberId)
            : [...assessmentForm.data.member_ids, memberId];
        invalidatePreview();
        assessmentForm.setData({
            ...assessmentForm.data,
            member_ids: nextIds,
            preview_fingerprint: '',
            confirmed_preview: false,
        });
    }

    async function requestPreview() {
        if (assessmentForm.data.target_mode === 'individual') {
            return;
        }

        assessmentForm.clearErrors();
        previewHttp.clearErrors();
        previewHttp.transform(() => ({
            fee_schedule_id: assessmentForm.data.fee_schedule_id,
            target_mode:
                assessmentForm.data.target_mode === 'batch'
                    ? 'batch'
                    : 'cohort',
            member_ids:
                assessmentForm.data.target_mode === 'batch'
                    ? assessmentForm.data.member_ids
                    : null,
            membership_classification_id:
                assessmentForm.data.target_mode === 'cohort'
                    ? assessmentForm.data.membership_classification_id || null
                    : null,
        }));

        try {
            const result = await previewHttp.post(previewDuesAssessment.url());
            setPreview(result);
        } catch {
            setPreview(null);
        }
    }

    function handleAssessmentSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const isMultiMember = assessmentForm.data.target_mode !== 'individual';

        if (isMultiMember && (!preview || !preview.canExecute)) {
            return;
        }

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
            ...(isMultiMember && preview
                ? {
                      preview_fingerprint: preview.previewFingerprint,
                      confirmed_preview: true,
                  }
                : {}),
        }));
        bypassNextNavigation();
        assessmentForm.post(storeDuesAssessment.url(), {
            preserveScroll: true,
            onSuccess: () => {
                setPreview(null);
                previewHttp.clearErrors();
                const defaults = initialAssessmentData();
                assessmentForm.setData(defaults);
                assessmentForm.setDefaults(defaults);
                setActiveDialog(null);
            },
            onError: (errors) => {
                focusFirstError(
                    [
                        'fee_schedule_id',
                        'member_id',
                        'membership_classification_id',
                        'member_ids',
                    ],
                    errors,
                    assignFormRef.current,
                );
            },
        });
    }

    function handleBalanceSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        balanceForm.transform((data) => ({
            ...data,
            assigned_at: data.assigned_date_unknown ? null : data.assigned_at,
        }));
        bypassNextNavigation();
        balanceForm.post(storeHistoricalBalance.url(), {
            preserveScroll: true,
            onSuccess: () => {
                const defaults = initialBalanceData();
                balanceForm.setData(defaults);
                balanceForm.setDefaults(defaults);
                setActiveDialog(null);
            },
            onError: (errors) => {
                focusFirstError(
                    [
                        'member_id',
                        'balance_definition_id',
                        'amount_owed',
                        'covered_period_label',
                        'provenance_source',
                        'assigned_at',
                        'provenance_notes',
                    ],
                    errors,
                    balanceFormRef.current,
                );
            },
        });
    }

    function buildFilterQuery(next: {
        search?: string;
        status?: string | null;
        kind?: string | null;
        needsReview?: boolean;
    }): Record<string, string> {
        const mergedSearch =
            next.search !== undefined ? next.search : filters.search;
        const mergedStatus =
            next.status !== undefined ? next.status : filters.status;
        const mergedKind = next.kind !== undefined ? next.kind : filters.kind;
        const mergedNeedsReview =
            next.needsReview !== undefined
                ? next.needsReview
                : filters.needsReview;

        const query: Record<string, string> = {};
        const trimmedSearch = mergedSearch.trim();

        if (trimmedSearch !== '') {
            query.search = trimmedSearch;
        }
        if (mergedStatus) {
            query.status = mergedStatus;
        }
        if (mergedKind) {
            query.kind = mergedKind;
        }
        if (mergedNeedsReview) {
            query.needs_review = '1';
        }

        return query;
    }

    function applyFilter(next: {
        search?: string;
        status?: string | null;
        kind?: string | null;
        needsReview?: boolean;
    }) {
        const query = buildFilterQuery(next);

        router.get(
            assessmentsIndex.url({ query }),
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );
    }

    function handleFilterSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        applyFilter({
            search: filterSearch,
            status: filterStatus || null,
            kind: filterKind || null,
        });
    }

    function handleClearFilters() {
        setFilterSearch('');
        setFilterStatus('');
        setFilterKind('');
        router.get(assessmentsIndex.url(), {}, { replace: true });
    }

    const hasActiveFilters =
        filters.search !== '' ||
        filters.status !== null ||
        filters.kind !== null ||
        filters.needsReview;

    const assessmentErrors = assessmentForm.errors as Record<
        string,
        string | undefined
    >;
    const previewErrors = previewHttp.errors as Record<
        string,
        string | undefined
    >;
    const balanceErrors = balanceForm.errors as Record<
        string,
        string | undefined
    >;
    const isMultiMemberMode = assessmentForm.data.target_mode !== 'individual';
    const hasFingerprintDrift = Boolean(assessmentErrors.preview_fingerprint);

    return (
        <StaffWorkspaceLayout
            title="Assessments & Balances"
            description="Review member dues assessments and historical balances, manage review flags, and record attributable unpaid adjustments."
            width="wide"
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={openBalanceDialog}
                    >
                        Encode historical balance
                    </Button>
                    <Button type="button" size="sm" onClick={openAssignDialog}>
                        <Plus className="size-4" aria-hidden="true" />
                        Assign dues assessment
                    </Button>
                </div>
            }
            mobilePrimaryAction={
                <Button type="button" size="lg" onClick={openAssignDialog}>
                    <Plus className="size-4" aria-hidden="true" />
                    Assign dues assessment
                </Button>
            }
            mobileOverflowActions={[
                {
                    label: 'Encode historical balance',
                    onSelect: openBalanceDialog,
                },
            ]}
        >
            <Head title="Assessments & Balances" />

            <MetricStrip
                items={[
                    {
                        label: 'Matching obligations',
                        value: summary.totalCount,
                    },
                    {
                        label: 'Active obligations',
                        value: summary.activeCount,
                    },
                    {
                        label: 'Needs review',
                        value: summary.needsReviewCount,
                        tone:
                            summary.needsReviewCount > 0
                                ? 'warning'
                                : 'default',
                    },
                    {
                        label: 'Active amount owed',
                        value: formatCurrencyNbsp(
                            summary.totalActiveAmountOwed,
                        ),
                    },
                ]}
            />

            <Card className="overflow-hidden">
                <CardHeader className="border-b border-border px-4 py-3.5">
                    <CardTitle as="h2">Obligations Register</CardTitle>
                    <CardDescription>
                        Authoritative obligation records with immutable original
                        snapshots, classification-change review flags, and
                        attributable revision history.
                    </CardDescription>
                </CardHeader>

                <FilterToolbar
                    onSubmit={handleFilterSubmit}
                    ariaLabel="Search and filter obligations register"
                    activeFilterCount={
                        (filters.search !== '' ? 1 : 0) +
                        (filters.status !== null ? 1 : 0) +
                        (filters.kind !== null ? 1 : 0) +
                        (filters.needsReview ? 1 : 0)
                    }
                    activeFilterLabels={[
                        ...(filters.search !== ''
                            ? [`Search: “${filters.search}”`]
                            : []),
                        ...(filters.status !== null
                            ? [
                                  `Status: ${filters.status === 'active' ? 'Active' : 'Voided'}`,
                              ]
                            : []),
                        ...(filters.kind !== null
                            ? [
                                  `Kind: ${
                                      filters.kind === 'annual_dues'
                                          ? 'Annual Dues'
                                          : filters.kind === 'new_member'
                                            ? 'New Member'
                                            : filters.kind ===
                                                'special_assessment'
                                              ? 'Special Assessment'
                                              : 'Historical Balance'
                                  }`,
                              ]
                            : []),
                        ...(filters.needsReview ? ['Needs Review'] : []),
                    ]}
                    onClear={handleClearFilters}
                    clearAsButton
                    clearScreenReaderSuffix=" filters"
                    summary={
                        pagination.total > 0
                            ? `Showing ${pagination.from ?? 0}–${pagination.to ?? 0} of ${pagination.total} ${pagination.total === 1 ? 'obligation' : 'obligations'}`
                            : undefined
                    }
                    search={
                        <div>
                            <Label
                                htmlFor="assessments-search"
                                className="sr-only"
                            >
                                Search obligations
                            </Label>
                            <SearchFilterInput
                                id="assessments-search"
                                name="search"
                                type="search"
                                placeholder="Member, PMA number, schedule, or period…"
                                value={filterSearch}
                                onChange={(event) =>
                                    setFilterSearch(event.target.value)
                                }
                                active={filters.search !== ''}
                            />
                        </div>
                    }
                    filters={
                        <>
                            <div>
                                <Label
                                    htmlFor="assessments-status-filter"
                                    className="sr-only"
                                >
                                    Status
                                </Label>
                                <NativeSelect
                                    id="assessments-status-filter"
                                    name="status"
                                    aria-label="Filter by status"
                                    value={filterStatus}
                                    onChange={(event) => {
                                        setFilterStatus(event.target.value);
                                        applyFilter({
                                            search: filterSearch,
                                            status: event.target.value || null,
                                            kind: filterKind || null,
                                        });
                                    }}
                                    wrapperClassName="w-[155px]"
                                    className={filterControlClass(
                                        filters.status !== null,
                                    )}
                                >
                                    <option value="">All statuses</option>
                                    <option value="active">Active</option>
                                    <option value="voided">Voided</option>
                                </NativeSelect>
                            </div>

                            <div>
                                <Label
                                    htmlFor="assessments-kind-filter"
                                    className="sr-only"
                                >
                                    Obligation kind
                                </Label>
                                <NativeSelect
                                    id="assessments-kind-filter"
                                    name="kind"
                                    aria-label="Filter by obligation kind"
                                    value={filterKind}
                                    onChange={(event) => {
                                        setFilterKind(event.target.value);
                                        applyFilter({
                                            search: filterSearch,
                                            status: filterStatus || null,
                                            kind: event.target.value || null,
                                        });
                                    }}
                                    wrapperClassName="w-[190px]"
                                    className={filterControlClass(
                                        filters.kind !== null,
                                    )}
                                >
                                    <option value="">All kinds</option>
                                    <option value="annual_dues">
                                        Annual Dues
                                    </option>
                                    <option value="new_member">
                                        New Member
                                    </option>
                                    <option value="special_assessment">
                                        Special Assessment
                                    </option>
                                    <option value="historical_balance">
                                        Historical Balance
                                    </option>
                                </NativeSelect>
                            </div>
                        </>
                    }
                    mobileFilters={
                        <>
                            <div className="space-y-1.5">
                                <Label htmlFor="assessments-status-filter">
                                    Status
                                </Label>
                                <NativeSelect
                                    id="assessments-status-filter"
                                    name="status"
                                    aria-label="Filter by status"
                                    value={filterStatus}
                                    onChange={(event) => {
                                        setFilterStatus(event.target.value);
                                        applyFilter({
                                            search: filterSearch,
                                            status: event.target.value || null,
                                            kind: filterKind || null,
                                        });
                                    }}
                                    className={filterControlClass(
                                        filters.status !== null,
                                        'h-11',
                                    )}
                                >
                                    <option value="">All statuses</option>
                                    <option value="active">Active</option>
                                    <option value="voided">Voided</option>
                                </NativeSelect>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="assessments-kind-filter">
                                    Obligation kind
                                </Label>
                                <NativeSelect
                                    id="assessments-kind-filter"
                                    name="kind"
                                    aria-label="Filter by obligation kind"
                                    value={filterKind}
                                    onChange={(event) => {
                                        setFilterKind(event.target.value);
                                        applyFilter({
                                            search: filterSearch,
                                            status: filterStatus || null,
                                            kind: event.target.value || null,
                                        });
                                    }}
                                    className={filterControlClass(
                                        filters.kind !== null,
                                        'h-11',
                                    )}
                                >
                                    <option value="">All kinds</option>
                                    <option value="annual_dues">
                                        Annual Dues
                                    </option>
                                    <option value="new_member">
                                        New Member
                                    </option>
                                    <option value="special_assessment">
                                        Special Assessment
                                    </option>
                                    <option value="historical_balance">
                                        Historical Balance
                                    </option>
                                </NativeSelect>
                            </div>
                        </>
                    }
                    extraActions={
                        <Button
                            type="button"
                            size="sm"
                            variant={
                                filters.needsReview ? 'secondary' : 'outline'
                            }
                            className={filterControlClass(filters.needsReview)}
                            onClick={() =>
                                applyFilter({
                                    search: filterSearch,
                                    status: filterStatus || null,
                                    kind: filterKind || null,
                                    needsReview: !filters.needsReview,
                                })
                            }
                        >
                            {filters.needsReview
                                ? 'Needs Review Only'
                                : 'Needs Review'}
                        </Button>
                    }
                />

                <CardContent className="space-y-4 p-4">
                    {obligations.length === 0 && pagination.total > 0 ? (
                        <EmptyState
                            icon={ClipboardList}
                            title="No obligations on this page"
                            description="This page exceeds the available obligation results."
                            actions={
                                <Button asChild variant="outline" size="sm">
                                    <Link
                                        href={assessmentsIndex.url({
                                            query: buildFilterQuery({}),
                                        })}
                                    >
                                        Return to first page
                                    </Link>
                                </Button>
                            }
                        />
                    ) : (
                        <ObligationList
                            obligations={obligations}
                            canManage={true}
                            showMemberLink={true}
                            emptyMessage={
                                hasActiveFilters
                                    ? 'No obligations match the current filter.'
                                    : 'No obligations have been recorded yet.'
                            }
                            emptyAction={
                                hasActiveFilters ? (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={handleClearFilters}
                                    >
                                        Clear filters
                                    </Button>
                                ) : undefined
                            }
                        />
                    )}

                    <PaginationBar
                        pagination={pagination}
                        ariaLabel="Obligations register pagination"
                    />
                </CardContent>
            </Card>

            <Dialog
                open={activeDialog === 'assign'}
                onOpenChange={(open) => {
                    if (!open) {
                        requestCloseDialog();
                    }
                }}
            >
                <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>Assign Dues Assessment</DialogTitle>
                        <DialogDescription>
                            Assign an active fee schedule to an individual
                            member, a selected batch, or an active membership
                            classification cohort atomically with zero prefilled
                            paid state.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        ref={assignFormRef}
                        onSubmit={handleAssessmentSubmit}
                        noValidate
                        className="space-y-4"
                    >
                        {Object.keys(assessmentErrors).length > 0 ? (
                            <Alert variant="destructive" role="alert">
                                <AlertDescription className="space-y-2">
                                    <p>
                                        {assessmentErrors.preview_fingerprint ??
                                            assessmentErrors.confirmed_preview ??
                                            assessmentErrors.assessment ??
                                            assessmentErrors.fee_schedule_id ??
                                            assessmentErrors.membership_classification_id ??
                                            assessmentErrors.member_id ??
                                            assessmentErrors.member_ids ??
                                            'Please review the assessment assignment fields.'}
                                    </p>
                                    {hasFingerprintDrift &&
                                    isMultiMemberMode ? (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            disabled={
                                                previewHttp.processing ||
                                                assessmentForm.processing
                                            }
                                            onClick={() =>
                                                void requestPreview()
                                            }
                                        >
                                            {previewHttp.processing ? (
                                                <Loader2
                                                    className="mr-1.5 size-4 animate-spin"
                                                    aria-hidden="true"
                                                />
                                            ) : null}
                                            Refresh preview
                                        </Button>
                                    ) : null}
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        <div className="space-y-1.5">
                            <Label htmlFor="assign_fee_schedule_id">
                                Active fee schedule
                            </Label>
                            <NativeSelect
                                id="assign_fee_schedule_id"
                                name="fee_schedule_id"
                                value={assessmentForm.data.fee_schedule_id}
                                onChange={(event) =>
                                    handleScheduleChange(event.target.value)
                                }
                                aria-invalid={Boolean(
                                    assessmentErrors.fee_schedule_id,
                                )}
                                aria-describedby={
                                    assessmentErrors.fee_schedule_id
                                        ? 'assign_fee_schedule_id-error'
                                        : undefined
                                }
                                required
                            >
                                {feeScheduleOptions.length === 0 ? (
                                    <option value="">
                                        No active fee schedules available
                                    </option>
                                ) : null}
                                {groupedFeeSchedules.map(
                                    ([groupLabel, schedules]) => (
                                        <optgroup
                                            key={groupLabel}
                                            label={groupLabel}
                                        >
                                            {schedules.map((schedule) => (
                                                <option
                                                    key={schedule.id}
                                                    value={schedule.id}
                                                >
                                                    {schedule.name} —{' '}
                                                    {schedule.fiscalYearLabel ??
                                                        'No fiscal year'}{' '}
                                                    ·{' '}
                                                    {schedule.membershipClassificationName ??
                                                        'All classifications'}
                                                    {schedule.targetDesignation
                                                        ? ` · ${schedule.targetDesignation}`
                                                        : ''}{' '}
                                                    (
                                                    {formatCurrencyNbsp(
                                                        schedule.nominalTotal,
                                                    )}
                                                    )
                                                </option>
                                            ))}
                                        </optgroup>
                                    ),
                                )}
                            </NativeSelect>
                            {assessmentErrors.fee_schedule_id ? (
                                <p
                                    id="assign_fee_schedule_id-error"
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {assessmentErrors.fee_schedule_id}
                                </p>
                            ) : null}
                        </div>

                        {selectedSchedule ? (
                            <div className="rounded-md border bg-muted/35 p-3 text-xs">
                                <div className="font-medium text-foreground">
                                    Schedule Snapshot Preview:{' '}
                                    <span className="tabular-nums">
                                        {formatCurrencyNbsp(
                                            selectedSchedule.nominalTotal,
                                        )}
                                    </span>
                                </div>
                                <div className="mt-1 flex flex-wrap gap-x-4 gap-y-0.5 text-muted-foreground">
                                    <span>
                                        Fiscal year:{' '}
                                        <span className="font-medium text-foreground">
                                            {selectedSchedule.fiscalYearLabel ??
                                                'No fiscal year'}
                                        </span>
                                    </span>
                                    <span>
                                        Target classification:{' '}
                                        <span className="font-medium text-foreground">
                                            {selectedSchedule.membershipClassificationName ??
                                                'All classifications'}
                                        </span>
                                    </span>
                                    {selectedSchedule.targetDesignation ? (
                                        <span>
                                            Target designation:{' '}
                                            <span className="font-medium text-foreground">
                                                {
                                                    selectedSchedule.targetDesignation
                                                }
                                            </span>
                                        </span>
                                    ) : null}
                                    {selectedSchedule.effectiveFrom ||
                                    selectedSchedule.effectiveUntil ? (
                                        <span>
                                            Effective window:{' '}
                                            <span className="font-medium text-foreground">
                                                {selectedSchedule.effectiveFrom ??
                                                    'Open'}{' '}
                                                to{' '}
                                                {selectedSchedule.effectiveUntil ??
                                                    'Open'}
                                            </span>
                                        </span>
                                    ) : null}
                                    {selectedSchedule.evidenceReference ? (
                                        <span>
                                            Evidence ref:{' '}
                                            <span className="font-medium text-foreground">
                                                {
                                                    selectedSchedule.evidenceReference
                                                }
                                            </span>
                                        </span>
                                    ) : null}
                                </div>
                                <ul className="mt-1.5 space-y-0.5 text-muted-foreground">
                                    {selectedSchedule.components.map(
                                        (component) => (
                                            <li
                                                key={component.id}
                                                className="flex justify-between gap-2"
                                            >
                                                <span>
                                                    {component.label}
                                                    {component.isExempt
                                                        ? ' (Exempt)'
                                                        : ''}
                                                </span>
                                                <span className="tabular-nums">
                                                    {formatCurrencyNbsp(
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
                                name="target_mode"
                                value={assessmentForm.data.target_mode}
                                onChange={(event) =>
                                    handleTargetModeChange(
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

                        {assessmentForm.data.target_mode === 'individual' ? (
                            <div className="space-y-1.5">
                                <Label htmlFor="assign_member_id">
                                    Target member
                                </Label>
                                <MemberCombobox
                                    id="assign_member_id"
                                    name="member_id"
                                    options={memberOptions}
                                    value={assessmentForm.data.member_id}
                                    onValueChange={(nextMemberId) =>
                                        assessmentForm.setData(
                                            'member_id',
                                            nextMemberId,
                                        )
                                    }
                                    ariaInvalid={Boolean(
                                        assessmentErrors.member_id,
                                    )}
                                    ariaDescribedBy={
                                        assessmentErrors.member_id
                                            ? 'assign_member_id-error'
                                            : undefined
                                    }
                                />
                                {assessmentErrors.member_id ? (
                                    <p
                                        id="assign_member_id-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {assessmentErrors.member_id}
                                    </p>
                                ) : null}
                            </div>
                        ) : null}

                        {assessmentForm.data.target_mode === 'batch' ? (
                            <fieldset
                                className="space-y-2"
                                data-error-target="member_ids"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <legend className="text-sm font-medium text-foreground">
                                        Select members for batch assignment
                                    </legend>
                                    <span className="text-xs text-muted-foreground tabular-nums">
                                        {assessmentForm.data.member_ids.length}{' '}
                                        selected
                                    </span>
                                </div>
                                <div className="relative">
                                    <Search
                                        className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    <Input
                                        type="search"
                                        value={batchSearch}
                                        onChange={(event) =>
                                            setBatchSearch(event.target.value)
                                        }
                                        placeholder="Filter batch members by name or PMA number…"
                                        aria-label="Filter batch members"
                                        className="pl-9"
                                    />
                                </div>
                                <div className="max-h-48 space-y-1 overflow-y-auto overscroll-contain rounded-md border p-2">
                                    {filteredBatchMembers.length === 0 ? (
                                        <p className="py-3 text-center text-xs text-muted-foreground">
                                            No members match that search.
                                        </p>
                                    ) : (
                                        filteredBatchMembers.map((member) => (
                                            <label
                                                key={member.id}
                                                className="flex min-h-9 cursor-pointer items-center gap-2 rounded-sm px-2 py-1 text-xs hover:bg-muted/50"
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
                                        ))
                                    )}
                                </div>
                                {assessmentErrors.member_ids ? (
                                    <p
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {assessmentErrors.member_ids}
                                    </p>
                                ) : null}
                            </fieldset>
                        ) : null}

                        {assessmentForm.data.target_mode === 'cohort' ? (
                            <div className="space-y-1.5">
                                <Label htmlFor="assign_classification_id">
                                    Active membership classification cohort
                                </Label>
                                <NativeSelect
                                    id="assign_classification_id"
                                    name="membership_classification_id"
                                    value={
                                        assessmentForm.data
                                            .membership_classification_id
                                    }
                                    onChange={(event) =>
                                        handleClassificationChange(
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        assessmentErrors.membership_classification_id,
                                    )}
                                    aria-describedby={
                                        assessmentErrors.membership_classification_id
                                            ? 'assign_classification_id-error'
                                            : undefined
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
                                {assessmentErrors.membership_classification_id ? (
                                    <p
                                        id="assign_classification_id-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {
                                            assessmentErrors.membership_classification_id
                                        }
                                    </p>
                                ) : null}
                            </div>
                        ) : null}

                        {isMultiMemberMode &&
                        Object.keys(previewErrors).length > 0 ? (
                            <Alert variant="destructive" role="alert">
                                <AlertDescription>
                                    {previewErrors.fee_schedule_id ??
                                        previewErrors.membership_classification_id ??
                                        previewErrors.member_ids ??
                                        previewErrors.assessment ??
                                        'Unable to preview dues assessment impact.'}
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        {isMultiMemberMode && preview ? (
                            <div
                                className="space-y-2.5 rounded-md border bg-muted/30 p-3 text-xs"
                                aria-live="polite"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <span className="font-medium text-foreground">
                                        Authoritative Impact Preview
                                    </span>
                                    <span className="text-muted-foreground">
                                        {preview.targetMode === 'cohort'
                                            ? 'Classification cohort'
                                            : 'Selected batch'}
                                    </span>
                                </div>

                                <dl className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                    <div>
                                        <dt className="text-muted-foreground">
                                            Fiscal year
                                        </dt>
                                        <dd className="font-medium text-foreground">
                                            {preview.feeSchedule
                                                .fiscalYearLabel ??
                                                'No fiscal year'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">
                                            Target classification
                                        </dt>
                                        <dd className="font-medium text-foreground">
                                            {preview.targetClassification
                                                ?.name ??
                                                preview.feeSchedule
                                                    .membershipClassificationName ??
                                                'All classifications'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">
                                            Matching members
                                        </dt>
                                        <dd className="font-medium text-foreground tabular-nums">
                                            {preview.matchingMemberCount}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">
                                            Eligible for new assessment
                                        </dt>
                                        <dd className="font-medium text-foreground tabular-nums">
                                            {preview.eligibleMemberCount}
                                        </dd>
                                    </div>
                                    {preview.excludedByStandingCount > 0 ? (
                                        <div>
                                            <dt className="text-muted-foreground">
                                                Excluded by standing
                                            </dt>
                                            <dd className="font-medium text-foreground tabular-nums">
                                                {
                                                    preview.excludedByStandingCount
                                                }
                                            </dd>
                                        </div>
                                    ) : null}
                                    {preview.excludedByClassificationCount >
                                    0 ? (
                                        <div>
                                            <dt className="text-muted-foreground">
                                                Excluded by classification
                                                mismatch
                                            </dt>
                                            <dd className="font-medium text-foreground tabular-nums">
                                                {
                                                    preview.excludedByClassificationCount
                                                }
                                            </dd>
                                        </div>
                                    ) : null}
                                    {preview.excludedByDesignationCount > 0 ? (
                                        <div>
                                            <dt className="text-muted-foreground">
                                                Separated by society designation
                                            </dt>
                                            <dd className="font-medium text-foreground tabular-nums">
                                                {
                                                    preview.excludedByDesignationCount
                                                }
                                            </dd>
                                        </div>
                                    ) : null}
                                    {preview.heldByGate04Count > 0 ? (
                                        <div>
                                            <dt className="text-muted-foreground">
                                                Held under GATE-04
                                            </dt>
                                            <dd className="font-medium text-foreground tabular-nums">
                                                {preview.heldByGate04Count}
                                            </dd>
                                        </div>
                                    ) : null}
                                    {preview.duplicateCount > 0 ? (
                                        <div>
                                            <dt className="text-muted-foreground">
                                                Already assessed (active
                                                duplicate)
                                            </dt>
                                            <dd className="font-medium text-foreground tabular-nums">
                                                {preview.duplicateCount}
                                            </dd>
                                        </div>
                                    ) : null}
                                    <div>
                                        <dt className="text-muted-foreground">
                                            Per-member amount
                                        </dt>
                                        <dd className="font-medium text-foreground tabular-nums">
                                            {formatCurrencyNbsp(
                                                preview.perMemberAmount,
                                            )}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">
                                            Total new PHP exposure
                                        </dt>
                                        <dd className="font-semibold text-foreground tabular-nums">
                                            {formatCurrencyNbsp(
                                                preview.totalNewAmount,
                                            )}
                                        </dd>
                                    </div>
                                </dl>

                                {preview.mismatchedMemberNames.length > 0 ? (
                                    <p className="text-muted-foreground">
                                        Mismatched classification:{' '}
                                        {preview.mismatchedMemberNames.join(
                                            ', ',
                                        )}
                                    </p>
                                ) : null}
                                {preview.excludedByDesignationNames.length >
                                0 ? (
                                    <p className="text-muted-foreground">
                                        Separated for explicit designation-aware
                                        assignment:{' '}
                                        {preview.excludedByDesignationNames.join(
                                            ', ',
                                        )}
                                    </p>
                                ) : null}
                                {preview.designatedEligibleNames.length > 0 ? (
                                    <p className="text-muted-foreground">
                                        Includes members with society
                                        designations (verify schedule
                                        applicability):{' '}
                                        {preview.designatedEligibleNames.join(
                                            ', ',
                                        )}
                                    </p>
                                ) : null}

                                {preview.duplicateMemberNames.length > 0 ? (
                                    <p className="text-muted-foreground">
                                        Existing active assessments:{' '}
                                        {preview.duplicateMemberNames.join(
                                            ', ',
                                        )}
                                    </p>
                                ) : null}

                                {preview.heldByGate04Members.length > 0 ? (
                                    <div className="space-y-1 rounded-md border border-amber-500/30 bg-amber-500/5 p-2 text-muted-foreground">
                                        <p className="font-medium text-foreground">
                                            Held from automatic assignment
                                            (GATE-04):
                                        </p>
                                        <ul className="list-disc space-y-0.5 pl-4">
                                            {preview.heldByGate04Members.map(
                                                (hold) => (
                                                    <li
                                                        key={`${hold.memberId}-${hold.reasonCode}`}
                                                    >
                                                        {hold.reason}
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    </div>
                                ) : null}

                                {preview.isZeroOutcome ? (
                                    <p className="text-muted-foreground">
                                        Documented zero-amount exemption outcome
                                        (PHP 0.00):{' '}
                                        {preview.exemptionBasis?.ruleLabel ??
                                            preview.exemptionBasis?.notes ??
                                            'Documented exemption basis preserved.'}
                                    </p>
                                ) : null}

                                {!preview.canExecute &&
                                preview.blockingReasons.length > 0 ? (
                                    <Alert variant="destructive" role="alert">
                                        <AlertDescription>
                                            {preview.blockingReasons.join(' ')}
                                        </AlertDescription>
                                    </Alert>
                                ) : null}

                                {preview.canExecute && !hasFingerprintDrift ? (
                                    <p className="font-medium text-foreground tabular-nums">
                                        Confirmation required: Assign{' '}
                                        {preview.eligibleMemberCount}{' '}
                                        {preview.eligibleMemberCount === 1
                                            ? 'dues assessment'
                                            : 'dues assessments'}{' '}
                                        totaling{' '}
                                        {formatCurrencyNbsp(
                                            preview.totalNewAmount,
                                        )}
                                        .
                                    </p>
                                ) : null}
                            </div>
                        ) : null}

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={
                                    assessmentForm.processing ||
                                    previewHttp.processing
                                }
                                onClick={requestCloseDialog}
                            >
                                Cancel
                            </Button>
                            {isMultiMemberMode ? (
                                <>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={
                                            previewHttp.processing ||
                                            assessmentForm.processing
                                        }
                                        onClick={() => void requestPreview()}
                                    >
                                        {previewHttp.processing ? (
                                            <Loader2
                                                className="mr-1.5 size-4 animate-spin"
                                                aria-hidden="true"
                                            />
                                        ) : null}
                                        Preview impact
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={
                                            !preview ||
                                            !preview.canExecute ||
                                            hasFingerprintDrift ||
                                            assessmentForm.processing ||
                                            previewHttp.processing
                                        }
                                    >
                                        {assessmentForm.processing ? (
                                            <Loader2
                                                className="mr-1.5 size-4 animate-spin"
                                                aria-hidden="true"
                                            />
                                        ) : null}
                                        {preview && preview.canExecute
                                            ? `Confirm and assign ${preview.eligibleMemberCount} ${preview.eligibleMemberCount === 1 ? 'dues assessment' : 'dues assessments'}`
                                            : 'Confirm and assign dues assessments'}
                                    </Button>
                                </>
                            ) : (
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
                            )}
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={activeDialog === 'balance'}
                onOpenChange={(open) => {
                    if (!open) {
                        requestCloseDialog();
                    }
                }}
            >
                <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>Encode Historical Balance</DialogTitle>
                        <DialogDescription>
                            Record a per-member historical balance with exact
                            amount owed, covered period label, and paper or
                            archive provenance without fabricating dates or
                            component splits.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        ref={balanceFormRef}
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
                                        balanceErrors.member_id ??
                                        'Please review the historical balance fields.'}
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5 sm:col-span-2">
                                <Label htmlFor="balance_member_id">
                                    Member
                                </Label>
                                <MemberCombobox
                                    id="balance_member_id"
                                    name="member_id"
                                    options={memberOptions}
                                    value={balanceForm.data.member_id}
                                    onValueChange={(nextMemberId) =>
                                        balanceForm.setData(
                                            'member_id',
                                            nextMemberId,
                                        )
                                    }
                                    ariaInvalid={Boolean(
                                        balanceErrors.member_id,
                                    )}
                                    ariaDescribedBy={
                                        balanceErrors.member_id
                                            ? 'balance_member_id-error'
                                            : undefined
                                    }
                                />
                                {balanceErrors.member_id ? (
                                    <p
                                        id="balance_member_id-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {balanceErrors.member_id}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="balance_definition_id">
                                    Balance definition
                                </Label>
                                <NativeSelect
                                    id="balance_definition_id"
                                    name="balance_definition_id"
                                    value={
                                        balanceForm.data.balance_definition_id
                                    }
                                    onChange={(event) =>
                                        balanceForm.setData(
                                            'balance_definition_id',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        balanceErrors.balance_definition_id,
                                    )}
                                    aria-describedby={
                                        balanceErrors.balance_definition_id
                                            ? 'balance_definition_id-error'
                                            : undefined
                                    }
                                    required
                                >
                                    {balanceDefinitionOptions.length === 0 ? (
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
                                {balanceErrors.balance_definition_id ? (
                                    <p
                                        id="balance_definition_id-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {balanceErrors.balance_definition_id}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="balance_amount_owed">
                                    Historical amount owed (PHP)
                                </Label>
                                <Input
                                    id="balance_amount_owed"
                                    name="amount_owed"
                                    inputMode="decimal"
                                    placeholder="e.g., 1500.00…"
                                    value={balanceForm.data.amount_owed}
                                    onChange={(event) =>
                                        balanceForm.setData(
                                            'amount_owed',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        balanceErrors.amount_owed,
                                    )}
                                    aria-describedby={
                                        balanceErrors.amount_owed
                                            ? 'balance_amount_owed-error'
                                            : undefined
                                    }
                                    required
                                />
                                {balanceErrors.amount_owed ? (
                                    <p
                                        id="balance_amount_owed-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {balanceErrors.amount_owed}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="balance_covered_period">
                                    Covered period label
                                </Label>
                                <Input
                                    id="balance_covered_period"
                                    name="covered_period_label"
                                    placeholder="e.g., Pre-2024 Paper Ledger…"
                                    value={
                                        balanceForm.data.covered_period_label
                                    }
                                    onChange={(event) =>
                                        balanceForm.setData(
                                            'covered_period_label',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        balanceErrors.covered_period_label,
                                    )}
                                    aria-describedby={
                                        balanceErrors.covered_period_label
                                            ? 'balance_covered_period-error'
                                            : undefined
                                    }
                                    required
                                />
                                {balanceErrors.covered_period_label ? (
                                    <p
                                        id="balance_covered_period-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {balanceErrors.covered_period_label}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="balance_provenance_source">
                                    Provenance source
                                </Label>
                                <NativeSelect
                                    id="balance_provenance_source"
                                    name="provenance_source"
                                    value={balanceForm.data.provenance_source}
                                    onChange={(event) =>
                                        balanceForm.setData(
                                            'provenance_source',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        balanceErrors.provenance_source,
                                    )}
                                    aria-describedby={
                                        balanceErrors.provenance_source
                                            ? 'balance_provenance_source-error'
                                            : undefined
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
                                {balanceErrors.provenance_source ? (
                                    <p
                                        id="balance_provenance_source-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {balanceErrors.provenance_source}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-1.5 sm:col-span-2">
                                <Label htmlFor="balance_assigned_at">
                                    Original assignment date/time (Asia/Manila)
                                </Label>
                                <Input
                                    id="balance_assigned_at"
                                    name="assigned_at"
                                    type="datetime-local"
                                    value={balanceForm.data.assigned_at}
                                    disabled={
                                        balanceForm.data.assigned_date_unknown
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
                                    time in Asia/Manila, or mark unknown below.
                                </p>
                                {balanceErrors.assigned_at ? (
                                    <p
                                        id="balance_assigned_at-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {balanceErrors.assigned_at}
                                    </p>
                                ) : null}
                            </div>
                        </div>

                        <label className="flex min-h-11 cursor-pointer items-center gap-2 text-xs text-foreground sm:min-h-9">
                            <input
                                type="checkbox"
                                checked={balanceForm.data.assigned_date_unknown}
                                onChange={(event) =>
                                    balanceForm.setData({
                                        ...balanceForm.data,
                                        assigned_date_unknown:
                                            event.target.checked,
                                        assigned_at: '',
                                    })
                                }
                            />
                            Original assignment date unknown (never fabricate
                            timestamp)
                        </label>

                        <div className="space-y-1.5">
                            <Label htmlFor="balance_provenance_notes">
                                Provenance reference notes (optional)
                            </Label>
                            <Textarea
                                id="balance_provenance_notes"
                                name="provenance_notes"
                                value={balanceForm.data.provenance_notes}
                                onChange={(event) =>
                                    balanceForm.setData(
                                        'provenance_notes',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    balanceErrors.provenance_notes,
                                )}
                                aria-describedby={
                                    balanceErrors.provenance_notes
                                        ? 'balance_provenance_notes-error'
                                        : undefined
                                }
                                rows={2}
                            />
                            {balanceErrors.provenance_notes ? (
                                <p
                                    id="balance_provenance_notes-error"
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {balanceErrors.provenance_notes}
                                </p>
                            ) : null}
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={balanceForm.processing}
                                onClick={requestCloseDialog}
                            >
                                Cancel
                            </Button>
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
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </StaffWorkspaceLayout>
    );
}
