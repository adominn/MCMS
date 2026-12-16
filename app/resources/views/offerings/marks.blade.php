@extends('layouts.app')
@section('title', __('Marks & Results') . ' — ' . $o->cohort_name)
@section('content')
<x-breadcrumb :crumbs="[
  __('My Micro-Credentials') => route('mcs'),
  $o->name_en => route('mcs.show', ['mc' => $mcId, 'tab' => 'ucreds']),
  $o->cohort_name => route('offerings.show', $o->id),
  __('Marks & Results') => null,
]" />

<div class="title">
  <div>
    <h1>{{ __('Cohort Marks & Results') }} &mdash; {{ $o->cohort_name }}</h1>
    <div class="sub">
      {{ $o->name_en }}@if(!empty($o->lecturer_name)) &middot; {{ $o->lecturer_name }}@endif &middot;
      {{ \Carbon\Carbon::parse($o->start_date)->format('d/m/Y') }} &ndash; {{ \Carbon\Carbon::parse($o->end_date)->format('d/m/Y') }} &middot;
      {{ $components->count() }} {{ __('assessment component(s)') }}
    </div>
  </div>
  <div class="act" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
    <a class="btn ter sm" href="{{ route('offerings.show', $o->id) }}">&larr; {{ __('Back to Cohort') }}</a>
    <a class="btn ter sm" href="{{ route('offerings.marks', ['id' => $o->id, 'export' => 'xlsx']) }}">{{ __('Export Excel (.xlsx)') }}</a>
    @if($isOwnerLecturer && $kpis['pending'] > 0 && in_array($o->status, ['running', 'ended'], true))
      <a class="btn pri sm" href="{{ route('mcs.show', ['mc' => $mcId, 'tab' => 'ucreds']) }}">+ {{ __('Import UCred CSV') }}</a>
    @elseif($kpis['total'] > 0 && $kpis['pending'] === 0)
      <span class="tag ok">{{ __('All marks imported') }}</span>
    @endif
  </div>
</div>

{{-- Bounded KPI Summary --}}
<div class="kpis" style="margin-bottom:18px">
  <div class="kpi">
    <div class="l">{{ __('Total Learners') }}</div>
    <div class="v">{{ $kpis['total'] }}</div>
    <div class="s">{{ __('Enrolled or completed') }}</div>
  </div>
  <div class="kpi">
    <div class="l">{{ __('Marks Imported') }}</div>
    <div class="v">{{ $kpis['imported'] }}</div>
    <div class="s">{{ __('Verified from UCred CSV') }}</div>
  </div>
  <div class="kpi">
    <div class="l">{{ __('Pending Marks') }}</div>
    <div class="v" @if($kpis['pending'] > 0) style="color:#b28900" @endif>{{ $kpis['pending'] }}</div>
    <div class="s">{{ $kpis['pending'] > 0 ? __('Awaiting CSV import') : __('None remaining') }}</div>
  </div>
  <div class="kpi">
    <div class="l">{{ __('Completed') }}</div>
    <div class="v">{{ $kpis['completed'] }}</div>
    <div class="s">{{ __('Credentials & ACRs issued') }}</div>
  </div>
  <div class="kpi">
    <div class="l">{{ __('Average Mark') }}</div>
    <div class="v">{{ $kpis['avg_weighted'] !== null ? mcms_num($kpis['avg_weighted'], 1).'%' : '-' }}</div>
    <div class="s">{{ $kpis['held'] > 0 ? $kpis['held'].' '.__('held (discrepancy)') : __('Cohort weighted mean') }}</div>
  </div>
</div>

