@extends('layouts.app')
@php
  $titleDisplay = app()->getLocale() === 'ms' && !empty($focusVersion?->name_ms) ? $focusVersion->name_ms : ($focusVersion?->name_en ?? 'Micro-Credential');
  $latestCohort = $cohorts->first()?->cohort_name;
  $blocking = $checks['blocking'] ?? [];
  $warnings = $checks['warnings'] ?? [];
  $blockingCount = count($blocking);
  $warningCount = count($warnings);
  $catFull = ['umc' => 'Unbundled Micro-Credential (UMC)', 'samc' => 'Stand-alone Micro-Credential (SAMC)', 'mce' => 'Micro-Credential Eksekutif (MCE)'][$m->category] ?? strtoupper($m->category);
  $modelFull = ['credit_based' => 'Credit-Based Model', 'topic_based' => 'Topic-Based Model', 'separate_assessment' => 'Separate Learning & Assessment'][$focusVersion->credit_model ?? ''] ?? null;
  $editableVersion = ($open && in_array($open->status, ['draft', 'returned'], true)) ? $open : null;
  $proposalTabs = config('proposals.tabs', []);
@endphp
@section('title', $titleDisplay)
@section('content')
<x-breadcrumb :crumbs="[
  __('My Micro-Credentials') => route('mcs'),
  $titleDisplay => null,
]" />

{{-- Always-Visible Header Card + Linear-Precision Stepper --}}
<div class="panel" style="margin-bottom:20px;border:1.5px solid #090a0f">
  <div class="bd" style="padding:18px 22px">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap">
      <div style="display:flex;align-items:flex-start;gap:16px">
        <div style="flex-shrink:0;padding-top:2px">
          <x-badge :category="$m->category ?? 'umc'" :size="62" :code="$m->code" :title="$titleDisplay" :cohort="$latestCohort" :image="$focusVersion->badge_image_path ?? null" />
        </div>
        <div>
          <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:6px">
            <span class="tag">{{ strtoupper($m->category) }}</span>
            <span class="tag info">{{ $slt }} SLT</span>
            <span class="tag {{ $isCreditable && $credits > 0 ? 'ok' : 'muted' }}">
              {{ $isCreditable && $credits > 0 ? mcms_num($credits).' '.__('credits') : __('Non-credit') }}
            </span>
            @if($latest)
              <span class="tag {{ $latest->status === 'approved' ? 'ok' : (in_array($latest->status, ['returned', 'not_approved'], true) ? 'warn' : 'info') }}">
                v{{ $latest->version_no }} &middot; {{ __($statusLabels[$latest->status] ?? ucfirst($latest->status)) }}
              </span>
            @endif
          </div>
          <h1 style="margin:0 0 4px;font-size:21px;line-height:1.25">{{ $titleDisplay }}</h1>
          <div class="sub" style="margin:0">
            @if($m->code)<code>{{ $m->code }}</code> &middot; @endif
            @if($m->ptj_code){{ $m->ptj_code }} &middot; @endif
            {{ $versions->count() }} {{ __('version(s)') }} &middot; {{ $cohorts->count() }} {{ __('cohort(s)') }}
          </div>
        </div>
      </div>

      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <a class="btn ter sm" href="{{ route('mcs') }}">&larr; {{ __('All My MCs') }}</a>
        @if($focusVersion)
          <a class="btn sec sm" href="{{ route('mcs.sim-mapping', ['mc' => $m->id, 'format' => 'xlsx']) }}">{{ __('Export Table 4 SIM (.xlsx)') }}</a>
        @endif
        @if($editableVersion)
          <a class="btn pri sm" href="{{ route('proposals.show', $editableVersion->id) }}">{{ __('Edit Proposal (v:v)', ['v' => $editableVersion->version_no]) }}</a>
          @if($editableVersion->status === 'draft')
            <form method="post" action="{{ route('proposals.destroy', $editableVersion->id) }}" data-confirm="{{ __('Delete this draft proposal?') }}|{{ __('This draft proposal will be permanently removed. This action cannot be undone.') }}" data-danger style="display:inline;margin:0">
              @csrf
              @method('DELETE')
              <button type="submit" class="btn danger ghost sm">{{ __('Delete draft') }}</button>
            </form>
          @endif
        @elseif($current)
          <a class="btn pri sm" href="{{ route('offerings.new', ['version' => $current->id]) }}">+ {{ __('New Cohort') }}</a>
          @if(!$open)
            <a class="btn sec sm" href="{{ route('mcs.change', $m->id) }}">{{ __('Request Change') }}</a>
          @endif
        @endif
      </div>
    </div>

    @if($open)
      <div class="note info" style="margin-top:14px;margin-bottom:0">
        {{ __('Version :num is currently :status.', ['num' => $open->version_no, 'status' => strtolower(__($statusLabels[$open->status] ?? $open->status))]) }}
        <a href="{{ route('proposals.show', $open->id) }}" style="font-weight:600;margin-left:6px">{{ __('Open Proposal Workspace') }} &rarr;</a>
      </div>
    @endif

    {{-- Linear-Precision Lifecycle Stepper --}}
    <div class="linear-stepper" style="--stepper-cols: {{ count($stepper) }}; margin:20px 0 4px">
      @foreach($stepper as $idx => $step)
        @php
          $stepCls = $step['state'] === 'done' ? 'completed' : ($step['state'] === 'current' ? 'active' : '');
        @endphp
        <div class="stepper-step {{ $stepCls }}">
          <div class="step-node">{{ sprintf('%02d', $idx + 1) }}</div>
          <div class="step-label">{{ $step['label'] }}</div>
          <div class="step-meta">
            {{ $step['state'] === 'done' ? __('Done') : ($step['state'] === 'current' ? __('Current') : __('Pending')) }}
          </div>
        </div>
      @endforeach
    </div>
  </div>
</div>

