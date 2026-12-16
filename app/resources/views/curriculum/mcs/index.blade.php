@extends('layouts.app')
@section('title', __('My Micro-Credentials'))
@section('content')
<div class="title">
  <div>
    <h1>{{ __('My Micro-Credentials') }}</h1>
    <div class="sub">
      {{ auth()->user()->name }} &middot;
      {{ __('Centralized workspace for proposals, versions, industry evidence, cohorts, UCred marks import, and quality review') }}
    </div>
  </div>
  <div class="act" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
    <button type="button"
      class="btn sec sm action-needed-btn {{ $actionsNeeded->isNotEmpty() ? 'has-actions' : '' }}"
      data-open-action-modal="lecturer-actions-modal"
      aria-haspopup="dialog"
      aria-controls="lecturer-actions-modal">
      @if($actionsNeeded->isNotEmpty())
        <span class="ping-dot" aria-hidden="true"></span>
      @endif
      <span>{{ __('Action needed') }}</span>
      @if($actionsNeeded->isNotEmpty())
        <span class="action-count-pill">{{ $actionsNeeded->count() }}</span>
      @endif
    </button>
    <a class="btn sec sm" href="{{ route('ucreds') }}">{{ __('UCred CSV Import') }}</a>
    <a class="btn primary sm" href="{{ route('proposals.new') }}">+ {{ __('New Proposal') }}</a>
  </div>
</div>

<div class="kpis">
  <div class="kpi">
    <div class="l">{{ __('Total Micro-Credentials') }}</div>
    <div class="v">{{ $kpis['total'] }}</div>
    <div class="s">{{ __('Owned by you') }}</div>
  </div>
  <div class="kpi">
    <div class="l">{{ __('Drafts & Returned') }}</div>
    <div class="v">{{ $kpis['drafts'] }}</div>
    <div class="s">{{ __('Editable proposals') }}</div>
  </div>
  <div class="kpi">
    <div class="l">{{ __('In Review / Approval') }}</div>
    <div class="v">{{ $kpis['in_approval'] }}</div>
    <div class="s">{{ __('Submitted, endorsed, or pending approval') }}</div>
  </div>
  <div class="kpi">
    <div class="l">{{ __('Approved & Active') }}</div>
    <div class="v">{{ $kpis['approved_running'] }}</div>
    <div class="s">{{ __('Ready or running cohorts') }}</div>
  </div>
  <div class="kpi">
    <div class="l">{{ __('Awaiting UCred Import') }}</div>
    <div class="v">{{ $kpis['awaiting_import'] }}</div>
    <div class="s">{{ __('Ended cohorts needing CSV marks') }}</div>
  </div>
</div>

{{-- Action Needed Popup Modal --}}
<div id="lecturer-actions-modal" class="action-modal-backdrop" hidden role="dialog" aria-modal="true" aria-labelledby="lecturer-actions-modal-title">
  <div class="action-modal-card">
    <div class="action-modal-hd">
      <h2 id="lecturer-actions-modal-title">
        @if($actionsNeeded->isNotEmpty())
          <span class="ping-dot" aria-hidden="true"></span>
        @endif
        <span>{{ __('Action needed') }}</span>
        @if($actionsNeeded->isNotEmpty())
          <span class="action-count-pill">{{ $actionsNeeded->count() }}</span>
        @endif
      </h2>
      <button type="button" class="action-modal-close" data-close-action-modal aria-label="{{ __('Close') }}">&times;</button>
    </div>
    <div class="action-modal-body">
      @if($actionsNeeded->isNotEmpty())
        <ul class="action-modal-list">
          @foreach($actionsNeeded as $act)
            <li class="action-modal-item">
              <div style="min-width:0;flex:1">
                <strong>{{ app()->getLocale() === 'ms' && !empty($act->name_ms) ? $act->name_ms : $act->name_en }}</strong>
                <span class="small muted">&middot; v{{ $act->version_no }}</span>
                <div class="small muted" style="margin-top:2px">
                  @if($act->lifecycle === 'returned')
                    {{ __('Proposal returned for amendment — address reviewer feedback and resubmit.') }}
                  @else
                    {{ __(':count cohort(s) ended with enrolled learners awaiting UCred CSV marks import.', ['count' => $act->awaiting_import_count]) }}
                  @endif
                </div>
              </div>
              <a class="btn pri sm" href="{{ $act->action_url }}" style="flex-shrink:0">{{ $act->action_label }} &rarr;</a>
            </li>
          @endforeach
        </ul>
      @else
        <div class="muted" style="text-align:center;padding:28px 12px">
          {{ __('All caught up — no pending actions right now.') }}
        </div>
      @endif
    </div>
  </div>
</div>

