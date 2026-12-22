@php
    $isAdminRole = auth()->user()?->adminProfile?->adminRole?->name ?? '';
    $isEvaluator = strtolower($isAdminRole) === 'evaluator';
    $isTeamLead = strtolower($isAdminRole) === 'team lead';
    $isTrainingEvaluator = strtolower($isAdminRole) === 'training evaluator';

    // Base flags
    $routeShow = request()->routeIs('admin.hcd.applications.show');
    $appObj = isset($application) ? $application : null;

    $appStatus = $appObj?->latestStatus?->status?->name;
    $accStatus = $appObj?->accreditation?->status;

    // Check where this application belongs:
    $isArchivedApp = $appStatus === 'Archived';
    $isActiveFatProApp = ($accStatus === 'active');
    $isInactiveFatProApp = in_array($accStatus, ['revoked', 'expired']);
    $isPaymentApp = in_array($appStatus, ['Awaiting Payment', 'Payment Verification']);
    $isInterviewApp = ($appStatus === 'Scheduled for Interview');
    
    // Renewal vs New Application classification
    $isRenewalType = $appObj && in_array($appObj->application_type, ['renewal', 'reinstatement']);
    $isNewType = $appObj && $appObj->application_type === 'new';

    // Determining which menu item is active
    
    // 1. Dashboard
    $dashActive = request()->routeIs('admin.hcd.dashboard');

    // 2. Profile
    $profileActive = request()->routeIs('profile.index');

    // 3. Admin List
    $adminListActive = request()->routeIs('admin.hcd.directory.admins');

    // 4. New Applications
    $newPendingActive = request()->routeIs('admin.hcd.applications.pending');
    $newUnderReviewActive = request()->routeIs('admin.hcd.applications.under_review') || 
        ($routeShow && $isNewType && !$isArchivedApp && !$isActiveFatProApp && !$isInactiveFatProApp && !$isPaymentApp && !$isInterviewApp);
    $newAppsParentActive = $newPendingActive || $newUnderReviewActive;

    // 5. Renewal / Reinstatement
    $renewalPendingActive = request()->routeIs('admin.hcd.renewal.pending');
    $renewalUnderReviewActive = request()->routeIs('admin.hcd.renewal.under_review') || 
        ($routeShow && $isRenewalType && !$isArchivedApp && !$isActiveFatProApp && !$isInactiveFatProApp && !$isPaymentApp && !$isInterviewApp);
    $renewalParentActive = $renewalPendingActive || $renewalUnderReviewActive;

    // 6. Schedule Interviews
    $intPendingActive = request()->routeIs('admin.hcd.interviews.pending') || 
        ($routeShow && $isInterviewApp && !$appObj?->interview);
    $intScheduledActive = request()->routeIs('admin.hcd.interviews.scheduled') || 
        ($routeShow && $isInterviewApp && $appObj?->interview);
    $interviewsParentActive = $intPendingActive || $intScheduledActive;

    // 7. Recommendation/Payment (Evaluator sees "For Recommendation")
    $paymentActive = request()->routeIs('admin.hcd.applications.awaiting_payment') || ($routeShow && $isPaymentApp);

    // 8. Releasing
    $releasingActive = request()->routeIs('admin.hcd.applications.releasing');

    // 9. Active Fatpro
    $activeFatProActive = request()->routeIs('admin.hcd.directory.fatpros') || ($routeShow && $isActiveFatProApp);

    // 10. Revoked / Expired
    $inactiveFatProActive = request()->routeIs('admin.hcd.directory.fatpros.inactive') || ($routeShow && $isInactiveFatProApp);

    // 11. Archived
    $archivedActive = request()->routeIs('admin.hcd.applications.archived') || ($routeShow && $isArchivedApp);

    // 12. Reports
    $ntcReportActive = request()->routeIs('admin.hcd.reports.ntc.index') || (request()->routeIs('admin.hcd.reports.ntc.show') && isset($ntcReport) && !in_array($ntcReport->status, ['report_changes', 'cancelled'], true));
    $reportChangesActive = request()->routeIs('admin.hcd.reports.report_changes.index') || (request()->routeIs('admin.hcd.reports.ntc.show') && isset($ntcReport) && $ntcReport->status === 'report_changes');
    $cancelledActive = request()->routeIs('admin.hcd.reports.cancelled.index') || (request()->routeIs('admin.hcd.reports.ntc.show') && isset($ntcReport) && $ntcReport->status === 'cancelled');
    $postTrainingActive = request()->routeIs('admin.hcd.reports.post_training.*');
    $reportsParentActive = $ntcReportActive || $reportChangesActive || $cancelledActive || $postTrainingActive;
@endphp

<!-- HCD Admin Sidebar -->
<li class="{{ $dashActive ? 'current-page active' : '' }}"><a href="{{ route('admin.hcd.dashboard') }}"><i class="fas fa-tachometer-alt"></i> Dashboard </a></li>
<li class="{{ $profileActive ? 'current-page active' : '' }}"><a href="{{ route('profile.index') }}"><i class="fas fa-user-circle"></i> My Profile </a></li>
<li class="{{ $adminListActive ? 'current-page active' : '' }}"><a href="{{ route('admin.hcd.directory.admins') }}"><i class="fas fa-users-cog"></i> HCD Admin List </a></li>

