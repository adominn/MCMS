@extends('layouts.app')
@section('title', __('New transfer application'))
@section('content')
<x-breadcrumb :crumbs="[
  'Credit transfer' => route('transfer'),
  'New transfer application' => null,
]" />

<div class="title">
  <div>
    <h1>{{ __('New Credit Transfer Application') }}</h1>
    <div class="sub">{{ __('Credit Transfer Application · Apply to count deposited Academic Bank of Credit (ABC) credit toward a UTeM programme.') }}</div>
  </div>
  <div class="act">
    <a class="btn ter sm" href="{{ route('transfer') }}">&larr; {{ __('Back to applications') }}</a>
  </div>
</div>

<x-credit-lifecycle :stage="7" :note="__('Preparing credit transfer application')" />

<div class="note info" role="status" style="margin-bottom:18px">
  <b>{{ __('Credit Transfer & Residency Guidance:') }}</b>
  {{ __('Accumulate your eligible micro-credential credits before applying once firm on your target programme. Credit transfer covers up to 70% of programme credits (minimum 30% residency at UTeM) and should not be submitted piecemeal.') }}
</div>

<div class="cols">
  <div>
    <form method="post" action="{{ route('transfer.store') }}" enctype="multipart/form-data">
      @csrf

      <div class="panel" style="margin-bottom:20px">
        <div class="hd"><h2>{{ __('1. Target Programme') }}</h2></div>
        <div class="bd">
          <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px">
            <div>
              <label for="programme_id">{{ __('Target programme') }} *</label>
              <select id="programme_id" name="programme_id" required>
                @foreach($programmes as $p)
                  <option value="{{ $p->id }}" data-mqf="{{ $p->mqf_level }}" data-code="{{ $p->code }}" {{ (old('programme_id') == $p->id || (!old('programme_id') && $p->code === 'BITS')) ? 'selected' : '' }}>{{ $p->code }} {{ $p->name }} (MQF {{ $p->mqf_level }})</option>
                @endforeach
              </select>
            </div>
            <div>
              <label for="institution">{{ __('Receiving institution') }}</label>
              <input id="institution" name="institution" type="text" value="{{ old('institution', 'UTeM') }}">
            </div>
          </div>
        </div>
      </div>

      @php
        $eligibleDeposits = $deposits->filter(fn ($d) => !empty($d->selectable))->values();
        $unavailableDeposits = $deposits->filter(fn ($d) => empty($d->selectable))->values();
      @endphp
      <div class="panel" style="margin-bottom:20px">
        <div class="hd" style="flex-wrap:wrap;gap:10px">
          <h2>{{ __('2. Credit Selection & Course Mapping') }}</h2>
          <div class="r" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
            <span id="transfer-selected-summary" class="tag info tabular">0 {{ __('selected') }} &middot; 0 {{ __('cr') }}</span>
            @if($eligibleDeposits->isNotEmpty())
              <button type="button" id="btn-select-all-eligible" class="btn ter sm">{{ __('Select all eligible') }}</button>
            @endif
          </div>
        </div>
        <div class="bd" id="credits">
          <p class="small muted" style="margin-top:0;margin-bottom:14px">
            {{ __('Select available deposited credits below and confirm the target UTeM course for each. Expired credit can still be selected and is automatically flagged for currency-of-knowledge re-evaluation.') }}
          </p>

          @if($eligibleDeposits->isNotEmpty())
            <div style="display:flex;flex-direction:column;gap:12px">
              @foreach($eligibleDeposits as $d)
                @php
                  $selectedCourseId = old("course.{$d->id}", $d->suggested_course_id);
                  $isChecked = in_array((string) $d->id, array_map('strval', (array) old('deposits', [])), true);
                @endphp
                <div class="dep-card" data-deposit-row data-mqf="{{ $d->acr_mqf_level ?? '' }}" data-base-selectable="1" style="border:1px solid var(--color-card-border, #090a0f);border-left:4px solid {{ $isChecked ? '#0052ff' : '#cbd5e1' }};border-radius:6px;background:{{ $isChecked ? '#f8fbff' : '#ffffff' }};padding:12px 14px;transition:border-color .15s,background .15s">
                  {{-- Row 1: Checkbox + MC Title & Credit Metadata --}}
                  <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:10px">
                    <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;margin:0;flex:1;min-width:200px">
                      <input type="checkbox" class="dep-check" name="deposits[]" value="{{ $d->id }}" aria-label="Use {{ $d->name_en }}" @checked($isChecked) style="margin-top:3px;flex-shrink:0">
                      <span style="display:block;min-width:0">
                        <strong style="font-size:14px;color:var(--ink);display:block;line-height:1.3">{{ $d->name_en }}</strong>
                        <span class="small muted" style="display:inline-flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:2px">
                          <code>{{ $d->acr_reference }}</code>
                          <span>&middot;</span>
                          <strong class="tabular">{{ __(':count credits', ['count' => mcms_num($d->credits)]) }}</strong>
                          @if($d->acr_mqf_level)
                            <span>&middot;</span>
                            <span>MQF {{ $d->acr_mqf_level }}</span>
                          @endif
                        </span>
                      </span>
                    </label>
                    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
                      @if($d->why)
                        <span class="tag warn">{{ __('Expired: needs re-evaluation') }}</span>
                      @else
                        <span class="tag ok">{{ __('Available') }}</span>
                      @endif
                      <div class="mqf-flag" style="display:none"></div>
                    </div>
                  </div>

                  {{-- Row 2: Target Course Selector + Credits Requested (fits 100% width with zero overflow) --}}
                  <div style="display:grid;grid-template-columns:minmax(0,1fr) 115px;gap:10px;align-items:start;padding-left:26px">
                    <div>
                      <label style="font-size:11px;font-weight:600;color:var(--muted);display:block;margin-bottom:4px">{{ __('Target UTeM course requested') }}</label>
                      <div class="course-combo" data-deposit="{{ $d->id }}" data-suggestions='@json($d->suggestions ?? [])' style="position:relative;width:100%">
                        <div style="position:relative;display:flex;align-items:center">
                          <input type="text"
                                 class="combo-input"
                                 autocomplete="off"
                                 placeholder="{{ __('Search course code or name...') }}"
                                 aria-label="Search course for {{ $d->name_en }}"
                                 style="width:100%;max-width:100%;padding-right:28px;font-size:13px">
                          <span style="position:absolute;right:10px;pointer-events:none;color:var(--color-ink-muted, #475569);font-size:12px">&#9662;</span>
                        </div>
                        <select name="course[{{ $d->id }}]" class="combo-select" aria-label="Course for {{ $d->name_en }}" style="display:none">
                          @foreach($courses as $c)
                            <option value="{{ $c->id }}"
                                    data-code="{{ strtoupper($c->code) }}"
                                    data-programme="{{ $c->programme_id }}"
                                    @selected((string) $selectedCourseId === (string) $c->id)>
                              {{ $c->code }} {{ $c->name }} ({{ $c->credit === 1 ? __('1 credit') : __(':count credits', ['count' => $c->credit]) }})
                            </option>
                          @endforeach
                        </select>
                        <div class="combo-menu" style="display:none;position:absolute;left:0;right:0;top:100%;margin-top:4px;max-height:240px;overflow-y:auto;background:#ffffff;border:1px solid var(--color-card-border, #090a0f);border-radius:var(--radius-sm, 4px);box-shadow:var(--shadow-dropdown, 0 8px 24px rgba(9,10,15,0.12));z-index:60"></div>
                        @if(!empty($d->suggested_course_id) && !old("course.{$d->id}"))
                          <div class="combo-hint s" style="margin-top:3px;font-size:11.5px;color:var(--color-success, #0e6027)">{{ __('Auto-matched closest transferable course') }}</div>
                        @endif
                      </div>
                    </div>
                    <div>
                      <label style="font-size:11px;font-weight:600;color:var(--muted);display:block;margin-bottom:4px">{{ __('Credits') }}</label>
                      <input type="number" class="dep-credits-input" name="credits[{{ $d->id }}]" step="0.5" min="0.5" max="{{ $d->credits }}" value="{{ old("credits.{$d->id}", $d->credits) }}" aria-label="Credits requested for {{ $d->name_en }}" style="width:100%;max-width:100%;text-align:right;font-family:var(--mono);font-weight:600;font-size:13px">
                    </div>
                  </div>
                </div>
              @endforeach
            </div>
          @elseif($deposits->isEmpty())
            <div class="muted" style="text-align:center;padding:24px;border:1px dashed var(--hairline);border-radius:6px">
              {{ __('You have no deposited credit yet. Give consent to deposit an Academic Credit Record in') }}
              <a href="{{ route('credit', ['tab' => 'abc']) }}" style="font-weight:600">{{ __('My Credit') }}</a>
              {{ __('first.') }}
            </div>
          @else
            <div class="note info" style="margin:0">
              {{ __('You currently have no available credits to apply — all deposited credits are either already redeemed or under active evaluation below.') }}
            </div>
          @endif

          {{-- Collapsible Unavailable / Already Used Credits (keeps form uncluttered) --}}
          @if($unavailableDeposits->isNotEmpty())
            <details style="margin-top:16px;border:1px solid var(--hairline);border-radius:6px;background:var(--surface, #f8fafc);overflow:hidden">
              <summary style="padding:10px 14px;cursor:pointer;font-size:13px;font-weight:600;color:var(--muted);display:flex;align-items:center;justify-content:space-between;list-style:none">
                <span>{{ __('Unavailable / Already Used Credits') }} ({{ $unavailableDeposits->count() }})</span>
                <span class="small" style="font-weight:400">{{ __('Single Redemption Principle · Click to expand') }}</span>
              </summary>
              <div style="border-top:1px solid var(--hairline);padding:8px 14px;display:flex;flex-direction:column;gap:8px;background:#ffffff">
                @foreach($unavailableDeposits as $ud)
                  <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:8px 0;border-bottom:1px solid var(--hairline);opacity:0.8">
                    <div style="min-width:0;flex:1">
                      <strong style="font-size:13px;color:var(--ink)">{{ $ud->name_en }}</strong>
                      <div class="small muted">
                        <code>{{ $ud->acr_reference }}</code> &middot; {{ __(':count credits', ['count' => mcms_num($ud->credits)]) }}@if($ud->acr_mqf_level) &middot; MQF {{ $ud->acr_mqf_level }}@endif
                      </div>
                    </div>
                    <span class="tag err" style="flex-shrink:0">{{ __($ud->why ?: 'Not eligible') }}</span>
                  </div>
                @endforeach
              </div>
            </details>
          @endif
        </div>
      </div>

      <div class="panel" style="margin-bottom:20px">
        <div class="hd">
          <h2>{{ __('3. Supporting Documents Checklist') }}</h2>
          <span class="r"><span class="tag info">{{ __('Checklist') }}</span></span>
        </div>
        <div class="bd">
          <p class="small muted" style="margin-top:0;margin-bottom:10px">{{ __('Tick each supporting document attached or available in MCMS for the faculty evaluator:') }}</p>
          <div class="checklist-grid" id="f6-checklist">
            @foreach(config('transfer.documents_checklist') as $key => $label)
              <label class="checklist-item">
                <input type="checkbox" name="document_checklist[]" value="{{ $key }}" @checked(in_array($key, old('document_checklist', ['acr', 'credential', 'learning_outcomes']), true))>
                <span>{{ __($label) }}</span>
              </label>
            @endforeach
          </div>

          <div id="other-docs-wrap" style="display:none;margin-top:14px;padding:14px;border:1px solid var(--line);border-radius:4px">
            <div style="margin-bottom:12px">
              <label for="other_document">{{ __('Specify other supporting document(s)') }} *</label>
              <input id="other_document" name="other_document" type="text" value="{{ old('other_document') }}" placeholder="{{ __('e.g. Portfolio, syllabus PDF, or professional endorsement') }}">
              @error('other_document')
                <div class="small" style="color:var(--danger, #da1e28);margin-top:4px">{{ $message }}</div>
              @enderror
            </div>

            <div>
              <label for="other_files">{{ __('Upload supporting document(s)') }} *</label>
              <input id="other_files" name="other_files[]" type="file" multiple accept=".pdf,.png,.jpg,.jpeg,.doc,.docx">
              <div class="small muted" style="margin-top:4px">{{ __('Accepted: PDF, PNG, JPG, DOC, DOCX (up to 5 files, max 10 MB each). Required when "Other supporting documents" is ticked.') }}</div>
              @error('other_files')
                <div class="small" style="color:var(--danger, #da1e28);margin-top:4px">{{ $message }}</div>
              @enderror
              @error('other_files.*')
                <div class="small" style="color:var(--danger, #da1e28);margin-top:4px">{{ $message }}</div>
              @enderror
            </div>
          </div>

          <div style="margin-top:12px">
            <label for="documents">{{ __('Additional supporting notes or reference links (optional)') }}</label>
            <textarea id="documents" name="documents" rows="2" placeholder="{{ __('Optional notes or references for the faculty evaluator...') }}">{{ old('documents') }}</textarea>
          </div>
        </div>
      </div>

      <div style="display:flex;gap:12px">
        <button type="submit" class="btn">{{ __('Submit application') }}</button>
        <a class="btn ter" href="{{ route('transfer') }}">{{ __('Cancel') }}</a>
      </div>
    </form>
  </div>

  <div>
    <div class="panel">
      <div class="hd"><h2>{{ __('What this means') }}</h2></div>
      <div class="bd">
        <p class="small" style="margin:0 0 12px">{{ __('A credit transfer is evaluated case by case by CODL and decided by Senate based on learning outcomes — never on credit value or Student Learning Time (SLT) alone.') }}</p>
        <p class="small" style="margin:0 0 12px">{{ __('At least 30% of graduating credits must be earned directly at UTeM residency, alongside any faculty transfer cap.') }}</p>
        <p class="small" style="margin:0">{{ __('An approved transfer is not programme admission, and a refused transfer leaves your ACR, credentials, and ABC credit unchanged.') }}</p>
      </div>
    </div>

    <div style="margin-top:12px">
      <a class="btn ghost sm" href="{{ route('transfer') }}">&larr; {{ __('Back to credit transfer') }}</a>
    </div>
  </div>