<div class="panel">
  <div class="hd" style="flex-wrap:wrap;gap:10px">
    <h2>{{ __('All My Micro-Credentials') }}</h2>
    <div class="r" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      @if($needsImport)
        <a class="btn pri sm" href="{{ route('mcs') }}">{{ __('Awaiting UCred import') }} &times;</a>
      @else
        <a class="btn ter sm" href="{{ route('mcs', ['needs_import' => 1]) }}">
          {{ __('Awaiting UCred import') }} ({{ $kpis['awaiting_import'] }})
        </a>
      @endif
      @if($statusFilter !== '')
        <a class="btn ghost sm" href="{{ route('mcs') }}">{{ __('Clear filter') }}</a>
      @endif
      <span class="tag info">{{ $rows->total() }} / {{ $allCount }}</span>
    </div>
  </div>
  <div class="table-wrap">
    <table id="lecturer-mcs-table">
      <thead>
        <tr>
          <th>{{ __('Micro-Credential') }}</th>
          <th>{{ __('Category') }}</th>
          <th>{{ __('SLT & Credit') }}</th>
          <th>{{ __('Lifecycle Status') }}</th>
          <th class="num">{{ __('Cohorts') }}</th>
          <th>{{ __('Updated') }}</th>
          <th class="num">{{ __('Action') }}</th>
        </tr>
      </thead>
      <tbody>
        @forelse($rows as $r)
          @php
            $mcTitle = app()->getLocale() === 'ms' && !empty($r->name_ms) ? $r->name_ms : $r->name_en;
          @endphp
          <tr>
            <td data-sort-value="{{ $mcTitle }}">
              <div style="display:flex;align-items:center;gap:10px">
                <x-badge :category="$r->category" :size="40" :code="$r->mc_code" :image="$r->badge_image_path ?? null" />
                <div>
                  <a href="{{ route('mcs.show', $r->id) }}" style="font-weight:600">
                    {{ $mcTitle }}
                  </a>
                  <div class="s muted">
                    @if($r->mc_code)<code>{{ $r->mc_code }}</code> &middot; @endif
                    v{{ $r->version_no }}
                    @if($r->ptj_code) &middot; {{ $r->ptj_code }}@endif
                  </div>
                </div>
              </div>
            </td>
            <td><span class="tag">{{ strtoupper($r->category) }}</span></td>
            <td class="tabular">
              <strong>{{ $r->slt }} SLT</strong>
              <div class="s muted">
                @if($r->is_creditable && $r->credits > 0)
                  {{ mcms_num($r->credits) }} {{ __('credits') }}
                @else
                  {{ __('Non-credit') }}
                @endif
              </div>
            </td>
            <td>
              @php
                $pillCls = match ($r->lifecycle) {
                  'approved', 'offering_active' => 'ok',
                  'returned', 'awaiting_import', 'not_approved' => 'warn',
                  'draft' => 'muted',
                  default => 'info',
                };
              @endphp
              <span class="tag {{ $pillCls }}">{{ __($r->lifecycle_label) }}</span>
            </td>
            <td class="num tabular">
              <strong>{{ $r->cohort_count }}</strong>
              @if($r->awaiting_import_count > 0)
                <div class="s" style="color:var(--warn-ink, #735700)">{{ $r->awaiting_import_count }} {{ __('needs CSV') }}</div>
              @endif
            </td>
            <td class="tabular small muted">{{ $r->updated_at ? $r->updated_at->format('d/m/Y') : '-' }}</td>
            <td class="num" style="white-space:nowrap">
              @if($r->action_label)
                <a class="btn pri sm" href="{{ $r->action_url }}" style="margin-right:4px">{{ $r->action_label }}</a>
              @endif
              @if($r->version_status === 'draft')
                <form method="post" action="{{ route('proposals.destroy', $r->latest_version_id) }}" data-confirm="{{ __('Delete this draft proposal?') }}|{{ __('This draft proposal will be permanently removed. This action cannot be undone.') }}" data-danger style="display:inline;margin:0 4px 0 0">
                  @csrf
                  @method('DELETE')
                  <button type="submit" class="btn danger ghost sm">{{ __('Delete') }}</button>
                </form>
              @endif
              <a class="btn ter sm" href="{{ route('mcs.show', $r->id) }}">{{ __('Open') }} &rarr;</a>
            </td>
          </tr>
        @empty
          <tr>
            <td colspan="7" class="muted" style="text-align:center;padding:28px">
              {{ __('No micro-credentials match the current filter.') }}
              <a href="{{ route('proposals.new') }}">{{ __('Create a new proposal') }}</a>
            </td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>
  @if($rows->hasPages())
    <div class="bd" style="border-top:1px solid var(--hairline)">
      {{ $rows->links('pagination.simple') }}
    </div>
  @endif
</div>
@endsection