{{-- Deputy Dean / Faculty Authority Mark Change Requests & Integrity Hold Governance --}}
@if(!empty($isDeputyDean) && ($pendingChangeRequests->isNotEmpty() || $openIntegrityCases->isNotEmpty()))
  @if($pendingChangeRequests->isNotEmpty())
    <div class="panel" id="pending-changes" style="margin-bottom:18px">
      <div class="hd" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
        <h2 style="margin:0">{{ __('Pending Mark Change Requests') }}</h2>
        <span class="tag warn">{{ $pendingChangeRequests->count() }} {{ __('pending decision') }}</span>
      </div>
      <div class="table-wrap">
        <table data-plain>
          <thead>
            <tr>
              <th>{{ __('Learner') }}</th>
              <th>{{ __('Component') }}</th>
              <th>{{ __('Score Change') }}</th>
              <th>{{ __('Reason & Requester') }}</th>
              <th>{{ __('Decision') }}</th>
            </tr>
          </thead>
          <tbody>
            @foreach($pendingChangeRequests as $chg)
              <tr>
                <td>
                  <strong>{{ $chg->learner_name }}</strong>
                  <div class="s muted"><code>{{ $chg->institution_id }}</code></div>
                </td>
                <td>{{ $chg->component_name }}</td>
                <td class="tabular">
                  <span class="muted">{{ mcms_num($chg->old_score) }}</span> &rarr;
                  <strong>{{ mcms_num($chg->new_score) }}</strong><span class="small muted">/{{ mcms_num($chg->max_mark) }}</span>
                </td>
                <td class="small">
                  <div>{{ $chg->reason }}</div>
                  <div class="muted">{{ __('Requested by:') }} {{ $chg->requester_name ?? '-' }} &middot; {{ \Carbon\Carbon::parse($chg->created_at)->format('d/m/Y H:i') }}</div>
                </td>
                <td>
                  @if((int) $chg->requested_by === (int) auth()->id())
                    <span class="tag muted">{{ __('Cannot approve own request') }}</span>
                  @else
                    <form method="post" action="{{ route('results.decide', [$o->id, $chg->id]) }}" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin:0">
                      @csrf
                      <input type="text" name="note" required minlength="5" maxlength="500" placeholder="{{ __('Decision note...') }}" style="height:32px;font-size:12.5px;min-width:180px;flex:1 1 180px;margin:0">
                      <button type="submit" name="decision" value="approve" class="btn pri sm">{{ __('Approve') }}</button>
                      <button type="submit" name="decision" value="reject" class="btn ter sm">{{ __('Reject') }}</button>
                    </form>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  @endif

  @if($openIntegrityCases->isNotEmpty())
    <div class="panel" id="open-integrity-cases" style="margin-bottom:18px">
      <div class="hd" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
        <h2 style="margin:0">{{ __('Open Integrity Cases') }}</h2>
        <span class="tag warn">{{ $openIntegrityCases->count() }} {{ __('open') }}</span>
      </div>
      <div class="table-wrap">
        <table data-plain>
          <thead>
            <tr>
              <th>{{ __('Learner') }}</th>
              <th>{{ __('Reason & Opened By') }}</th>
              <th>{{ __('Resolve Case') }}</th>
            </tr>
          </thead>
          <tbody>
            @foreach($openIntegrityCases as $case)
              <tr>
                <td>
                  <strong>{{ $case->learner_name }}</strong>
                  <div class="s muted"><code>{{ $case->institution_id }}</code></div>
                </td>
                <td class="small">
                  <div>{{ $case->reason }}</div>
                  <div class="muted">{{ __('Opened by:') }} {{ $case->opened_by_name ?? '-' }} &middot; {{ \Carbon\Carbon::parse($case->created_at)->format('d/m/Y H:i') }}</div>
                </td>
                <td>
                  <form method="post" action="{{ route('results.case', [$o->id, $case->id]) }}" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin:0">
                    @csrf
                    <input type="text" name="reason" required minlength="5" maxlength="1000" placeholder="{{ __('Resolution outcome...') }}" style="height:32px;font-size:12.5px;min-width:200px;flex:1 1 200px;margin:0">
                    <button type="submit" class="btn pri sm">{{ __('Resolve') }}</button>
                  </form>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  @endif
@endif

