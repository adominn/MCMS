@extends('layouts.print')
@section('title', __('Digital Credential'))
@section('doc_title', __('Digital Credential'))
@section('doc_bm', 'Kredensial Digital')
@section('doc_ref', $c->number)
@section('doc_file', $c->number . '.json')
@section('doc_actions')
  <a class="btn ter sm" href="{{ route('credentials.download', [$c->id, 'json']) }}">{{ __('Download .json') }}</a>
@endsection
@section('content')

@php
  $holder = $x['holder'] ?? '–';
  $name = $x['name']['en'] ?? '–';
  $category = $x['category'] ?? 'UMC';
  $credits = !empty($x['claims']['credit']) ? $x['claims']['credit'] . ' credit' . ($x['claims']['credit'] > 1 ? 's' : '') . (!empty($x['claims']['mqf']) ? ', MQF level ' . $x['claims']['mqf'] : '') : 'No academic credit. Certificate only.';
  $issued = $c->issued_at ? \Carbon\Carbon::parse($c->issued_at)->format('d M Y') : now()->format('d M Y');
  $revoked = ($c->status === 'revoked' && $c->status_changed_at) ? ', ' . \Carbon\Carbon::parse($c->status_changed_at)->format('d M Y') : '';
  $proof = $vc['proof'] ?? [];
  $proofCreated = !empty($proof['created']) ? \Carbon\Carbon::parse($proof['created'])->format('d M Y') : $issued;
  $proofVal = $proof['proofValue'] ?? '–';
@endphp

<div style="margin-bottom:16px;border-bottom:2px solid var(--border);padding-bottom:10px">
  <h1 style="font-size:18pt;margin:0 0 4px">{{ __("Digital Credential") }}</h1>
  <div class="small muted">
    Open Badges 3.0 &middot; W3C Verifiable Credential 2.0 &middot; Reference: {{ $c->number }}
  </div>
</div>

<div class="panel" style="margin-bottom:16px">
  <div class="bd" style="padding:12px 16px">
    <dl class="dl" style="font-size:10pt;row-gap:6px">
      <dt style="font-size:9pt">{{ __('Holder') }}</dt>
      <dd><b>{{ $holder }}</b></dd>

      <dt style="font-size:9pt">{{ __('Achievement') }}</dt>
      <dd><b>{{ $name }}</b></dd>

      <dt style="font-size:9pt">{{ __('Category') }}</dt>
      <dd>{{ $category }}</dd>

      <dt style="font-size:9pt">{{ __('Credit') }}</dt>
      <dd>{{ $credits }}</dd>

      <dt style="font-size:9pt">{{ __('Issued by') }}</dt>
      <dd>Universiti Teknikal Malaysia Melaka</dd>

      <dt style="font-size:9pt">{{ __('Issued') }}</dt>
      <dd>{{ $issued }}</dd>

      <dt style="font-size:9pt">{{ __('Revision') }}</dt>
      <dd>{{ $c->revision ?? 1 }}</dd>

      <dt style="font-size:9pt">{{ __('Status') }}</dt>
      <dd><span class="tag {{ $c->status === 'valid' ? 'ok' : ($c->status === 'revoked' ? 'err' : 'info') }}">{{ ucfirst($c->status) }}{{ $revoked }}</span></dd>

      <dt style="font-size:9pt">{{ __('Credential ID') }}</dt>
      <dd><code class="mono">{{ $c->number }}</code></dd>

      <dt style="font-size:9pt">{{ __('Verification') }}</dt>
      <dd><span class="mono" style="font-size:9pt">{{ $url }}</span></dd>
    </dl>
  </div>
</div>

<div class="panel" style="margin-bottom:16px">
  <div class="hd"><h2 style="font-size:11pt">{{ __("Format") }}</h2></div>
  <div class="bd" style="padding:12px 16px;font-size:9.5pt;line-height:1.5">
    Open Badges 3.0 achievement credential, shaped as a W3C Verifiable Credential (data model 2.0). The next section shows the machine-readable JSON structure. The complete data file can be downloaded using <b>{{ __("Download .json") }}</b> in the top bar and verified by any compliant Open Badges 3.0 verifier that trusts the issuer key.
  </div>
</div>

