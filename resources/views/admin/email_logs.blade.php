{{--
    Email Logs — whether each e-mail ARMS sent was accepted by the mail server
    (Sent) or not (Failed, with the server's error). One page for both portals:

      HCD            each role sees the e-mails sent to or by its role
                     (Admin\HCD\EmailLogController)
      Accreditation  every role sees the division's e-mails
                     (Admin\Accreditation\EmailLogController)

    Paged on the server (App\Support\EmailLogTable). Expects $heading, $intro
    and $dataUrl. Styled in email-logs.css; the table is set up by
    email-logs.js.
--}}
@extends('layouts.admin')

@section('title', 'Email Logs')

@push('styles')
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.bootstrap5.min.css">
<link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('css/table-component.css') }}">
<link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('css/email-logs.css') }}">
@endpush

@section('content')
<div class="">
    <div class="page-title">
        <div class="title_left">
            <h3>Email Logs</h3>
        </div>
    </div>

    <div class="clearfix"></div>

    <div class="row">
        <div class="col-md-12 col-sm-12">
            <div class="x_panel el-panel">
                <div class="x_title">
                    <h2>{{ $heading }}</h2>
                    <div class="clearfix"></div>
                </div>

                <div class="x_content">
                    <p class="text-muted el-intro">{{ $intro }}</p>
                    <p class="text-muted el-intro el-note">
                        <strong>Sent</strong> means the mail server accepted the email. If the recipient still did not get it,
                        it may be in their spam folder, or their own mail server may have blocked it.
                    </p>

                    {{-- Moved into the table's toolbar, after "Show N entries", by email-logs.js. --}}
                    <div class="dataTables_length" id="emailStatusFilterWrap">
                        <label>
                            Status
                            <select id="emailStatusFilter" class="form-select form-select-sm d-inline-block dt-filter-select">
                                <option value="">All</option>
                                <option value="{{ \App\Models\EmailLog::SENT }}">Sent</option>
                                <option value="{{ \App\Models\EmailLog::FAILED }}">Failed</option>
                            </select>
                        </label>
                    </div>

                    <div class="table-responsive">
                        <table id="email_logs_table"
                               class="table table-striped table-bordered jambo_table bulk_action table-compact el-table"
                               data-url="{{ $dataUrl }}">
                            <thead>
                                <tr class="headings">
                                    <th class="column-title">
                                        <span>Date &amp; Time</span>
                                        <span class="date-filter-dropdown">
                                            <i class="fas fa-filter date-filter-toggle" id="dateFilterToggle" title="Filter by date"></i>
                                            <div class="date-filter-panel" id="dateFilterPanel">
                                                <p class="mb-2 el-date-filter-title">Filter by Date</p>
                                                <label>From</label>
                                                <input type="date" id="date_from">
                                                <label>To</label>
                                                <input type="date" id="date_to">
                                                <div class="d-flex gap-2">
                                                    <button type="button" id="apply_date_filter" class="btn btn-primary btn-sm flex-fill">Apply</button>
                                                    <button type="button" id="clear_date_filter" class="btn btn-outline-secondary btn-sm flex-fill">Clear</button>
                                                </div>
                                            </div>
                                        </span>
                                    </th>
                                    <th class="column-title">Recipient</th>
                                    <th class="column-title">Email</th>
                                    <th class="column-title">Record</th>
                                    <th class="column-title">Sent By</th>
                                    <th class="column-title">Status</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.bootstrap5.min.js"></script>
<script src="{{ \App\Support\AssetVersion::url('js/table-component.js') }}"></script>
<script src="{{ \App\Support\AssetVersion::url('js/email-logs.js') }}"></script>
@endpush