{{-- Fixed 6-Column Scalable Cohort Marks Table (zero horizontal overflow regardless of component count) --}}
<div class="panel" style="margin-bottom:18px">
  <div class="hd" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
      @foreach([
        'all' => __('All') . ' (' . $kpis['total'] . ')',
        'completed' => __('Completed') . ' (' . $kpis['completed'] . ')',
        'pending' => __('Pending') . ' (' . $kpis['pending'] . ')',
        'held' => __('Held') . ' (' . $kpis['held'] . ')',
      ] as $sk => $sl)
        <a class="btn {{ $statusFilter === $sk ? 'pri' : 'ter' }} sm" href="{{ route('offerings.marks', ['id' => $o->id, 'status' => $sk, 'q' => $search, 'sort' => $sort]) }}">{{ $sl }}</a>
      @endforeach
    </div>

    <form method="get" action="{{ route('offerings.marks', $o->id) }}" style="display:flex;gap:8px;align-items:center;flex-wrap:nowrap;margin:0">
      <input type="hidden" name="status" value="{{ $statusFilter }}">
      <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('Search learner or matric...') }}" style="height:32px;font-size:12.5px;width:210px;min-width:160px;flex:0 1 210px;margin:0">
      <select name="sort" onchange="this.form.submit()" aria-label="{{ __('Sort learners') }}" style="height:32px;font-size:12.5px;padding:0 28px 0 10px;width:auto;min-width:170px;flex:0 0 auto;margin:0">
        <option value="name" @selected($sort === 'name')>{{ __('Sort: Name A–Z') }}</option>
        <option value="score_desc" @selected($sort === 'score_desc')>{{ __('Sort: Highest Mark') }}</option>
        <option value="score_asc" @selected($sort === 'score_asc')>{{ __('Sort: Lowest Mark') }}</option>
      </select>
      <button type="submit" class="btn ter sm" style="flex:0 0 auto;height:32px">{{ __('Go') }}</button>
      @if($search !== '' || $statusFilter !== 'all')
        <a class="btn ghost sm" href="{{ route('offerings.marks', $o->id) }}" style="flex:0 0 auto;height:32px">{{ __('Reset') }}</a>
      @endif
    </form>
  </div>

  <div class="table-wrap">
    <table data-plain>
      <thead>
        <tr>
          <th style="width:24%">{{ __('Learner') }}</th>
          <th style="width:24%">{{ __('Assessments') }}</th>
          <th style="width:15%">{{ __('Attendance & Progress') }}</th>
          <th class="num" style="width:13%">{{ __('Weighted Total') }}</th>
          <th style="width:16%">{{ __('Outcome & Credential') }}</th>
          <th class="num" style="width:8%">{{ __('Action') }}</th>
        </tr>
      </thead>
      <tbody>
        @forelse($rows as $r)
          <tr>
            <td>
              <strong>{{ $r->learner_name }}</strong>
              <div class="s muted"><code>{{ $r->institution_id }}</code> &middot; <code>{{ $r->enrolment_ref }}</code></div>
            </td>
            <td>
              @if($r->components_graded === 0)
                <span class="small muted">{{ __('No marks yet') }}</span>
              @elseif($r->components_total <= 3)
                <div style="display:flex;gap:5px;flex-wrap:wrap">
                  @foreach($r->component_rows as $cr)
                    <span class="tag {{ $cr->passed === true ? 'ok' : ($cr->passed === false ? 'err' : 'muted') }}"
                          title="{{ $cr->name_en }} ({{ mcms_num($cr->weight_percent) }}% · Pass {{ mcms_num($cr->pass_mark) }}/{{ mcms_num($cr->max_mark) }})"
                          style="font-family:var(--mono);font-size:11px">
                      C{{ $cr->seq }}: {{ $cr->score !== null ? mcms_num($cr->score) : '-' }}
                    </span>
                  @endforeach
                </div>
              @else
                <span class="tag {{ $r->components_passed === $r->components_total ? 'ok' : 'warn' }}" style="font-family:var(--mono)">
                  {{ $r->components_passed }}/{{ $r->components_total }} {{ __('passed') }}
                </span>
              @endif
            </td>
            <td class="small tabular">
              <div>{{ $r->attendance_percent !== null ? mcms_num($r->attendance_percent).'% '.__('att') : __('Att: -') }}</div>
              <div class="muted">{{ $r->progress_percent !== null ? $r->progress_percent.'% '.__('prog') : __('Prog: -') }}</div>
            </td>
            <td class="num tabular">
              @if($r->weighted_percent !== null)
                <strong style="font-size:14px;color:{{ $r->weighted_percent >= 50 ? '#0e6027' : '#da1e28' }}">{{ mcms_num($r->weighted_percent, 1) }}%</strong>
                <div style="height:4px;background:#e2e8f0;border-radius:3px;overflow:hidden;margin-top:4px;margin-left:auto;max-width:86px">
                  <div style="height:100%;width:{{ min(100, $r->weighted_percent) }}%;background:{{ $r->weighted_percent >= 50 ? '#24a148' : '#da1e28' }}"></div>
                </div>
              @else
                <span class="muted">-</span>
              @endif
            </td>
            <td>
              @if($r->is_completed)
                <span class="tag ok">{{ __('Completed') }}</span>
                @if($r->credential_number)<div class="s muted"><code>{{ $r->credential_number }}</code></div>@endif
              @elseif($r->is_held)
                <span class="tag warn">{{ __('Held (Discrepancy)') }}</span>
              @elseif($r->has_verified)
                <span class="tag info">{{ __('Verified') }}</span>
              @else
                <span class="tag muted">{{ __('Awaiting CSV') }}</span>
              @endif
            </td>
            <td class="num">
              <button type="button" class="btn ter sm" data-open-action-modal="learner-mark-{{ $r->enrolment_id }}" aria-haspopup="dialog">
                {{ __('Details') }}
              </button>
            </td>
          </tr>
        @empty
          <tr>
            <td colspan="6" class="muted" style="text-align:center;padding:24px">
              {{ $search !== '' || $statusFilter !== 'all' ? __('No learners match the current filter.') : __('No learners enrolled in this cohort yet.') }}
            </td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>
  @if($rows->hasPages())
    <div style="padding:12px 16px;border-top:1px solid var(--hairline)">
      {{ $rows->links('pagination.simple') }}
    </div>
  @endif