</div>

<script>
(function () {
  var nonTransferable = @json($nonTransferable ?? []);
  var progCourseIds = @json($progCourseIds ?? []);
  var progSelect = document.getElementById('programme_id');

  function currentProgId() {
    return progSelect ? parseInt(progSelect.value, 10) : 0;
  }

  function initCombo(wrap) {
    var input = wrap.querySelector('.combo-input');
    var select = wrap.querySelector('.combo-select');
    var menu = wrap.querySelector('.combo-menu');
    var hint = wrap.querySelector('.combo-hint');
    var suggestions = {};
    try { suggestions = JSON.parse(wrap.getAttribute('data-suggestions') || '{}'); } catch (e) {}

    function syncInputText() {
      var opt = select.options[select.selectedIndex];
      input.value = opt ? opt.text.trim() : '';
    }

    function renderMenu(filterText) {
      var pid = currentProgId();
      var blocked = nonTransferable[pid] || [];
      var inProg = progCourseIds[pid] || [];
      var suggestedId = suggestions[pid] ? String(suggestions[pid]) : '';
      var q = (filterText || '').trim().toLowerCase();

      var items = [];
      for (var i = 0; i < select.options.length; i++) {
        var o = select.options[i];
        var code = (o.getAttribute('data-code') || '').toUpperCase();
        if (blocked.indexOf(code) !== -1) { continue; }
        var cid = parseInt(o.value, 10);
        var isProg = inProg.indexOf(cid) !== -1;
        // Only show courses belonging to the selected target programme (when programme courses exist)
        if (inProg.length > 0 && !isProg) { continue; }
        var label = o.text.trim();
        if (q && label.toLowerCase().indexOf(q) === -1) { continue; }
        var isSug = String(o.value) === suggestedId;
        items.push({ value: o.value, label: label, isSug: isSug, isProg: isProg });
      }

      // Sort: Suggested first, then Target Programme courses, then remaining transferable courses
      items.sort(function (a, b) {
        if (a.isSug !== b.isSug) return a.isSug ? -1 : 1;
        if (a.isProg !== b.isProg) return a.isProg ? -1 : 1;
        return a.label.localeCompare(b.label);
      });

      menu.innerHTML = '';
      if (!items.length) {
        var empty = document.createElement('div');
        empty.style.cssText = 'padding:10px 12px;font-size:13px;color:#475569';
        empty.textContent = '{{ __("No transferable courses match your search.") }}';
        menu.appendChild(empty);
        return;
      }

      items.forEach(function (item) {
        var btn = document.createElement('button');
        btn.type = 'button';
        var selected = String(select.value) === String(item.value);
        btn.style.cssText = 'display:flex;justify-content:space-between;align-items:center;gap:8px;width:100%;text-align:left;padding:8px 12px;border:0;border-bottom:1px solid #e2e8f0;background:' + (selected ? '#edf4ff' : '#ffffff') + ';color:#090a0f;font-size:13px;cursor:pointer';
        var textSpan = document.createElement('span');
        textSpan.textContent = item.label;
        btn.appendChild(textSpan);
        if (item.isSug) {
          var badge = document.createElement('span');
          badge.className = 'tag ok';
          badge.style.fontSize = '10.5px';
          badge.textContent = '{{ __("Closest match") }}';
          btn.appendChild(badge);
        } else if (item.isProg) {
          var pBadge = document.createElement('span');
          pBadge.className = 'tag info';
          pBadge.style.fontSize = '10.5px';
          pBadge.textContent = '{{ __("In programme") }}';
          btn.appendChild(pBadge);
        }
        btn.addEventListener('mousedown', function (ev) {
          ev.preventDefault();
          select.value = item.value;
          syncInputText();
          menu.style.display = 'none';
          if (hint) { hint.style.display = item.isSug ? 'block' : 'none'; }
        });
        menu.appendChild(btn);
      });
    }

    input.addEventListener('focus', function () {
      input.select();
      renderMenu('');
      menu.style.display = 'block';
    });
    input.addEventListener('input', function () {
      renderMenu(input.value);
      menu.style.display = 'block';
    });
    input.addEventListener('blur', function () {
      setTimeout(function () {
        menu.style.display = 'none';
        syncInputText();
      }, 150);
    });

    wrap._applyProgrammeSuggestion = function () {
      var pid = currentProgId();
      if (suggestions[pid]) {
        select.value = String(suggestions[pid]);
        syncInputText();
        if (hint) { hint.style.display = 'block'; }
      }
    };

    syncInputText();
  }

  var combos = Array.prototype.slice.call(document.querySelectorAll('.course-combo'));
  combos.forEach(initCombo);

  var summaryEl = document.getElementById('transfer-selected-summary');
  var selectAllBtn = document.getElementById('btn-select-all-eligible');

  function updateSelectedSummary() {
    var count = 0;
    var totalCr = 0;
    var eligibleCount = 0;
    document.querySelectorAll('[data-deposit-row]').forEach(function (card) {
      var chk = card.querySelector('.dep-check');
      var crInp = card.querySelector('.dep-credits-input');
      if (!chk) return;
      if (!chk.disabled) eligibleCount++;
      var checked = chk.checked && !chk.disabled;
      card.style.borderLeftColor = checked ? '#0052ff' : (chk.disabled ? '#da1e28' : '#cbd5e1');
      card.style.background = checked ? '#f8fbff' : '#ffffff';
      card.style.opacity = chk.disabled ? '0.68' : '1';
      if (checked) {
        count++;
        totalCr += parseFloat(crInp ? crInp.value : '0') || 0;
      }
    });
    var roundedCr = Math.round(totalCr * 10) / 10;
    if (summaryEl) {
      summaryEl.textContent = count + ' {{ __("selected") }} · ' + roundedCr + ' {{ __("cr") }}';
      summaryEl.className = 'tag tabular ' + (count > 0 ? 'ok' : 'info');
    }
    if (selectAllBtn) {
      selectAllBtn.textContent = (count > 0 && count === eligibleCount) ? '{{ __("Clear selection") }}' : '{{ __("Select all eligible") }}';
      selectAllBtn.disabled = eligibleCount === 0;
    }
  }

  function checkProgrammeEligibility() {
    if (!progSelect) return;
    var opt = progSelect.options[progSelect.selectedIndex];
    var progMqf = parseInt((opt && opt.getAttribute('data-mqf')) || '0', 10);
    var progCode = (opt && opt.getAttribute('data-code')) || '';
    document.querySelectorAll('[data-deposit-row]').forEach(function (card) {
      var mcMqf = parseInt(card.getAttribute('data-mqf') || '0', 10);
      var baseOk = card.getAttribute('data-base-selectable') === '1';
      var chk = card.querySelector('.dep-check');
      var flag = card.querySelector('.mqf-flag');
      var mqfBlocked = mcMqf > 0 && progMqf > 0 && mcMqf < progMqf;
      if (chk) {
        chk.disabled = !baseOk || mqfBlocked;
        if (mqfBlocked) chk.checked = false;
      }
      if (flag) {
        if (mqfBlocked) {
          flag.innerHTML = '<span class="tag err">MQF ' + mcMqf + ' below ' + progCode + ' (MQF ' + progMqf + ')</span>';
          flag.style.display = 'inline-block';
        } else {
          flag.innerHTML = '';
          flag.style.display = 'none';
        }
      }
    });
    updateSelectedSummary();
  }

  document.querySelectorAll('[data-deposit-row]').forEach(function (card) {
    var chk = card.querySelector('.dep-check');
    var crInp = card.querySelector('.dep-credits-input');
    if (chk) chk.addEventListener('change', updateSelectedSummary);
    if (crInp) crInp.addEventListener('input', updateSelectedSummary);
  });

  if (selectAllBtn) {
    selectAllBtn.addEventListener('click', function () {
      var enabled = Array.prototype.slice.call(document.querySelectorAll('[data-deposit-row] .dep-check')).filter(function (c) { return !c.disabled; });
      var allChecked = enabled.length > 0 && enabled.every(function (c) { return c.checked; });
      enabled.forEach(function (c) { c.checked = !allChecked; });
      updateSelectedSummary();
    });
  }

  if (progSelect) {
    progSelect.addEventListener('change', function () {
      combos.forEach(function (w) { if (w._applyProgrammeSuggestion) w._applyProgrammeSuggestion(); });
      checkProgrammeEligibility();
    });
    checkProgrammeEligibility();
  } else {
    updateSelectedSummary();
  }

  var otherCheckbox = document.querySelector('#f6-checklist input[type="checkbox"][value="other"]');
  var otherWrap = document.getElementById('other-docs-wrap');
  var otherInput = document.getElementById('other_document');
  var otherFiles = document.getElementById('other_files');

  function syncOtherDocs() {
    var checked = !!(otherCheckbox && otherCheckbox.checked);
    if (otherWrap) { otherWrap.style.display = checked ? 'block' : 'none'; }
    if (otherInput) { otherInput.required = checked; }
    if (otherFiles) { otherFiles.required = checked; }
  }

  if (otherCheckbox) {
    otherCheckbox.addEventListener('change', syncOtherDocs);
    syncOtherDocs();
  }
})();
</script>
@endsection
