@extends('layouts.app')
@section('title', $t('catalogue'))
@section('content')
@guest @include('public._nav') @endguest

<div class="pub-sec">
  <div class="crumb" style="margin-bottom:8px">
    @php $isPublic = request()->routeIs('public.*'); $catalogueRoute = $isPublic ? 'public.catalogue' : 'catalogue'; $offeringRoute = $isPublic ? 'public.offering' : 'offering'; @endphp
<a href="{{ !$isPublic && auth()->check() ? auth()->user()->homeUrl() : route('public.home') }}">{{ !$isPublic && auth()->check() ? (auth()->user()->hasAnyRole('student') ? __('My learning') : __('Dashboard')) : $t('home') }}</a> <span>/</span> <span>{{ $t('catalogue') }}</span>
  </div>
  <div class="title">
    <div>
      <h1>{{ $t('catalogue') }}</h1>
      <div class="sub" id="catalogue-count">{{ $rows->total() }} {{ $lang === 'ms' ? 'tawaran dibuka atau akan datang' : (($rows->total() === 1 ? 'offering' : 'offerings').' open or upcoming') }}</div>
    </div>
  </div>

  <div class="row pub-cat-layout" style="gap:24px;align-items:flex-start;flex-wrap:wrap">
    <form method="get" action="{{ route($catalogueRoute) }}" data-auto-filter data-target="#catalogue-results" data-count="#catalogue-count" role="search" aria-label="{{ $t('filters') }}" class="card col pub-cat-filters" style="width:280px;max-width:100%;flex:0 0 280px;gap:12px">
      <div style="font-weight:600;font-size:16px;border-bottom:1px solid var(--hairline);padding-bottom:8px">{{ $t('filters') }}</div>
      
      <div>
        <label for="q" style="font-weight:500;display:block;margin-bottom:4px">{{ $t('search') }}</label>
        <input type="search" id="q" name="q" value="{{ $f['q'] ?? '' }}" placeholder="{{ $lang === 'ms' ? 'Nama, kod atau fakulti' : 'Name, code or faculty' }}" style="width:100%">
      </div>

      <div>
        <label for="sort" style="font-weight:500;display:block;margin-bottom:4px">{{ $lang === 'ms' ? 'Susun mengikut' : 'Sort by' }}</label>
        <select id="sort" name="sort" style="width:100%">
          <option value="start_asc" @selected(($f['sort'] ?? 'start_asc') === 'start_asc')>{{ $lang === 'ms' ? 'Tarikh mula: terawal dahulu' : 'Start date: soonest first' }}</option>
          <option value="start_desc" @selected(($f['sort'] ?? '') === 'start_desc')>{{ $lang === 'ms' ? 'Tarikh mula: terbaharu dahulu' : 'Start date: latest first' }}</option>
          <option value="name_asc" @selected(($f['sort'] ?? '') === 'name_asc')>{{ $lang === 'ms' ? 'Tajuk: A ke Z' : 'Title: A to Z' }}</option>
          <option value="name_desc" @selected(($f['sort'] ?? '') === 'name_desc')>{{ $lang === 'ms' ? 'Tajuk: Z ke A' : 'Title: Z to A' }}</option>
          <option value="fee_asc" @selected(($f['sort'] ?? '') === 'fee_asc')>{{ $lang === 'ms' ? 'Yuran: terendah dahulu' : 'Fee: lowest first' }}</option>
          <option value="fee_desc" @selected(($f['sort'] ?? '') === 'fee_desc')>{{ $lang === 'ms' ? 'Yuran: tertinggi dahulu' : 'Fee: highest first' }}</option>
        </select>
      </div>

      <div>
        <label for="category" style="font-weight:500;display:block;margin-bottom:4px">{{ $t('category') }}</label>
        <select id="category" name="category" style="width:100%">
          <option value="">{{ $lang === 'ms' ? 'Semua kategori' : 'All categories' }}</option>
          @foreach(['umc' => 'UMC', 'samc' => 'SAMC', 'mce' => 'MCE'] as $k => $l)
            <option value="{{ $k }}" @selected(($f['category'] ?? '') === $k)>{{ $l }}</option>
          @endforeach
        </select>
      </div>

      <div>
        <label for="ptj" style="font-weight:500;display:block;margin-bottom:4px">{{ $t('ptj') }}</label>
        <select id="ptj" name="ptj" style="width:100%">
          <option value="">{{ $lang === 'ms' ? 'Semua fakulti' : 'All faculties' }}</option>
          @foreach($ptjs as $p)
            <option value="{{ $p->code }}" @selected(($f['ptj'] ?? '') === $p->code)>{{ $p->code }} - {{ $p->name }}</option>
          @endforeach
        </select>
      </div>

      <div>
        <label for="mode" style="font-weight:500;display:block;margin-bottom:4px">{{ $t('mode') }}</label>
        <select id="mode" name="mode" style="width:100%">
          <option value="">{{ $lang === 'ms' ? 'Semua mod' : 'All modes' }}</option>
          @foreach($modes as $k => $l)
            <option value="{{ $k }}" @selected(($f['mode'] ?? '') === $k)>{{ __($l) }}</option>
          @endforeach
        </select>
      </div>

      <div>
        <label for="field" style="font-weight:500;display:block;margin-bottom:4px">{{ $t('field') }}</label>
        <input type="text" id="field" name="field" value="{{ $f['field'] ?? '' }}" placeholder="{{ $lang === 'ms' ? 'Contoh: cloud, data' : 'e.g. cloud, data' }}" style="width:100%">
      </div>

      <div>
        <label for="language" style="font-weight:500;display:block;margin-bottom:4px">{{ $t('language') }}</label>
        <input type="text" id="language" name="language" value="{{ $f['language'] ?? '' }}" placeholder="{{ $lang === 'ms' ? 'Bahasa penyampaian' : 'Language' }}" style="width:100%">
      </div>

      <div>
        <label for="starts" style="font-weight:500;display:block;margin-bottom:4px">{{ $t('starts') }}</label>
        <input type="date" id="starts" name="starts" value="{{ $f['starts'] ?? '' }}" style="width:100%">
      </div>

      <div>
        <label for="fee_max" style="font-weight:500;display:block;margin-bottom:4px">{{ $t('max_fee') }}</label>
        <input type="number" id="fee_max" name="fee_max" value="{{ $f['fee_max'] ?? '' }}" placeholder="RM" style="width:100%">
      </div>

      <div>
        <label style="display:flex;align-items:center;gap:6px;cursor:pointer">
          <input type="checkbox" name="free" value="1" @checked($f['free'] ?? false)>
          <span>{{ $t('free') }}</span>
        </label>
      </div>

      <div class="row" style="gap:8px;margin-top:4px">
        <button type="submit" class="btn sm">{{ $t('search') }}</button>
        <a href="{{ route($catalogueRoute) }}" class="btn ter sm">{{ $lang === 'ms' ? 'Kosongkan' : 'Clear filters' }}</a>
      </div>
    </form>

    <div class="col grow" style="gap:16px;min-width:0;flex:1 1 320px" id="catalogue-results">
      <div class="small muted">{{ $rows->total() }} {{ $lang === 'ms' ? 'tawaran' : ($rows->total() === 1 ? 'offering' : 'offerings') }}{{ !empty($f['q']) ? ($lang === 'ms' ? ' bagi "' : ' for "').e($f['q']).'"' : '' }}</div>

      @forelse($rows as $r)
        <div class="card" style="padding:20px;gap:12px;cursor:pointer" onclick="if(!event.target.closest('a')) location.href='{{ route($offeringRoute, $r->id) }}'">
          <div class="row" style="align-items:flex-start;justify-content:space-between;gap:16px">
            <div style="display:flex;align-items:flex-start;gap:16px;flex:1">
              <div style="flex-shrink:0;padding-top:2px">
                <x-badge :category="$r->category" :size="48" :image="$r->badge_image_path ?? null" />
              </div>
              <div style="flex:1">
                <div style="margin-bottom:6px">
                  <span class="cat">{{ strtoupper($r->category) }}</span>
                  <a href="{{ route($offeringRoute, $r->id) }}" style="font-size:18px;font-weight:600;color:var(--ink)">{{ $pick($r->name_en, $r->name_ms) }} {{ $r->cohort_name }}</a>
                </div>
                <div class="small muted">{{ $r->ptj }} &middot; @if(!empty($r->lecturer_name)){{ $r->lecturer_name }} &middot; @endif{{ __($modes[$r->delivery_mode] ?? $r->delivery_mode) }} &middot; {{ __($r->delivery_language) }}</div>
              </div>
            </div>
            <div style="text-align:right;flex-shrink:0">
              <b style="font-size:18px;display:block;color:var(--ink)">{{ $r->fee > 0 ? 'RM '.number_format($r->fee, 2) : ($lang === 'ms' ? 'Percuma' : 'Free') }}</b>
              <div style="margin-top:4px">
                @if(isset($mine[$r->id]))
                  <span class="tag ok">{{ __('Registered') }}</span>
                @elseif($r->status === 'open')
                  <span class="tag ok">{{ $t('open') }}</span>
                @elseif(\Carbon\Carbon::parse($r->reg_opens_on)->lte(today()))
                  <span class="tag">{{ $t('closed') }}</span>
                @else
                  <span class="tag info">{{ $t('opens').' '.\Carbon\Carbon::parse($r->reg_opens_on)->format('d/m/Y') }}</span>
                @endif
              </div>
            </div>
          </div>
          <div class="row" style="border-top:1px solid var(--hairline);padding-top:10px;margin-top:4px;font-size:13px;color:var(--muted);justify-content:space-between;align-items:center">
            <div>{{ $t('start') }}: {{ \Carbon\Carbon::parse($r->start_date)->format('d/m/Y') }} &middot; {{ $t('end') }}: {{ \Carbon\Carbon::parse($r->end_date)->format('d/m/Y') }}</div>
            <div><a class="btn ter sm" href="{{ route($offeringRoute, $r->id) }}">{{ $lang === 'ms' ? 'Lihat butiran' : 'View offering' }} &rarr;</a></div>
          </div>
        </div>
      @empty
        <div class="card muted" style="padding:24px;text-align:center">
          <p style="margin:0 0 8px">{{ $t('none') }}</p>
          <a href="{{ route($catalogueRoute) }}" class="btn ter sm">{{ $lang === 'ms' ? 'Kosongkan penapis' : 'Clear all filters' }}</a>
        </div>
      @endforelse

      @if($rows->total() > 0)
        <div style="margin-top:8px">
          {{ $rows->links('pagination.simple') }}
        </div>
      @endif
    </div>
  </div>
</div>

@if($isPublic) @include('public._foot') @endif
@endsection