</div>

{{-- Per-Learner Breakdown Popup Modals (Full Component Math + Credential Links + Mark Change Request) --}}
@foreach($rows as $r)
  @php
    $verifiedComps = collect($r->component_rows)->filter(fn ($cr) => $cr->result_id && $cr->status === 'verified')->values();
  @endphp
  <div id="learner-mark-{{ $r->enrolment_id }}" class="action-modal-backdrop" hidden role="dialog" aria-modal="true" aria-labelledby="lm-title-{{ $r->enrolment_id }}">
    <div class="action-modal-card" style="max-width:760px">
      <div class="action-modal-hd">
        <div>
          <h2 id="lm-title-{{ $r->enrolment_id }}" style="margin:0;font-size:16px">{{ $r->learner_name }}</h2>
          <div class="small muted" style="margin-top:2px">
            <code>{{ $r->institution_id }}</code> &middot; <code>{{ $r->enrolment_ref }}</code> &middot; {{ $o->cohort_name }}
          </div>
        </div>
        <div style="display:flex;align-items:center;gap:10px">
          @if($r->weighted_percent !== null)
            <span class="tag {{ $r->weighted_percent >= 50 ? 'ok' : 'err' }}" style="font-family:var(--mono);font-size:12.5px">
              {{ mcms_num($r->weighted_percent, 1) }}%
            </span>
          @endif
          <button type="button" class="action-modal-close" data-close-action-modal aria-label="{{ __('Close') }}">&times;</button>
        </div>
      </div>

      <div class="action-modal-body" style="padding:16px 20px">
        <div class="table-wrap" style="margin-bottom:14px">
          <table data-plain>
            <thead>
              <tr>
                <th>{{ __('Assessment Component') }}</th>
                <th class="num">{{ __('Score') }}</th>
                <th class="num">{{ __('Pass Mark') }}</th>
                <th class="num">{{ __('Weight') }}</th>
                <th class="num">{{ __('Contribution') }}</th>
                <th>{{ __('Result') }}</th>
              </tr>
            </thead>
            <tbody>
              @foreach($r->component_rows as $cr)
                <tr>
                  <td>
                    <strong>C{{ $cr->seq }}: {{ $cr->name_en }}</strong>
                    @if($cr->type_label)<div class="s muted">{{ $cr->type_label }}</div>@endif
                  </td>
                  <td class="num tabular">
                    @if($cr->score !== null)
                      <strong>{{ mcms_num($cr->score) }}</strong><span class="small muted">/{{ mcms_num($cr->max_mark) }}</span>
                    @else
                      <span class="muted">-</span>
                    @endif
                  </td>
                  <td class="num tabular small muted">&ge; {{ mcms_num($cr->pass_mark) }}</td>
                  <td class="num tabular">{{ mcms_num($cr->weight_percent) }}%</td>
                  <td class="num tabular"><strong>{{ $cr->contribution !== null ? mcms_num($cr->contribution, 1).'%' : '-' }}</strong></td>
                  <td>
                    @if($cr->passed === true)
                      <span class="tag ok">{{ __('Pass') }}</span>
                    @elseif($cr->passed === false)
                      <span class="tag err">{{ __('Below pass') }}</span>
                    @else
                      <span class="tag muted">{{ __('Pending') }}</span>
                    @endif
                    @if($cr->pending_change)
                      <div class="s" style="color:#b28900">{{ __('Change pending:') }} {{ mcms_num($cr->pending_change->new_score) }}</div>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
            <tfoot>
              <tr style="border-top:2px solid var(--hairline);font-weight:600">
                <td colspan="3" class="small">
                  {{ __('Attendance:') }} {{ $r->attendance_percent !== null ? mcms_num($r->attendance_percent).'%' : '-' }}
                  &middot; {{ __('Progress:') }} {{ $r->progress_percent !== null ? $r->progress_percent.'%' : '-' }}
                </td>
                <td class="num tabular">100%</td>
                <td class="num tabular">{{ $r->weighted_percent !== null ? mcms_num($r->weighted_percent, 1).'%' : '-' }}</td>
                <td>
                  @if($r->is_completed)
                    <span class="tag ok">{{ __('Completed') }}</span>
                  @elseif($r->is_held)
                    <span class="tag warn">{{ __('Held') }}</span>
                  @else
                    <span class="tag muted">{{ __('In progress') }}</span>
                  @endif
                </td>
              </tr>
            </tfoot>
          </table>
        </div>

        @if($r->credential_id)
          <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:10px 12px;background:var(--surface);border:1px solid var(--hairline);border-radius:4px;margin-bottom:14px">
            <div class="small">
              <strong>{{ __('Issued Credential:') }}</strong> <code>{{ $r->credential_number }}</code>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
              @if($r->credential_public_code)
                <a class="btn ter sm" href="{{ route('public.verify.mms', $r->credential_public_code) }}" target="_blank">{{ __('Open MMS (PDF)') }}</a>
                <a class="btn ter sm" href="{{ route('public.verify.show', $r->credential_public_code) }}" target="_blank">{{ __('Public Verify') }}</a>
              @endif
            </div>
          </div>
        @endif

        @if($isOwnerLecturer && $verifiedComps->isNotEmpty())
          <details style="border:1px solid var(--hairline);border-radius:4px;background:var(--surface);overflow:hidden">
            <summary style="padding:10px 14px;cursor:pointer;font-size:13px;font-weight:600;list-style:none">
              {{ __('Request Mark Correction (Result Change Request)') }}
            </summary>
            <div style="padding:12px 14px;background:#ffffff;border-top:1px solid var(--hairline)">
              <form method="post" action="{{ route('results.change', $verifiedComps->first()->result_id) }}" class="mark-change-form" style="display:flex;flex-direction:column;gap:10px">
                @csrf
                <div style="display:grid;grid-template-columns:minmax(0,1.4fr) 130px;gap:10px">
                  <div>
                    <label class="small" style="font-weight:600;display:block;margin-bottom:4px">{{ __('Component to amend') }}</label>
                    <select class="mark-change-comp" style="width:100%">
                      @foreach($verifiedComps as $vc)
                        <option value="{{ route('results.change', $vc->result_id) }}" data-max="{{ $vc->max_mark }}" data-cur="{{ $vc->score }}">
                          C{{ $vc->seq }}: {{ $vc->name_en }} ({{ __('current:') }} {{ mcms_num($vc->score) }}/{{ mcms_num($vc->max_mark) }})
                        </option>
                      @endforeach
                    </select>
                  </div>
                  <div>
                    <label class="small" style="font-weight:600;display:block;margin-bottom:4px">{{ __('New score') }} *</label>
                    <input type="number" name="new_score" step="0.5" min="0" max="{{ $verifiedComps->first()->max_mark }}" required style="width:100%;font-family:var(--mono)">
                  </div>
                </div>
                <div>
                  <label class="small" style="font-weight:600;display:block;margin-bottom:4px">{{ __('Reason for correction') }} *</label>
                  <input type="text" name="reason" required minlength="5" maxlength="1000" placeholder="{{ __('e.g. Transcription error in UCred quiz column') }}" style="width:100%">
                </div>
                <div style="display:flex;justify-content:flex-end">
                  <button type="submit" class="btn pri sm">{{ __('Submit Change Request') }}</button>
                </div>
              </form>
            </div>
          </details>
        @endif
      </div>
    </div>
  </div>
