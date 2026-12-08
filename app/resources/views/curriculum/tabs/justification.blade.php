@php
  $evidenceTypeLabels = $cfg['evidence_types'] ?? config('proposals.evidence_types', []);
  $evData = \App\Modules\Curriculum\ProposalChecker::parseEvidenceFiles($v->evidence_files ?? null);
  $evByType = $evData['by_type'];
  $evLegacy = $evData['legacy'];
  $docs = $industryDocs ?? collect();

  // Compute total attached files & covered categories across both structured docs and any legacy files
  $coveredCounts = [];
  foreach ($docs as $idoc) {
      $k = $idoc->evidence_type ?: 'industry';
      $coveredCounts[$k] = ($coveredCounts[$k] ?? 0) + 1;
  }
  foreach ($evByType as $k => $files) {
      if (!empty($files)) {
          $coveredCounts[$k] = ($coveredCounts[$k] ?? 0) + count($files);
      }
  }
  $legacyFileCount = array_sum(array_map('count', $evByType)) + count($evLegacy);
  $totalDocsCount = $docs->count() + $legacyFileCount;
@endphp

{{-- 1. Justification Narrative --}}
<form method="post" action="{{ route('proposals.save', [$v->id, 'justification']) }}" class="card" data-autosave>@csrf
  <fieldset @disabled($locked) style="border:0;padding:0;margin:0">
    <h2 style="font-size:16px;font-weight:700;color:var(--ink);margin:0 0 14px">{{ __('Development Basis & Justification') }}</h2>

    <div class="field" style="margin-bottom:16px">
      <label for="need" style="font-weight:600;margin-bottom:4px;display:block">{{ __('Need or problem addressed') }}</label>
      <textarea id="need" name="need" rows="3" style="width:100%;max-width:100%">{{ $v->need }}</textarea>
    </div>

    <div class="field" style="margin-bottom:16px">
      <label for="category_justification" style="font-weight:600;margin-bottom:4px;display:block">{{ __('Category Selection Justification') }}</label>
      <textarea id="category_justification" name="category_justification" rows="3" style="width:100%;max-width:100%" placeholder="{{ __('State why UMC, SAMC, or MCE was chosen based on target learners, credit articulation, and curriculum requirements.') }}">{{ $v->category_justification }}</textarea>
    </div>

    <div class="field" style="margin-bottom:16px">
      <label for="added_value" style="font-weight:600;margin-bottom:4px;display:block">{{ __('Added value compared with existing courses or training') }}</label>
      <textarea id="added_value" name="added_value" rows="3" style="width:100%;max-width:100%">{{ $v->added_value }}</textarea>
    </div>

    @unless($locked)
      <div style="display:flex;justify-content:flex-end;margin-top:14px;padding-top:12px;border-top:1px solid var(--hairline)">
        <button type="submit" name="action" value="save" class="btn sm">{{ __('Save') }}</button>
      </div>
    @endunless
  </fieldset>
</form>

