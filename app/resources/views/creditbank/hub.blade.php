@extends('layouts.app')
@section('title', __('My Credit'))
@section('content')
<div class="title">
  <div>
    <h1>{{ __('My Credit') }}</h1>
    <div class="sub">
      {{ auth()->user()->name }}@if(auth()->user()->institution_id) &middot; {{ auth()->user()->institution_id }}@endif &middot;
      {{ __('Academic Credit Records (ACR), External ABC deposits, credit transfers, and degree stacking') }}
    </div>
  </div>
  <div class="act" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
    <button type="button"
      class="btn sec sm action-needed-btn {{ $consentPending->isNotEmpty() ? 'has-actions' : '' }}"
      data-open-action-modal="credit-actions-modal"
      aria-haspopup="dialog"
      aria-controls="credit-actions-modal">
      @if($consentPending->isNotEmpty())
        <span class="ping-dot" aria-hidden="true"></span>
      @endif
      <span>{{ __('Action needed') }}</span>
      @if($consentPending->isNotEmpty())
        <span class="action-count-pill">{{ $consentPending->count() }}</span>
      @endif
    </button>
    <a class="btn sec sm" href="{{ route('credit', ['print' => 1]) }}" target="_blank">{{ __('Print Credit Statement') }}</a>
    <a class="btn primary sm" href="{{ route('transfer.create') }}">+ {{ __('Apply Credit Transfer') }}</a>
  </div>
</div>

{{-- Action Needed Popup Modal (Pending ABC Deposit Consents) --}}
<div id="credit-actions-modal" class="action-modal-backdrop" hidden role="dialog" aria-modal="true" aria-labelledby="credit-actions-modal-title">
  <div class="action-modal-card">
    <div class="action-modal-hd">
      <h2 id="credit-actions-modal-title">
        @if($consentPending->isNotEmpty())
          <span class="ping-dot" aria-hidden="true"></span>
        @endif
        <span>{{ __('Credit Action Needed') }}</span>
        @if($consentPending->isNotEmpty())
          <span class="action-count-pill">{{ $consentPending->count() }}</span>
        @endif
      </h2>
      <button type="button" class="action-modal-close" data-close-action-modal aria-label="{{ __('Close') }}">&times;</button>
    </div>
    <div class="action-modal-body">
      @if($consentPending->isNotEmpty())
        <ul class="action-modal-list">
          @foreach($consentPending as $cp)
            <li class="action-modal-item">
              <div style="min-width:0;flex:1">
                <strong>{{ app()->getLocale() === 'ms' && !empty($cp->name_ms) ? $cp->name_ms : $cp->name_en }}</strong>
                <div class="small muted" style="margin-top:2px">
                  <code>{{ $cp->reference }}</code> &middot; {{ mcms_num($cp->credits) }} {{ __('credits') }}
                  @if($cp->slt_hours) &middot; {{ $cp->slt_hours }} SLT @endif
                  &middot; {{ __('Awaiting your consent to deposit to external ABC.') }}
                </div>
              </div>
              <form method="post" action="{{ route('credit.consent', $cp->id) }}" style="display:inline-flex;gap:6px;flex-wrap:wrap;margin:0">
                @csrf
                <input type="hidden" name="redirect_to" value="my_credit">
                <button type="submit" name="decision" value="given" class="btn pri sm">{{ __('Give consent') }}</button>
                <button type="submit" name="decision" value="postponed" class="btn ter sm">{{ __('Postpone (14d)') }}</button>
                <button type="submit" name="decision" value="declined" class="btn danger ghost sm">{{ __('Decline') }}</button>
              </form>
            </li>
          @endforeach
        </ul>
      @else
        <div class="muted" style="text-align:center;padding:28px 12px">
          {{ __('All caught up — no Academic Credit Records awaiting your consent.') }}
        </div>
      @endif
    </div>
  </div>
</div>