@endforeach

{{-- Collapsible Recent CSV Imports for this Cohort --}}
@if($imports->isNotEmpty())
  <details class="panel" style="padding:0">
    <summary class="hd" style="cursor:pointer;list-style:none;display:flex;align-items:center;justify-content:space-between;gap:10px">
      <div>
        <h2 style="margin:0;display:inline">{{ __('UCred CSV Import Log') }}</h2>
        <span class="small muted" style="margin-left:8px">{{ __('Click to expand') }}</span>
      </div>
      <span class="r"><span class="tag info">{{ $imports->count() }} {{ __('batch(es)') }}</span></span>
    </summary>
    <div class="table-wrap" style="border-top:1px solid var(--hairline)">
      <table data-plain>
        <thead><tr><th>{{ __('Batch') }}</th><th>{{ __('File') }}</th><th>{{ __('Status') }}</th><th class="num">{{ __('Staged / Rejected') }}</th><th class="num">{{ __('Report') }}</th></tr></thead>
        <tbody>
          @foreach($imports as $imp)
            <tr>
              <td><code>IMP-{{ $imp->id }}</code></td>
              <td class="small">{{ $imp->original_name }}</td>
              <td><span class="tag {{ $imp->status === 'accepted' ? 'ok' : ($imp->status === 'rejected' ? 'err' : 'warn') }}">{{ ucfirst(str_replace('_', ' ', (string) $imp->status)) }}</span></td>
              <td class="num tabular">{{ $imp->staged_count }} / {{ $imp->rejected_count }}</td>
              <td class="num"><a class="btn ter sm" href="{{ route('ucreds.report', $imp->id) }}">{{ __('View Report') }} &rarr;</a></td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </details>
@endif

<script>
document.querySelectorAll('.mark-change-comp').forEach(function (sel) {
  sel.addEventListener('change', function () {
    var form = this.closest('form');
    var opt = this.options[this.selectedIndex];
    if (form && opt) {
      form.action = opt.value;
      var scoreInp = form.querySelector('input[name="new_score"]');
      if (scoreInp && opt.getAttribute('data-max')) {
        scoreInp.max = opt.getAttribute('data-max');
      }
    }
  });
});
</script>
@endsection
