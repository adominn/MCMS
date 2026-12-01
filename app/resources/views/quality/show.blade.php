@extends('layouts.app')
@section('title', __('Quality Verification'))
@section('content')
@php
  $isMs = app()->getLocale() === 'ms';
  $dd = $canActQv ?? (auth()->user()->hasAnyRole('deputy_dean', 'ptj_authority', 'qa_officer') && ! $isOwner);
  $stLabels = ['available' => 'Available', 'not_yet' => 'Not yet', 'na' => 'Not applicable'];
  $evidenceTabs = $evidenceTabs ?? [];
  $condsTotal = count($conds);
  $condsMet = collect($conds)->where('ok', true)->count();
@endphp

<x-breadcrumb :crumbs="[
  (auth()->user()->hasAnyRole('deputy_dean', 'ptj_authority', 'qa_officer', 'academic_authority') ? 'Quality Verification' : 'QV evidence') => route('quality'),
  $m->name_en => null,
]" />

<div class="title">
  <div>
    <h1>{{ __('Quality Verification: :name', ['name' => $m->name_en]) }}</h1>
    <div class="sub">
      @if(!empty($m->lecturer_name)){{ $m->lecturer_name }}@if($isOwner) &middot; @endif @endif
      @if($isOwner)<a href="{{ route('mcs.show', $m->id) }}">{{ __('Micro-credential') }}</a>@endif
    </div>
  </div>
  <div class="act-bar">
    <div class="act-left">
      <a class="btn ter sm" href="{{ route('quality') }}">&larr; {{ __('All Quality Verification') }}</a>
    </div>
    <div class="act-right">
      @if($rec)
        <a class="btn ter sm" href="{{ route('quality.package', ['mc' => $m->id, 'cycle' => $rec->cycle_no]) }}">
          {{ $rec->status === 'preparing' ? __('Preview package') : __('Open submission package') }}
        </a>
      @elseif($standing)
        <a class="btn ter sm" href="{{ route('quality.package', ['mc' => $m->id, 'cycle' => $standing->cycle_no]) }}">
          {{ __('Open verified package') }}
        </a>
      @endif
    </div>
  </div>
</div>

{{-- Pinned SAMC Information & Application Status (D1 Summary Card) --}}
<div class="panel" style="margin-bottom:20px">
  <div class="hd">
    <h2>{{ __('SAMC Information & Application Status') }}</h2>
    @if($rec)
      <span class="r"><x-pill :s="__(config('qv.status')[$rec->status] ?? $rec->status)" /></span>
    @elseif($standing)
      <span class="r"><span class="tag ok">{{ __('Quality-Verified') }}</span></span>
    @endif
  </div>
  <div class="bd">
    <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(210px, 1fr));gap:16px">
      <div>
        <div class="muted s" style="font-size:11px;text-transform:uppercase;font-weight:600">{{ __('SAMC & Discipline') }}</div>
        <div style="font-weight:600;font-size:14px;color:var(--ink);margin-top:2px">{{ $isMs ? ($v->name_ms ?? $v->name_en) : ($v->name_en ?? $m->name_en) }}</div>
        <div class="small muted" style="margin-top:3px">
          {{ __('Version') }} {{ $v->version_no ?? 1 }} &middot; <x-cat c="samc" />
          @if(!empty($v->discipline)) &middot; {{ $v->discipline }}@endif
        </div>
      </div>
      <div>
        <div class="muted s" style="font-size:11px;text-transform:uppercase;font-weight:600">{{ __('Provider / PTj & Coordinator') }}</div>
        <div style="font-weight:600;font-size:14px;color:var(--ink);margin-top:2px">{{ $ptj->name ?? $ptj->code ?? '—' }}</div>
        <div class="small muted" style="margin-top:3px">{{ $owner->name ?? ($m->lecturer_name ?? '—') }}</div>
      </div>
      <div>
        <div class="muted s" style="font-size:11px;text-transform:uppercase;font-weight:600">{{ __('SLT, Proposed Credit & MQF') }}</div>
        <div style="font-weight:600;font-size:14px;color:var(--ink);margin-top:2px">
          {{ $actualSlt ? $actualSlt . ' ' . __('hours') : '—' }}
          @if(!empty($v->proposed_credit)) &middot; {{ mcms_num($v->proposed_credit) }} {{ __('credits') }}@endif
        </div>
        <div class="small muted" style="margin-top:3px">
          {{ !empty($v->proposed_mqf_level) ? __('Proposed MQF Level :lvl', ['lvl' => $v->proposed_mqf_level]) : __('Proposed MQF level not set') }}
        </div>
      </div>
      <div>
        <div class="muted s" style="font-size:11px;text-transform:uppercase;font-weight:600">{{ __('Evidence Cohort & Mechanism') }}</div>
        <div style="font-weight:600;font-size:14px;color:var(--ink);margin-top:2px">{{ ($rec->evidence_cohort ?? null) ?: __('Not set') }}</div>
        <div class="small muted" style="margin-top:3px">{{ ($rec->qvc_mechanism ?? null) ?: __('QVC / mechanism not set') }}</div>
      </div>
    </div>
  </div>
</div>

@if($standing)
<div class="panel" id="in-force" style="margin-bottom:20px">
  <div class="hd">
    <h2>{{ __('In force') }}</h2>
    <span class="r"><span class="tag ok">{{ __('Quality-Verified') }}</span></span>
  </div>
  <div class="bd">
    <p style="margin-top:0">
      <strong>{{ $standing->qv_reference }}</strong>: {{ mcms_num($standing->verified_credit) }} {{ __('credit') }}, MQF level {{ $standing->verified_mqf_level }},
      {{ __('valid :from to :to.', ['from' => \Carbon\Carbon::parse($standing->valid_from)->format('d/m/Y'), 'to' => \Carbon\Carbon::parse($standing->valid_until)->format('d/m/Y')]) }}
      @if($standing->reverification) <span class="tag overdue">{{ __('Re-verification needed after a material change') }}</span>@endif
    </p>
    @if($standing->conditions)<p>{{ __('Conditions: :cond', ['cond' => $standing->conditions]) }}</p>@endif
    <p class="muted" style="margin-bottom:{{ $dd ? '14px' : '0' }}">{{ __('Quality Verification does not by itself mean a transfer, admission or stackable status.') }}</p>
    @if($dd)
      <form method="post" action="{{ route('quality.end', $m->id) }}" style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end" data-inplace>
        @csrf
        <div class="field" style="min-width:180px">
          <label for="to">{{ __('If the QVC/MQA suspended or withdrew it') }}</label>
          <select id="to" name="to">
            <option value="suspended">{{ __('Suspended') }}</option>
            <option value="withdrawn">{{ __('Withdrawn') }}</option>
          </select>
        </div>
        <div class="field" style="flex:1;min-width:240px">
          <label for="reason">{{ __('Reason') }}</label>
          <input id="reason" name="reason" type="text" required>
        </div>
        <button type="submit" class="btn danger sm">{{ __('Stop the claims') }}</button>
      </form>
    @endif
  </div>
