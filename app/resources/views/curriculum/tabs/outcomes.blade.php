<form method="post" action="{{ route('proposals.save', [$v->id, 'outcomes']) }}" class="card" data-autosave>@csrf
  <fieldset @disabled($locked) style="border:0;padding:0;margin:0">
  <div class="table-wrap">
    <table style="width:100%">
      <thead><tr><th style="width:65px">{{ __('Code') }}</th><th>{{ __('Outcome (English)') }}</th><th>{{ __('Outcome (Bahasa Melayu)') }}</th><th style="width:90px">{{ __('PLO') }}</th><th style="width:110px">{{ __('MQF Cluster') }}</th><th style="width:150px">{{ __('Teaching Method') }}</th><th style="width:75px"></th></tr></thead>
      <tbody>
      @forelse($los as $lo)
        <tr><td><b>{{ $lo->code }}</b></td>
          <td><input type="text" name="rows[{{ $lo->id }}][text_en]" value="{{ $lo->text_en }}" aria-label="{{ $lo->code }} in English"></td>
          <td><input type="text" name="rows[{{ $lo->id }}][text_ms]" value="{{ $lo->text_ms }}" aria-label="{{ $lo->code }} in Bahasa Melayu"></td>
          <td><input type="text" name="rows[{{ $lo->id }}][plo_code]" value="{{ $lo->plo_code ?? '' }}" placeholder="PLO 1" aria-label="{{ $lo->code }} PLO" style="max-width:85px"></td>
          <td>
            <select name="rows[{{ $lo->id }}][mqf_cluster]" aria-label="{{ $lo->code }} MQF Cluster" style="max-width:105px">
              <option value="">-</option>
              @foreach(['C1','C2','C3A','C3B','C3C','C3D','C3E','C3F','C4A','C4B','C5'] as $cl)
                <option value="{{ $cl }}" @selected(($lo->mqf_cluster ?? '') === $cl)>{{ $cl }}</option>
              @endforeach
            </select>
          </td>
          <td><input type="text" name="rows[{{ $lo->id }}][teaching_method]" value="{{ $lo->teaching_method ?? '' }}" placeholder="{{ __('e.g. Lecture / Lab') }}" aria-label="{{ $lo->code }} Teaching Method"></td>
          <td>@unless($locked)<button type="submit" name="remove" value="{{ $lo->id }}" class="btn ter sm">{{ __('Remove') }}</button>@endunless</td></tr>
      @empty
        <tr><td colspan="7" class="muted">{{ __('No learning outcomes yet.') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  @unless($locked)<p><button type="submit" name="action" value="add" class="btn ter sm">{{ __('Add outcome') }}</button> <button type="submit" name="action" value="save" class="btn sm">{{ __('Save') }}</button></p>@endunless
  </fieldset>
</form>
