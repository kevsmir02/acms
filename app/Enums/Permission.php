<?php

namespace App\Enums;

enum Permission: string
{
    case BrowseRoster = 'roster.view';
    case ManageClassifications = 'classifications.manage';
    case ManageMembers = 'members.manage';
    case ProvisionAccounts = 'accounts.provision';
    case ManageFinanceSchedules = 'finance.schedules.manage';
    case ManageFinanceAssessments = 'finance.assessments.manage';
    case VerifyPayments = 'finance.payments.verify';
    case SubmitPaymentsOnBehalf = 'finance.payments.submit_on_behalf';
    case ViewFinancialReports = 'finance.reports.view';
    case ViewMigrationReconciliation = 'migration.reconciliation.view';
    case RecordMigrationDispositions = 'migration.dispositions.record';
}