</div>
@endif

@if(! $rec)
  <div class="panel" style="margin-bottom:24px">
    <div class="hd">
      <h2>{{ __('Basic conditions') }}</h2>
      <span class="r"><span class="tag {{ $met ? 'ok' : 'warn' }}">{{ $condsMet }} / {{ $condsTotal }} {{ __('Met') }}</span></span>
    </div>
    <div class="bd">
      <ul id="conditions" style="margin-top:0">
        @foreach($conds as $c)
          <li><b>{{ $c['ok'] ? __('Met') : __('Not met') }}:</b> {{ $c['text'] }}</li>
        @endforeach
      </ul>
      @if($isOwner)
        <form method="post" action="{{ route('quality.start', $m->id) }}" data-inplace>@csrf<button type="submit" class="btn sm">{{ __('Start a Quality Verification cycle') }}</button></form>
      @else
        <p class="muted" style="margin:0">{{ __('The lecturer who owns this micro-credential starts a cycle.') }}</p>
      @endif
    </div>
  </div>
@else
  @php
    $qvErrTabs = (array) session('qv_error_tabs', []);
    if ($errors->hasAny(['valid_until', 'qv_reference', 'verified_credit', 'verified_mqf_level', 'valid_from', 'decision_document', 'note', 'missing', 'target_date', 'submitted_on', 'reference']) && !in_array('changes_submission', $qvErrTabs, true)) {
      $qvErrTabs[] = 'changes_submission';
    }
    $hasQvServerErr = $errors->any() || !empty($qvErrTabs);

    // Compute per-tab progress stats across all 6 evidence domains
    $evTabStats = [];
    $overallEvDone = 0;
    $overallEvTotal = 0;
    foreach ($evidenceTabs as $tk => $tdef) {
      $tItems = $tdef['items'] ?? [];
      $tot = count($tItems);
      $done = 0;
      foreach ($tItems as $ik => $lbl) {
        $evRow = $evidence[$ik] ?? null;
        if ($evRow && ($evRow->linked || ($evRow->status ?? 'not_yet') !== 'not_yet')) {
          $done++;
        }
      }
      $hasTabErr = in_array($tk, $qvErrTabs, true) || ($tk === 'eligibility' && !$met);
      $tabInd = $hasTabErr ? 'err' : ($done === $tot ? 'complete' : ($done > 0 ? 'in-progress' : 'not-started'));
      $tabSr = $hasTabErr
        ? __('requires attention, :done of :total', ['done' => $done, 'total' => $tot])
        : ($done === $tot
          ? __('complete, :done of :total', ['done' => $done, 'total' => $tot])
          : ($done > 0
            ? __('in progress, :done of :total', ['done' => $done, 'total' => $tot])
            : __('not started, 0 of :total', ['total' => $tot])));
      $evTabStats[$tk] = [
        'done' => $done,
        'total' => $tot,
        'has_err' => $hasTabErr,
        'state' => $hasTabErr ? 'err' : ($done === $tot ? 'ok' : 'warn'),
        'ind' => $tabInd,
        'sr' => $tabSr,
      ];
      $overallEvDone += $done;
      $overallEvTotal += $tot;
    }
    $overallEvPct = $overallEvTotal > 0 ? (int) round(($overallEvDone / $overallEvTotal) * 100) : 0;

    // Build 7-tab registry (6 Evidence domain tabs + 7th Submission tab)
    $qvTabs = [];
    foreach ($evidenceTabs as $tk => $tdef) {
      $st = $evTabStats[$tk];
      $qvTabs[] = [
        'key' => $tk,
        'label' => $isMs ? $tdef['short_ms'] : $tdef['short_en'],
        'badge' => $st['done'].'/'.$st['total'],
        'ind' => $st['ind'],
        'show_count' => $st['ind'] !== 'complete',
        'sr' => $st['sr'],
        'has_err' => $st['has_err'],
        'is_final' => false,
      ];
    }
    $subHasErr = in_array('changes_submission', $qvErrTabs, true);
    if ($subHasErr) {
      $subBadge = __('Needs attention');
      $subInd = 'err';
    } elseif ($rec->status === 'verified') {
      $subBadge = __('Verified');
      $subInd = 'complete';
    } elseif ($rec->status === 'submitted') {
      $subBadge = __('Submitted');
      $subInd = 'in-progress';
    } elseif ($rec->status === 'ready') {
      $subBadge = $dd ? __('Ready to submit') : __('Confirmed ready');
      $subInd = $dd ? 'ready' : 'complete';
    } elseif ($rec->readiness_decision) {
      $subBadge = $dd ? __('Ready to confirm') : __('Awaiting confirmation');
      $subInd = $dd ? 'ready' : 'in-progress';
    } else {
      $subBadge = __('Preparing');
      $subInd = 'not-started';
    }
    $qvTabs[] = [
      'key' => 'changes_submission',
      'label' => $isMs ? 'Penyerahan' : 'Submission',
      'badge' => $subBadge,
      'ind' => $subInd,
      'show_count' => true,
      'sr' => $subBadge,
      'has_err' => $subHasErr,
      'is_final' => true,
    ];

    $validQvKeys = array_column($qvTabs, 'key');
    $qvTabIdx = array_flip($validQvKeys);
    $totalQvTabs = count($qvTabs);

    // Priority default tab selection
    $flashedQvTab = session('qv_active_tab');
    $defaultQvTab = null;
    if (is_string($flashedQvTab) && in_array($flashedQvTab, $validQvKeys, true)) {
      $defaultQvTab = $flashedQvTab;
    } elseif ($subHasErr) {
      $defaultQvTab = 'changes_submission';
    } elseif (!$met) {
      $defaultQvTab = 'eligibility';
    } elseif ($dd && ($rec->readiness_decision || in_array($rec->status, ['ready', 'submitted'], true))) {
      $defaultQvTab = 'changes_submission';
    } elseif ($isOwner && $rec->status !== 'submitted') {
      foreach (array_keys($evidenceTabs) as $ek) {
        if (($evTabStats[$ek]['done'] ?? 0) < ($evTabStats[$ek]['total'] ?? 0)) {
          $defaultQvTab = $ek;
          break;
        }
      }
      $defaultQvTab ??= 'changes_submission';
    } else {
      $defaultQvTab = 'changes_submission';
    }

    $rv = json_decode($rec->change_review ?? 'null', true);
    $canEditEvidence = $isOwner && $rec->status !== 'submitted';
  @endphp

  @if($rec->outcome_note && $rec->status === 'preparing')
    <div class="note err" role="alert" style="margin-bottom:16px">
      <b>{{ __('Last result: not verified.') }}</b> {{ $rec->outcome_note }}
    </div>
  @endif

  <div class="panel" style="margin-bottom:24px"
       data-checklist-tabs
       data-default-tab="{{ $defaultQvTab }}"
       data-has-server-error="{{ $hasQvServerErr ? '1' : '0' }}">
    <div class="hd">
      <h2 id="cycle">{{ __('Cycle :num: :status', ['num' => $rec->cycle_no, 'status' => __(config('qv.status')[$rec->status] ?? $rec->status)]) }}</h2>
      <span class="r">
        <span class="tag {{ $rec->status === 'verified' ? 'ok' : ($rec->status === 'submitted' ? 'info' : ($rec->status === 'ready' ? 'ok' : 'warn')) }}">
          {{ __(config('qv.status')[$rec->status] ?? $rec->status) }}
        </span>
      </span>
    </div>

    {{-- Compact Overall QV Status Strip (separated cleanly from navigation tabs) --}}
    <div class="checklist-summary">
      <div class="checklist-summary-metrics">
        <div class="checklist-metric checklist-progress-wrap">
          <span class="cm-label">{{ __('Evidence checklist:') }}</span>
          <div class="checklist-progress-bar" aria-hidden="true">
            <span data-overall-bar class="{{ $overallEvDone === $overallEvTotal ? 'is-complete' : '' }}" style="width:{{ $overallEvPct }}%"></span>
          </div>
          <strong data-overall-count data-count-suffix="{{ __('ready') }}">{{ $overallEvDone }} / {{ $overallEvTotal }} {{ __('ready') }}</strong>
        </div>
        <span class="checklist-summary-sep" aria-hidden="true"></span>
        <div class="checklist-metric">
          @if(!$met)
            <button type="button" class="checklist-summary-link is-err" data-jump-tab="eligibility">
              <span class="ct-ind is-err" aria-hidden="true"></span>
              <span>{{ __(':met / :total basic conditions met', ['met' => $condsMet, 'total' => $condsTotal]) }}</span>
            </button>
          @else
            <button type="button" class="checklist-summary-link is-ok" data-jump-tab="eligibility">
              <span class="ct-ind is-complete" aria-hidden="true"></span>
              <span>{{ __('All :total basic conditions met', ['total' => $condsTotal]) }}</span>
            </button>
          @endif
        </div>
      </div>
      <div class="checklist-summary-actions">
        <span class="checklist-dirty-cue" data-dirty-badge hidden>{{ __('Unsaved changes') }}</span>
        @if($canEditEvidence)
          <button type="submit" form="evidence" class="btn ter sm">{{ __('Save checklist') }}</button>
        @endif
      </div>
    </div>

    @if(!$met)
      <div class="note warn" style="margin:0 20px 14px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
        <div id="why-not">{{ __('The micro-credential cannot be Ready to submit until every condition is met.') }}</div>
        <button type="button" class="btn ter sm" data-jump-tab="eligibility">{{ __('Review Eligibility') }}</button>
      </div>
    @endif

    {{-- Mobile Section Switcher (shown <= 768px; desktop tab strip hidden on mobile) --}}
    <div class="checklist-mobile-nav">
      <div class="checklist-mobile-head">
        <label for="qv-tab-select">{{ __('Quality Verification section') }}</label>
        <span class="checklist-mobile-step" data-mobile-step data-step-template="{{ __('Step :current of :total', ['current' => ':current', 'total' => $totalQvTabs]) }}">
          {{ __('Step :current of :total', ['current' => ($qvTabIdx[$defaultQvTab] ?? 0) + 1, 'total' => $totalQvTabs]) }}
        </span>
      </div>
      <select id="qv-tab-select" class="checklist-mobile-select" data-tab-select aria-label="{{ __('Quality Verification section') }}">
        @foreach($qvTabs as $idx => $t)
          <option value="{{ $t['key'] }}" data-base-label="{{ ($idx + 1) }}. {{ $t['label'] }}" @selected($t['key'] === $defaultQvTab)>
            {{ ($idx + 1) }}. {{ $t['label'] }} ({{ $t['badge'] }})
          </option>
        @endforeach
      </select>
    </div>

    {{-- Desktop / Tablet Recessed Folder-Tab Navigation Rail --}}
    <div class="checklist-tabs-shell" data-tabs-shell>
      <button type="button" class="checklist-scroll-btn" data-tabs-scroll="left" aria-hidden="true" tabindex="-1" hidden>&lsaquo;</button>
      <div class="checklist-tabs-bar" role="tablist" aria-label="{{ __('Quality Verification sections') }}" data-tabs-bar>
        @foreach($qvTabs as $t)
          @if(!empty($t['is_final']))
            <span class="checklist-tab-sep" aria-hidden="true"></span>
          @endif
          <button type="button"
                  class="checklist-tab {{ $t['has_err'] ? 'has-err' : '' }} {{ !empty($t['is_final']) ? 'is-final' : '' }}"
                  role="tab"
                  id="tab-{{ $t['key'] }}"
                  data-tab-btn="{{ $t['key'] }}"
                  data-tab-final="{{ !empty($t['is_final']) ? '1' : '0' }}"
                  aria-selected="{{ $t['key'] === $defaultQvTab ? 'true' : 'false' }}"
                  aria-controls="panel-{{ $t['key'] }}"
                  tabindex="{{ $t['key'] === $defaultQvTab ? '0' : '-1' }}">
            <span class="ct-label">{{ $t['label'] }}</span>
            <span class="ct-meta">
              <span class="ct-ind is-{{ $t['ind'] }}" data-tab-ind="{{ $t['key'] }}" aria-hidden="true"></span>
              <span class="ct-count {{ !empty($t['is_final']) ? 'is-final-status' : '' }} {{ in_array($t['ind'], ['warn', 'err', 'ready'], true) ? 'is-'.$t['ind'] : '' }}"
                    data-tab-badge="{{ $t['key'] }}"
                    @if(empty($t['show_count'])) hidden @endif>{{ $t['badge'] }}</span>
            </span>
            <span class="sr-only" data-tab-sr="{{ $t['key'] }}">, {{ $t['sr'] }}</span>
          </button>
        @endforeach
      </div>
      <button type="button" class="checklist-scroll-btn" data-tabs-scroll="right" aria-hidden="true" tabindex="-1" hidden>&rsaquo;</button>
    </div>

    <div class="sr-only" aria-live="polite" data-tab-live></div>

    {{-- Single Form Spanning Evidence Tabs 1–6 (zero data loss across tab switches; multipart for file uploads) --}}
    <form method="post" action="{{ route('quality.evidence', $m->id) }}" id="evidence" enctype="multipart/form-data">
      @csrf
      <input type="hidden" name="active_tab" data-active-tab-input value="{{ $defaultQvTab }}">

      @foreach($evidenceTabs as $tk => $tdef)
        @php
          $tTitle = $isMs ? $tdef['title_ms'] : $tdef['title_en'];
          $tDesc = $isMs ? $tdef['desc_ms'] : $tdef['desc_en'];
          $tItems = $tdef['items'] ?? [];
          $st = $evTabStats[$tk];
          $curPos = ($qvTabIdx[$tk] ?? 0) + 1;
          $prevTab = $qvTabs[$curPos - 2] ?? null;
          $nextTab = $qvTabs[$curPos] ?? null;
        @endphp
        <section class="checklist-panel"
                 role="tabpanel"
                 id="panel-{{ $tk }}"
                 data-tab-panel="{{ $tk }}"
                 data-evidence-panel="1"
                 data-countable="1"
                 aria-labelledby="tab-{{ $tk }}">
          <div class="cp-head">
            <div>
              <h3>{{ $tTitle }}</h3>
              <p class="cp-desc">{{ $tDesc }}</p>
            </div>
            <span class="tag {{ $st['state'] === 'err' ? 'err' : ($st['state'] === 'ok' ? 'ok' : 'warn') }}">
              {{ $st['done'] }} / {{ $st['total'] }} {{ __('Available') }}
            </span>
          </div>

          @if($tk === 'eligibility')
            <div style="background:var(--surface);border:1px solid var(--hairline);border-radius:var(--radius-sm,4px);padding:12px 16px;margin-bottom:16px">
              <div style="font-weight:600;font-size:13px;margin-bottom:8px;color:var(--ink)">{{ __('Basic conditions (verified automatically)') }}</div>
              <ul id="conditions" style="margin:0;padding-left:18px;font-size:13px">
                @foreach($conds as $c)
                  <li style="margin-bottom:4px">
                    <span class="tag {{ $c['ok'] ? 'ok' : 'err' }}" style="font-size:11px;margin-right:4px">{{ $c['ok'] ? __('Met') : __('Not met') }}</span>
                    {{ $c['text'] }}
                  </li>
                @endforeach
              </ul>
            </div>
          @endif

          <p class="muted small" style="margin:0 0 10px">{{ __('Evidence that MCMS holds is linked for you. Add a file reference for the rest.') }}</p>
          <table class="checklist-table" data-plain>
            <thead>
              <tr>
                <th style="width:40%">{{ __('Item') }}</th>
                <th style="width:20%">{{ __('Status') }}</th>
                <th style="width:22%">{{ __('File reference') }}</th>
                <th style="width:18%">{{ __('Notes') }}</th>
              </tr>
            </thead>
            <tbody>
              @foreach($tItems as $k => $label)
                @php
                  $e = $evidence[$k] ?? null;
                  $isLinked = (bool) ($e?->linked);
                  $curSt = $e->status ?? 'not_yet';
                  $rowDone = $isLinked || $curSt !== 'not_yet';
                  $isLegacyRow = ($tdef['legacy'] ?? null) === $k;
                @endphp
                <tr data-checklist-row data-row-key="{{ $k }}" data-row-mode="qv" data-row-linked="{{ $isLinked ? '1' : '0' }}" data-row-done="{{ $rowDone ? '1' : '0' }}">
                  <td>
                    <label for="st-{{ $k }}" style="margin:0"><b>{{ __($label) }}</b></label>
                    @if($isLegacyRow)
                      <div style="margin-top:3px"><span class="tag info" style="font-size:10.5px">{{ __('Domain summary record') }}</span></div>
                    @endif
                  </td>
                  <td>
                    @if($isLinked)
                      <span class="tag ok">{{ __('Available (linked from MCMS)') }}</span>
                    @elseif($canEditEvidence)
                      <select id="st-{{ $k }}" name="status[{{ $k }}]" style="min-width:140px">
                        @foreach($stLabels as $v => $t)
                          <option value="{{ $v }}" @selected($curSt === $v)>{{ __($t) }}</option>
                        @endforeach
                      </select>
                    @else
                      <span class="tag {{ $curSt === 'available' ? 'ok' : ($curSt === 'na' ? 'n' : 'warn') }}">{{ __($stLabels[$curSt] ?? ucfirst($curSt)) }}</span>
                    @endif
                  </td>
                  <td>
                    @if($isLinked)
                      <div style="font-size:13px">{{ $e->file_ref }}</div>
                      @if(!empty($linkUrls[$k]))
                        <div style="margin-top:3px">
                          <a href="{{ $linkUrls[$k]['url'] }}" target="_blank" class="small" style="font-weight:600">{{ $linkUrls[$k]['label'] }} &nearr;</a>
                        </div>
                      @endif
                      @if(!empty($e?->file_path))
                        <div style="margin-top:4px;font-size:12px">
                          <span class="muted">{{ __('Uploaded:') }}</span>
                          <a href="{{ route('quality.evidence.file', ['mc' => $m->id, 'item' => $k, 'cycle' => $rec->cycle_no]) }}" target="_blank" style="font-weight:600">{{ basename($e->file_path) }} &nearr;</a>
                        </div>
                      @endif
                      @if($canEditEvidence)
                        <div style="margin-top:6px">
                          <input type="file" name="upload[{{ $k }}]" accept=".pdf,.png,.jpg,.jpeg,.doc,.docx" aria-label="Upload supporting file for {{ $label }}" style="font-size:11.5px;width:100%">
                        </div>
                      @endif
                    @elseif($canEditEvidence)
                      @if(!empty($e?->file_path))
                        <div style="margin-bottom:6px;font-size:12px">
                          <a href="{{ route('quality.evidence.file', ['mc' => $m->id, 'item' => $k, 'cycle' => $rec->cycle_no]) }}" target="_blank" style="font-weight:600">{{ basename($e->file_path) }} &nearr;</a>
                        </div>
                      @endif
                      <input type="text" name="file[{{ $k }}]" value="{{ $e->file_ref ?? '' }}" aria-label="File reference for {{ $label }}" placeholder="{{ __('File ref or URL') }}" style="margin-bottom:4px">
                      <input type="file" name="upload[{{ $k }}]" accept=".pdf,.png,.jpg,.jpeg,.doc,.docx" aria-label="Upload file for {{ $label }}" style="font-size:11.5px;width:100%">
                    @else
                      @if(!empty($e?->file_path))
                        <a href="{{ route('quality.evidence.file', ['mc' => $m->id, 'item' => $k, 'cycle' => $rec->cycle_no]) }}" target="_blank" style="font-size:13px;font-weight:600">{{ basename($e->file_path) }} &nearr;</a>
                      @else
                        <span style="font-size:13px">{{ $e->file_ref ?: '—' }}</span>
                      @endif
                    @endif
                  </td>
                  <td>
                    @if($canEditEvidence)
                      <input type="text" name="notes[{{ $k }}]" value="{{ $e->notes ?? '' }}" aria-label="Notes for {{ $label }}" placeholder="{{ __('Optional notes') }}">
                    @else
                      <span style="font-size:13px">{{ $e->notes ?: '—' }}</span>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>

          <div class="checklist-nav">
            <div class="checklist-nav-group">
              @if($prevTab)
                <button type="button" class="btn ter sm" data-tab-prev>&larr; {{ __('Previous') }}: {{ $prevTab['label'] }}</button>
              @endif
            </div>
            <span class="checklist-nav-pos">{{ __('Section :cur of :total', ['cur' => $curPos, 'total' => $totalQvTabs]) }}</span>
            <div class="checklist-nav-group">
              @if($canEditEvidence)
                <button type="submit" class="btn ter sm">{{ __('Save checklist') }}</button>
              @endif
              @if($nextTab)
                <button type="button" class="btn sm" data-tab-next>{{ __('Next') }}: {{ $nextTab['label'] }} &rarr;</button>
              @endif
            </div>
          </div>
        </section>
      @endforeach
    </form>

    {{-- TAB 7: Changes & Submission (Material Change Review + Readiness Decision + Submission/Result + History) --}}
    <section class="checklist-panel"
             role="tabpanel"
             id="panel-changes_submission"
             data-tab-panel="changes_submission"
             data-countable="0"
             aria-labelledby="tab-changes_submission">
      <div class="cp-head">
        <div>
          <h3>{{ __('Material Change Review, Readiness & Submission') }}</h3>
          <p class="cp-desc">{{ __('Review changes since the last verification, confirm readiness, and record QVC/MQA submission or results.') }}</p>
        </div>
      </div>

      @if($canEditEvidence)
        <div class="note warn" data-dirty-notice hidden style="margin-bottom:16px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
          <div>{{ __('You have unsaved changes in the Evidence Checklist tabs. Save your checklist before recording a readiness decision.') }}</div>
          <button type="submit" form="evidence" class="btn ter sm">{{ __('Save checklist') }}</button>
        </div>
      @endif

      {{-- Material Change Review --}}
      <form method="post" action="{{ route('quality.review', $m->id) }}" id="review" style="margin-bottom:24px;padding-bottom:20px;border-bottom:1px solid var(--border)" data-inplace>
        @csrf
        <h3 style="margin:0 0 4px">{{ __('Material change review') }}</h3>
        <p class="muted small" style="margin:0 0 12px">{{ __('For each component, say whether it changed since the last verification and what the change needs.') }}</p>
        <table class="checklist-table" data-plain>
          <thead>
            <tr>
              <th style="width:36%">{{ __('Component') }}</th>
              <th style="width:24%">{{ __('Change') }}</th>
              <th style="width:40%">{{ __('What changed') }}</th>
            </tr>
          </thead>
          <tbody>
            @foreach(config('qv.components') as $k => $label)
              <tr>
                <td><label for="ac-{{ $k }}" style="margin:0"><b>{{ __($label) }}</b></label></td>
                <td>
                  @if($canEditEvidence)
                    <select id="ac-{{ $k }}" name="action[{{ $k }}]" style="min-width:140px">
                      @foreach(config('qv.review_actions') as $v => $t)
                        <option value="{{ $v }}" @selected(($rv[$k]['action'] ?? 'none') === $v)>{{ __($t) }}</option>
                      @endforeach
                    </select>
                  @else
                    {{ __(config('qv.review_actions')[$rv[$k]['action'] ?? 'none'] ?? 'No change') }}
                  @endif
                </td>
                <td>
                  @if($canEditEvidence)
                    <input type="text" name="note[{{ $k }}]" value="{{ $rv[$k]['note'] ?? '' }}" aria-label="What changed in {{ $label }}" placeholder="{{ __('Describe change if applicable') }}">
                  @else
                    {{ $rv[$k]['note'] ?? '—' }}
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
        @if($canEditEvidence)
          <p style="margin:12px 0 0"><button type="submit" class="btn ter sm">{{ __('Save review') }}</button></p>
        @endif
      </form>

      {{-- Readiness Decision --}}
      <div id="readiness" style="margin-bottom:24px;padding-bottom:20px;border-bottom:1px solid var(--border)">
        <h3 style="margin:0 0 12px">{{ __('Readiness decision') }}</h3>
        @if(($overallEvTotal - $overallEvDone) > 0 && in_array($rec->status, ['preparing', 'ready'], true))
          <div class="note warn" style="margin-bottom:12px">
            {{ __(':count evidence checklist item(s) are still marked Not yet across Tabs 1–6. Review and complete them before confirming Ready to submit.', ['count' => $overallEvTotal - $overallEvDone]) }}
          </div>
        @endif
        @if($rec->readiness_decision)
          <div style="background:var(--surface);border:1px solid var(--hairline);border-radius:var(--radius-sm,4px);padding:12px;margin-bottom:12px">
            <div style="margin-bottom:6px">
              {{ __('Recorded:') }} <strong>{{ __(config('qv.readiness')[$rec->readiness_decision]) }}</strong>
              @if($rec->target_date)
                &middot; <span class="muted">{{ __('target date :date', ['date' => \Carbon\Carbon::parse($rec->target_date)->format('d/m/Y')]) }}</span>
              @endif
              @if($rec->evidence_cohort || $rec->qvc_mechanism)
                <div class="s muted" style="margin-top:4px">
                  @if($rec->evidence_cohort)<span>{{ __('Evidence cohort:') }} <b>{{ $rec->evidence_cohort }}</b></span>@endif
                  @if($rec->evidence_cohort && $rec->qvc_mechanism) &middot; @endif
                  @if($rec->qvc_mechanism)<span>{{ __('QVC / mechanism:') }} <b>{{ $rec->qvc_mechanism }}</b></span>@endif
                </div>
              @endif
              @if($rec->readiness_missing)
                <div class="s err" style="margin-top:4px">{{ __('Missing: :missing', ['missing' => $rec->readiness_missing]) }}</div>
              @endif
              @if($rec->d9_required_actions)
                <div class="s" style="margin-top:4px"><b>{{ __('Required actions:') }}</b> {{ $rec->d9_required_actions }}</div>
              @endif
            </div>
            <div>
              @if($rec->readiness_confirmed_at)
                <span class="tag ok" style="font-size:11px">{{ __('Confirmed by the deputy dean on :date.', ['date' => \Carbon\Carbon::parse($rec->readiness_confirmed_at)->format('d/m/Y')]) }}</span>
              @else
                <span class="tag info" style="font-size:11px">{{ __('Waiting for the deputy dean to confirm') }}</span>
              @endif
            </div>
          </div>
        @endif

        @if($canEditEvidence)
          @if(! $rec->readiness_confirmed_at)
            <form method="post" action="{{ route('quality.readiness', $m->id) }}" data-inplace>
              @csrf
              <div class="form-grid cols-3">
                <div class="field">
                  <label for="decision">{{ __('Decision') }}</label>
                  <select id="decision" name="decision">
                    @foreach(config('qv.readiness') as $v => $t)
                      <option value="{{ $v }}" @selected($rec->readiness_decision === $v)>{{ __($t) }}</option>
                    @endforeach
                  </select>
                </div>
                <div class="field">
                  <label for="target_date">{{ __('Target date') }}</label>
                  <input id="target_date" name="target_date" type="date" value="{{ $rec->target_date }}">
                </div>
                <div class="field">
                  <label for="missing">{{ __('Missing critical evidence') }}</label>
                  <input id="missing" name="missing" type="text" value="{{ $rec->readiness_missing }}">
                </div>
              </div>
              <div class="form-grid cols-3" style="margin-top:10px">
                <div class="field">
                  <label for="evidence_cohort">{{ __('Completed evidence cohort') }}</label>
                  <input id="evidence_cohort" name="evidence_cohort" type="text" value="{{ $rec->evidence_cohort }}" placeholder="{{ __('e.g. Cohort 2026/1 (Completed)') }}">
                </div>
                <div class="field">
                  <label for="qvc_mechanism">{{ __('QVC / referenced mechanism') }}</label>
                  <input id="qvc_mechanism" name="qvc_mechanism" type="text" value="{{ $rec->qvc_mechanism }}" placeholder="{{ __('e.g. MQA / QVC') }}">
                </div>
                <div class="field">
                  <label for="required_actions">{{ __('Required actions') }}</label>
                  <input id="required_actions" name="required_actions" type="text" value="{{ $rec->d9_required_actions }}" placeholder="{{ __('Corrections or next steps before submission') }}">
                </div>
              </div>
              <button type="submit" class="btn sm" style="margin-top:10px">{{ __('Record decision') }}</button>
            </form>
          @else
            <details class="fold" style="margin-top:12px">
              <summary><span class="muted small">{{ __('Revise readiness decision (will require deputy dean re-confirmation)') }}</span></summary>
              <form method="post" action="{{ route('quality.readiness', $m->id) }}" style="margin-top:12px" data-inplace>
                @csrf
                <div class="form-grid cols-3">
                  <div class="field">
                    <label for="decision">{{ __('Decision') }}</label>
                    <select id="decision" name="decision">
                      @foreach(config('qv.readiness') as $v => $t)
                        <option value="{{ $v }}" @selected($rec->readiness_decision === $v)>{{ __($t) }}</option>
                      @endforeach
                    </select>
                  </div>
                  <div class="field">
                    <label for="target_date">{{ __('Target date') }}</label>
                    <input id="target_date" name="target_date" type="date" value="{{ $rec->target_date }}">
                  </div>
                  <div class="field">
                    <label for="missing">{{ __('Missing critical evidence') }}</label>
                    <input id="missing" name="missing" type="text" value="{{ $rec->readiness_missing }}">
                  </div>
                </div>
                <div class="form-grid cols-3" style="margin-top:10px">
                  <div class="field">
                    <label for="evidence_cohort_rev">{{ __('Completed evidence cohort') }}</label>
                    <input id="evidence_cohort_rev" name="evidence_cohort" type="text" value="{{ $rec->evidence_cohort }}" placeholder="{{ __('e.g. Cohort 2026/1 (Completed)') }}">
                  </div>
                  <div class="field">
                    <label for="qvc_mechanism_rev">{{ __('QVC / referenced mechanism') }}</label>
                    <input id="qvc_mechanism_rev" name="qvc_mechanism" type="text" value="{{ $rec->qvc_mechanism }}" placeholder="{{ __('e.g. MQA / QVC') }}">
                  </div>
                  <div class="field">
                    <label for="required_actions_rev">{{ __('Required actions') }}</label>
                    <input id="required_actions_rev" name="required_actions" type="text" value="{{ $rec->d9_required_actions }}" placeholder="{{ __('Corrections or next steps before submission') }}">
                  </div>
                </div>
                <button type="submit" class="btn sm" style="margin-top:10px">{{ __('Update decision') }}</button>
              </form>
            </details>
          @endif
        @elseif(!$rec->readiness_decision)
          <p class="muted" style="margin:0">{{ __('Waiting for the course coordinator to record a readiness decision.') }}</p>
        @endif

        @if($dd && $rec->readiness_decision && ! $rec->readiness_confirmed_at)
          <form method="post" action="{{ route('quality.confirm', $m->id) }}" style="margin-top:12px" data-inplace>
            @csrf
            <button type="submit" class="btn sm primary">{{ __('Confirm readiness decision') }}</button>
          </form>
        @endif
      </div>

      {{-- D10. Confirmation Sign-Off (3 Roles) --}}
      @php
        $signoffs = json_decode($rec->d10_signoffs ?? '[]', true) ?: [];
        $canSignEditable = in_array($rec->status, ['preparing', 'ready'], true);
        $isQaSigner = auth()->user()->hasAnyRole('qa_officer', 'codl_admin');
        $d10Rows = [
          'coordinator' => [
            'title' => __('SAMC Coordinator'),
            'sub' => __('Course Coordinator'),
            'can_sign' => $canSignEditable && $canEditEvidence,
          ],
          'faculty_rep' => [
            'title' => __('PTj / Faculty Representative'),
            'sub' => __('Dean / Deputy Dean'),
            'can_sign' => $canSignEditable && $dd,
          ],
          'qa_authority' => [
            'title' => __('Quality Assurance / Secretariat'),
            'sub' => __('QA Officer / CODL Secretariat'),
            'can_sign' => $canSignEditable && $isQaSigner,
          ],
        ];
      @endphp
      <div id="signoffs" style="margin-bottom:24px;padding-bottom:20px;border-bottom:1px solid var(--border)">
        <h3 style="margin:0 0 4px">{{ __('Confirmation sign-off (3 roles)') }}</h3>
        <p class="muted small" style="margin:0 0 12px">{{ __('Each authorised role records their confirmation prior to QVC/MQA submission.') }}</p>
        <table class="checklist-table" data-plain>
          <thead>
            <tr>
              <th style="width:24%">{{ __('Role') }}</th>
              <th style="width:24%">{{ __('Name / Position') }}</th>
              <th style="width:14%">{{ __('Status') }}</th>
              <th style="width:12%">{{ __('Date') }}</th>
              <th style="width:26%">{{ __('Remarks / Action') }}</th>
            </tr>
          </thead>
          <tbody>
            @foreach($d10Rows as $rKey => $rDef)
              @php
                $sRec = $signoffs[$rKey] ?? null;
                $isSigned = !empty($sRec['signed_at']) || ($rKey === 'faculty_rep' && !empty($rec->readiness_confirmed_at));
                $sDate = !empty($sRec['signed_at']) ? $sRec['signed_at'] : ($rKey === 'faculty_rep' ? ($rec->readiness_confirmed_at ?? null) : null);
              @endphp
              <tr>
                <td>
                  <b>{{ $rDef['title'] }}</b>
                  <div class="small muted">{{ $rDef['sub'] }}</div>
                </td>
                <td>
                  @if($isSigned && !empty($sRec['name']))
                    <b>{{ $sRec['name'] }}</b>
                    @if(!empty($sRec['position']))<div class="small muted">{{ $sRec['position'] }}</div>@endif
                  @else
                    <span class="muted">—</span>
                  @endif
                </td>
                <td>
                  <span class="tag {{ $isSigned ? 'ok' : 'warn' }}">{{ $isSigned ? __('Confirmed') : __('Pending') }}</span>
                </td>
                <td>{{ $sDate ? \Carbon\Carbon::parse($sDate)->format('d/m/Y') : '—' }}</td>
                <td>
                  @if($rDef['can_sign'])
                    <form method="post" action="{{ route('quality.signoff', $m->id) }}" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin:0" data-inplace>
                      @csrf
                      <input type="hidden" name="role" value="{{ $rKey }}">
                      <input type="text" name="remarks" value="{{ $sRec['remarks'] ?? '' }}" placeholder="{{ __('Remarks (optional)') }}" style="flex:1;min-width:120px;height:30px;font-size:12px">
                      <button type="submit" class="btn sm {{ $isSigned ? 'ter' : '' }}">{{ $isSigned ? __('Update') : __('Sign off') }}</button>
                    </form>
                  @else
                    <span style="font-size:13px">{{ !empty($sRec['remarks']) ? $sRec['remarks'] : '—' }}</span>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>

      {{-- Submission to QVC/MQA (hidden from non-acting roles while still preparing) --}}
      @if($dd || in_array($rec->status, ['ready', 'submitted']))
        <div id="submission" style="margin-bottom:24px;padding-bottom:20px;border-bottom:1px solid var(--border)">
          <h3 style="margin:0 0 12px">{{ __('Submission to the QVC/MQA') }}</h3>
          @if($rec->status === 'ready' && $dd)
            <p><a href="{{ route('quality.package', $m->id) }}">{{ __('Open the submission package') }}</a></p>
            <form method="post" action="{{ route('quality.submit', $m->id) }}" data-inplace>
              @csrf
              <div class="form-grid cols-2">
                <div class="field">
                  <label for="submitted_on">{{ __('Date submitted') }}</label>
                  <input id="submitted_on" name="submitted_on" type="date" required>
                </div>
                <div class="field">
                  <label for="reference">{{ __('QVC/MQA reference') }}</label>
                  <input id="reference" name="reference" type="text" required>
                </div>
              </div>
              <button type="submit" class="btn sm">{{ __('Record submission') }}</button>
            </form>
          @elseif($rec->status === 'submitted')
            <p>{{ __('Submitted on :date, reference :ref.', ['date' => \Carbon\Carbon::parse($rec->submitted_on)->format('d/m/Y'), 'ref' => $rec->submitted_ref]) }} <a href="{{ route('quality.package', $m->id) }}">{{ __('Package') }}</a></p>
            @if($dd)
              <form method="post" action="{{ route('quality.result', $m->id) }}" id="result" data-inplace>
                @csrf
                <h4>{{ __('Record the result') }}</h4>
                <div class="form-grid cols-2">
                  <div class="field">
                    <label for="outcome">{{ __('Result') }}</label>
                    <select id="outcome" name="outcome">
                      <option value="verified">{{ __('Verified') }}</option>
                      <option value="not_verified">{{ __('Not verified') }}</option>
                    </select>
                  </div>
                  <div class="field">
                    <label for="qv_reference">{{ __('QV reference') }}</label>
                    <input id="qv_reference" name="qv_reference" type="text">
                  </div>
                </div>
                <div class="form-grid cols-4">
                  <div class="field">
                    <label for="verified_credit">{{ __('Verified credit') }}</label>
                    <input id="verified_credit" name="verified_credit" type="number" step="0.5" min="0">
                  </div>
                  <div class="field">
                    <label for="verified_mqf_level">{{ __('MQF level') }}</label>
                    <input id="verified_mqf_level" name="verified_mqf_level" type="number" min="1" max="8">
                  </div>
                  <div class="field">
                    <label for="valid_from">{{ __('Valid from') }}</label>
                    <input id="valid_from" name="valid_from" type="date">
                  </div>
                  <div class="field">
                    <label for="valid_until">{{ __('Valid until (at most :years years)', ['years' => $maxYears]) }}</label>
                    <input id="valid_until" name="valid_until" type="date">
                  </div>
                </div>
                <div class="form-grid cols-2">
                  <div class="field">
                    <label for="conditions-in">{{ __('Conditions') }}</label>
                    <input id="conditions-in" name="conditions" type="text">
                  </div>
                  <div class="field">
                    <label for="decision_document">{{ __('Decision document') }}</label>
                    <input id="decision_document" name="decision_document" type="text">
                  </div>
                </div>
                <div class="field" style="margin-bottom:16px">
                  <label for="note">{{ __('If not verified, why') }}</label>
                  <input id="note" name="note" type="text">
                </div>
                <button type="submit" class="btn sm">{{ __('Record result') }}</button>
              </form>
            @endif
          @elseif($rec->status === 'ready')
            <p class="muted" style="margin:0"><a href="{{ route('quality.package', $m->id) }}">{{ __('Open the submission package') }}</a> &middot; {{ __('Ready for institutional submission to QVC/MQA.') }}</p>
          @else
            <p class="muted" id="submit-off" style="margin:0"><button type="button" disabled class="btn sm">{{ __('Record submission') }}</button> {{ __('Submission needs the status Ready to submit.') }}</p>
          @endif
        </div>
      @endif

      {{-- Cycle History inside Tab 7 --}}
      @if($history->count())
        <div>
          <h3 style="margin:0 0 10px">{{ __('History') }}</h3>
          <table id="history" class="checklist-table" data-plain>
            <thead>
              <tr>
                <th>{{ __('Cycle') }}</th>
                <th>{{ __('Status') }}</th>
                <th>{{ __('Reference') }}</th>
                <th>{{ __('Valid') }}</th>
                <th>{{ __('Package') }}</th>
              </tr>
            </thead>
            <tbody>
              @foreach($history as $h)
                <tr>
                  <td>{{ $h->cycle_no }}</td>
                  <td>{{ __(config('qv.status')[$h->status] ?? $h->status) }}</td>
                  <td>{{ $h->qv_reference ?? $h->submitted_ref ?: '—' }}</td>
                  <td>@if($h->valid_until){{ \Carbon\Carbon::parse($h->valid_from)->format('d/m/Y') }} {{ __('to') }} {{ \Carbon\Carbon::parse($h->valid_until)->format('d/m/Y') }}@else—@endif</td>
                  <td><a class="btn ter sm" href="{{ route('quality.package', ['mc' => $m->id, 'cycle' => $h->cycle_no]) }}">{{ __('View package') }}</a></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif

      <div class="checklist-nav">
        <div class="checklist-nav-group">
          <button type="button" class="btn ter sm" data-tab-prev>&larr; {{ __('Previous') }}: {{ $qvTabs[$totalQvTabs - 2]['label'] ?? '' }}</button>
        </div>
        <span class="checklist-nav-pos">{{ __('Section :cur of :total', ['cur' => $totalQvTabs, 'total' => $totalQvTabs]) }}</span>
        <div class="checklist-nav-group"></div>
      </div>
    </section>
  </div>
