@extends('layouts.app')
@section('title', app()->getLocale() === 'ms' && !empty($item->name_ms) ? $item->name_ms : $item->name_en)
@section('content')
@php
  $titleDisplay = app()->getLocale() === 'ms' && !empty($item->name_ms) ? $item->name_ms : $item->name_en;
  $achievedModules = $modules->filter(fn ($m) => !empty($m->achieved_id))->count();
  $weightedPct = $finalResult['weighted_percent'] ?? null;
@endphp

<x-breadcrumb :crumbs="[
  __('My Micro-Credentials') => route('my-learning'),
  $titleDisplay => null,
]" />

{{-- Always-visible Header Card with Badge + Linear-Precision Stepper --}}
<div class="panel" style="margin-bottom:20px;border:1.5px solid #090a0f">
  <div class="bd" style="padding:18px 22px">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap">
      <div style="display:flex;align-items:flex-start;gap:16px">
        <div style="flex-shrink:0;padding-top:2px">
          <x-badge :category="$item->category ?? 'umc'" :size="60" :code="$item->mc_code" :cohort="$item->cohort_name" :image="$enrolment->badge_image_path ?? null" />
        </div>
        <div>
          <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:6px">
            <span class="tag">{{ strtoupper($item->category) }}</span>
            <span class="tag info">{{ $item->slt }} SLT</span>
            <span class="tag {{ $item->is_creditable && $item->credits > 0 ? 'ok' : 'muted' }}">
              {{ $item->is_creditable && $item->credits > 0 ? mcms_num($item->credits).' '.__('credits') : __('Non-credit') }}
            </span>
            <span class="tag {{ in_array($item->lifecycle, ['deposited', 'credential_issued', 'completed'], true) ? 'ok' : 'warn' }}">
              {{ __($item->lifecycle_label) }}
            </span>
          </div>
          <h1 style="margin:0 0 4px;font-size:21px;line-height:1.25">{{ $titleDisplay }}</h1>
          <div class="sub" style="margin:0">
            @if($item->mc_code)<code>{{ $item->mc_code }}</code> &middot; @endif
            {{ __('Cohort:') }} <strong>{{ $item->cohort_name }}</strong>
            @if($item->lecturer_name) &middot; {{ $item->lecturer_name }}@endif
            &middot; {{ __('Ref:') }} <code>{{ $item->reference }}</code>
          </div>
        </div>
      </div>

      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <a class="btn ter sm" href="{{ route('my-learning') }}">&larr; {{ __('All Micro-Credentials') }}</a>
        @if($credential)
          <a class="btn sec sm" href="{{ route('credentials.mms', $credential->id) }}" target="_blank">{{ __('View MMS') }}</a>
        @endif
        @if($item->action_label)
          <a class="btn pri sm" href="{{ $item->action_url }}">{{ $item->action_label }}</a>
        @endif
      </div>
    </div>

    {{-- Linear-Precision Process Stepper (using official mcms.css classes) --}}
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

