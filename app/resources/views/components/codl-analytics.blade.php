@props(['analytics', 'compact' => false])
@php
  $totals = $analytics['totals'] ?? [];
  $byCategory = $analytics['by_category'] ?? [];
  $byFacultyAll = $analytics['by_faculty'] ?? [];
  $byFaculty = $compact ? array_slice($byFacultyAll, 0, 6) : $byFacultyAll;
  $maxFac = max(1, (int) ($analytics['max_faculty_count'] ?? 1));
  $stackableAll = $analytics['stackable_degrees'] ?? [];
  $stackable = $compact ? array_slice($stackableAll, 0, 5) : $stackableAll;

  // Build SVG donut arcs (radius = 44, circumference = 276.46)
  $totalApproved = max(0, (int) ($totals['approved_mcs'] ?? 0));
  $circ = 2 * pi() * 44;
  $offset = 0.0;
  $donutSegments = [];
  foreach ($byCategory as $cat) {
    $pct = $totalApproved > 0 ? ($cat['count'] / $totalApproved) : 0;
    $len = $pct * $circ;
    $donutSegments[] = [
      'color' => $cat['color'],
      'len' => round($len, 2),
      'offset' => round($offset, 2),
      'label' => $cat['label'],
      'count' => $cat['count'],
    ];
    $offset += $len;
  }
@endphp

