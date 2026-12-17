@extends('layouts.app')
@section('title', 'Reports')
@section('content')
<div class="ph">
  <div>
    <x-breadcrumb :crumbs="[
      'Document archive' => route('documents'),
      'System reports' => null,
    ]" />
    <h1>{{ __('University Standard Reports') }}</h1>
    <div class="sub">{{ __('Each report is limited to your role scope. Reports show references, not personal names. Open any report to view it, print or save as A4 PDF, or export as CSV for spreadsheet analysis.') }}</div>
  </div>
</div>


@if(!empty($codlAnalytics))
  <x-codl-analytics :analytics="$codlAnalytics" :compact="false" />
@endif

<div class="panel">
  <div class="hd">
    <h2>{{ __('Standard reports registry') }}</h2>
    <span class="r small muted">{{ count($kinds) }} {{ __('reports available') }}</span>
  </div>
  <div class="table-wrap">
    <table id="report-list">
      <thead>
        <tr>
          <th>{{ __('Report') }}</th>
          <th>{{ __('Type') }}</th>
          <th class="num">{{ __('Actions') }}</th>
        </tr>
      </thead>
      <tbody>
        @foreach($kinds as $k => $t)
          <tr>
            <td>
              <a href="{{ route('reports.show', $k) }}"><b>{{ __($t) }}</b></a>
              <div class="small muted">{{ __('Key:') }} <code>{{ $k }}</code> &middot; {{ __('Scope-filtered') }}</div>
            </td>
            <td><span class="s muted">{{ __('Standard') }}</span></td>
            <td class="num">
              <div style="display:inline-flex;gap:6px;align-items:center;justify-content:flex-end">
                <a href="{{ route('reports.print', $k) }}" class="btn sm ter">{{ __('Print') }}</a>
                <a href="{{ route('reports.csv', ['kind' => $k, 'format' => 'xlsx']) }}" class="btn sm ghost">{{ __('Excel') }}</a>
              </div>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</div>

<div class="note" style="margin-top:20px">
  <div><b>{{ __("Method & Privacy:") }}</b> {{ __('Figures are read directly from MCMS production records at generation time. Individual participants appear by registration or matric reference only.') }}</div>
</div>
@endsection
