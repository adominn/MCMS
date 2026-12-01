@props([
  'category' => 'samc',
  'size' => 48,
  'code' => null,
  'title' => null,
  'cohort' => null,
  'image' => null,
  'seq' => null,
])
@php
  $cat = strtolower((string) $category);
  $catLabel = strtoupper($cat ?: 'MC');
  $accentColor = match($cat) {
    'umc' => '#0052ff',
    'samc' => '#24a148',
    'mce' => '#f1c21b',
    default => '#f1c21b',
  };
  $accentText = $cat === 'mce' ? '#090a0f' : '#ffffff';
  $shortCode = $code ? \Illuminate\Support\Str::limit(trim((string) $code), 14, '') : null;
  $acronym = null;
  if (!$shortCode && $title) {
    $stop = ['of', 'and', 'for', 'in', 'the', 'to', 'with', 'on', 'a', 'an', 'by', 'at', 'dan', 'untuk', 'bagi', 'dalam', 'di', 'ke'];
    $words = preg_split('/[\s\-\/&:]+/', trim((string) $title)) ?: [];
    $letters = '';
    foreach ($words as $w) {
      $clean = preg_replace('/[^A-Za-z0-9]/', '', $w);
      if ($clean === '' || in_array(strtolower($clean), $stop, true)) {
        continue;
      }
      $letters .= strtoupper(substr($clean, 0, 1));
      if (strlen($letters) >= 6) {
        break;
      }
    }
    $acronym = $letters !== '' ? $letters : strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string) $title), 0, 6));
  }
  $badgeMetaLine = $shortCode ?: $acronym;
  $shortCohort = $cohort ? \Illuminate\Support\Str::limit((string) $cohort, 14, '') : null;
  $uid = 'b'.substr(md5($cat.$size.($code ?? '').($cohort ?? '').($seq ?? '')), 0, 8);
  $showPlate = ($badgeMetaLine || $shortCohort || $title) && (int) $size >= 64;
  $zoomCaption = trim(($title ? $title.' · ' : '').($code ? $code : 'UTeM '.$catLabel).($shortCohort ? ' · '.$shortCohort : '').(!empty($seq) ? ' · Module '.$seq : ''));
@endphp

