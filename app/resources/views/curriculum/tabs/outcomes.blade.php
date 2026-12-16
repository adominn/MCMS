@php
  $parentClos = [];
  if (!empty($course?->clos)) {
      foreach (array_values(array_filter(array_map('trim', explode(';', (string) $course->clos)))) as $idx => $txt) {
          $parentClos['CLO'.($idx + 1)] = $txt;
      }
  }
  $cloRows = isset($clos) ? $clos : $los->filter(fn ($lo) => strtolower((string) ($lo->outcome_level ?? 'clo')) !== 'mlo')->values();
  $mlosGrouped = isset($mlosByModule) ? $mlosByModule : $los->filter(fn ($lo) => strtolower((string) ($lo->outcome_level ?? 'clo')) === 'mlo')->groupBy('mc_module_id');
  $moduleList = $modules ?? collect();
  $totalMlos = $los->filter(fn ($lo) => strtolower((string) ($lo->outcome_level ?? 'clo')) === 'mlo')->count();
@endphp

<form method="post" action="{{ route('proposals.save', [$v->id, 'outcomes']) }}" class="card" data-autosave id="outcomes-form">@csrf
  <fieldset @disabled($locked) style="border:0;padding:0;margin:0">
    {{-- Section 1: Course Learning Outcomes (CLO) --}}
    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px">
      <div>
        <h2 style="font-size:16px;font-weight:700;color:var(--ink);margin:0">{{ __('Course Learning Outcomes (CLO)') }}</h2>
        <p class="small muted" style="margin:3px 0 0">
          {{ __('Define course-level outcomes (CLO) with PLO, MQF cluster, and teaching method. Module Learning Outcomes (MLO) are defined inside each module on the Modules tab and mapped back to these CLOs.') }}
        </p>
      </div>
      <div style="display:flex;gap:6px;flex-wrap:wrap">
        <span class="tag">{{ $cloRows->count() }} CLO</span>
        <span class="tag info">{{ $totalMlos }} MLO</span>
      </div>
    </div>

    @if(!empty($parentClos))
      <div style="margin-bottom:16px;padding:12px 14px;background:var(--info-bg);border:1px solid var(--hairline);border-left:4px solid var(--accent, #0052ff);border-radius:4px">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:6px">
          <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.4px;color:var(--accent, #0052ff)">
            {{ __('Parent Course CLOs') }} &mdash; {{ $course->code }} {{ $course->name }}
          </div>
          @unless($locked)
            <button type="submit" name="action" value="import_parent_clos" class="btn ter sm" style="font-size:11.5px;padding:3px 10px">
              + {{ __('Import Parent CLOs') }}
            </button>
          @endunless
        </div>
        <div style="display:flex;flex-direction:column;gap:4px;font-size:12.5px">
          @foreach($parentClos as $cCode => $cText)
            <div><strong style="font-family:var(--mono)">{{ $cCode }}:</strong> {{ $cText }}</div>
          @endforeach
        </div>
      </div>
    @endif

    {{-- Full-width CLO Cards (zero squished table inputs) --}}
    <div style="display:flex;flex-direction:column;gap:14px">
      @forelse($cloRows as $idx => $lo)
        @php
          $selectedParentClo = $lo->parent_clo_code ?: ($lo->parent_clo_id ? 'CLO'.$lo->parent_clo_id : '');
        @endphp
        <div class="clo-card" style="border:1px solid var(--color-card-border, #090a0f);border-left:4px solid #0b1a3d;border-radius:4px;background:var(--card-bg, #ffffff);overflow:hidden">
          <input type="hidden" name="rows[{{ $lo->id }}][outcome_level]" value="clo">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:9px 14px;background:var(--surface, #f8fafc);border-bottom:1px solid var(--hairline)">
            <div style="display:flex;align-items:center;gap:10px;min-width:0;flex:1">
              <span style="display:inline-flex;align-items:center;padding:3px 9px;border-radius:3px;background:#0b1a3d;color:#ffffff;font-family:var(--mono);font-size:11px;font-weight:700;letter-spacing:0.4px;flex-shrink:0">
                {{ $lo->code ?: 'CLO'.($idx + 1) }}
              </span>
              <strong style="font-size:13px;color:var(--ink);white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                {{ $lo->text_en ?: __('Untitled Course Learning Outcome') }}
              </strong>
            </div>
            @unless($locked)
              <button type="submit" name="remove" value="{{ $lo->id }}" class="btn ter sm" style="color:#da1e28">{{ __('Remove') }}</button>
            @endunless
          </div>

          <div style="padding:14px 16px;display:flex;flex-direction:column;gap:12px">
            <div style="display:grid;grid-template-columns:110px 110px 230px minmax(0,1fr){{ !empty($parentClos) ? ' 150px' : '' }};gap:12px">
              <div class="field" style="margin:0">
                <label style="font-size:11.5px;font-weight:600;color:var(--muted);margin-bottom:4px;display:block">{{ __('CLO Code') }}</label>
                <input type="text" name="rows[{{ $lo->id }}][code]" value="{{ $lo->code }}" placeholder="CLO1" aria-label="{{ __('CLO Code') }}" style="width:100%;font-family:var(--mono);font-weight:600">
              </div>
              <div class="field" style="margin:0">
                <label style="font-size:11.5px;font-weight:600;color:var(--muted);margin-bottom:4px;display:block">{{ __('PLO') }}</label>
                <input type="text" name="rows[{{ $lo->id }}][plo_code]" value="{{ $lo->plo_code ?? '' }}" placeholder="PLO 1" aria-label="{{ $lo->code }} PLO" style="width:100%">
              </div>
              <div class="field" style="margin:0">
                <label style="font-size:11.5px;font-weight:600;color:var(--muted);margin-bottom:4px;display:block">{{ __('MQF Cluster') }}</label>
                <select name="rows[{{ $lo->id }}][mqf_cluster]" aria-label="{{ $lo->code }} MQF Cluster" style="width:100%">
                  <option value="">-</option>
                  @foreach(config('proposals.mqf_clusters', []) as $cl => $clLabel)
                    <option value="{{ $cl }}" @selected(($lo->mqf_cluster ?? '') === $cl)>{{ $cl }} &mdash; {{ __($clLabel) }}</option>
                  @endforeach
                </select>
              </div>
              <div class="field" style="margin:0">
                <label style="font-size:11.5px;font-weight:600;color:var(--muted);margin-bottom:4px;display:block">{{ __('Teaching Method') }}</label>
                <input type="text" name="rows[{{ $lo->id }}][teaching_method]" value="{{ $lo->teaching_method ?? '' }}" placeholder="{{ __('e.g. Lecture, Practical / Lab') }}" aria-label="{{ $lo->code }} Teaching Method" style="width:100%">
              </div>
              @if(!empty($parentClos))
                <div class="field" style="margin:0">
                  <label style="font-size:11.5px;font-weight:600;color:var(--muted);margin-bottom:4px;display:block">{{ __('Parent CLO') }}</label>
                  <select name="rows[{{ $lo->id }}][parent_clo_code]" aria-label="{{ $lo->code }} Parent CLO" style="width:100%;font-family:var(--mono)">
                    <option value="">{{ __('-- Select --') }}</option>
                    @foreach($parentClos as $pcCode => $pcText)
                      <option value="{{ $pcCode }}" @selected($selectedParentClo === $pcCode) title="{{ $pcText }}">{{ $pcCode }}</option>
                    @endforeach
                  </select>
                </div>
              @endif
            </div>

            <div style="display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px">
              <div class="field" style="margin:0">
                <label style="font-size:11.5px;font-weight:600;color:var(--muted);margin-bottom:4px;display:block">{{ __('Outcome Statement (English)') }}</label>
                <textarea name="rows[{{ $lo->id }}][text_en]" rows="2" placeholder="{{ __('e.g. Evaluate core software testing foundations across the SDLC.') }}" aria-label="{{ $lo->code }} in English" style="width:100%;font-size:13px">{{ $lo->text_en }}</textarea>
              </div>
              <div class="field" style="margin:0">
                <label style="font-size:11.5px;font-weight:600;color:var(--muted);margin-bottom:4px;display:block">{{ __('Outcome Statement (Bahasa Melayu)') }}</label>
                <textarea name="rows[{{ $lo->id }}][text_ms]" rows="2" placeholder="{{ __('cth. Menilai asas pengujian perisian merentasi SDLC.') }}" aria-label="{{ $lo->code }} in Bahasa Melayu" style="width:100%;font-size:13px">{{ $lo->text_ms }}</textarea>
              </div>
            </div>
          </div>
        </div>
      @empty
        <div class="muted" style="text-align:center;padding:22px;border:1px dashed var(--hairline);border-radius:4px">
          {{ __('No Course Learning Outcomes (CLO) yet. Click "+ Add CLO" below to define one.') }}
        </div>
      @endforelse
    </div>

    @unless($locked)
      <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-top:16px;padding-top:12px;border-top:1px solid var(--hairline)">
        <button type="submit" name="action" value="add_clo" class="btn ter sm">+ {{ __('Add CLO') }}</button>
        <button type="submit" name="action" value="save" class="btn sm">{{ __('Save') }}</button>
      </div>
    @endunless
  </fieldset>
</form>

{{-- Section 2: Table 4 SIM Mapping Summary (Module -> CLO -> MLO -> Topics) --}}
<div class="panel" style="margin-top:18px">
  <div class="hd">
    <div>
      <h2 style="margin:0">{{ __('Module Learning Outcomes (MLO) & CLO Mapping') }}</h2>
      <div class="small muted" style="margin-top:2px">{{ __('Each module maps to a CLO and defines its own Module Learning Outcomes (MLO) in the Modules tab.') }}</div>
    </div>
    <a href="{{ route('proposals.show', ['id' => $v->id, 'tab' => 'modules']) }}" class="btn ter sm">{{ __('Edit MLOs in Modules') }} &rarr;</a>
  </div>
  <div class="table-wrap">
    <table data-plain>
      <thead>
        <tr>
          <th style="width:90px">{{ __('Module') }}</th>
          <th style="width:110px">{{ __('Mapped CLO') }}</th>
          <th>{{ __('Module Learning Outcomes (MLO)') }}</th>
          <th style="width:28%">{{ __('Topics / Key Content') }}</th>
        </tr>
      </thead>
      <tbody>
        @forelse($moduleList as $mod)
          @php
            $modMlos = $mlosGrouped->get($mod->id, collect());
            $mappedClos = $modMlos->pluck('parent_clo_code')->filter()->unique()->values()->all();
          @endphp
          <tr>
            <td>
              <strong style="font-family:var(--mono)">M{{ $mod->seq }}</strong>
              @if($mod->name_en)<div class="small muted">{{ $mod->name_en }}</div>@endif
            </td>
            <td>
              @forelse($mappedClos as $mcCode)
                <span class="tag" style="font-family:var(--mono);margin-bottom:3px">{{ $mcCode }}</span>
              @empty
                <span class="muted">-</span>
              @endforelse
            </td>
            <td>
              @if($modMlos->isNotEmpty())
                <ol style="margin:0;padding-left:18px;font-size:13px;line-height:1.5">
                  @foreach($modMlos as $mlo)
                    <li>
                      <strong style="font-family:var(--mono)">{{ $mlo->code }}:</strong>
                      {{ $mlo->text_en ?: $mlo->text_ms ?: __('(Not described yet)') }}
                      @if($mlo->parent_clo_code)
                        <span class="small muted" style="font-family:var(--mono)">({{ $mlo->parent_clo_code }})</span>
                      @endif
                    </li>
                  @endforeach
                </ol>
              @else
                <span class="small muted">{{ __('No MLOs added yet.') }}</span>
              @endif
            </td>
            <td class="small">{{ $mod->key_content ?: '-' }}</td>
          </tr>
        @empty
          <tr><td colspan="4" class="muted">{{ __('Add modules on the Modules tab to define Module Learning Outcomes (MLO) and CLO mapping.') }}</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</div>