<section aria-label="{{ __('CODL Micro-Credential Analytics') }}" style="margin-bottom:24px">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:12px">
    <div>
      <h2 style="margin:0;font-size:17px;font-weight:700;color:var(--ink)">{{ __('CODL Micro-Credential Analytics') }}</h2>
      <div class="small muted">{{ __('University-wide overview of approved micro-credentials by faculty, category, and stackable degree pathways.') }}</div>
    </div>
    @if($compact)
      <a href="{{ route('reports') }}" class="btn ter sm">{{ __('Open full reports') }} &rarr;</a>
    @endif
  </div>

  {{-- Top KPI strip --}}
  <div class="kpis" style="margin-bottom:16px">
    <div class="kpi">
      <div class="l">{{ __('Approved MCs') }}</div>
      <div class="v">{{ $totals['approved_mcs'] ?? 0 }}</div>
    </div>
    <div class="kpi">
      <div class="l">{{ __('Active cohorts') }}</div>
      <div class="v">{{ $totals['active_cohorts'] ?? 0 }}</div>
    </div>
    <div class="kpi">
      <div class="l">{{ __('Awaiting CODL offering approval') }}</div>
      <div class="v">{{ $totals['pending_codl_offerings'] ?? 0 }}</div>
    </div>
    <div class="kpi">
      <div class="l">{{ __('Active faculties') }}</div>
      <div class="v">{{ $totals['faculties_active'] ?? 0 }}</div>
    </div>
  </div>

  {{-- Visual Charts Grid (3 Linear-Precision cards, zero tables inside cards per D-67) --}}
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(290px,1fr));gap:16px">
    {{-- Card 1: MCs by Category (SVG Donut Chart) --}}
    <div style="background:#ffffff;border:1px solid #090a0f;border-radius:6px;padding:16px;display:flex;flex-direction:column;gap:12px">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:8px">
        <h3 style="margin:0;font-size:14px;font-weight:700;color:var(--ink)">{{ __('MCs by Category') }}</h3>
        <span class="small muted" style="font-family:var(--mono)">{{ $totalApproved }} {{ __('total') }}</span>
      </div>

      <div style="display:flex;align-items:center;gap:18px;flex-wrap:wrap">
        <svg width="116" height="116" viewBox="0 0 116 116" role="img" aria-label="{{ __('Micro-credentials by category chart') }}" style="flex-shrink:0">
          <circle cx="58" cy="58" r="44" fill="none" stroke="#e2e8f0" stroke-width="16" />
          @if($totalApproved > 0)
            @foreach($donutSegments as $seg)
              @if($seg['len'] > 0)
                <circle cx="58" cy="58" r="44" fill="none"
                        stroke="{{ $seg['color'] }}"
                        stroke-width="16"
                        stroke-dasharray="{{ $seg['len'] }} {{ round($circ - $seg['len'], 2) }}"
                        stroke-dashoffset="{{ round(-$seg['offset'], 2) }}"
                        transform="rotate(-90 58 58)" />
              @endif
            @endforeach
          @endif
          <text x="58" y="55" text-anchor="middle" style="font-size:20px;font-weight:700;fill:#090a0f;font-family:var(--mono)">{{ $totalApproved }}</text>
          <text x="58" y="70" text-anchor="middle" style="font-size:10px;font-weight:600;fill:#64748b">{{ __('Approved') }}</text>
        </svg>

        <div style="flex:1;min-width:140px;display:flex;flex-direction:column;gap:10px">
          @foreach($byCategory as $cat)
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px">
              <div style="display:flex;align-items:center;gap:8px;min-width:0">
                <span style="width:10px;height:10px;border-radius:2px;background:{{ $cat['color'] }};flex-shrink:0"></span>
                <div>
                  <div style="font-size:12.5px;font-weight:700;color:var(--ink)">{{ $cat['label'] }}</div>
                  <div class="small muted" style="font-size:11px">{{ $cat['active_cohorts'] }} {{ __('active cohorts') }}</div>
                </div>
              </div>
              <div style="text-align:right;font-family:var(--mono)">
                <strong style="font-size:13px;color:var(--ink)">{{ $cat['count'] }}</strong>
                <span class="small muted" style="font-size:11px">({{ $cat['percent'] }}%)</span>
              </div>
            </div>
          @endforeach
        </div>
      </div>
    </div>

    {{-- Card 2: MCs by Faculty (Stacked Horizontal Bar Chart) --}}
    <div style="background:#ffffff;border:1px solid #090a0f;border-radius:6px;padding:16px;display:flex;flex-direction:column;gap:10px">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:8px">
        <h3 style="margin:0;font-size:14px;font-weight:700;color:var(--ink)">{{ __('MCs by Faculty') }}</h3>
        <span class="small muted">{{ __('Top faculties') }}</span>
      </div>

      @if(empty($byFaculty))
        <div class="small muted" style="padding:18px 0">{{ __('No approved micro-credentials recorded yet.') }}</div>
      @else
        <div style="display:flex;flex-direction:column;gap:10px">
          @foreach($byFaculty as $fac)
            @php
              $wPct = max(4, (int) round(($fac['total'] / $maxFac) * 100));
              $uPct = $fac['total'] > 0 ? round(($fac['umc'] / $fac['total']) * 100, 1) : 0;
              $sPct = $fac['total'] > 0 ? round(($fac['samc'] / $fac['total']) * 100, 1) : 0;
              $mPct = max(0, 100 - $uPct - $sPct);
            @endphp
            <div>
              <div style="display:flex;align-items:baseline;justify-content:space-between;gap:8px;margin-bottom:4px">
                <span style="font-size:12.5px;font-weight:700;color:var(--ink)" title="{{ $fac['ptj_name'] }}">{{ $fac['ptj_code'] }}</span>
                <span class="small muted" style="font-family:var(--mono);font-size:11.5px">
                  <strong style="color:var(--ink)">{{ $fac['total'] }}</strong>
                  ({{ $fac['umc'] }} UMC &middot; {{ $fac['samc'] }} SAMC &middot; {{ $fac['mce'] }} MCE)
                </span>
              </div>
              <div style="height:10px;background:#f1f5f9;border-radius:3px;overflow:hidden;border:1px solid #e2e8f0">
                <div style="width:{{ $wPct }}%;height:100%;display:flex">
                  @if($fac['umc'] > 0)<div style="width:{{ $uPct }}%;background:#0052ff"></div>@endif
                  @if($fac['samc'] > 0)<div style="width:{{ $sPct }}%;background:#007d79"></div>@endif
                  @if($fac['mce'] > 0)<div style="width:{{ $mPct }}%;background:#6929c4"></div>@endif
                </div>
              </div>
            </div>
          @endforeach
        </div>
        @if($compact && count($byFacultyAll) > count($byFaculty))
          <div class="small muted" style="margin-top:4px">
            {{ __('Showing top :shown of :all faculties.', ['shown' => count($byFaculty), 'all' => count($byFacultyAll)]) }}
          </div>
        @endif
      @endif
    </div>

    {{-- Card 3: Stackable Degree Contribution --}}
    <div style="background:#ffffff;border:1px solid #090a0f;border-radius:6px;padding:16px;display:flex;flex-direction:column;gap:10px">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:8px">
        <h3 style="margin:0;font-size:14px;font-weight:700;color:var(--ink)">{{ __('Stackable Degree Progress') }}</h3>
        <span class="small muted">{{ __('70% max transfer cap') }}</span>
      </div>

      @if(empty($stackable))
        <div class="small muted" style="padding:18px 0">{{ __('No stackable degree pathways configured yet.') }}</div>
      @else
        <div style="display:flex;flex-direction:column;gap:11px">
          @foreach($stackable as $deg)
            <div>
              <div style="display:flex;align-items:baseline;justify-content:space-between;gap:8px;margin-bottom:4px">
                <span style="font-size:12.5px;font-weight:700;color:var(--ink)" title="{{ $deg['programme_name'] }}">{{ $deg['programme_code'] }}</span>
                <span class="small muted" style="font-family:var(--mono);font-size:11.5px">
                  <strong style="color:var(--ink)">{{ mcms_num($deg['mapped_credits'], 1) }}</strong> / {{ $deg['max_transfer_credits'] }} cr ({{ $deg['mapped_mcs'] }} MC)
                </span>
              </div>
              <div style="height:10px;background:#f1f5f9;border-radius:3px;overflow:hidden;border:1px solid #e2e8f0">
                <div style="width:{{ max($deg['mapped_credits'] > 0 ? 4 : 0, $deg['coverage_pct']) }}%;height:100%;background:#0b1a3d"></div>
              </div>
              <div class="small muted" style="font-size:11px;margin-top:2px">
                {{ __(':pct% of stackable allowance covered', ['pct' => $deg['coverage_pct']]) }}
                @if($deg['learners_planning'] > 0)
                  &middot; {{ __(':n learner plan(s)', ['n' => $deg['learners_planning']]) }}
                @endif
              </div>
            </div>
          @endforeach
        </div>
      @endif
    </div>
  </div>
</section>