<div class="panel" style="margin-bottom:16px">
  <div class="hd"><h2 style="font-size:11pt">{{ __("Proof block") }}</h2></div>
  <div class="bd" style="padding:12px 16px">
    <dl class="dl" style="font-size:10pt;row-gap:6px">
      <dt style="font-size:9pt">{{ __('Proof type') }}</dt>
      <dd>{{ $proof['type'] ?? 'DataIntegrityProof' }}</dd>

      <dt style="font-size:9pt">{{ __('Cryptosuite') }}</dt>
      <dd>{{ $proof['cryptosuite'] ?? 'eddsa-rdfc-2022' }}</dd>

      <dt style="font-size:9pt">{{ __('Verification method') }}</dt>
      <dd><code class="mono" style="font-size:8.5pt">{{ $proof['verificationMethod'] ?? 'did:web:verify.utem.edu.my#test-key-1' }}</code></dd>

      <dt style="font-size:9pt">{{ __('Purpose') }}</dt>
      <dd>{{ $proof['proofPurpose'] ?? 'assertionMethod' }}</dd>

      <dt style="font-size:9pt">{{ __('Created') }}</dt>
      <dd>{{ $proofCreated }}</dd>

      <dt style="font-size:9pt">{{ __('Proof value') }}</dt>
      <dd><code class="mono" style="font-size:8.5pt;overflow-wrap:anywhere;word-break:break-all">{{ $proofVal }}</code></dd>
    </dl>
  </div>
</div>

<div class="note warn" style="margin-bottom:20px;font-size:9.5pt">
  {{ __('Signed with an official UTeM key pair. Open Badges 3.0 compliant. No IC number, email or raw score is carried in the credential.') }}
</div>