{{-- Persistent Credit KPI Bar --}}
<div class="kpis" style="margin-bottom:20px">
  <div class="kpi">
    <div class="l">{{ __('Total Credits Earned') }}</div>
    <div class="v">{{ mcms_num($kpis['earned']) }}</div>
    <div class="s">{{ $acrs->count() }} {{ __('Academic Credit Record(s)') }}</div>
  </div>
  <div class="kpi">
    <div class="l">{{ __('Deposited to External ABC') }}</div>
    <div class="v">{{ mcms_num($kpis['deposited']) }}</div>
    <div class="s">{{ $depositedList->count() }} {{ __('record(s) with ABC Ref') }}</div>
  </div>
  <div class="kpi">
    <div class="l">{{ __('Awaiting Consent / Deposit') }}</div>
    <div class="v">{{ mcms_num($kpis['undeposited']) }}</div>
    <div class="s">{{ $consentPending->count() }} {{ __('awaiting consent') }} &middot; {{ $depositQueue->count() }} {{ __('queued') }}</div>
  </div>
  <div class="kpi">
    <div class="l">{{ __('Transferred / Redeemed') }}</div>
    <div class="v">{{ mcms_num($kpis['transferred']) }}</div>
    <div class="s">{{ mcms_num($kpis['provisional']) }} {{ __('provisional') }} &middot; {{ mcms_num($kpis['redeemed']) }} {{ __('redeemed') }}</div>
  </div>
  <div class="kpi">
    <div class="l">{{ __('Available to Stack') }}</div>
    <div class="v">{{ mcms_num($kpis['available']) }}</div>
    <div class="s">{{ __('Deposited & valid (:yrs yrs)', ['yrs' => $years]) }}</div>
  </div>
</div>