@if($isTeamLead || $isEvaluator)
<li class="{{ $newAppsParentActive ? 'active' : '' }}"><a><i class="fas fa-folder-plus"></i>New Applications <span class="fas fa-chevron-down"></span></a>
    <ul class="nav child_menu" style="{{ $newAppsParentActive ? 'display: block;' : '' }}">
        <li class="{{ $newPendingActive ? 'current-page' : '' }}"><a href="{{ route('admin.hcd.applications.pending') }}"><i class="fas fa-hourglass-half"></i> Pending</a></li>
        <li class="{{ $newUnderReviewActive ? 'current-page' : '' }}"><a href="{{ route('admin.hcd.applications.under_review') }}"><i class="fas fa-search"></i> Under Review</a></li>
    </ul>
</li>

<li class="{{ $renewalParentActive ? 'active' : '' }}"><a><i class="fas fa-sync-alt"></i> Renewal / Reinstatement <span class="fas fa-chevron-down"></span></a>
    <ul class="nav child_menu" style="{{ $renewalParentActive ? 'display: block;' : '' }}">
        <li class="{{ $renewalPendingActive ? 'current-page' : '' }}"><a href="{{ route('admin.hcd.renewal.pending') }}"><i class="fas fa-hourglass-half"></i> Pending</a></li>
        <li class="{{ $renewalUnderReviewActive ? 'current-page' : '' }}"><a href="{{ route('admin.hcd.renewal.under_review') }}"><i class="fas fa-search"></i> Under Review</a></li>
    </ul>
</li>

<li class="{{ $interviewsParentActive ? 'active' : '' }}"><a><i class="fas fa-calendar-check"></i> Schedule Interviews <span class="fas fa-chevron-down"></span></a>
    <ul class="nav child_menu" style="{{ $interviewsParentActive ? 'display: block;' : '' }}">
        <li class="{{ $intPendingActive ? 'current-page' : '' }}"><a href="{{ route('admin.hcd.interviews.pending') }}"><i class="fas fa-clock"></i> Pending to Schedule</a></li>
        <li class="{{ $intScheduledActive ? 'current-page' : '' }}"><a href="{{ route('admin.hcd.interviews.scheduled') }}"><i class="fas fa-calendar-check"></i> Scheduled Interviews</a></li>
    </ul>
</li>

<li class="{{ $paymentActive ? 'current-page active' : '' }}"><a href="{{ route('admin.hcd.applications.awaiting_payment') }}"><i class="fas fa-money-check-alt"></i> For Recommendation </a></li>
@endif

@if($isTrainingEvaluator)
<li class="{{ $reportsParentActive ? 'active' : '' }}"><a><i class="fas fa-chart-bar"></i> Reports <span class="fas fa-chevron-down"></span></a>
    <ul class="nav child_menu" style="{{ $reportsParentActive ? 'display: block;' : '' }}">
        <li class="{{ $ntcReportActive ? 'current-page' : '' }}"><a href="{{ route('admin.hcd.reports.ntc.index') }}"><i class="fas fa-clipboard-list"></i> Notice to Conduct</a></li>
        <li class="{{ $reportChangesActive ? 'current-page' : '' }}"><a href="{{ route('admin.hcd.reports.report_changes.index') }}"><i class="fas fa-exchange-alt"></i> Report of Changes</a></li>
        <li class="{{ $cancelledActive ? 'current-page' : '' }}"><a href="{{ route('admin.hcd.reports.cancelled.index') }}"><i class="fas fa-ban"></i> Cancelled Training</a></li>
        <li class="{{ $postTrainingActive ? 'current-page' : '' }}"><a href="{{ route('admin.hcd.reports.post_training.index') }}"><i class="fas fa-flag-checkered"></i> Post Training Report</a></li>
    </ul>
</li>
@endif

{{-- The Training Evaluator keeps "Active FatPro": they only ever work FATPro
     training reports, so the broader label would be misleading for them. --}}
<li class="{{ $activeFatProActive ? 'current-page active' : '' }}"><a href="{{ route('admin.hcd.directory.fatpros') }}"><i class="fas fa-certificate"></i> {{ ($isEvaluator || $isTeamLead) ? 'Active Accreditation' : 'Active FatPro' }} </a></li>
<li class="{{ $inactiveFatProActive ? 'current-page active' : '' }}"><a href="{{ route('admin.hcd.directory.fatpros.inactive') }}"><i class="fas fa-ban"></i> Revoked / Expired </a></li>
<li class="{{ $archivedActive ? 'current-page active' : '' }}"><a href="{{ route('admin.hcd.applications.archived') }}"><i class="fas fa-archive"></i> Archived Applications </a></li>

@if(in_array($isAdminRole, \App\Models\GraduateVisitor::VIEWABLE_ROLES, true))
<li class="{{ request()->routeIs('admin.hcd.graduate_visitors.*') ? 'current-page active' : '' }}"><a href="{{ route('admin.hcd.graduate_visitors.index') }}"><i class="fas fa-user-graduate"></i> Graduate Lookup Visitors </a></li>
@endif

{{-- Last on purpose. Each of these roles sees only its own role's entries. --}}
@if(in_array($isAdminRole, \App\Models\AuditLog::VIEWABLE_ROLES, true))
<li class="{{ request()->routeIs('admin.hcd.audit_logs.*') ? 'current-page active' : '' }}"><a href="{{ route('admin.hcd.audit_logs.index') }}"><i class="fas fa-history"></i> Audit Logs </a></li>
@endif
@if(in_array($isAdminRole, \App\Models\EmailLog::HCD_ROLES, true))
<li class="{{ request()->routeIs('admin.hcd.email_logs.*') ? 'current-page active' : '' }}"><a href="{{ route('admin.hcd.email_logs.index') }}"><i class="fas fa-envelope-open-text"></i> Email Logs </a></li>
@endif