<div class="digital-badge-wrap" style="display:inline-flex;flex-direction:column;align-items:center;gap:6px;vertical-align:middle;flex-shrink:0">
  @if(!empty($image))
    <div class="digital-badge custom-badge" data-zoom-caption="{{ $zoomCaption }}" style="width:{{ $size }}px;height:{{ $size }}px;flex-shrink:0;display:inline-block;position:relative" title="{{ $zoomCaption }}">
      <img src="{{ asset($image) }}" alt="{{ $catLabel }} Digital Badge" style="width:{{ $size }}px;height:{{ $size }}px;object-fit:contain;filter:drop-shadow(0 2px 4px rgba(0,0,0,0.18));border-radius:4px" />
      @if(!empty($seq))
        <span style="position:absolute;bottom:-2px;right:-2px;background:#0b1a3d;color:#fbd65c;border:1px solid #fbd65c;border-radius:3px;font-size:{{ max(8, round($size * 0.22)) }}px;font-weight:800;padding:0 3px;line-height:{{ max(10, round($size * 0.28)) }}px;box-shadow:0 1px 3px rgba(0,0,0,0.4)">M{{ $seq }}</span>
      @endif
    </div>
  @else
    <div class="digital-badge" data-zoom-caption="{{ $zoomCaption }}" style="width:{{ $size }}px;height:{{ $size }}px;flex-shrink:0;display:inline-block;position:relative" title="{{ $zoomCaption }}">
      <svg viewBox="0 0 110 116" width="{{ $size }}" height="{{ round($size * 1.05) }}" style="filter:drop-shadow(0 3px 6px rgba(9,10,15,0.22))">
        <defs>
          <linearGradient id="bg-{{ $uid }}" x1="0%" y1="0%" x2="100%" y2="100%">
            <stop offset="0%" stop-color="#0b1a3d" />
            <stop offset="100%" stop-color="#111d4a" />
          </linearGradient>
          <linearGradient id="rim-{{ $uid }}" x1="0%" y1="0%" x2="100%" y2="100%">
            <stop offset="0%" stop-color="#fbd65c" />
            <stop offset="50%" stop-color="#c49a2a" />
            <stop offset="100%" stop-color="#fbd65c" />
          </linearGradient>
        </defs>

        <!-- Outer Shield / Heptagon Base -->
        <polygon points="55,4 97,20 105,60 83,99 27,99 5,60 13,20" fill="url(#bg-{{ $uid }})" stroke="url(#rim-{{ $uid }})" stroke-width="3.5" stroke-linejoin="round" />

        <!-- Inner Rings -->
        <circle cx="55" cy="54" r="38" fill="none" stroke="rgba(255,255,255,0.22)" stroke-width="1" stroke-dasharray="2,2" />
        <circle cx="55" cy="54" r="34" fill="#121a45" stroke="{{ $accentColor }}" stroke-width="2" />

        <!-- Top Category Ribbon (UMC / SAMC / MCE) -->
        <rect x="30" y="19" width="50" height="12" rx="2.5" fill="{{ $accentColor }}" />
        <text x="55" y="27.8" font-family="'Plus Jakarta Sans', -apple-system, sans-serif" font-size="7.5" font-weight="800" fill="{{ $accentText }}" text-anchor="middle" letter-spacing="0.6">UTeM {{ $catLabel }}</text>

        <!-- Center Graduation Cap Insignia -->
        <path d="M55 35 L73 43 L55 51 L37 43 Z" fill="#ffffff" />
        <path d="M43 47 L43 56 Q55 62 67 56 L67 47 Q55 52 43 47 Z" fill="url(#rim-{{ $uid }})" />
        <path d="M69 44.5 L69 54.5 L71 55.5 L71 45.5 Z" fill="#ffffff" />

        @if(!empty($seq))
          <!-- Module Sequence Pill -->
          <rect x="36" y="61" width="38" height="12.5" rx="3" fill="#fbd65c" stroke="#c49a2a" stroke-width="0.8" />
          <text x="55" y="70" font-family="'Plus Jakarta Sans', -apple-system, sans-serif" font-size="7.8" font-weight="800" fill="#121a45" text-anchor="middle" letter-spacing="0.5">MOD {{ $seq }}</text>
        @elseif($badgeMetaLine)
          <!-- MC Code / Short Name Banner inside Badge -->
          <rect x="22" y="61" width="66" height="12.5" rx="2.5" fill="rgba(255,255,255,0.12)" stroke="rgba(251,214,92,0.65)" stroke-width="0.8" />
          <text x="55" y="69.8" font-family="'JetBrains Mono', monospace" font-size="6.8" font-weight="700" fill="#ffffff" text-anchor="middle">{{ $badgeMetaLine }}</text>
        @else
          <!-- Verification Stars -->
          <polygon points="55,62 56.5,65.5 60,66 57.5,68.5 58,72 55,70 52,72 52.5,68.5 50,66 53.5,65.5" fill="#fbd65c" />
          <circle cx="46" cy="67" r="1.5" fill="#fbd65c" />
          <circle cx="64" cy="67" r="1.5" fill="#fbd65c" />
        @endif

        @if($shortCohort)
          <!-- Bottom Cohort Ribbon -->
          <rect x="27" y="77" width="56" height="11" rx="2" fill="#090a0f" stroke="{{ $accentColor }}" stroke-width="1" />
          <text x="55" y="84.8" font-family="'JetBrains Mono', monospace" font-size="6.5" font-weight="700" fill="#fbd65c" text-anchor="middle">{{ $shortCohort }}</text>
        @endif
      </svg>
    </div>
  @endif

  @if($showPlate)
    <div style="text-align:center;line-height:1.25;max-width:160px">
      @if($title)
        <div style="font-size:11px;font-weight:700;color:var(--ink, #090a0f);word-break:break-word">{{ $title }}</div>
      @endif
      <div style="font-size:10px;color:var(--ink-muted, #475569);font-family:var(--font-mono, monospace);margin-top:2px">
        {{ $code ? $code : $catLabel }}{{ $shortCohort ? ' · '.$shortCohort : '' }}{{ !empty($seq) ? ' · M'.$seq : '' }}
      </div>
    </div>
  @endif
</div>