<div class="sec-hd" style="font-size:11pt;font-weight:700;margin:16px 0 8px;text-transform:uppercase;border-left:3px solid #0052ff;padding-left:6px;background:#f1f5f9;padding-top:4px;padding-bottom:4px">{{ __('Credential Specifications Sign-Off') }}</div>
<table data-plain style="width:100%;border-collapse:collapse;margin-bottom:12px;font-size:9pt">
  <thead>
    <tr style="background:#f1f5f9">
      <th style="border:1px solid #8d8d8d;padding:5px 7px;text-align:left;width:25%">{{ __('Role') }}</th>
      <th style="border:1px solid #8d8d8d;padding:5px 7px;text-align:left;width:30%">{{ __('Name / Position') }}</th>
      <th style="border:1px solid #8d8d8d;padding:5px 7px;text-align:left;width:15%">{{ __('Confirmation') }}</th>
      <th style="border:1px solid #8d8d8d;padding:5px 7px;text-align:left;width:15%">{{ __('Date') }}</th>
      <th style="border:1px solid #8d8d8d;padding:5px 7px;text-align:left;width:15%">{{ __('Remarks') }}</th>
    </tr>
  </thead>
  <tbody>
    @php($signoffs = json_decode($c->e10_signoffs ?? '[]', true) ?: [])
    @php($s1 = $signoffs['coordinator'] ?? null)
    @php($s1Signed = !empty($s1['signed_at']))
    <tr>
      <td style="border:1px solid #8d8d8d;padding:5px 7px"><strong>{{ __('Course / MC Coordinator') }}</strong></td>
      <td style="border:1px solid #8d8d8d;padding:5px 7px">
        @if($s1Signed)
          <strong>{{ $s1['name'] ?? '–' }}</strong><br>
          <span style="font-size:8.5pt;color:#475569">{{ $s1['position'] ?? __('Course Coordinator') }}</span>
        @else
          <span style="color:#64748b">–</span>
        @endif
      </td>
      <td style="border:1px solid #8d8d8d;padding:5px 7px"><span class="tag {{ $s1Signed ? 'ok' : 'warn' }}">{{ $s1Signed ? __('Confirmed') : __('Pending') }}</span></td>
      <td style="border:1px solid #8d8d8d;padding:5px 7px">{{ $s1Signed ? \Carbon\Carbon::parse($s1['signed_at'])->format('d/m/Y') : '–' }}</td>
      <td style="border:1px solid #8d8d8d;padding:5px 7px">{{ !empty($s1['remarks']) ? $s1['remarks'] : '–' }}</td>
    </tr>
    @php($s2 = $signoffs['faculty_rep'] ?? null)
    @php($s2Signed = !empty($s2['signed_at']))
    <tr>
      <td style="border:1px solid #8d8d8d;padding:5px 7px"><strong>{{ __('Faculty Representative / Deputy Dean') }}</strong></td>
      <td style="border:1px solid #8d8d8d;padding:5px 7px">
        @if($s2Signed)
          <strong>{{ $s2['name'] ?? '–' }}</strong><br>
          <span style="font-size:8.5pt;color:#475569">{{ $s2['position'] ?? __('Deputy Dean (Academic)') }}</span>
        @elseif(!empty($x['signatory']))
          <strong>{{ $x['signatory'] }}</strong><br>
          <span style="font-size:8.5pt;color:#475569">{{ $x['signatory_position'] ?? __('Deputy Dean (Academic)') }}</span>
        @else
          <span style="color:#64748b">–</span>
        @endif
      </td>
      <td style="border:1px solid #8d8d8d;padding:5px 7px">
        @if($s2Signed || !empty($x['signatory']))
          <span class="tag ok">{{ __('Confirmed') }}</span>
        @else
          <span class="tag warn">{{ __('Pending') }}</span>
        @endif
      </td>
      <td style="border:1px solid #8d8d8d;padding:5px 7px">{{ $s2Signed ? \Carbon\Carbon::parse($s2['signed_at'])->format('d/m/Y') : (!empty($x['signatory']) ? $issued : '–') }}</td>
      <td style="border:1px solid #8d8d8d;padding:5px 7px">{{ !empty($s2['remarks']) ? $s2['remarks'] : (!empty($x['signatory']) ? __('Completion confirmed') : '–') }}</td>
    </tr>
    @php($s3 = $signoffs['credential_custodian'] ?? null)
    @php($s3Signed = !empty($s3['signed_at']))
    <tr>
      <td style="border:1px solid #8d8d8d;padding:5px 7px"><strong>{{ __('Credential Secretariat') }}</strong><br><span style="font-size:8pt;color:#475569">({{ __('Records Custodian') }})</span></td>
      <td style="border:1px solid #8d8d8d;padding:5px 7px">
        @if($s3Signed)
          <strong>{{ $s3['name'] ?? '–' }}</strong><br>
          <span style="font-size:8.5pt;color:#475569">{{ $s3['position'] ?? __('Credential Officer') }}</span>
        @elseif(!empty($c->jwt))
          <strong>{{ __('UTeM Automated Credential Issuer') }}</strong><br>
          <span style="font-size:8.5pt;color:#475569">{{ __('Ed25519 Signing Service') }}</span>
        @else
          <span style="color:#64748b">–</span>
        @endif
      </td>
      <td style="border:1px solid #8d8d8d;padding:5px 7px">
        @if($s3Signed)
          <span class="tag ok">{{ __('Confirmed') }}</span>
        @elseif(!empty($c->jwt))
          <span class="tag info">{{ __('System sealed') }}</span>
        @else
          <span class="tag warn">{{ __('Pending') }}</span>
        @endif
      </td>
      <td style="border:1px solid #8d8d8d;padding:5px 7px">{{ $s3Signed ? \Carbon\Carbon::parse($s3['signed_at'])->format('d/m/Y') : (!empty($c->jwt) ? $issued : '–') }}</td>
      <td style="border:1px solid #8d8d8d;padding:5px 7px">{{ !empty($s3['remarks']) ? $s3['remarks'] : (!empty($c->jwt) ? __('Cryptographically signed and issued') : '–') }}</td>
    </tr>
  </tbody>
</table>

<div class="nota-box" style="border:1.5px solid #0052ff;background:#edf4ff;padding:10px 14px;margin-top:14px;margin-bottom:20px;font-size:9.5pt;line-height:1.45">
  <b style="color:#0043ce;text-transform:uppercase;letter-spacing:0.5px">{{ __('Important Notice:') }}</b><br>
  {{ __('A Digital Badge, Certificate/Digital Credential, Internal Learning Achievement Record, Academic Credit Record (ACR), and Academic Bank of Credit (ABC) serve distinct functions and must not be conflated. Credential issuance does not guarantee automatic credit transfer; credit transfer remains subject to receiving programme evaluation and approval.') }}
</div>

<div style="page-break-before:always;margin-top:24px;padding-top:16px;border-top:1px dashed var(--border)">
  <h2 style="font-size:13pt;margin:0 0 8px">{{ __("Credential JSON") }}</h2>
  <div class="small muted" style="margin-bottom:8px">{{ __('W3C Verifiable Credential 2.0 / Open Badges 3.0 document representation:') }}</div>
  <pre class="mono" style="border:1px solid var(--border);padding:10px;font-size:7.5pt;line-height:1.3;background:#fafafa;white-space:pre-wrap;word-break:break-all">{{ json_encode($vc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
</div>

@endsection