{{-- 5 Horizontal Credit Sub-Section Tabs --}}
<div data-tabs data-default-tab="{{ $activeTab }}">
  <nav class="tabs" aria-label="{{ __('My Credit sections') }}">
    <button type="button" data-tab="ledger" class="{{ $activeTab === 'ledger' ? 'on' : '' }}">{{ __('Credit Ledger (ACR)') }} <span class="muted">{{ $acrs->count() }}</span></button>
    <button type="button" data-tab="abc" class="{{ $activeTab === 'abc' ? 'on' : '' }}">{{ __('External ABC Deposits') }} <span class="muted">{{ $depositedList->count() }}</span></button>
    <button type="button" data-tab="transfers" class="{{ $activeTab === 'transfers' ? 'on' : '' }}">{{ __('Credit Transfers') }} <span class="muted">{{ $transfers->count() }}</span></button>
    <button type="button" data-tab="stacking" class="{{ $activeTab === 'stacking' ? 'on' : '' }}">{{ __('Degree Stacking & Cap') }}</button>
    <button type="button" data-tab="statements" class="{{ $activeTab === 'statements' ? 'on' : '' }}">{{ __('Credit Statements') }}</button>
  </nav>

  {{-- TAB 1: Credit Ledger (ACR) --}}
  <div data-pane="ledger" @if($activeTab !== 'ledger') hidden @endif>
    <div class="panel">
      <div class="hd" style="flex-wrap:wrap;gap:10px">
        <h2>{{ __('Academic Credit Record (ACR) Ledger') }}</h2>
        <div class="r" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
          @if($ledgerFilter !== 'all')
            <a class="btn ghost sm" href="{{ route('credit', ['tab' => 'ledger']) }}">{{ __('Show all records') }}</a>
          @endif
          <span class="tag {{ $kpis['undeposited'] > 0 ? 'warn' : 'ok' }}">
            {{ __('Not yet deposited to ABC:') }} {{ mcms_num($kpis['undeposited']) }} {{ __('cr') }}
          </span>
        </div>
      </div>
      <div class="table-wrap">
        <table id="my-credit-ledger" data-per-page="10" data-search-placeholder="{{ __('Search micro-credential, ACR or ABC ref...') }}">
          <thead>
            <tr>
              <th>{{ __('Micro-Credential & ACR') }}</th>
              <th data-filter-type="select">{{ __('Category') }}</th>
              <th class="num">{{ __('SLT & Credits') }}</th>
              <th>{{ __('MQF / QV') }}</th>
              <th data-filter-type="select" data-filter-options="{{ __('Credit earned') }}|{{ __('Consent pending') }}|{{ __('Deposit submitted') }}|{{ __('Deposited') }}|{{ __('Non-credit') }}">{{ __('Deposit State') }}</th>
              <th data-filter-type="select">{{ __('Credit Status') }}</th>
              <th>{{ __('Expiry') }}</th>
              <th class="num">{{ __('Action') }}</th>
            </tr>
          </thead>
          <tbody>
            @forelse($filteredAcrs as $r)
              @php
                $depTag = match (true) {
                  (float) $r->credits <= 0 || ($r->category ?? '') === 'mce' => ['muted', __('Non-credit')],
                  $r->status === 'deposited' => ['ok', __('Deposited')],
                  $r->status === 'consent_given' => ['info', __('Deposit submitted')],
                  in_array($r->status, ['verified', 'consent_declined', 'consent_postponed', 'correction'], true) => ['warn', __('Consent pending')],
                  default => ['info', __('Credit earned')],
                };
                $csTag = match ($r->credit_status ?? '') {
                  'available' => 'ok',
                  'provisional' => 'info',
                  'redeemed' => 'ok',
                  'expired' => 'err',
                  default => 'muted',
                };
              @endphp
              <tr>
                <td>
                  <strong>{{ app()->getLocale() === 'ms' && !empty($r->name_ms) ? $r->name_ms : $r->name_en }}</strong>
                  <div class="s muted">
                    <code>{{ $r->reference }}</code>
                    @if($r->mc_code) &middot; <code>{{ $r->mc_code }}</code>@endif
                    @if($r->abc_reference) &middot; ABC: <code>{{ $r->abc_reference }}</code>@endif
                  </div>
                </td>
                <td><span class="tag">{{ strtoupper((string) $r->category) }}</span></td>
                <td class="num tabular">
                  <strong>{{ mcms_num($r->credits) }} cr</strong>
                  @if($r->slt_hours)<div class="s muted">{{ $r->slt_hours }} SLT</div>@endif
                </td>
                <td class="small">
                  {{ $r->mqf_level ? 'MQF '.$r->mqf_level : '-' }}
                  @if($r->qv_reference)<div class="s muted">QV: {{ $r->qv_reference }}</div>@endif
                </td>
                <td><span class="tag {{ $depTag[0] }}">{{ $depTag[1] }}</span></td>
                <td>
                  @if($r->credit_status)
                    <span class="tag {{ $csTag }}">{{ __($creditStatus[$r->credit_status] ?? ucfirst($r->credit_status)) }}</span>
                  @else
                    <span class="muted">-</span>
                  @endif
                </td>
                <td class="tabular small muted">{{ $r->credit_expiry ? \Carbon\Carbon::parse($r->credit_expiry)->format('d/m/Y') : '-' }}</td>
                <td class="num" style="white-space:nowrap">
                  @if($r->enrolment_id)
                    <a class="btn ter sm" href="{{ route('my-learning.show', ['enrolment' => $r->enrolment_id, 'tab' => 'credit']) }}">{{ __('Open MC') }}</a>
                  @endif
                  <a class="btn ter sm" href="{{ route('credit.acr', [$r->id, 'print' => 1]) }}" target="_blank">{{ __('ACR PDF') }}</a>
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="8" class="muted" style="text-align:center;padding:24px">
                  {{ __('No Academic Credit Records match this filter yet.') }}
                </td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>

  {{-- TAB 2: External ABC Deposits --}}
  <div data-pane="abc" @if($activeTab !== 'abc') hidden @endif>
    <div class="note info" style="margin-bottom:16px">
      <strong>{{ __('External National ABC Boundary:') }}</strong>
      {{ __('UTeM MCMS stores your verified Academic Credit Record (ACR) and exports approved batches to the external National Academic Bank of Credit (ABC) only after you give explicit consent. Depositing credits into ABC is for storage only and does not automatically grant credit transfer. Deposited credits carry a nominal :years-year validity, subject to the target programme curriculum remaining current.', ['years' => $years ?? 10]) }}
    </div>

    {{-- Queued for CODL Batch Export --}}
    @if($depositQueue->isNotEmpty())
      <div class="panel" style="margin-bottom:16px">
        <div class="hd">
          <h2>{{ __('Queued for CODL ABC Batch Export') }}</h2>
          <span class="r"><span class="tag info">{{ $depositQueue->count() }}</span></span>
        </div>
        <div class="table-wrap">
          <table data-plain>
            <thead>
              <tr>
                <th>{{ __('Micro-Credential & ACR') }}</th>
                <th class="num">{{ __('Credits') }}</th>
                <th>{{ __('Queue Status') }}</th>
                <th>{{ __('Updated') }}</th>
              </tr>
            </thead>
            <tbody>
              @foreach($depositQueue as $dq)
                <tr>
                  <td>
                    <strong>{{ app()->getLocale() === 'ms' && !empty($dq->name_ms) ? $dq->name_ms : $dq->name_en }}</strong>
                    <div class="s muted"><code>{{ $dq->reference }}</code></div>
                  </td>
                  <td class="num tabular"><strong>{{ mcms_num($dq->credits) }} cr</strong></td>
                  <td><span class="tag info">{{ __($acrStatus[$dq->status] ?? ucfirst($dq->status)) }}</span></td>
                  <td class="tabular small muted">{{ $dq->updated_at ? \Carbon\Carbon::parse($dq->updated_at)->format('d/m/Y') : '-' }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    @endif

    {{-- Deposited to External ABC --}}
    <div class="panel">
      <div class="hd">
        <h2>{{ __('Deposited in External ABC') }}</h2>
        <span class="r"><span class="tag ok">{{ $depositedList->count() }} {{ __('deposited') }}</span></span>
      </div>
      <div class="table-wrap">
        <table data-plain>
          <thead>
            <tr>
              <th>{{ __('Micro-Credential & ACR') }}</th>
              <th>{{ __('ABC Reference') }}</th>
              <th>{{ __('Batch Ref') }}</th>
              <th class="num">{{ __('Credits') }}</th>
              <th>{{ __('Deposit Date') }}</th>
              <th>{{ __('Expiry Date') }}</th>
              <th>{{ __('Credit Status') }}</th>
            </tr>
          </thead>
          <tbody>
            @forelse($depositedList as $dp)
              <tr>
                <td>
                  <strong>{{ app()->getLocale() === 'ms' && !empty($dp->name_ms) ? $dp->name_ms : $dp->name_en }}</strong>
                  <div class="s muted"><code>{{ $dp->reference }}</code></div>
                </td>
                <td><code>{{ $dp->abc_reference ?: '-' }}</code></td>
                <td class="small muted">{{ $dp->batch_reference ?: '-' }}</td>
                <td class="num tabular"><strong>{{ mcms_num($dp->credits) }} cr</strong></td>
                <td class="tabular small">{{ $dp->deposit_date ? \Carbon\Carbon::parse($dp->deposit_date)->format('d/m/Y') : '-' }}</td>
                <td class="tabular small muted">{{ $dp->credit_expiry ? \Carbon\Carbon::parse($dp->credit_expiry)->format('d/m/Y') : '-' }}</td>
                <td><span class="tag {{ ($dp->credit_status ?? '') === 'available' ? 'ok' : 'info' }}">{{ __($creditStatus[$dp->credit_status ?? ''] ?? ucfirst((string) ($dp->credit_status ?? 'available'))) }}</span></td>
              </tr>
            @empty
              <tr>
                <td colspan="7" class="muted" style="text-align:center;padding:24px">
                  {{ __('No credits have been deposited to the external ABC yet.') }}
                </td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>

  {{-- TAB 3: Credit Transfers --}}
  <div data-pane="transfers" @if($activeTab !== 'transfers') hidden @endif>
    <div class="panel">
      <div class="hd">
        <h2>{{ __('My Credit Transfer Applications') }}</h2>
        <a class="btn pri sm" href="{{ route('transfer.create') }}">+ {{ __('New Transfer Application') }}</a>
      </div>
      <div class="table-wrap">
        <table data-plain>
          <thead>
            <tr>
              <th>{{ __('Reference') }}</th>
              <th>{{ __('Target Programme') }}</th>
              <th>{{ __('Target Courses') }}</th>
              <th class="num">{{ __('Requested / Approved') }}</th>
              <th>{{ __('Status') }}</th>
              <th>{{ __('Submitted') }}</th>
              <th class="num">{{ __('Action') }}</th>
            </tr>
          </thead>
          <tbody>
            @forelse($transfers as $t)
              @php
                $tLines = $transferLinesByApp->get($t->id, collect());
                $reqCr = (float) $tLines->sum('credits_requested');
                $appCr = (float) $tLines->sum('credits_approved');
                $tCls = match ($t->status) {
                  'approved', 'partially_approved' => 'ok',
                  'rejected', 'withdrawn' => 'err',
                  'more_evidence' => 'warn',
                  default => 'info',
                };
              @endphp
              <tr>
                <td><code style="font-weight:600">{{ $t->reference }}</code></td>
                <td>
                  <strong>{{ $t->programme_code }}</strong> &middot; {{ $t->programme_name }}
                </td>
                <td class="small">
                  @if($tLines->isNotEmpty())
                    {{ $tLines->pluck('target_course_code')->filter()->implode(', ') ?: $tLines->count().' '.__('course(s)') }}
                  @else
                    <span class="muted">-</span>
                  @endif
                </td>
                <td class="num tabular">
                  <strong>{{ mcms_num($reqCr) }} cr</strong>
                  @if($appCr > 0)<div class="s" style="color:#0e6027">{{ mcms_num($appCr) }} {{ __('approved') }}</div>@endif
                </td>
                <td><span class="tag {{ $tCls }}">{{ __($transferStatus[$t->status] ?? ucfirst(str_replace('_', ' ', (string) $t->status))) }}</span></td>
                <td class="tabular small muted">{{ $t->applied_at ? \Carbon\Carbon::parse($t->applied_at)->format('d/m/Y') : '-' }}</td>
                <td class="num"><a class="btn ter sm" href="{{ route('transfer.show', $t->id) }}">{{ __('Open') }} &rarr;</a></td>
              </tr>
            @empty
              <tr>
                <td colspan="7" class="muted" style="text-align:center;padding:24px">
                  {{ __('No credit transfer applications submitted yet.') }}
                  <a href="{{ route('transfer.create') }}" style="margin-left:6px;font-weight:600">{{ __('Start an application') }} &rarr;</a>
                </td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>

  {{-- TAB 4: Degree Stacking & MQA 30% Cap --}}
  <div data-pane="stacking" @if($activeTab !== 'stacking') hidden @endif>
    @php
      $defaultCapPct = 30;
      $defaultProgCredits = 120;
    @endphp
    <div class="panel" style="margin-bottom:16px">
      <div class="hd">
        <h2>{{ __('Degree Stacking Progress & MQA Credit Transfer Cap') }}</h2>
        <div class="r" style="display:flex;gap:8px;flex-wrap:wrap">
          <a class="btn ter sm" href="{{ route('plan.mine') }}">{{ __('My Degree Plan') }} &rarr;</a>
          <a class="btn ter sm" href="{{ route('programmes.index') }}">{{ __('Degree Programmes') }}</a>
          <a class="btn ter sm" href="{{ route('equivalences') }}">{{ __('Course Equivalences') }}</a>
        </div>
      </div>
      <div class="bd">
        @if($plans->isNotEmpty())
          <div style="display:flex;flex-direction:column;gap:14px">
            @foreach($plans as $pl)
              @php
                $progTotal = max(1, (int) ($pl->total_credits ?: $defaultProgCredits));
                $capPct = (int) ($pl->transfer_limit_percent ?: $defaultCapPct);
                $capCredits = round($progTotal * ($capPct / 100), 1);
                $stackedCr = max((float) ($pl->transfer_credits ?? 0), (float) $kpis['transferred']);
                $capUsedPct = min(100, $capCredits > 0 ? round(($stackedCr / $capCredits) * 100, 1) : 0);
                $degPct = min(100, round(($stackedCr / $progTotal) * 100, 1));
              @endphp
              <div style="border:1px solid var(--color-card-border, #090a0f);border-radius:6px;padding:16px;background:#ffffff">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:12px">
                  <div>
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                      <span class="tag" style="font-family:var(--mono)">{{ $pl->programme_code }}</span>
                      @if($pl->faculty_code)<span class="tag info">{{ $pl->faculty_code }}</span>@endif
                      <span class="tag {{ $pl->status === 'approved' ? 'ok' : 'warn' }}">{{ ucfirst((string) $pl->status) }}</span>
                    </div>
                    <h3 style="margin:6px 0 2px;font-size:15px">{{ $pl->programme_name }}</h3>
                    <div class="small muted">Plan Ref: <code>{{ $pl->reference }}</code> &middot; {{ $progTotal }} {{ __('total programme credits') }} &middot; MQF {{ $pl->mqf_level }}</div>
                  </div>
                  <a class="btn ter sm" href="{{ route('plan.mine') }}">{{ __('Open Plan') }} &rarr;</a>
                </div>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px">
                  <div style="padding:12px;background:var(--surface);border-radius:4px">
                    <div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:6px">
                      <strong>{{ __('MQA :pct% Transfer Cap', ['pct' => $capPct]) }}</strong>
                      <span class="tabular"><strong>{{ mcms_num($stackedCr) }} / {{ mcms_num($capCredits) }} cr</strong> ({{ $capUsedPct }}%)</span>
                    </div>
                    <div style="height:8px;background:#e2e8f0;border-radius:4px;overflow:hidden">
                      <div style="height:100%;width:{{ $capUsedPct }}%;background:{{ $capUsedPct >= 95 ? '#da1e28' : '#0052ff' }}"></div>
                    </div>
                    <div class="small muted" style="margin-top:6px">
                      {{ __('Remaining transferable headroom: :rem credits', ['rem' => mcms_num(max(0, $capCredits - $stackedCr))]) }}
                    </div>
                  </div>
                  <div style="padding:12px;background:var(--surface);border-radius:4px">
                    <div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:6px">
                      <strong>{{ __('Overall Degree Contribution') }}</strong>
                      <span class="tabular"><strong>{{ mcms_num($stackedCr) }} / {{ $progTotal }} cr</strong> ({{ $degPct }}%)</span>
                    </div>
                    <div style="height:8px;background:#e2e8f0;border-radius:4px;overflow:hidden">
                      <div style="height:100%;width:{{ $degPct }}%;background:#24a148"></div>
                    </div>
                    <div class="small muted" style="margin-top:6px">
                      {{ __('Earned MC credits available to stack: :avail credits', ['avail' => mcms_num($kpis['earned'])]) }}
                    </div>
                  </div>
                </div>
              </div>
            @endforeach
          </div>
        @else
          @php
            $benchCap = round($defaultProgCredits * ($defaultCapPct / 100), 1);
            $benchPct = min(100, round(($kpis['earned'] / $benchCap) * 100, 1));
          @endphp
          <div style="border:1px solid var(--hairline);border-radius:6px;padding:16px;background:var(--surface)">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:10px">
              <div>
                <strong>{{ __('Standard Bachelor Benchmark (120 Credits · MQA 30% Credit Transfer Cap = 36 Credits)') }}</strong>
                <div class="small muted">{{ __('You have not linked a formal individual degree plan yet. Browse UTeM Degree Programmes or Course Equivalences to see how your earned credits stack.') }}</div>
              </div>
              <span class="tag info tabular">{{ mcms_num($kpis['earned']) }} / {{ mcms_num($benchCap) }} cr</span>
            </div>
            <div style="height:8px;background:#e2e8f0;border-radius:4px;overflow:hidden;margin-bottom:8px">
              <div style="height:100%;width:{{ $benchPct }}%;background:#0052ff"></div>
            </div>
            <div class="small muted">
              {{ __('Earned credits (:earned cr) represent :pct% of the standard 36-credit MQA transfer cap. Acceptance is always decided by the receiving faculty.', ['earned' => mcms_num($kpis['earned']), 'pct' => $benchPct]) }}
            </div>
          </div>
        @endif
      </div>
    </div>
  </div>

  {{-- TAB 5: Credit Statements & Official Documents --}}
  <div data-pane="statements" @if($activeTab !== 'statements') hidden @endif>
    <div class="panel" style="margin-bottom:16px">
      <div class="hd">
        <h2>{{ __('Official Credit Statements & Exports') }}</h2>
        <a class="btn pri sm" href="{{ route('credit', ['print' => 1]) }}" target="_blank">{{ __('Print Full Credit Statement (PDF)') }}</a>
      </div>
      <div class="table-wrap">
        <table data-plain>
          <thead>
            <tr>
              <th>{{ __('Document') }}</th>
              <th>{{ __('Reference / Scope') }}</th>
              <th>{{ __('Date') }}</th>
              <th class="num">{{ __('Action') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td><strong>{{ __('Academic Bank of Credit (ABC) Accumulation Statement') }}</strong></td>
              <td class="small muted">{{ __('Consolidated ledger of all :cnt Academic Credit Record(s) (:cr credits)', ['cnt' => $acrs->count(), 'cr' => mcms_num($kpis['earned'])]) }}</td>
              <td class="tabular small">{{ now()->format('d/m/Y') }}</td>
              <td class="num"><a class="btn ter sm" href="{{ route('credit', ['print' => 1]) }}" target="_blank">{{ __('Open A4 PDF') }}</a></td>
            </tr>
            @foreach($acrs as $r)
              <tr>
                <td>
                  <strong>{{ __('Academic Credit Record (ACR)') }} &mdash; {{ app()->getLocale() === 'ms' && !empty($r->name_ms) ? $r->name_ms : $r->name_en }}</strong>
                </td>
                <td class="small muted"><code>{{ $r->reference }}</code> &middot; {{ mcms_num($r->credits) }} {{ __('credits') }}</td>
                <td class="tabular small">{{ $r->completion_date ? \Carbon\Carbon::parse($r->completion_date)->format('d/m/Y') : '-' }}</td>
                <td class="num"><a class="btn ter sm" href="{{ route('credit.acr', [$r->id, 'print' => 1]) }}" target="_blank">{{ __('Print ACR') }}</a></td>
              </tr>
            @endforeach
            @foreach($credentials as $cred)
              <tr>
                <td>
                  <strong>{{ __('Malaysian Micro-Credential Statement (MMS)') }} &mdash; {{ app()->getLocale() === 'ms' && !empty($cred->name_ms) ? $cred->name_ms : $cred->name_en }}</strong>
                </td>
                <td class="small muted"><code>{{ $cred->number }}</code> &middot; {{ strtoupper((string) $cred->category) }}</td>
                <td class="tabular small">{{ $cred->issued_at ? \Carbon\Carbon::parse($cred->issued_at)->format('d/m/Y') : '-' }}</td>
                <td class="num"><a class="btn ter sm" href="{{ route('credentials.mms', $cred->id) }}" target="_blank">{{ __('Open MMS PDF') }}</a></td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
@endsection