{{-- 7 Horizontal Carbon Tabs (in-place switching via data-tabs, zero page reloads) --}}
<div data-tabs data-default-tab="{{ $activeTab }}">
  <nav class="tabs" aria-label="{{ __('Micro-Credential details') }}">
    <button type="button" data-tab="overview" class="{{ $activeTab === 'overview' ? 'on' : '' }}">{{ __('Overview') }}</button>
    <button type="button" data-tab="results" class="{{ $activeTab === 'results' ? 'on' : '' }}">{{ __('Progress & Results') }}</button>
    <button type="button" data-tab="credential" class="{{ $activeTab === 'credential' ? 'on' : '' }}">{{ __('Credential & MMS') }}</button>
    <button type="button" data-tab="credit" class="{{ $activeTab === 'credit' ? 'on' : '' }}">{{ __('Credit & ABC') }}</button>
    <button type="button" data-tab="transfer" class="{{ $activeTab === 'transfer' ? 'on' : '' }}">{{ __('Transfer') }} <span class="muted">{{ $transfers->count() }}</span></button>
    <button type="button" data-tab="documents" class="{{ $activeTab === 'documents' ? 'on' : '' }}">{{ __('Documents') }}</button>
    <button type="button" data-tab="feedback" class="{{ $activeTab === 'feedback' ? 'on' : '' }}">{{ __('Feedback') }}</button>
  </nav>

  {{-- TAB 1: Overview --}}
  <div data-pane="overview" @if($activeTab !== 'overview') hidden @endif>
    <div class="row" style="gap:16px;align-items:stretch;flex-wrap:wrap">
      <div class="panel grow" style="min-width:300px;margin-bottom:0">
        <div class="hd">
          <h2>{{ __('Enrollment & Cohort Summary') }}</h2>
          <a class="btn ter sm" href="{{ route('enrolments.confirmation', $enrolment->id) }}" target="_blank">{{ __('Confirmation slip') }}</a>
        </div>
        <div class="table-wrap">
          <table data-plain>
            <tbody>
              <tr><th style="width:40%;background:var(--surface)">{{ __('Registration Reference') }}</th><td><code>{{ $enrolment->reference }}</code></td></tr>
              <tr><th style="background:var(--surface)">{{ __('Cohort Schedule') }}</th><td class="tabular">{{ $item->start_date ? $item->start_date->format('d M Y') : '-' }} &ndash; {{ $item->end_date ? $item->end_date->format('d M Y') : '-' }}</td></tr>
              <tr><th style="background:var(--surface)">{{ __('Delivery Mode') }}</th><td>{{ ucfirst((string) ($enrolment->delivery_mode ?? 'Online / Blended')) }}</td></tr>
              <tr><th style="background:var(--surface)">{{ __('Student Learning Time') }}</th><td><strong>{{ $item->slt }} SLT</strong> ({{ $item->is_creditable && $item->credits > 0 ? mcms_num($item->credits).' '.__('credits') : __('Non-credit') }})</td></tr>
              <tr><th style="background:var(--surface)">{{ __('Registered On') }}</th><td class="tabular">{{ $enrolment->created_at ? \Carbon\Carbon::parse($enrolment->created_at)->format('d M Y, H:i') : '-' }}</td></tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="panel grow" style="min-width:300px;margin-bottom:0">
        <div class="hd">
          <h2>{{ __('Fee & Payment Records') }}</h2>
          @if($payments->where('status', 'succeeded')->isNotEmpty())
            <a class="btn ter sm" href="{{ route('enrolments.receipt', $enrolment->id) }}" target="_blank">{{ __('Payment receipt') }}</a>
          @endif
        </div>
        <div class="bd">
          <div style="display:flex;justify-content:space-between;align-items:center;padding:10px 14px;background:var(--surface);border:1px solid var(--hairline);border-radius:4px;margin-bottom:14px">
            <span class="small muted">{{ __('Offering Fee') }}</span>
            <strong style="font-size:16px">RM {{ number_format((float) ($enrolment->fee_amount ?? 0), 2) }}</strong>
          </div>
          @if($payments->isNotEmpty())
            <div class="table-wrap">
              <table data-plain>
                <thead><tr><th>{{ __('Reference') }}</th><th class="num">{{ __('Amount') }}</th><th>{{ __('Status') }}</th><th>{{ __('Date') }}</th></tr></thead>
                <tbody>
                  @foreach($payments as $pay)
                    <tr>
                      <td><code>{{ $pay->reference ?? 'PAY-'.$pay->id }}</code></td>
                      <td class="num tabular">RM {{ number_format((float) ($pay->amount ?? 0), 2) }}</td>
                      <td><span class="tag {{ $pay->status === 'succeeded' ? 'ok' : 'warn' }}">{{ ucfirst($pay->status) }}</span></td>
                      <td class="tabular small">{{ $pay->created_at ? \Carbon\Carbon::parse($pay->created_at)->format('d/m/Y H:i') : '-' }}</td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          @else
            <p class="small muted" style="margin:0">{{ __('No payment transaction recorded (fee-exempt or RM 0.00 offering).') }}</p>
          @endif
        </div>
      </div>
    </div>

    @if($canWithdraw)
      <div class="panel" style="margin-top:16px">
        <div class="hd">
          <h2>{{ __('Withdraw from Cohort') }}</h2>
          <span class="r small muted">{{ __('Deadline:') }} {{ $withdrawalDeadline->format('d M Y') }}</span>
        </div>
        <div class="bd">
          <form method="post" action="{{ route('enrolments.withdraw', $enrolment->id) }}" class="row" style="gap:10px;align-items:flex-end;flex-wrap:wrap" data-confirm="{{ __('Withdraw from this micro-credential?') }}|{{ __('Your registration status will change to Withdrawn. This action is recorded in the audit log.') }}" data-danger>
            @csrf
            <div style="flex:1;min-width:240px">
              <label for="withdraw_reason" class="small" style="font-weight:600">{{ __('Reason for withdrawal') }} *</label>
              <input id="withdraw_reason" type="text" name="reason" required minlength="5" maxlength="500" placeholder="{{ __('Explain why you are withdrawing from this cohort') }}" style="width:100%">
            </div>
            <div>
              <button type="submit" class="btn danger sm">{{ __('Withdraw') }}</button>
            </div>
          </form>
        </div>
      </div>
    @endif
  </div>

  {{-- TAB 2: Progress & Results --}}
  <div data-pane="results" @if($activeTab !== 'results') hidden @endif>
    @php
      $totalWeight = (float) $components->sum('weight_percent');
      $calcWeighted = 0.0;
      $hasAnyScore = false;
      foreach ($components as $cItem) {
        if ($cItem->score !== null && (float) $cItem->max_mark > 0) {
          $hasAnyScore = true;
          $calcWeighted += ((float) $cItem->score / (float) $cItem->max_mark) * (float) $cItem->weight_percent;
        }
      }
      $displayWeighted = $weightedPct !== null ? (float) $weightedPct : ($hasAnyScore ? round($calcWeighted, 2) : null);
      $attendancePct = $enrolment->attendance_percent ?? $enrolment->progress_percent ?? null;
    @endphp
    <div class="kpis" style="margin-bottom:16px">
      <div class="kpi">
        <div class="l">{{ __('Learning Progress') }}</div>
        <div class="v">{{ (int) ($enrolment->progress_percent ?? 0) }}%</div>
        <div class="s">{{ __('Synced from UCred platform') }}</div>
      </div>
      <div class="kpi">
        <div class="l">{{ __('Attendance / Participation') }}</div>
        <div class="v">{{ $attendancePct !== null ? mcms_num($attendancePct, 1).'%' : __('Not recorded') }}</div>
        <div class="s">{{ __('Non-assessment participation share') }}</div>
      </div>
      <div class="kpi">
        <div class="l">{{ __('Modules Achieved') }}</div>
        <div class="v">{{ $achievedModules }} / {{ $modules->count() }}</div>
        <div class="s">{{ __('Total :slt SLT across modules', ['slt' => $item->slt]) }}</div>
      </div>
      <div class="kpi">
        <div class="l">{{ __('Weighted Result') }}</div>
        <div class="v">{{ $displayWeighted !== null ? mcms_num($displayWeighted, 1).'%' : __('Pending') }}</div>
        <div class="s">{{ __('Assessment weight total:') }} {{ mcms_num($totalWeight, 1) }}%</div>
      </div>
    </div>

    @if($openCases->isNotEmpty())
      <div class="note warn" style="margin-bottom:16px">
        <strong>{{ __('Completion on hold:') }}</strong>
        {{ __('There is an open discrepancy or integrity case on this enrollment. Automatic completion, MMS, and ACR issuance will run once it is resolved.') }}
      </div>
    @endif

    <div class="panel" style="margin-bottom:16px">
      <div class="hd">
        <h2>{{ __('Assessment Results & Weighted Calculation (Imported from UCred)') }}</h2>
        <span class="r"><span class="tag info">{{ $components->count() }} {{ __('components') }} &middot; {{ mcms_num($totalWeight, 1) }}% {{ __('weight') }}</span></span>
      </div>
      <div class="table-wrap">
        <table data-plain>
          <thead>
            <tr>
              <th>{{ __('Assessment Component') }}</th>
              <th class="num">{{ __('Weight') }}</th>
              <th class="num">{{ __('Pass / Max') }}</th>
              <th class="num">{{ __('Score') }}</th>
              <th class="num">{{ __('Weighted Contribution') }}</th>
              <th>{{ __('Status') }}</th>
            </tr>
          </thead>
          <tbody>
            @forelse($components as $comp)
              @php
                $contrib = ($comp->score !== null && (float) $comp->max_mark > 0)
                  ? round(((float) $comp->score / (float) $comp->max_mark) * (float) $comp->weight_percent, 2)
                  : null;
              @endphp
              <tr>
                <td><strong>{{ $comp->name_en ?: __('Assessment') }}</strong></td>
                <td class="num tabular">{{ mcms_num($comp->weight_percent) }}%</td>
                <td class="num tabular">{{ mcms_num($comp->pass_mark) }} / {{ mcms_num($comp->max_mark) }}</td>
                <td class="num tabular"><strong>{{ $comp->score !== null ? mcms_num($comp->score) : __('Not yet imported') }}</strong></td>
                <td class="num tabular">
                  @if($contrib !== null)
                    <strong>{{ mcms_num($contrib, 2) }}%</strong>
                    <div class="s muted">({{ mcms_num($comp->score) }}/{{ mcms_num($comp->max_mark) }} &times; {{ mcms_num($comp->weight_percent) }}%)</div>
                  @else
                    <span class="muted">-</span>
                  @endif
                </td>
                <td>
                  @if($comp->result_status === 'verified' && $comp->score !== null)
                    @if((float) $comp->score >= (float) $comp->pass_mark)
                      <span class="tag ok">{{ __('Passed') }}</span>
                    @else
                      <span class="tag err">{{ __('Not passed') }}</span>
                    @endif
                  @elseif($comp->result_status)
                    <span class="tag warn">{{ ucfirst($comp->result_status) }}</span>
                  @else
                    <span class="tag muted">{{ __('Awaiting UCred CSV') }}</span>
                  @endif
                </td>
              </tr>
            @empty
              <tr><td colspan="6" class="muted">{{ __('No assessment components defined yet.') }}</td></tr>
            @endforelse
          </tbody>
          @if($components->isNotEmpty())
            <tfoot>
              <tr style="background:var(--surface);font-weight:700">
                <td>{{ __('Total Weighted Assessment Score') }}</td>
                <td class="num tabular">{{ mcms_num($totalWeight, 1) }}%</td>
                <td></td>
                <td></td>
                <td class="num tabular">{{ $displayWeighted !== null ? mcms_num($displayWeighted, 2).'%' : '-' }}</td>
                <td></td>
              </tr>
            </tfoot>
          @endif
        </table>
      </div>
    </div>

    <div class="row" style="gap:16px;align-items:stretch;flex-wrap:wrap">
      @if($modules->isNotEmpty())
        <div class="panel grow" style="min-width:340px;margin-bottom:0">
          <div class="hd"><h2>{{ __('Module Breakdown & Digital Badges') }}</h2></div>
          <div class="table-wrap">
            <table data-plain>
              <thead><tr><th style="width:62px">{{ __('Badge') }}</th><th>{{ __('Module') }}</th><th class="num">{{ __('SLT') }}</th><th>{{ __('Status') }}</th></tr></thead>
              <tbody>
                @foreach($modules as $m)
                  <tr>
                    <td>
                      <x-badge :category="$item->category ?? 'umc'" :size="44" :seq="$m->seq" :code="$item->mc_code" :cohort="$item->cohort_name" />
                    </td>
                    <td>
                      <strong>M{{ $m->seq }}: {{ app()->getLocale() === 'ms' && !empty($m->name_ms) ? $m->name_ms : $m->name_en }}</strong>
                      @if(!empty($m->badge_external_id))
                        <div class="s muted">
                          {{ __('Badge ID:') }} <code>{{ $m->badge_external_id }}</code>
                          @if(!empty($m->badge_external_url))
                            &middot; <a href="{{ $m->badge_external_url }}" target="_blank" rel="noopener">{{ __('View external badge') }}</a>
                          @endif
                        </div>
                      @endif
                    </td>
                    <td class="num tabular">{{ $m->slt_hours }} SLT</td>
                    <td>
                      @if($m->achieved_id)
                        <span class="tag ok">{{ __('Achieved') }}</span>
                      @else
                        <span class="tag muted">{{ __('In progress') }}</span>
                      @endif
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        </div>
      @endif

      @if(!empty($completionCheck['items']))
        <div class="panel grow" style="min-width:280px;margin-bottom:0">
          <div class="hd"><h2>{{ __('Completion Requirements') }}</h2></div>
          <div class="bd">
            <ul style="list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:8px;font-size:13px">
              @foreach($completionCheck['items'] as $chk)
                <li style="display:flex;align-items:center;gap:8px;padding:6px 10px;background:var(--surface);border:1px solid var(--hairline);border-radius:4px">
                  <span class="tag {{ $chk['ok'] ? 'ok' : 'muted' }}" style="min-width:44px;text-align:center">{{ $chk['ok'] ? __('Met') : __('Pending') }}</span>
                  <span>{{ $chk['text'] }}</span>
                </li>
              @endforeach
            </ul>
          </div>
        </div>
      @endif
    </div>
  </div>

  {{-- TAB 3: Credential & MMS --}}
  <div data-pane="credential" @if($activeTab !== 'credential') hidden @endif>
    @if($credential)
      <div class="panel" style="margin-bottom:16px">
        <div class="hd">
          <h2>{{ __('Digital Credential & Malaysian Micro-Credential Statement (MMS)') }}</h2>
          <span class="r"><span class="tag {{ in_array($credential->status, ['valid', 'corrected'], true) ? 'ok' : 'warn' }}">{{ ucfirst($credential->status) }}</span></span>
        </div>
        <div class="bd">
          @if($credential->status === 'replaced')
            <div class="note warn" role="alert" style="margin-bottom:14px">
              <strong>{{ __('Credential Replaced:') }}</strong>
              {{ $credential->status_reason ?: __('This credential has been superseded by a newer revision.') }}
            </div>
          @elseif($credential->status === 'revoked')
            <div class="note err" role="alert" style="margin-bottom:14px">
              <strong>{{ __('Credential Revoked:') }}</strong>
              {{ $credential->status_reason ?: __('This credential is no longer valid.') }}
            </div>
          @endif
          <div style="display:flex;gap:24px;align-items:flex-start;flex-wrap:wrap;margin-bottom:18px">
            <div style="display:flex;flex-direction:column;align-items:center;gap:8px;padding:14px 18px;background:var(--surface);border:1px solid var(--hairline);border-radius:6px;min-width:170px">
              <x-badge :category="$item->category ?? 'umc'" :size="88" :code="$item->mc_code" :title="$titleDisplay" :cohort="$item->cohort_name" :image="$enrolment->badge_image_path ?? null" />
            </div>

            <div style="flex:1;min-width:260px">
              <div class="table-wrap">
                <table data-plain>
                  <tbody>
                    <tr><th style="width:38%;background:var(--surface)">{{ __('Serial / Credential No.') }}</th><td><code>{{ $credential->number }}</code></td></tr>
                    <tr><th style="background:var(--surface)">{{ __('Awarding Institution') }}</th><td>Universiti Teknikal Malaysia Melaka (UTeM)</td></tr>
                    <tr><th style="background:var(--surface)">{{ __('Issued On') }}</th><td class="tabular">{{ $credential->issued_at ? \Carbon\Carbon::parse($credential->issued_at)->format('d M Y') : '-' }}</td></tr>
                    <tr><th style="background:var(--surface)">{{ __('Public Verification Code') }}</th><td><code>{{ $credential->public_code }}</code></td></tr>
                    <tr><th style="background:var(--surface)">{{ __('Verification URL') }}</th><td class="small"><a href="{{ $verifyUrl }}" target="_blank" rel="noopener">{{ $verifyUrl }}</a></td></tr>
                  </tbody>
                </table>
              </div>
            </div>

            @if($qrSvg)
              <div data-zoomable data-zoom-caption="{{ __('Verification QR Code') }} · {{ $credential->public_code }}" style="text-align:center;padding:12px;background:#ffffff;border:1px solid var(--hairline);border-radius:6px;flex-shrink:0" title="{{ __('Click to zoom QR code') }}">
                {!! $qrSvg !!}
                <div class="small muted" style="margin-top:4px">{{ __('Click to zoom & scan') }}</div>
              </div>
            @endif
          </div>

          <div style="display:flex;gap:8px;flex-wrap:wrap;padding-top:14px;border-top:1px solid var(--hairline)">
            <a class="btn pri sm" href="{{ route('credentials.mms', $credential->id) }}" target="_blank">{{ __('Open MMS (A4 PDF)') }}</a>
            <a class="btn sec sm" href="{{ route('credentials.certificate', $credential->id) }}" target="_blank">{{ __('Download Certificate (PDF)') }}</a>
            <a class="btn ter sm" href="{{ route('credentials.sheet', $credential->id) }}" target="_blank">{{ __('Printable Sheet') }}</a>
            <a class="btn ter sm" href="{{ route('public.verify.show', $credential->public_code) }}" target="_blank">{{ __('Public Verification Page') }}</a>
            <a class="btn ter sm" href="{{ route('credentials.download', [$credential->id, 'json']) }}">{{ __('Download JSON') }}</a>
            <a class="btn ter sm" href="{{ route('credentials.download', [$credential->id, 'jwt']) }}">{{ __('Download JWT') }}</a>
          </div>
        </div>
      </div>

      @if($modules->isNotEmpty())
        <div class="panel" style="margin-bottom:16px">
          <div class="hd">
            <h2>{{ __('Module Digital Badges') }}</h2>
            <span class="r"><span class="tag info">{{ $achievedModules }} / {{ $modules->count() }} {{ __('earned') }}</span></span>
          </div>
          <div class="bd" style="display:flex;gap:14px;flex-wrap:wrap">
            @foreach($modules as $m)
              <div style="display:flex;flex-direction:column;align-items:center;gap:6px;padding:12px 14px;background:{{ $m->achieved_id ? '#ffffff' : 'var(--surface)' }};border:1px solid {{ $m->achieved_id ? '#090a0f' : 'var(--hairline)' }};border-radius:6px;width:168px;opacity:{{ $m->achieved_id ? '1' : '0.62' }}">
                <x-badge :category="$item->category ?? 'umc'" :size="68" :seq="$m->seq" :code="$item->mc_code" :title="app()->getLocale() === 'ms' && !empty($m->name_ms) ? $m->name_ms : $m->name_en" :cohort="$item->cohort_name" />
                <span class="tag {{ $m->achieved_id ? 'ok' : 'muted' }}" style="font-size:11px">
                  {{ $m->achieved_id ? __('Earned') : __('Not yet earned') }}
                </span>
              </div>
            @endforeach
          </div>
        </div>
      @endif

      @if($outcomes->isNotEmpty())
        <div class="panel">
          <div class="hd"><h2>{{ __('Verified Learning Outcomes') }}</h2></div>
          <div class="table-wrap">
            <table data-plain>
              <thead><tr><th style="width:70px">{{ __('Code') }}</th><th>{{ __('Outcome') }}</th><th style="width:90px">{{ __('PLO') }}</th><th style="width:210px">{{ __('MQF Cluster') }}</th></tr></thead>
              <tbody>
                @foreach($outcomes as $lo)
                  <tr>
                    <td><strong>{{ $lo->code }}</strong></td>
                    <td>{{ app()->getLocale() === 'ms' && !empty($lo->text_ms) ? $lo->text_ms : $lo->text_en }}</td>
                    <td>{{ $lo->plo_code ?: '-' }}</td>
                    @php
                      $mqfLabel = $lo->mqf_cluster ? (config('proposals.mqf_clusters')[$lo->mqf_cluster] ?? null) : null;
                    @endphp
                    <td>{{ $lo->mqf_cluster ? ($mqfLabel ? $lo->mqf_cluster.' — '.__($mqfLabel) : $lo->mqf_cluster) : '-' }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        </div>
      @endif
    @else
      <div class="panel">
        <div class="hd"><h2>{{ __('Digital Credential & MMS') }}</h2></div>
        <div class="bd">
          <p class="muted" style="margin:0">{{ __('Your digital credential and Malaysian Micro-Credential Statement (MMS) will be issued automatically once UCred marks are imported and completion requirements are met.') }}</p>
        </div>
      </div>
    @endif
  </div>

  {{-- TAB 4: Credit & ABC --}}
  <div data-pane="credit" @if($activeTab !== 'credit') hidden @endif>
    @if(!$item->is_creditable || $item->credits <= 0)
      <div class="panel">
        <div class="hd"><h2>{{ __('Academic Credit Record (ACR) & External National ABC') }}</h2></div>
        <div class="bd">
          <p class="muted" style="margin:0">{{ __('This is a non-credit micro-credential (:slt SLT). No Academic Credit Record (ACR) is generated for non-credit offerings.', ['slt' => $item->slt]) }}</p>
        </div>
      </div>
    @elseif(!$acr)
      <div class="panel">
        <div class="hd"><h2>{{ __('Academic Credit Record (ACR) & External National ABC') }}</h2></div>
        <div class="bd">
          <p class="muted" style="margin:0">{{ __('Your Academic Credit Record (ACR) will be generated automatically as soon as this creditable micro-credential is completed.') }}</p>
        </div>
      </div>
    @else
      <div class="kpis" style="margin-bottom:16px">
        <div class="kpi">
          <div class="l">{{ __('Credit Value') }}</div>
          <div class="v">{{ mcms_num($acr->credits) }}</div>
          <div class="s">{{ $item->slt }} SLT ({{ __('40 SLT / credit') }})</div>
        </div>
        <div class="kpi">
          <div class="l">{{ __('MQF Level') }}</div>
          <div class="v">{{ $acr->mqf_level ? 'MQF '.$acr->mqf_level : '-' }}</div>
          <div class="s">{{ strtoupper($item->category) }}</div>
        </div>
        <div class="kpi">
          <div class="l">{{ __('Deposit State') }}</div>
          <div class="v" style="font-size:16px">{{ __($item->deposit_label) }}</div>
          <div class="s">{{ __('External National ABC') }}</div>
        </div>
        <div class="kpi">
          <div class="l">{{ __('ACR Reference') }}</div>
          <div class="v" style="font-size:15px;font-family:var(--font-mono, monospace)">{{ $acr->reference }}</div>
          <div class="s">{{ __('Auto-generated on completion') }}</div>
        </div>
      </div>

      <div class="panel" style="margin-bottom:16px">
        <div class="hd">
          <h2>{{ __('Academic Credit Record & External ABC Consent') }}</h2>
          <a class="btn ter sm" href="{{ route('credit.acr', [$acr->id, 'print' => 1]) }}" target="_blank">{{ __('Print Official ACR (PDF)') }}</a>
        </div>
        <div class="bd">
          <div class="note warn" style="margin-bottom:16px">
            <strong>{{ __('External National ABC Notice:') }}</strong>
            {{ __('The Academic Bank of Credits (ABC) is an external national repository. Depositing credit into the ABC stores your record for future consideration and does not automatically grant programme admission or credit transfer.') }}
          </div>

          <div class="table-wrap" style="margin-bottom:16px">
            <table data-plain>
              <tbody>
                <tr><th style="width:36%;background:var(--surface)">{{ __('ACR Reference') }}</th><td><code>{{ $acr->reference }}</code></td></tr>
                <tr><th style="background:var(--surface)">{{ __('Completion Date') }}</th><td class="tabular">{{ !empty($acr->completion_date) ? \Carbon\Carbon::parse($acr->completion_date)->format('d M Y') : '-' }}</td></tr>
                <tr><th style="background:var(--surface)">{{ __('Deposit Status') }}</th><td><span class="tag {{ $acr->status === 'deposited' ? 'ok' : 'info' }}">{{ __($item->deposit_label) }}</span></td></tr>
                @php
                  $depDate = $abcDeposit->deposit_date ?? $acr->deposit_date ?? null;
                  $depRef = $abcDeposit->abc_reference ?? $acr->abc_reference ?? null;
                  $depExpiry = $abcDeposit->credit_expiry ?? null;
                  $depStatus = $abcDeposit->credit_status ?? null;
                @endphp
                <tr><th style="background:var(--surface)">{{ __('External ABC Deposit Date') }}</th><td class="tabular">{{ $depDate ? \Carbon\Carbon::parse($depDate)->format('d M Y') : __('Not yet recorded from external ABC') }}</td></tr>
                <tr><th style="background:var(--surface)">{{ __('External ABC Reference') }}</th><td><code>{{ $depRef ?: __('Not yet recorded') }}</code></td></tr>
                <tr><th style="background:var(--surface)">{{ __('Credit Expiry Date (10-Year Validity)') }}</th><td class="tabular">{{ $depExpiry ? \Carbon\Carbon::parse($depExpiry)->format('d M Y') : __('Starts upon external ABC deposit') }}</td></tr>
                <tr><th style="background:var(--surface)">{{ __('Credit Redemption Status') }}</th><td><span class="tag {{ $depStatus === 'available' ? 'ok' : 'info' }}">{{ ucfirst((string) ($depStatus ?: __('Pending ABC deposit'))) }}</span></td></tr>
              </tbody>
            </table>
          </div>

          @if(in_array($acr->status, ['prepared', 'verified', 'consent_postponed', 'consent_declined'], true))
            <form method="post" action="{{ route('credit.consent', $acr->id) }}" style="padding:14px 16px;background:var(--surface);border:1px solid var(--hairline);border-radius:6px" data-inplace>
              @csrf
              <div style="font-weight:600;margin-bottom:4px">{{ __('Authorize External ABC Deposit') }}</div>
              <p class="small muted" style="margin:0 0 12px">
                {{ __('Choose whether to authorize UTeM to include this Academic Credit Record in the next manual batch upload to the external National ABC:') }}
              </p>
              <div style="display:flex;gap:8px;flex-wrap:wrap">
                <button type="submit" name="decision" value="given" class="btn pri sm">{{ __('Give Consent to Deposit to External ABC') }}</button>
                <button type="submit" name="decision" value="postponed" class="btn sec sm">{{ __('Postpone') }}</button>
                <button type="submit" name="decision" value="declined" class="btn ghost sm">{{ __('Decline') }}</button>
              </div>
            </form>
          @endif
        </div>
      </div>

      @if($acrChecks->isNotEmpty())
        <div class="panel">
          <div class="hd"><h2>{{ __('ACR Eligibility Checks') }}</h2></div>
          <div class="table-wrap">
            <table data-plain>
              <thead><tr><th>{{ __('Criterion') }}</th><th style="width:110px">{{ __('Result') }}</th><th>{{ __('Evidence / Note') }}</th></tr></thead>
              <tbody>
                @foreach($acrChecks as $ac)
                  @php
                    $criterionLabel = __(\App\Modules\CreditBank\Acr::CHECKS[$ac->check_key ?? ''] ?? ($ac->criterion ?? $ac->check_name ?? $ac->check_key ?? '-'));
                    $res = $ac->result ?? (!($ac->passed ?? true) ? 'no' : (str_starts_with((string) ($ac->detail ?? ''), 'Not applicable') ? 'na' : 'yes'));
                    $resTag = $res === 'yes' ? 'ok' : ($res === 'na' ? 'muted' : 'err');
                    $resLbl = match ($res) {
                      'yes' => __('Yes (Passed)'),
                      'na' => __('Not Applicable'),
                      default => __('No (Failed)'),
                    };
                    $noteRaw = $ac->evidence_ref ?: ($ac->detail ?: ($ac->notes ?? '-'));
                    $noteText = app()->getLocale() === 'ms' ? __($noteRaw) : $noteRaw;
                  @endphp
                  <tr>
                    <td>{{ $criterionLabel }}</td>
                    <td><span class="tag {{ $resTag }}">{{ $resLbl }}</span></td>
                    <td class="small muted">{{ $noteText }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        </div>
      @endif
    @endif
  </div>

  {{-- TAB 5: Transfer --}}
  <div data-pane="transfer" @if($activeTab !== 'transfer') hidden @endif>
    <div class="panel">
      <div class="hd">
        <h2>{{ __('Credit Transfer Applications Using This MC') }}</h2>
        @if($acr && $acr->status === 'deposited')
          <a class="btn pri sm" href="{{ route('transfer.create') }}">{{ __('New Transfer Application') }}</a>
        @endif
      </div>
      <div class="table-wrap">
        <table data-plain>
          <thead><tr><th>{{ __('Reference') }}</th><th>{{ __('Target Programme') }}</th><th class="num">{{ __('Credits') }}</th><th>{{ __('Status') }}</th><th class="num">{{ __('Action') }}</th></tr></thead>
          <tbody>
            @forelse($transfers as $tr)
              <tr>
                <td><code>{{ $tr->reference }}</code></td>
                <td>{{ $tr->programme_name ?? '-' }}</td>
                <td class="num tabular">{{ mcms_num($tr->credits) }}</td>
                <td><span class="tag info">{{ ucfirst(str_replace('_', ' ', $tr->status)) }}</span></td>
                <td class="num"><a class="btn ter sm" href="{{ route('transfer.show', $tr->id) }}">{{ __('View') }}</a></td>
              </tr>
            @empty
              <tr><td colspan="5" class="muted" style="text-align:center;padding:20px">{{ __('This micro-credential has not been included in any credit transfer application yet.') }}</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>

  {{-- TAB 6: Documents --}}
  <div data-pane="documents" @if($activeTab !== 'documents') hidden @endif>
    <div class="panel">
      <div class="hd"><h2>{{ __('Documents for This Micro-Credential') }}</h2></div>
      <div class="table-wrap">
        <table data-plain>
          <thead>
            <tr>
              <th>{{ __('Document') }}</th>
              <th>{{ __('Reference') }}</th>
              <th>{{ __('Format') }}</th>
              <th class="num">{{ __('Action') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td><strong>{{ __('Registration Confirmation Slip') }}</strong></td>
              <td><code>{{ $enrolment->reference }}</code></td>
              <td><span class="tag">A4 PDF</span></td>
              <td class="num"><a class="btn ter sm" href="{{ route('enrolments.confirmation', $enrolment->id) }}" target="_blank">{{ __('Open') }} &rarr;</a></td>
            </tr>
            <tr>
              <td><strong>{{ __('Internal Achievement Record') }}</strong></td>
              <td><code>{{ $enrolment->reference }}</code></td>
              <td><span class="tag">A4 PDF</span></td>
              <td class="num"><a class="btn ter sm" href="{{ route('records.show', [$enrolment->id, 'print' => 1]) }}" target="_blank">{{ __('Open') }} &rarr;</a></td>
            </tr>
            @if($payments->where('status', 'succeeded')->isNotEmpty())
              <tr>
                <td><strong>{{ __('Official Payment Receipt') }}</strong></td>
                <td><code>{{ $enrolment->reference }}</code></td>
                <td><span class="tag">A4 PDF</span></td>
                <td class="num"><a class="btn ter sm" href="{{ route('enrolments.receipt', $enrolment->id) }}" target="_blank">{{ __('Open') }} &rarr;</a></td>
              </tr>
            @endif
            @if($credential)
              <tr>
                <td><strong>{{ __('Malaysian Micro-Credential Statement (MMS)') }}</strong></td>
                <td><code>{{ $credential->number }}</code></td>
                <td><span class="tag ok">A4 PDF (EN / BM)</span></td>
                <td class="num"><a class="btn pri sm" href="{{ route('credentials.mms', $credential->id) }}" target="_blank">{{ __('Open MMS') }} &rarr;</a></td>
              </tr>
              <tr>
                <td><strong>{{ __('Digital Certificate') }}</strong></td>
                <td><code>{{ $credential->number }}</code></td>
                <td><span class="tag">A4 PDF</span></td>
                <td class="num"><a class="btn ter sm" href="{{ route('credentials.certificate', $credential->id) }}" target="_blank">{{ __('Open') }} &rarr;</a></td>
              </tr>
              <tr>
                <td><strong>{{ __('Credential Printable Sheet') }}</strong></td>
                <td><code>{{ $credential->number }}</code></td>
                <td><span class="tag">A4 PDF</span></td>
                <td class="num"><a class="btn ter sm" href="{{ route('credentials.sheet', $credential->id) }}" target="_blank">{{ __('Open') }} &rarr;</a></td>
              </tr>
            @endif
            @if($acr)
              <tr>
                <td><strong>{{ __('Official Academic Credit Record (ACR)') }}</strong></td>
                <td><code>{{ $acr->reference }}</code></td>
                <td><span class="tag info">A4 PDF</span></td>
                <td class="num"><a class="btn ter sm" href="{{ route('credit.acr', [$acr->id, 'print' => 1]) }}" target="_blank">{{ __('Open') }} &rarr;</a></td>
              </tr>
            @endif
            @foreach($transfers as $tr)
              <tr>
                <td><strong>{{ __('Credit Transfer Application / Decision Letter') }}</strong></td>
                <td><code>{{ $tr->reference }}</code></td>
                <td><span class="tag">A4 PDF</span></td>
                <td class="num"><a class="btn ter sm" href="{{ route('transfer.show', [$tr->id, 'print' => 1]) }}" target="_blank">{{ __('Open') }} &rarr;</a></td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </div>

  {{-- TAB 7: Feedback --}}
  <div data-pane="feedback" @if($activeTab !== 'feedback') hidden @endif>
    <div class="panel">
      <div class="hd"><h2>{{ __('Learner Experience Feedback') }}</h2></div>
      <div class="bd">
        @if($feedback)
          <p class="small"><span class="tag ok">{{ __('Submitted') }}</span> &middot; {{ __('Thank you for submitting your feedback for this cohort.') }}</p>
        @elseif(in_array($item->lifecycle, ['completed', 'credential_issued', 'credit_earned', 'deposit_submitted', 'deposited'], true))
          <p class="small muted">{{ __('Your micro-credential is complete. Share your learning experience to help improve future cohorts.') }}</p>
          <a class="btn pri sm" href="{{ route('feedback.show', $item->id) }}">{{ __('Open Feedback Form') }}</a>
        @else
          <p class="muted" style="margin:0">{{ __('Feedback becomes available once your micro-credential is completed.') }}</p>
        @endif
      </div>
    </div>
  </div>
</div>
@endsection