@endif

@if(! $rec && $history->count())
  <div class="panel">
    <div class="hd"><h2>{{ __('History') }}</h2></div>
    <div class="bd" style="padding:0">
      <table id="history" class="checklist-table" data-plain>
        <thead>
          <tr>
            <th>{{ __('Cycle') }}</th>
            <th>{{ __('Status') }}</th>
            <th>{{ __('Reference') }}</th>
            <th>{{ __('Valid') }}</th>
          </tr>
        </thead>
        <tbody>
          @foreach($history as $h)
            <tr>
              <td>{{ $h->cycle_no }}</td>
              <td>{{ __(config('qv.status')[$h->status] ?? $h->status) }}</td>
              <td>{{ $h->qv_reference ?? $h->submitted_ref ?: '—' }}</td>
              <td>@if($h->valid_until){{ \Carbon\Carbon::parse($h->valid_from)->format('d/m/Y') }} {{ __('to') }} {{ \Carbon\Carbon::parse($h->valid_until)->format('d/m/Y') }}@else—@endif</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>
@endif

{{-- Important Notice (Nota Penting) --}}
<div class="panel" style="margin-top:20px;background:#edf4ff;border:1.5px solid #0052ff">
  <div class="bd" style="padding:14px 18px">
    <div style="font-weight:700;font-size:12px;color:#0043ce;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:6px">
      {{ __('Important Notice') }}
    </div>
    <p style="margin:0;font-size:13px;line-height:1.5;color:#090a0f">
      {{ __('Fulfilling the minimum 40 hours SLT, preparing complete evidence, or receiving internal UTeM approval does not by itself confer academic credit value, MQF level, or Quality-Verified status. Credit value, MQF level, and QV status may only be stated as verified after an official QV decision is obtained. QV status also does not grant automatic credit transfer; credit recognition remains subject to the evaluation and approval of the receiving institution.') }}
    </p>
  </div>
</div>
@endsection
