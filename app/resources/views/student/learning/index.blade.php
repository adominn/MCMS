@extends('layouts.app')
@section('title', __('My Micro-Credentials'))
@section('content')
<div class="title">
  <div>
    <h1>{{ __('My Micro-Credentials') }}</h1>
    <div class="sub">
      {{ auth()->user()->name }}@if(auth()->user()->institution_id) &middot; {{ auth()->user()->institution_id }}@endif &middot;
      {{ __('All enrolments, progress, credentials, MMS, and ABC credits in one place') }}
    </div>
  </div>
  <div class="act" style="display:flex;gap:8px;flex-wrap:wrap">
    <a class="btn sec sm" href="{{ route('credit', ['print' => 1]) }}" target="_blank">{{ __('Print credit statement') }}</a>
    <a class="btn primary sm" href="{{ route('catalogue') }}">{{ __('Find a micro-credential') }}</a>
  </div>
</div>

<div class="kpis">
  <div class="kpi">
    <div class="l">{{ __('Total Micro-Credentials') }}</div>
    <div class="v">{{ $kpis['total'] }}</div>
    <div class="s">{{ __('All enrolments (including withdrawn)') }}</div>
  </div>
  <div class="kpi">
    <div class="l">{{ __('Active / Awaiting Marks') }}</div>
    <div class="v">{{ $kpis['active'] }}</div>
    <div class="s">{{ __('Enrolled, in progress, or awaiting UCred import') }}</div>
  </div>
  <div class="kpi">
    <div class="l">{{ __('Completed') }}</div>
    <div class="v">{{ $kpis['completed'] }}</div>
    <div class="s">{{ __('Issued credentials & completed MCs') }}</div>
  </div>
  <div class="kpi">
    <div class="l">{{ __('Total Credits Earned') }}</div>
    <div class="v">{{ mcms_num($kpis['credits_earned']) }}</div>
    <div class="s">{{ mcms_num($kpis['deposited_credits']) }} {{ __('deposited in ABC') }}</div>
  </div>
  <div class="kpi">
    <div class="l">{{ __('Not Yet Deposited to ABC') }}</div>
    <div class="v">{{ mcms_num($kpis['undeposited_credits']) }}</div>
    <div class="s">{{ __('Credits earned awaiting consent or deposit') }}</div>
  </div>
</div>

@if($actionsNeeded->isNotEmpty())
<div class="panel" style="margin-bottom:20px;border-left:4px solid #0052ff">
  <div class="hd">
    <h2>{{ __('Action needed') }}</h2>
    <span class="r"><span class="tag info">{{ $actionsNeeded->count() }}</span></span>
  </div>
  <div class="bd" style="padding:10px 16px">
    <ul style="list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:8px">
      @foreach($actionsNeeded as $act)
        <li style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:6px 0;border-bottom:1px solid var(--hairline)">
          <div>
            <strong>{{ app()->getLocale() === 'ms' && !empty($act->name_ms) ? $act->name_ms : $act->name_en }}</strong>
            <span class="small muted">&middot; {{ $act->cohort_name }}</span>
            <div class="small muted">
              @if($act->lifecycle === 'payment_pending')
                {{ __('Registration payment pending') }} (RM {{ number_format($act->fee_amount, 2) }})
              @else
                {{ __('Academic Credit Record ready (:credits credits). Give consent to deposit to external ABC.', ['credits' => mcms_num($act->credits)]) }}
              @endif
            </div>
          </div>
          <a class="btn pri sm" href="{{ $act->action_url }}">{{ $act->action_label }} &rarr;</a>
        </li>
      @endforeach
    </ul>
  </div>
</div>
@endif

<div class="panel">
  <div class="hd" style="flex-wrap:wrap;gap:10px">
    <h2>{{ __('Enrolled & Completed Micro-Credentials') }}</h2>
    <div class="r" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      @if($depositFilter === 'undeposited')
        <a class="btn pri sm" href="{{ route('my-learning') }}">{{ __('Credit earned, not yet deposited') }} &times;</a>
      @else
        <a class="btn ter sm" href="{{ route('my-learning', ['deposit' => 'undeposited']) }}">
          {{ __('Credit earned, not yet deposited') }} ({{ mcms_num($kpis['undeposited_credits']) }} cr)
        </a>
      @endif
      @if($statusFilter !== '' || $feedbackPending || ($depositFilter !== '' && $depositFilter !== 'undeposited'))
        <a class="btn ghost sm" href="{{ route('my-learning') }}">{{ __('Clear filter') }}</a>
      @endif
      <span class="tag info">{{ $rows->total() }} / {{ $allCount }}</span>
    </div>
  </div>
  <div class="table-wrap">
    <table id="learner-mcs-table">
      <thead>
        <tr>
          <th>{{ __('Micro-Credential') }}</th>
          <th>{{ __('Category') }}</th>
          <th>{{ __('SLT & Credit') }}</th>
          <th>{{ __('Lifecycle Status') }}</th>
          <th>{{ __('Deposit State') }}</th>
          <th>{{ __('Cohort Dates') }}</th>
          <th class="num">{{ __('Action') }}</th>
        </tr>
      </thead>
      <tbody>
        @forelse($rows as $r)
          <tr>
            <td>
              <a href="{{ route('my-learning.show', $r->id) }}" style="font-weight:600">
                {{ app()->getLocale() === 'ms' && !empty($r->name_ms) ? $r->name_ms : $r->name_en }}
              </a>
              <div class="s muted">
                @if($r->mc_code)<code>{{ $r->mc_code }}</code> &middot; @endif
                {{ $r->cohort_name }}
                @if($r->lecturer_name) &middot; {{ $r->lecturer_name }}@endif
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
                  'deposited', 'credential_issued', 'completed' => 'ok',
                  'credit_earned', 'payment_pending', 'awaiting_marks', 'results_received' => 'warn',
                  'withdrawn' => 'muted',
                  default => 'info',
                };
              @endphp
              <span class="tag {{ $pillCls }}">{{ __($r->lifecycle_label) }}</span>
            </td>
            <td>
              <span class="tag {{ $r->deposit_state === 'deposited' ? 'ok' : ($r->deposit_state === 'non_credit' ? 'muted' : 'info') }}">
                {{ __($r->deposit_label) }}
              </span>
            </td>
            <td class="tabular small">
              {{ $r->start_date ? $r->start_date->format('d/m/Y') : '-' }}
              &ndash;
              {{ $r->end_date ? $r->end_date->format('d/m/Y') : '-' }}
            </td>
            <td class="num" style="white-space:nowrap">
              @if($r->action_label)
                <a class="btn pri sm" href="{{ $r->action_url }}" style="margin-right:4px">{{ $r->action_label }}</a>
              @endif
              <a class="btn ter sm" href="{{ route('my-learning.show', $r->id) }}">{{ __('Open') }} &rarr;</a>
            </td>
          </tr>
        @empty
          <tr>
            <td colspan="7" class="muted" style="text-align:center;padding:28px">
              {{ __('No micro-credentials match the current filter.') }}
              <a href="{{ route('catalogue') }}">{{ __('Browse catalogue') }}</a>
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
