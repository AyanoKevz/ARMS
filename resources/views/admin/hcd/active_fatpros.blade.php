@extends('layouts.admin')

@section('title', 'Active FATPro')

@push('styles')
{{-- DataTables CSS --}}
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css">
<link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('css/table-component.css') }}">
@endpush

@php
    $adminRoleName = strtolower(\App\Support\AdminAccess::hcdRole(auth()->user()));

    // Accreditation Type belongs to the Evaluator / Team Lead workflow. The Training
    // Evaluator works FATPro training reports only, so the column would read the same
    // on every row for them — and their sidebar label stays "Active FatPro" to match.
    $showTypeColumn = in_array($adminRoleName, ['evaluator', 'team lead']);

    // In-Charge is useful to every HCD role: it says who to raise a FATPro with.
    $showInChargeColumn = in_array($adminRoleName, ['evaluator', 'team lead', 'training evaluator']);
@endphp

@section('content')
<div class="">
    <div class="page-title">
        <div class="title_left">
            <h3>{{ $showTypeColumn ? 'Active Accreditation Registry' : 'Active FATPro Registry' }}</h3>
        </div>
    </div>

    <div class="clearfix"></div>

    <div class="row">
            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            @if(session('error'))
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    {{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            <div class="x_panel">
                <div class="x_title">
                    <h2>First Aid Training Providers</h2>
                    <ul class="nav navbar-right panel_toolbox">
                        <li><a class="collapse-link"><i class="fas fa-chevron-up"></i></a></li>
                    </ul>
                    <div class="clearfix"></div>
                </div>
                
                <div class="x_content">
                    <div class="table-responsive">
                        <table id="fatpro_table" class="table table-striped table-bordered jambo_table bulk_action table-compact dynamic-table" style="width:100%">
                            <thead>
                                <tr class="headings">
                                    <th class="column-title">Accreditation No.</th>
                                    <th class="column-title">FATPro Name</th>
                                    @if($showTypeColumn)
                                    <th class="column-title">Accreditation Type</th>
                                    @endif
                                    <th class="column-title">Head Name</th>
                                    <th class="column-title">Email</th>
                                    @if($showInChargeColumn)
                                    <th class="column-title">In-Charge</th>
                                    @endif
                                    <th class="column-title text-center">Valid Until</th>
                                    <th class="column-title no-link last text-center no-sort"><span class="nobr">Action</span></th>
                                </tr>
                            </thead>

                            <tbody>
                                @foreach($accreditations as $acc)
                                    @php
                                        $user = $acc->user;
                                        $org = $user->organizationProfile;
                                    @endphp
                                    <tr class="even pointer">
                                        <td><strong>{{ $acc->accreditation_number }}</strong></td>
                                        <td>{{ $user->name }}</td>
                                        @if($showTypeColumn)
                                        <td>{{ $acc->accreditationType->name ?? '—' }}</td>
                                        @endif
                                        <td>{{ $org->head_name ?? '—' }}</td>
                                        <td>{{ $user->email }}</td>
                                        @if($showInChargeColumn)
                                        <td>{{ $acc->application?->assignedEvaluator?->name ?? 'Unassigned' }}</td>
                                        @endif
                                        <td class="text-center">
                                            <span class="badge bg-success text-white">
                                                {{ $acc->validity_date ? $acc->validity_date->format('M d, Y') : '—' }}
                                            </span>
                                        </td>
                                        <td class="last text-center" style="white-space:nowrap;">
                                            <a href="{{ route('admin.hcd.applications.show', $acc->application_id) }}"
                                               class="btn btn-info btn-xs m-0"
                                               title="View Application">
                                                <i class="fas fa-eye me-1"></i> View
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
{{-- jQuery (required by DataTables) --}}
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

{{-- DataTables Core --}}
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>

{{-- DataTables Extensions --}}
<script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>

{{-- Reusable Table Component JS --}}
<script src="{{ \App\Support\AssetVersion::url('js/table-component.js') }}"></script>
@endpush
