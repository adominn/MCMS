@extends('layouts.app')
@section('title', __('Results and completion'))
@section('content')
<div class="title"><div><h1>{{ __('Results and completion') }}</h1><div class="sub">{{ __('UCred CSV marks verify automatically on import. Review pending mark change requests, resolve integrity holds, or inspect cohort completion below.') }}</div></div></div>
<div class="panel"><table>
  <thead><tr><th>{{ __('Cohort') }}</th><th>{{ __('Status') }}</th><th>{{ __('Change Requests') }}</th><th>{{ __('Held') }}</th><th>{{ __('Verified') }}</th><th>{{ __('Action') }}</th></tr></thead>
  <tbody>
  @php
    $canOpenCompletion = auth()->user()?->hasAnyRole('deputy_dean', 'ptj_authority', 'records_custodian', 'records_depositor');
    $canOpenMarks = auth()->user()?->hasAnyRole('lecturer', 'deputy_dean', 'ptj_authority', 'codl_admin');
  @endphp
  @forelse($rows as $r)
    @php
      $s = ($stats[$r->id] ?? collect())->pluck('n', 'status');
      $chgCount = (int) (($pendingChanges ?? collect())[$r->id] ?? 0);
      $caseCount = (int) (($openCases ?? collect())[$r->id] ?? 0);
      $primaryHref = ($chgCount > 0 || $caseCount > 0) && $canOpenMarks
        ? route('offerings.marks', $r->id)
        : ($canOpenCompletion ? route('completion.show', $r->id) : ($canOpenMarks ? route('offerings.marks', $r->id) : null));
    @endphp
    <tr>
      <td>
        @if($primaryHref)
          <a href="{{ $primaryHref }}" style="font-weight:600">{{ $r->name_en }} {{ $r->cohort_name }}</a>
        @else
          <b>{{ $r->name_en }} {{ $r->cohort_name }}</b>
        @endif
        @if(!empty($r->lecturer_name))<span class="s muted" style="display:block">{{ $r->lecturer_name }}</span>@endif
      </td>
      <td><x-pill :s="__(config('offerings.status')[$r->status] ?? $r->status)" /></td>
      <td>
        @if($chgCount > 0)
          <span class="tag warn">{{ $chgCount }} {{ __('pending') }}</span>
        @else
          <span class="muted">0</span>
        @endif
      </td>
      <td>{{ ($s['held'] ?? 0) + $caseCount }}</td>
      <td>{{ $s['verified'] ?? 0 }}</td>
      <td class="num" style="white-space:nowrap">
        @if($canOpenMarks)
          <a class="btn {{ $chgCount > 0 || $caseCount > 0 ? 'pri' : 'ter' }} sm" href="{{ route('offerings.marks', $r->id) }}">{{ __('Marks & Results') }}</a>
        @endif
        @if($canOpenCompletion)
          <a class="btn ter sm" href="{{ route('completion.show', $r->id) }}">{{ __('Completion') }} &rarr;</a>
        @endif
      </td>
    </tr>
  @empty
    <tr><td colspan="6" class="muted" style="text-align:center;padding:24px">{{ __('No running or ended cohorts.') }}</td></tr>
  @endforelse
  </tbody>
</table></div>
@endsection