{{-- 2. Unified Evidence of Need & Industry Supporting Documents --}}
<div class="panel" style="margin-top:20px">
  <div class="hd" style="flex-wrap:wrap;gap:10px">
    <div>
      <h2 style="margin:0">{{ __('Evidence of Need & Supporting Documents') }}</h2>
      <div class="small muted" style="margin-top:2px">
        {{ __('Upload industry consultation letters, employer needs surveys, participant feedback, programme rationale, or professional standards — with source and date.') }}
      </div>
    </div>
    <span class="r"><span class="tag {{ $totalDocsCount > 0 ? 'ok' : 'info' }}">{{ $totalDocsCount }} {{ $totalDocsCount === 1 ? __('document') : __('documents') }}</span></span>
  </div>

  <div class="bd">
    {{-- Covered Evidence Category Pills --}}
    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:14px">
      @foreach($evidenceTypeLabels as $ek => $el)
        @php
          $cnt = $coveredCounts[$ek] ?? 0;
        @endphp
        <span class="tag {{ $cnt > 0 ? 'ok' : 'muted' }}" style="font-size:11.5px">
          {{ __($el) }}@if($cnt > 0) ({{ $cnt }})@endif
        </span>
      @endforeach
    </div>

    {{-- Unified Documents Table --}}
    @if($totalDocsCount > 0)
      <div class="table-wrap" style="margin-bottom:16px">
        <table data-plain>
          <thead>
            <tr>
              <th style="width:175px">{{ __('Category') }}</th>
              <th>{{ __('Document Title') }}</th>
              <th>{{ __('Source / Organization') }}</th>
              <th style="width:105px">{{ __('Date') }}</th>
              <th class="num" style="width:140px">{{ __('Action') }}</th>
            </tr>
          </thead>
          <tbody>
            @foreach($docs as $idoc)
              @php
                $docCat = $idoc->evidence_type ?: 'industry';
                $docCatLabel = $evidenceTypeLabels[$docCat] ?? ucfirst($docCat);
              @endphp
              <tr>
                <td><span class="tag info">{{ __($docCatLabel) }}</span></td>
                <td>
                  <strong>{{ $idoc->title }}</strong>
                  @if($idoc->notes)
                    <div class="small muted">{{ $idoc->notes }}</div>
                  @endif
                </td>
                <td>{{ $idoc->source_name }}</td>
                <td class="tabular small">{{ $idoc->evidence_date?->format('d/m/Y') ?: '-' }}</td>
                <td class="num" style="white-space:nowrap">
                  <a class="btn ter sm" href="{{ route('proposals.industry-evidence.file', [$v->id, $idoc->id]) }}" target="_blank" rel="noopener">{{ __('View') }}</a>
                  @unless($locked)
                    <form method="post" action="{{ route('proposals.industry-evidence.destroy', [$v->id, $idoc->id]) }}" style="display:inline;margin:0" data-inplace>
                      @csrf
                      @method('DELETE')
                      <button type="submit" class="btn ghost sm" style="color:var(--danger, #da1e28)">{{ __('Remove') }}</button>
                    </form>
                  @endunless
                </td>
              </tr>
            @endforeach

            {{-- Legacy files from mc_versions.evidence_files displayed seamlessly in the same table --}}
            @foreach($evByType as $ek => $files)
              @foreach($files as $ef)
                <tr>
                  <td><span class="tag">{{ __($evidenceTypeLabels[$ek] ?? ucfirst($ek)) }}</span></td>
                  <td><strong>{{ $ef }}</strong></td>
                  <td class="muted">{{ __('Proposal attachment') }}</td>
                  <td class="muted small">-</td>
                  <td class="num" style="white-space:nowrap">
                    <a class="btn ter sm" href="{{ route('proposals.evidence', [$v->id, $ef]) }}" target="_blank" rel="noopener">{{ __('View') }}</a>
                    @unless($locked)
                      <form method="post" action="{{ route('proposals.save', [$v->id, 'justification']) }}" style="display:inline;margin:0">
                        @csrf
                        <input type="hidden" name="need" value="{{ $v->need }}">
                        <input type="hidden" name="category_justification" value="{{ $v->category_justification }}">
                        <input type="hidden" name="added_value" value="{{ $v->added_value }}">
                        <button type="submit" name="remove_evidence_file" value="{{ $ek }}|{{ $ef }}" class="btn ghost sm" style="color:var(--danger, #da1e28)">{{ __('Remove') }}</button>
                      </form>
                    @endunless
                  </td>
                </tr>
              @endforeach
            @endforeach

            @foreach($evLegacy as $ef)
              <tr>
                <td><span class="tag">{{ __('General evidence') }}</span></td>
                <td><strong>{{ $ef }}</strong></td>
                <td class="muted">{{ __('Proposal attachment') }}</td>
                <td class="muted small">-</td>
                <td class="num" style="white-space:nowrap">
                  <a class="btn ter sm" href="{{ route('proposals.evidence', [$v->id, $ef]) }}" target="_blank" rel="noopener">{{ __('View') }}</a>
                  @unless($locked)
                    <form method="post" action="{{ route('proposals.save', [$v->id, 'justification']) }}" style="display:inline;margin:0">
                      @csrf
                      <input type="hidden" name="need" value="{{ $v->need }}">
                      <input type="hidden" name="category_justification" value="{{ $v->category_justification }}">
                      <input type="hidden" name="added_value" value="{{ $v->added_value }}">
                      <button type="submit" name="remove_evidence_file" value="_legacy|{{ $ef }}" class="btn ghost sm" style="color:var(--danger, #da1e28)">{{ __('Remove') }}</button>
                    </form>
                  @endunless
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @else
      <div class="muted" style="text-align:center;padding:18px;border:1px dashed var(--hairline);border-radius:4px;margin-bottom:16px">
        {{ __('No supporting documents uploaded yet. Upload evidence of need or industry validation below.') }}
      </div>
    @endif

    {{-- Single Unified Upload Form --}}
    @unless($locked)
      <div style="padding:14px;background:var(--surface, #f8fafc);border:1px solid var(--hairline);border-radius:4px">
        <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.4px;color:var(--ink);margin-bottom:10px">
          {{ __('Add Supporting Document') }}
        </div>
        <form method="post" action="{{ route('proposals.industry-evidence.store', $v->id) }}" enctype="multipart/form-data" style="display:flex;flex-direction:column;gap:12px" data-inplace>
          @csrf
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">
            <div>
              <label class="small" style="font-weight:600;display:block;margin-bottom:4px">{{ __('Evidence Category') }} *</label>
              <select name="evidence_type" required style="width:100%">
                @foreach($evidenceTypeLabels as $ek => $el)
                  <option value="{{ $ek }}">{{ __($el) }}</option>
                @endforeach
              </select>
            </div>
            <div>
              <label class="small" style="font-weight:600;display:block;margin-bottom:4px">{{ __('Document title') }} *</label>
              <input type="text" name="title" required maxlength="180" placeholder="{{ __('e.g. Employer Needs Survey or Feedback Report') }}" style="width:100%">
            </div>
            <div>
              <label class="small" style="font-weight:600;display:block;margin-bottom:4px">{{ __('Source / Organization') }} *</label>
              <input type="text" name="source_name" required maxlength="180" placeholder="{{ __('e.g. MDEC / Industry Partner / Faculty Committee') }}" style="width:100%">
            </div>
            <div>
              <label class="small" style="font-weight:600;display:block;margin-bottom:4px">{{ __('Date') }} *</label>
              <input type="date" name="evidence_date" required max="{{ today()->toDateString() }}" style="width:100%">
            </div>
          </div>
          <div style="display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px;align-items:end">
            <div>
              <label class="small" style="font-weight:600;display:block;margin-bottom:4px">{{ __('File') }} * <span class="muted" style="font-weight:400">(PDF, PNG, JPG, DOC, DOCX · max 10 MB)</span></label>
              <input type="file" name="file" required accept=".pdf,.png,.jpg,.jpeg,.doc,.docx" style="width:100%">
            </div>
            <div>
              <label class="small" style="font-weight:600;display:block;margin-bottom:4px">{{ __('Notes (optional)') }}</label>
              <input type="text" name="notes" maxlength="1000" placeholder="{{ __('Key findings or relevance to this MC') }}" style="width:100%">
            </div>
          </div>
          <div style="display:flex;justify-content:flex-end">
            <button type="submit" class="btn pri sm">+ {{ __('Upload supporting document') }}</button>
          </div>
        </form>
      </div>
    @endunless
  </div>
</div>