{{-- 7 Horizontal Carbon Tabs --}}
<div data-tabs data-default-tab="{{ $activeTab }}">
  @php
    $totalEvidenceCount = $industryDocs->count() + ($legacyEvidenceDocs ?? collect())->count();
  @endphp
  <nav class="tabs" aria-label="{{ __('Micro-Credential management sections') }}">
    <button type="button" data-tab="overview" class="{{ $activeTab === 'overview' ? 'on' : '' }}">{{ __('MC & Proposal Details') }}</button>
    <button type="button" data-tab="versions" class="{{ $activeTab === 'versions' ? 'on' : '' }}">{{ __('Versions & Changes') }} <span class="muted">{{ $versions->count() }}</span></button>
    <button type="button" data-tab="evidence" class="{{ $activeTab === 'evidence' ? 'on' : '' }}">{{ __('Evidence & Docs') }} <span class="muted">{{ $totalEvidenceCount }}</span></button>
    <button type="button" data-tab="cohorts" class="{{ $activeTab === 'cohorts' ? 'on' : '' }}">{{ __('Cohorts & Offerings') }} <span class="muted">{{ $cohorts->count() }}</span></button>
    <button type="button" data-tab="ucreds" class="{{ $activeTab === 'ucreds' ? 'on' : '' }}">{{ __('UCred Marks Import') }} <span class="muted">{{ $imports->count() }}</span></button>
    <button type="button" data-tab="quality" class="{{ $activeTab === 'quality' ? 'on' : '' }}">{{ __('Quality & CQI') }}</button>
    <button type="button" data-tab="documents" class="{{ $activeTab === 'documents' ? 'on' : '' }}">{{ __('Documents') }}</button>
  </nav>

  {{-- TAB 1: MC & Proposal Details --}}
  <div data-pane="overview" @if($activeTab !== 'overview') hidden @endif>
    <div class="kpis" style="margin-bottom:16px">
      <div class="kpi">
        <div class="l">{{ __('Total SLT') }}</div>
        <div class="v">{{ $slt }}</div>
        <div class="s">{{ $isCreditable && $credits > 0 ? mcms_num($credits).' '.__('credits (SLT ÷ 40)') : __('Non-credit (< 40 SLT)') }}</div>
      </div>
      <div class="kpi">
        <div class="l">{{ __('Learning Outcomes') }}</div>
        <div class="v">{{ $outcomes->count() }}</div>
        <div class="s">{{ __('Mapped to PLO & MQF clusters') }}</div>
      </div>
      <div class="kpi">
        <div class="l">{{ __('Modules & Assessments') }}</div>
        <div class="v">{{ $modules->count() }} / {{ $components->count() }}</div>
        <div class="s">{{ mcms_num((float) $components->sum('weight_percent'), 1) }}% {{ __('total assessment weight') }}</div>
      </div>
      <div class="kpi">
        <div class="l">{{ __('Proposal Checks') }}</div>
        <div class="v">{{ $blockingCount === 0 ? __('Pass') : $blockingCount.' '.__('Blocked') }}</div>
        <div class="s">{{ $warningCount }} {{ __('warning(s)') }}</div>
      </div>
    </div>

    {{-- Proposal Actions (2 clean buttons: View Proposal & Print Proposal PDF) --}}
    @if($focusVersion)
      <div class="panel" style="margin-bottom:16px">
        <div class="hd" style="border-bottom:0;flex-wrap:wrap;gap:10px">
          <h2>{{ __('Proposal Workspace (v:v)', ['v' => $focusVersion->version_no]) }}</h2>
          <div class="r" style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="btn pri sm" href="{{ route('proposals.show', $focusVersion->id) }}">{{ __('View Proposal') }} &rarr;</a>
            <a class="btn sec sm" href="{{ route('proposals.print', $focusVersion->id) }}" target="_blank">{{ __('Print Proposal PDF') }}</a>
          </div>
        </div>
      </div>
    @endif

    {{-- Detailed MC Metadata & Synopsis --}}
    <div class="panel" style="margin-bottom:16px">
      <div class="hd">
        <h2>{{ __('Micro-Credential Specification & Justification') }}</h2>
        @if($focusVersion)
          <a class="btn ter sm" href="{{ route('proposals.show', ['id' => $focusVersion->id, 'tab' => 'basics']) }}">{{ __('Edit Basics') }}</a>
        @endif
      </div>
      <div class="table-wrap">
        <table data-plain>
          <tbody>
            <tr><th style="width:28%;background:var(--surface)">{{ __('Category') }}</th><td><strong>{{ $catFull }}</strong></td></tr>
            <tr>
              <th style="background:var(--surface)">{{ __('Parent Course & Programme') }}</th>
              <td>
                @if($parentCourse)
                  <code>{{ $parentCourse->code }}</code> {{ $parentCourse->name }} &middot; {{ $parentCourse->programme_name ?? '-' }}
                  <span class="tag {{ ($parentCourse->accreditation_status ?? '') === 'accredited' ? 'ok' : 'warn' }}" style="margin-left:6px">{{ ucfirst((string) ($parentCourse->accreditation_status ?? 'unknown')) }}</span>
                @else
                  <span class="muted">{{ __('Stand-alone / Own offering (no parent course)') }}</span>
                @endif
              </td>
            </tr>
            @if($modelFull)
              <tr><th style="background:var(--surface)">{{ __('UMC Unbundling Model') }}</th><td>{{ __($modelFull) }}</td></tr>
            @endif
            <tr>
              <th style="background:var(--surface)">{{ __('MQF Level / Delivery / Period') }}</th>
              <td>
                {{ $focusVersion?->proposed_mqf_level ? 'MQF Level '.$focusVersion->proposed_mqf_level : __('Non-credit / Not set') }}
                &middot; {{ ucfirst(str_replace('_', ' ', (string) ($focusVersion?->delivery_mode ?? 'Not set'))) }}
                &middot; {{ $focusVersion?->offering_period ?? __('Flexible') }}
              </td>
            </tr>
            <tr><th style="background:var(--surface)">{{ __('Target Group') }}</th><td>{{ $focusVersion->target_group ?? '-' }}</td></tr>
            <tr><th style="background:var(--surface)">{{ __('Synopsis / Overview') }}</th><td>{{ $focusVersion->synopsis_en ?? $focusVersion->description_en ?? $focusVersion->need ?? '-' }}</td></tr>
            @if(!empty($focusVersion->need))
              <tr><th style="background:var(--surface)">{{ __('Market Need & Rationale') }}</th><td>{{ $focusVersion->need }}</td></tr>
            @endif
            @if(!empty($focusVersion->added_value))
              <tr><th style="background:var(--surface)">{{ __('Added Value') }}</th><td>{{ $focusVersion->added_value }}</td></tr>
            @endif
          </tbody>
        </table>
      </div>
    </div>

    {{-- Table 4 Validation Issues (Collapsed by default) --}}
    @if($blockingCount > 0 || $warningCount > 0)
      <details class="panel" style="margin-bottom:16px;padding:0">
        <summary class="hd" style="cursor:pointer;list-style:none;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
          <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
            <h2 style="margin:0">{{ __('Curriculum & Proposal Auto-Checks') }}</h2>
            <span class="small muted">{{ __('Click to expand') }}</span>
          </div>
          <span class="r" style="display:inline-flex;align-items:center;gap:6px">
            @if($blockingCount > 0)<span class="tag err">{{ $blockingCount }} {{ __('blocking') }}</span>@endif
            @if($warningCount > 0)<span class="tag warn">{{ $warningCount }} {{ __('warning(s)') }}</span>@endif
          </span>
        </summary>
        <div class="bd" style="display:flex;flex-direction:column;gap:8px;border-top:1px solid var(--hairline)">
          @foreach($blocking as $b)
            <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:8px 12px;background:#fff1f1;border:1px solid #da1e28;border-radius:4px;font-size:13px">
              <span style="color:#a2191f"><strong>{{ __('Blocking:') }}</strong> {{ $b['msg'] }}</span>
              @if($focusVersion)<a class="btn ter sm" href="{{ route('proposals.show', ['id' => $focusVersion->id, 'tab' => $b['tab']]) }}">{{ __('Fix') }} &rarr;</a>@endif
            </div>
          @endforeach
          @foreach($warnings as $w)
            <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:8px 12px;background:#fefdf0;border:1px solid #b28900;border-radius:4px;font-size:13px">
              <span style="color:#735700"><strong>{{ __('Warning:') }}</strong> {{ $w['msg'] }}</span>
              @if($focusVersion)<a class="btn ter sm" href="{{ route('proposals.show', ['id' => $focusVersion->id, 'tab' => $w['tab']]) }}">{{ __('Review') }} &rarr;</a>@endif
            </div>
          @endforeach
        </div>
      </details>
    @endif

    {{-- Learning Outcomes (CLO + Table 4 SIM Mapping for MLOs) --}}
    @php
      $cloOutcomes = $outcomes->filter(fn ($lo) => strtolower((string) ($lo->outcome_level ?? 'clo')) !== 'mlo');
      $mloByMod = $outcomes->filter(fn ($lo) => strtolower((string) ($lo->outcome_level ?? 'clo')) === 'mlo')->groupBy('mc_module_id');
    @endphp
    <div class="panel" style="margin-bottom:16px">
      <div class="hd">
        <h2>{{ __('Course Learning Outcomes (CLO)') }}</h2>
        @if($focusVersion)
          <a class="btn ter sm" href="{{ route('proposals.show', ['id' => $focusVersion->id, 'tab' => 'outcomes']) }}">{{ __('Edit CLOs') }}</a>
        @endif
      </div>
      <div class="table-wrap">
        <table data-plain>
          <thead><tr><th style="width:85px">{{ __('CLO') }}</th><th>{{ __('Outcome') }}</th><th style="width:85px">{{ __('PLO') }}</th><th style="width:210px">{{ __('MQF Cluster') }}</th><th style="width:140px">{{ __('Teaching Method') }}</th></tr></thead>
          <tbody>
            @forelse($cloOutcomes as $lo)
              <tr>
                <td><strong style="font-family:var(--mono)">{{ $lo->code }}</strong></td>
                <td>{{ app()->getLocale() === 'ms' && !empty($lo->text_ms) ? $lo->text_ms : $lo->text_en }}</td>
                <td>{{ $lo->plo_code ?: '-' }}</td>
                @php
                  $mqfLabel = $lo->mqf_cluster ? (config('proposals.mqf_clusters')[$lo->mqf_cluster] ?? null) : null;
                @endphp
                <td>{{ $lo->mqf_cluster ? ($mqfLabel ? $lo->mqf_cluster.' — '.__($mqfLabel) : $lo->mqf_cluster) : '-' }}</td>
                <td>{{ $lo->teaching_method ?: '-' }}</td>
              </tr>
            @empty
              <tr><td colspan="5" class="muted">{{ __('No course learning outcomes added yet.') }}</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    {{-- Table 4 SIM Mapping: Module -> CLO -> MLO --}}
    <div class="panel" style="margin-bottom:16px">
      <div class="hd">
        <h2>{{ __('Module Learning Outcomes (MLO) & CLO Mapping') }}</h2>
        @if($focusVersion)
          <a class="btn ter sm" href="{{ route('proposals.show', ['id' => $focusVersion->id, 'tab' => 'modules']) }}">{{ __('Edit Modules & MLOs') }}</a>
        @endif
      </div>
      <div class="table-wrap">
        <table data-plain>
          <thead><tr><th style="width:56px">{{ __('Badge') }}</th><th style="width:20%">{{ __('Module') }}</th><th style="width:100px">{{ __('Mapped CLO') }}</th><th>{{ __('Module Learning Outcomes (MLO)') }}</th><th class="num" style="width:85px">{{ __('SLT') }}</th></tr></thead>
          <tbody>
            @forelse($modules as $mod)
              @php
                $modMlos = $mloByMod->get($mod->id, collect());
                $mappedClos = $modMlos->pluck('parent_clo_code')->filter()->unique()->values()->all();
              @endphp
              <tr>
                <td><x-badge :category="$m->category" :size="40" :seq="$mod->seq" :code="$m->code" :cohort="$latestCohort" /></td>
                <td><strong>M{{ $mod->seq }}: {{ app()->getLocale() === 'ms' && !empty($mod->name_ms) ? $mod->name_ms : $mod->name_en }}</strong></td>
                <td>
                  @forelse($mappedClos as $mcCode)
                    <span class="tag" style="font-family:var(--mono)">{{ $mcCode }}</span>
                  @empty
                    <span class="muted">-</span>
                  @endforelse
                </td>
                <td>
                  @if($modMlos->isNotEmpty())
                    <ol style="margin:0;padding-left:18px;font-size:13px;line-height:1.45">
                      @foreach($modMlos as $mlo)
                        <li>
                          <strong style="font-family:var(--mono)">{{ $mlo->code }}:</strong>
                          {{ app()->getLocale() === 'ms' && !empty($mlo->text_ms) ? $mlo->text_ms : $mlo->text_en }}
                        </li>
                      @endforeach
                    </ol>
                  @else
                    <span class="small muted">{{ __('No MLOs defined yet.') }}</span>
                  @endif
                </td>
                <td class="num tabular">{{ $mod->slt_hours }} SLT</td>
              </tr>
            @empty
              <tr><td colspan="5" class="muted">{{ __('No modules added yet.') }}</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    {{-- Assessment Plan --}}
    <div class="panel" style="margin-bottom:16px">
      <div class="hd">
        <h2>{{ __('Assessment Plan') }}</h2>
        @if($focusVersion)<a class="btn ter sm" href="{{ route('proposals.show', ['id' => $focusVersion->id, 'tab' => 'assessment']) }}">{{ __('Edit Assessments') }}</a>@endif
      </div>
      <div class="table-wrap">
        <table data-plain>
          <thead><tr><th>{{ __('Component') }}</th><th>{{ __('Type') }}</th><th class="num">{{ __('Weight') }}</th><th class="num">{{ __('Pass / Max') }}</th></tr></thead>
          <tbody>
            @php
              $assessTypes = config('proposals.assessment_types', []);
            @endphp
            @forelse($components as $comp)
              <tr>
                <td><strong>{{ $comp->name_en ?: __('Assessment') }}</strong></td>
                <td>
                  @if(!empty($comp->assessment_type) && isset($assessTypes[$comp->assessment_type]))
                    <span class="tag">{{ __($assessTypes[$comp->assessment_type]) }}</span>
                  @else
                    <span class="muted">-</span>
                  @endif
                </td>
                <td class="num tabular">{{ mcms_num($comp->weight_percent) }}%</td>
                <td class="num tabular">{{ mcms_num($comp->pass_mark) }} / {{ mcms_num($comp->max_mark) }}</td>
              </tr>
            @empty
              <tr><td colspan="4" class="muted">{{ __('No assessment components defined yet.') }}</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    {{-- Reviewer Comments --}}
    @if($reviewComments->isNotEmpty())
      <div class="panel">
        <div class="hd">
          <h2>{{ __('Reviewer Comments & Amendment Tracking') }}</h2>
          @if($focusVersion)<a class="btn ter sm" href="{{ route('proposals.show', ['id' => $focusVersion->id, 'tab' => 'comments']) }}">{{ __('Respond in Proposal') }} &rarr;</a>@endif
        </div>
        <div class="table-wrap">
          <table data-plain>
            <thead><tr><th>{{ __('Reviewer') }}</th><th>{{ __('Comment') }}</th><th>{{ __('Status') }}</th></tr></thead>
            <tbody>
              @foreach($reviewComments as $rc)
                <tr>
                  <td><strong>{{ $rc->author_name ?? '-' }}</strong></td>
                  <td>
                    {{ $rc->text ?? $rc->body ?? '-' }}
                    @if(!empty($rc->response))<div class="s muted" style="margin-top:4px"><strong>{{ __('Response:') }}</strong> {{ $rc->response }}</div>@endif
                  </td>
                  <td><span class="tag {{ $rc->status === 'resolved' ? 'ok' : ($rc->blocking ? 'err' : 'warn') }}">{{ ucfirst((string) $rc->status) }}</span></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    @endif
  </div>

  {{-- TAB 2: Versions & Changes --}}
  <div data-pane="versions" @if($activeTab !== 'versions') hidden @endif>
    <div class="panel" style="margin-bottom:16px">
      <div class="hd">
        <h2>{{ __('Version History & Decisions') }}</h2>
        @if($current && !$open)
          <a class="btn pri sm" href="{{ route('mcs.change', $m->id) }}">{{ __('Request a Change') }}</a>
        @endif
      </div>
      <div class="table-wrap">
        <table data-plain>
          <thead>
            <tr>
              <th style="width:70px">{{ __('Ver.') }}</th>
              <th>{{ __('Status') }}</th>
              <th>{{ __('Effective') }}</th>
              <th>{{ __('Change & Diff') }}</th>
              <th>{{ __('Senate Decision') }}</th>
              <th>{{ __('Participant Transition') }}</th>
              <th class="num">{{ __('Action') }}</th>
            </tr>
          </thead>
          <tbody>
            @foreach($versions as $ver)
              @php
                $dec = ($decisions[$ver->id] ?? collect())->where('stage', 'senate')->last();
              @endphp
              <tr>
                <td><strong>v{{ $ver->version_no }}</strong></td>
                <td><span class="tag {{ $ver->status === 'approved' ? 'ok' : (in_array($ver->status, ['returned', 'not_approved'], true) ? 'warn' : 'info') }}">{{ __($statusLabels[$ver->status] ?? ucfirst($ver->status)) }}</span></td>
                <td class="tabular small">{{ $ver->effective_date ? \Carbon\Carbon::parse($ver->effective_date)->format('d/m/Y') : '-' }}</td>
                <td>
                  <strong>{{ __(['initial' => 'First version', 'minor' => 'Minor', 'material' => 'Material change', 'reoffer' => 'Re-offer'][$ver->change_class] ?? ucfirst((string) $ver->change_class)) }}</strong>
                  @if($ver->change_summary)<div class="s muted">{{ $ver->change_summary }}</div>@endif
                  @if(!empty($diffs[$ver->id]))<div class="s muted"><strong>Diff:</strong> {{ implode(' · ', $diffs[$ver->id]) }}</div>@endif
                </td>
                <td class="small">@if($dec){{ __(str_replace('_', ' ', ucfirst($dec->decision))) }} ({{ $dec->meeting_ref }})@else<span class="muted">-</span>@endif</td>
                <td class="small">
                  @if($rules->has($ver->id))
                    {{ __($rulesText[$rules[$ver->id]->rule] ?? $rules[$ver->id]->rule) }}
                  @else
                    <span class="muted">{{ $ver->supersedes_id ? __('Recorded at approval') : __('No change') }}</span>
                  @endif
                </td>
                <td class="num" style="white-space:nowrap">
                  <a class="btn ter sm" href="{{ route('proposals.show', $ver->id) }}">{{ in_array($ver->status, ['draft', 'returned'], true) ? __('Edit') : __('View') }}</a>
                  <a class="btn ter sm" href="{{ route('proposals.print', $ver->id) }}" target="_blank">{{ __('PDF') }}</a>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>

    <div class="panel" style="margin-bottom:16px">
      <div class="hd"><h2>{{ __('Change Requests') }}</h2></div>
      <div class="table-wrap">
        <table data-plain>
          <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Class') }}</th><th>{{ __('Reason') }}</th><th>{{ __('Status') }}</th></tr></thead>
          <tbody>
            @forelse($changes as $chg)
              <tr>
                <td class="tabular small">{{ \Carbon\Carbon::parse($chg->created_at)->format('d/m/Y') }}</td>
                <td>
                  <strong>{{ __(ucfirst($chg->class)) }}</strong>
                  @if($chg->requires_qv)<span class="tag warn" style="margin-left:4px">{{ __('QV repeats') }}</span>@endif
                </td>
                <td>{{ $chg->reason }}</td>
                <td><span class="tag info">{{ __(['recorded' => 'Recorded, waiting acknowledgement', 'acknowledged' => 'Acknowledged', 'new_version' => 'New version in progress', 'approved' => 'Approved'][$chg->status] ?? $chg->status) }}</span></td>
              </tr>
            @empty
              <tr><td colspan="4" class="muted" style="text-align:center;padding:18px">{{ __('No change requests recorded.') }}</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    @if($current && !$open)
      <div class="panel">
        <div class="hd"><h2>{{ __('Re-offer Micro-Credential') }}</h2></div>
        <div class="bd">
          <form method="post" action="{{ route('mcs.reoffer', $m->id) }}" class="row" style="gap:12px;align-items:flex-end;flex-wrap:wrap">
            @csrf
            <div style="flex:1;min-width:260px">
              <label for="reoffer_summary" class="small" style="font-weight:600">{{ __('Why is this micro-credential being offered again?') }} *</label>
              <input id="reoffer_summary" type="text" name="summary" required minlength="5" placeholder="{{ __('e.g. Updated industry case studies for Semester 2 2026/2027') }}" style="width:100%">
            </div>
            <div>
              <button type="submit" class="btn pri sm">{{ __('Start Re-offer Version') }}</button>
            </div>
          </form>
        </div>
      </div>
    @endif
  </div>

  {{-- TAB 3: Evidence & Supporting Documents --}}
  <div data-pane="evidence" @if($activeTab !== 'evidence') hidden @endif>
    @php
      $hubEvTypes = config('proposals.evidence_types', []);
      $legacyDocs = $legacyEvidenceDocs ?? collect();
      $allEvCount = $industryDocs->count() + $legacyDocs->count();
    @endphp
    <div class="panel">
      <div class="hd">
        <h2>{{ __('Evidence of Need & Supporting Documents') }}</h2>
        <span class="r small muted">{{ $allEvCount }} {{ $allEvCount === 1 ? __('document') : __('documents') }}</span>
      </div>
      <div class="table-wrap">
        <table data-plain>
          <thead><tr><th style="width:170px">{{ __('Category') }}</th><th>{{ __('Document Title') }}</th><th>{{ __('Source / Organization') }}</th><th>{{ __('Date') }}</th><th class="num">{{ __('Action') }}</th></tr></thead>
          <tbody>
            @foreach($industryDocs as $idoc)
              @php
                $iCat = $idoc->evidence_type ?: 'industry';
              @endphp
              <tr>
                <td><span class="tag info">{{ __($hubEvTypes[$iCat] ?? ucfirst($iCat)) }}</span></td>
                <td>
                  <strong>{{ $idoc->title }}</strong>
                  @if($idoc->notes)<div class="s muted">{{ $idoc->notes }}</div>@endif
                </td>
                <td>{{ $idoc->source_name }}</td>
                <td class="tabular">{{ $idoc->evidence_date?->format('d M Y') }}</td>
                <td class="num" style="white-space:nowrap">
                  <a class="btn ter sm" href="{{ route('proposals.industry-evidence.file', [$idoc->mc_version_id, $idoc->id]) }}" target="_blank">{{ __('View') }} &rarr;</a>
                  @if($editableVersion && (int) $idoc->mc_version_id === (int) $editableVersion->id)
                    <form method="post" action="{{ route('proposals.industry-evidence.destroy', [$editableVersion->id, $idoc->id]) }}" style="display:inline;margin:0">
                      @csrf
                      @method('DELETE')
                      <input type="hidden" name="redirect_to" value="mc_hub">
                      <button type="submit" class="btn ghost sm" style="color:var(--danger, #da1e28)">{{ __('Remove') }}</button>
                    </form>
                  @endif
                </td>
              </tr>
            @endforeach
            @foreach($legacyDocs as $ldoc)
              <tr>
                <td><span class="tag">{{ __($hubEvTypes[$ldoc->evidence_type] ?? ucfirst($ldoc->evidence_type)) }}</span></td>
                <td>
                  <strong>{{ $ldoc->title }}</strong>
                  <div class="s muted">v{{ $ldoc->version_no }} &middot; {{ __('Proposal attachment') }}</div>
                </td>
                <td class="muted">{{ __('Uploaded in Proposal') }}</td>
                <td class="muted small">-</td>
                <td class="num" style="white-space:nowrap">
                  <a class="btn ter sm" href="{{ route('proposals.evidence', [$ldoc->mc_version_id, $ldoc->filename]) }}" target="_blank">{{ __('View') }} &rarr;</a>
                </td>
              </tr>
            @endforeach
            @if($allEvCount === 0)
              <tr><td colspan="5" class="muted" style="text-align:center;padding:22px">{{ __('No supporting evidence documents uploaded yet.') }}</td></tr>
            @endif
          </tbody>
        </table>
      </div>
      @if($editableVersion)
        <div class="bd" style="border-top:1px solid var(--hairline)">
          <h3 style="font-size:14px;margin:0 0 10px">{{ __('Upload Supporting Document') }}</h3>
          <form method="post" action="{{ route('proposals.industry-evidence.store', $editableVersion->id) }}" enctype="multipart/form-data" class="row" style="gap:12px;align-items:flex-end;flex-wrap:wrap">
            @csrf
            <input type="hidden" name="redirect_to" value="mc_hub">
            <div style="min-width:190px">
              <label class="small" style="font-weight:600">{{ __('Category') }} *</label>
              <select name="evidence_type" required style="width:100%">
                @foreach($hubEvTypes as $ek => $el)
                  <option value="{{ $ek }}">{{ __($el) }}</option>
                @endforeach
              </select>
            </div>
            <div style="flex:1;min-width:170px">
              <label class="small" style="font-weight:600">{{ __('Document title') }} *</label>
              <input type="text" name="title" required maxlength="180" placeholder="{{ __('e.g. Industry Advisory Minutes') }}" style="width:100%">
            </div>
            <div style="flex:1;min-width:170px">
              <label class="small" style="font-weight:600">{{ __('Source / Organization') }} *</label>
              <input type="text" name="source_name" required maxlength="180" placeholder="{{ __('e.g. MDEC / Partner Company') }}" style="width:100%">
            </div>
            <div style="min-width:140px">
              <label class="small" style="font-weight:600">{{ __('Date') }} *</label>
              <input type="date" name="evidence_date" required max="{{ today()->toDateString() }}" style="width:100%">
            </div>
            <div style="min-width:200px">
              <label class="small" style="font-weight:600">{{ __('File') }} *</label>
              <input type="file" name="file" required accept=".pdf,.png,.jpg,.jpeg,.doc,.docx">
            </div>
            <div>
              <button type="submit" class="btn pri sm">{{ __('Upload') }}</button>
            </div>
          </form>
        </div>
      @endif
    </div>
  </div>

  {{-- TAB 4: Cohorts & Offerings --}}
  <div data-pane="cohorts" @if($activeTab !== 'cohorts') hidden @endif>
    <div class="panel">
      <div class="hd">
        <h2>{{ __('Cohorts & Offerings') }}</h2>
        @if($current)
          <a class="btn pri sm" href="{{ route('offerings.new', ['version' => $current->id]) }}">+ {{ __('New Cohort') }}</a>
        @endif
      </div>
      <div class="table-wrap">
        <table data-plain>
          <thead><tr><th>{{ __('Cohort') }}</th><th>{{ __('Schedule') }}</th><th>{{ __('Status') }}</th><th class="num">{{ __('Enrolled / Completed') }}</th><th class="num">{{ __('Action') }}</th></tr></thead>
          <tbody>
            @forelse($cohorts as $c)
              <tr>
                <td><strong>{{ $c->cohort_name }}</strong></td>
                <td class="tabular small">
                  {{ $c->start_date ? \Carbon\Carbon::parse($c->start_date)->format('d/m/Y') : '-' }}
                  &ndash;
                  {{ $c->end_date ? \Carbon\Carbon::parse($c->end_date)->format('d/m/Y') : '-' }}
                </td>
                <td><span class="tag {{ in_array($c->status, ['open', 'running'], true) ? 'ok' : 'info' }}">{{ __(config('offerings.status')[$c->status] ?? ucfirst($c->status)) }}</span></td>
                <td class="num tabular">{{ $c->total_enrolments }} ({{ $c->completed_enrolments }} {{ __('done') }})</td>
                <td class="num" style="white-space:nowrap">
                  <a class="btn ter sm" href="{{ route('offerings.show', $c->id) }}">{{ __('Manage') }}</a>
                  <a class="btn ter sm" href="{{ route('offerings.marks', $c->id) }}">{{ __('Marks') }}</a>
                  <a class="btn ter sm" href="{{ route('offerings.participants', $c->id) }}">{{ __('Participants') }}</a>
                  <a class="btn ter sm" href="{{ route('cohorts.credits', $c->id) }}">{{ __('ACR Progress') }}</a>
                  <a class="btn ter sm" href="{{ route('monitoring.cohort', $c->id) }}">{{ __('Indicators') }}</a>
                </td>
              </tr>
            @empty
              <tr><td colspan="5" class="muted" style="text-align:center;padding:22px">{{ __('No cohorts created yet. Once approved, create your first offering here.') }}</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>

  {{-- TAB 5: UCred Marks Import (D-67 bounded: summary per cohort -> drill down to /offerings/{id}/marks) --}}
  <div data-pane="ucreds" @if($activeTab !== 'ucreds') hidden @endif>
    @php
      $cohortsNeedingMarks = $cohorts->filter(fn ($c) => ($c->pending_marks_count ?? 0) > 0 && in_array($c->status, ['running', 'ended'], true))->values();
    @endphp

    <div class="note info" style="margin-bottom:16px">
      <strong>{{ __('UCred CSV Marks Import (Automatic Completion):') }}</strong>
      {{ __('Marks are imported from UCred CSV (supporting assessment components plus optional attendance_percent 0–100). Upon commit, completion, digital credential, MMS, and creditable ACRs run automatically.') }}
    </div>

    @if($cohortsNeedingMarks->isNotEmpty())
      <div class="panel" style="margin-bottom:16px">
        <div class="hd">
          <h2>{{ __('Upload & Check UCred CSV') }}</h2>
          <a class="btn ter sm" href="{{ route('ucreds') }}">{{ __('Full UCred Console') }} &rarr;</a>
        </div>
        <div class="bd">
          <form method="post" action="{{ route('ucreds.check') }}" enctype="multipart/form-data" class="row" style="gap:12px;align-items:flex-end;flex-wrap:wrap">
            @csrf
            <div style="min-width:200px;flex:1">
              <label class="small" style="font-weight:600">{{ __('Cohort / Offering') }} *</label>
              <select name="offering_id" required style="width:100%">
                @foreach($cohortsNeedingMarks as $c)
                  <option value="{{ $c->id }}">{{ $c->cohort_name }} ({{ $c->pending_marks_count }} {{ __('pending') }})</option>
                @endforeach
              </select>
            </div>
            <div style="min-width:160px">
              <label class="small" style="font-weight:600">{{ __('Import Kind') }} *</label>
              <select name="kind" required style="width:100%">
                <option value="results">{{ __('Results & Marks (CSV)') }}</option>
                <option value="badges">{{ __('Module Badges (CSV)') }}</option>
              </select>
            </div>
            <div style="min-width:220px;flex:1">
              <label class="small" style="font-weight:600">{{ __('CSV File (UTF-8)') }} *</label>
              <input type="file" name="file" required accept=".csv,text/csv">
            </div>
            <div>
              <button type="submit" class="btn pri sm">{{ __('Check & Preview CSV') }}</button>
            </div>
          </form>
        </div>
      </div>
    @elseif($cohorts->isNotEmpty())
      <div class="note ok" style="margin-bottom:16px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
        <span>
          <strong>{{ __('All cohort marks are up to date.') }}</strong>
          {{ __('Every enrolled learner across your cohorts already has verified imported marks. Click "View Marks" on any cohort below to inspect learner scores.') }}
        </span>
        <a class="btn ter sm" href="{{ route('ucreds') }}">{{ __('Full UCred Console') }} &rarr;</a>
      </div>
    @endif

    {{-- Bounded Per-Cohort Marks & Roster Summary (List -> Detail per D-67) --}}
    <div class="panel" style="margin-bottom:16px">
      <div class="hd">
        <h2>{{ __('Cohort Marks & Roster Summary') }}</h2>
        <span class="r small muted">{{ $cohorts->count() }} {{ __('cohort(s)') }}</span>
      </div>
      <div class="table-wrap">
        <table data-plain>
          <thead>
            <tr>
              <th>{{ __('Cohort') }}</th>
              <th>{{ __('Status') }}</th>
              <th>{{ __('Marks Status') }}</th>
              <th>{{ __('Latest Import') }}</th>
              <th class="num">{{ __('Action') }}</th>
            </tr>
          </thead>
          <tbody>
            @forelse($cohorts as $c)
              @php
                $allImported = ($c->gradable_enrolments ?? 0) > 0 && ($c->pending_marks_count ?? 0) === 0;
              @endphp
              <tr>
                <td><strong>{{ $c->cohort_name }}</strong></td>
                <td><span class="tag info">{{ __(config('offerings.status')[$c->status] ?? ucfirst($c->status)) }}</span></td>
                <td>
                  @if(($c->gradable_enrolments ?? 0) === 0)
                    <span class="tag muted">{{ __('No learners yet') }}</span>
                  @elseif($allImported)
                    <span class="tag ok">{{ $c->marked_enrolments }}/{{ $c->gradable_enrolments }} {{ __('imported') }}</span>
                  @else
                    <span class="tag warn">{{ $c->marked_enrolments }}/{{ $c->gradable_enrolments }} {{ __('imported') }} &middot; {{ $c->pending_marks_count }} {{ __('pending') }}</span>
                  @endif
                </td>
                <td class="small">
                  @if($c->latest_import)
                    <code>IMP-{{ $c->latest_import->id }}</code>
                    <a href="{{ route('ucreds.report', $c->latest_import->id) }}" style="margin-left:4px">{{ __('Report') }}</a>
                  @else
                    <span class="muted">-</span>
                  @endif
                </td>
                <td class="num" style="white-space:nowrap">
                  <a class="btn pri sm" href="{{ route('offerings.marks', $c->id) }}">{{ __('View Marks') }} &rarr;</a>
                  @if(!$allImported)
                    <a class="btn ter sm" href="{{ route('ucreds.export', $c->id) }}">{{ __('Roster CSV') }}</a>
                    <a class="btn ter sm" href="{{ route('ucreds.export.manifest', $c->id) }}" target="_blank">{{ __('Template') }}</a>
                  @endif
                </td>
              </tr>
            @empty
              <tr><td colspan="5" class="muted" style="text-align:center;padding:20px">{{ __('Create a cohort first to export rosters or import UCred marks.') }}</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    {{-- Collapsible UCred CSV Import History (keeps tab compact per D-67) --}}
    @if($imports->isNotEmpty())
      <details class="panel" style="padding:0">
        <summary class="hd" style="cursor:pointer;list-style:none;display:flex;align-items:center;justify-content:space-between;gap:10px">
          <div>
            <h2 style="margin:0;display:inline">{{ __('UCred CSV Import History') }}</h2>
            <span class="small muted" style="margin-left:8px">{{ __('Click to expand') }}</span>
          </div>
          <span class="r"><span class="tag info">{{ $imports->count() }} {{ __('batch(es)') }}</span></span>
        </summary>
        <div class="table-wrap" style="border-top:1px solid var(--hairline)">
          <table data-plain>
            <thead><tr><th>{{ __('Batch') }}</th><th>{{ __('Cohort') }}</th><th>{{ __('Kind') }}</th><th>{{ __('Status') }}</th><th class="num">{{ __('Staged / Rejected') }}</th><th class="num">{{ __('Report') }}</th></tr></thead>
            <tbody>
              @foreach($imports->take(10) as $imp)
                <tr>
                  <td><code>IMP-{{ $imp->id }}</code></td>
                  <td>{{ $imp->cohort_name }}</td>
                  <td>{{ ucfirst((string) $imp->kind) }}</td>
                  <td><span class="tag {{ $imp->status === 'accepted' ? 'ok' : ($imp->status === 'rejected' ? 'err' : 'warn') }}">{{ ucfirst(str_replace('_', ' ', (string) $imp->status)) }}</span></td>
                  <td class="num tabular">{{ (int) ($imp->staged_count ?? 0) }} / {{ (int) ($imp->rejected_count ?? 0) }}</td>
                  <td class="num"><a class="btn ter sm" href="{{ route('ucreds.report', $imp->id) }}">{{ __('View Report') }} &rarr;</a></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </details>
    @endif
  </div>

  {{-- TAB 6: Quality & CQI --}}
  <div data-pane="quality" @if($activeTab !== 'quality') hidden @endif>
    <div class="row" style="gap:16px;align-items:stretch;flex-wrap:wrap;margin-bottom:16px">
      <div class="panel grow" style="min-width:300px;margin-bottom:0">
        <div class="hd">
          <h2>{{ __('Quality Verification (QV)') }}</h2>
          @if($m->category === 'samc')
            <a class="btn pri sm" href="{{ route('quality.show', $m->id) }}">{{ __('Open QV Workspace') }} &rarr;</a>
          @endif
        </div>
        <div class="bd">
          @if($m->category !== 'samc')
            <p class="muted" style="margin:0">{{ __('Quality Verification applies to Stand-alone Micro-Credentials (SAMC) seeking credit recognition.') }}</p>
          @elseif($qvRecords->isEmpty())
            <p class="muted" style="margin:0">{{ __('No Quality Verification cycle started yet.') }}</p>
          @else
            <div class="table-wrap">
              <table data-plain>
                <thead><tr><th>{{ __('Cycle') }}</th><th>{{ __('Status') }}</th><th>{{ __('Submitted') }}</th></tr></thead>
                <tbody>
                  @foreach($qvRecords as $qvr)
                    <tr>
                      <td><strong>#{{ $qvr->cycle_no }}</strong></td>
                      <td><span class="tag {{ $qvr->status === 'verified' ? 'ok' : 'info' }}">{{ ucfirst((string) $qvr->status) }}</span></td>
                      <td class="tabular small">{{ $qvr->submitted_on ? \Carbon\Carbon::parse($qvr->submitted_on)->format('d/m/Y') : '-' }}</td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          @endif
        </div>
      </div>

      <div class="panel grow" style="min-width:300px;margin-bottom:0">
        <div class="hd">
          <h2>{{ __('Continuous Quality Improvement (CQI)') }}</h2>
          <a class="btn ter sm" href="{{ route('monitoring') }}">{{ __('All CQI') }}</a>
        </div>
        <div class="table-wrap">
          <table data-plain>
            <thead><tr><th>{{ __('Cohort') }}</th><th>{{ __('CQI Record') }}</th><th class="num">{{ __('Action') }}</th></tr></thead>
            <tbody>
              @forelse($cohorts as $c)
                <tr>
                  <td><strong>{{ $c->cohort_name }}</strong></td>
                  <td>
                    @if($c->cqi_record)
                      <code>{{ $c->cqi_record->reference }}</code>
                      <span class="tag {{ $c->cqi_record->status === 'closed' ? 'ok' : 'info' }}" style="margin-left:4px">{{ ucfirst((string) $c->cqi_record->status) }}</span>
                    @else
                      <span class="muted">{{ __('Not started') }}</span>
                    @endif
                  </td>
                  <td class="num" style="white-space:nowrap">
                    @if($c->cqi_record)
                      <a class="btn ter sm" href="{{ route('cqi.show', $c->cqi_record->id) }}">{{ __('Open CQI') }}</a>
                    @else
                      <form method="post" action="{{ route('cqi.store') }}" style="display:inline;margin:0">
                        @csrf
                        <input type="hidden" name="offering_id" value="{{ $c->id }}">
                        <button type="submit" class="btn pri sm">{{ __('Start CQI') }}</button>
                      </form>
                    @endif
                    <a class="btn ter sm" href="{{ route('monitoring.cohort', $c->id) }}">{{ __('Indicators') }}</a>
                  </td>
                </tr>
              @empty
                <tr><td colspan="3" class="muted" style="text-align:center;padding:20px">{{ __('No cohorts available for CQI review yet.') }}</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>

    @if($cqiActions->isNotEmpty())
      <div class="panel" style="margin-bottom:16px">
        <div class="hd"><h2>{{ __('CQI Improvement Actions') }}</h2></div>
        <div class="table-wrap">
          <table data-plain>
            <thead><tr><th>{{ __('CQI Ref') }}</th><th>{{ __('Action') }}</th><th>{{ __('Responsible') }}</th><th>{{ __('Due') }}</th><th>{{ __('Status') }}</th></tr></thead>
            <tbody>
              @foreach($cqiActions as $act)
                <tr>
                  <td><a href="{{ route('cqi.show', $act->cqi_record_id) }}"><code>{{ $act->cqi_reference }}</code></a></td>
                  <td>{{ $act->description }}</td>
                  <td>{{ $act->responsible_name ?? '-' }}</td>
                  <td class="tabular small">{{ $act->due_on ? \Carbon\Carbon::parse($act->due_on)->format('d/m/Y') : '-' }}</td>
                  <td><span class="tag {{ $act->status === 'closed' ? 'ok' : 'warn' }}">{{ ucfirst(str_replace('_', ' ', (string) $act->status)) }}</span></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    @endif

    @if($periodicReviews->isNotEmpty() || $suspensions->isNotEmpty())
      <div class="panel">
        <div class="hd"><h2>{{ __('Periodic Reviews & Governance Standing') }}</h2></div>
        <div class="bd">
          @if($periodicReviews->isNotEmpty())
            <h3 style="font-size:13.5px;margin:0 0 8px">{{ __('Periodic Reviews') }}</h3>
            <ul style="margin:0 0 12px;padding-left:18px;font-size:13px">
              @foreach($periodicReviews as $pr)
                <li>{{ __('Due') }} {{ \Carbon\Carbon::parse($pr->due_on)->format('d/m/Y') }} — {{ $pr->completed_on ? __('Completed').' ('.$pr->outcome.')' : __('Pending review') }}</li>
              @endforeach
            </ul>
          @endif
          @if($suspensions->isNotEmpty())
            <h3 style="font-size:13.5px;margin:0 0 8px">{{ __('Suspensions / Terminations') }}</h3>
            <ul style="margin:0;padding-left:18px;font-size:13px">
              @foreach($suspensions as $sp)
                <li><strong>{{ ucfirst((string) ($sp->action ?? 'notice')) }}</strong> — {{ $sp->reason ?? '-' }}</li>
              @endforeach
            </ul>
          @endif
        </div>
      </div>
    @endif
  </div>

  {{-- TAB 7: Documents --}}
  <div data-pane="documents" @if($activeTab !== 'documents') hidden @endif>
    <div class="panel">
      <div class="hd"><h2>{{ __('Documents for This Micro-Credential') }}</h2></div>
      <div class="table-wrap">
        <table data-plain>
          <thead><tr><th>{{ __('Document') }}</th><th>{{ __('Reference') }}</th><th>{{ __('Format') }}</th><th class="num">{{ __('Action') }}</th></tr></thead>
          <tbody>
            @if($focusVersion)
              <tr>
                <td><strong>{{ __('Curriculum Proposal (v:v)', ['v' => $focusVersion->version_no]) }}</strong></td>
                <td><code>{{ $m->code ?: 'MC-'.$m->id }}</code></td>
                <td><span class="tag">A4 PDF</span></td>
                <td class="num"><a class="btn ter sm" href="{{ route('proposals.print', $focusVersion->id) }}" target="_blank">{{ __('Open PDF') }} &rarr;</a></td>
              </tr>
              <tr>
                <td><strong>{{ __('Table 4 SIM Mapping & SLT Breakdown') }}</strong></td>
                <td><code>{{ $m->code ?: 'MC-'.$m->id }}</code></td>
                <td><span class="tag info">CSV (UTF-8)</span></td>
                <td class="num"><a class="btn ter sm" href="{{ route('mcs.sim-mapping', $m->id) }}">{{ __('Download CSV') }} &darr;</a></td>
              </tr>
            @endif
            @if($m->category === 'samc' && $qvRecords->isNotEmpty())
              <tr>
                <td><strong>{{ __('Quality Verification Package') }}</strong></td>
                <td><code>QV-{{ $m->id }}</code></td>
                <td><span class="tag info">A4 PDF</span></td>
                <td class="num"><a class="btn ter sm" href="{{ route('quality.package', $m->id) }}" target="_blank">{{ __('Open PDF') }} &rarr;</a></td>
              </tr>
            @endif
            @foreach($cohorts as $c)
              <tr>
                <td><strong>{{ __('Cohort Readiness Report') }} — {{ $c->cohort_name }}</strong></td>
                <td><code>O-{{ $c->id }}</code></td>
                <td><span class="tag">A4 PDF</span></td>
                <td class="num">
                  <a class="btn ter sm" href="{{ route('offerings.readiness.print', $c->id) }}" target="_blank">{{ __('Readiness') }}</a>
                  <a class="btn ter sm" href="{{ route('cohort.records', $c->id) }}">{{ __('Cohort Records') }}</a>
                </td>
              </tr>
            @endforeach
            @foreach($cqiRecords as $cqi)
              <tr>
                <td><strong>{{ __('CQI Report') }} — {{ $cqi->cohort_name }}</strong></td>
                <td><code>{{ $cqi->reference }}</code></td>
                <td><span class="tag">A4 PDF</span></td>
                <td class="num"><a class="btn ter sm" href="{{ route('cqi.print', $cqi->id) }}" target="_blank">{{ __('Open PDF') }} &rarr;</a></td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
@endsection
