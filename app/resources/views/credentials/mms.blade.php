@extends('layouts.print')
@php
  $lang = request()->query('doc_lang', app()->getLocale());
  $isMs = str_starts_with((string) $lang, 'ms');
  $isStandAlone = in_array($category ?? 'umc', ['samc', 'mce'], true);
  $isNonCredit = ($category ?? '') === 'mce' || (float) ($credits ?? 0) <= 0;
  $na = $isMs ? 'Tidak berkenaan (MC Berdiri Sendiri / Bukan Kredit)' : 'N/A (Stand-alone / Non-credit)';
@endphp
@section('title', $isMs ? 'Penyata Micro-Credential Malaysia (MMS)' : 'Malaysian Micro-Credential Statement (MMS)')
@section('doc_title', $isMs ? 'PENYATA MICRO-CREDENTIAL MALAYSIA (MMS)' : 'MALAYSIAN MICRO-CREDENTIAL STATEMENT (MMS)')
@section('doc_bm', 'PENYATA MICRO-CREDENTIAL MALAYSIA (MMS)')
@section('doc_ref', $c->number)
@section('doc_file', 'mms-'.$c->number.'.pdf')
@section('content')
<div style="border:1.5px solid #090a0f;padding:18px 20px;background:#ffffff">
  <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;border-bottom:2px solid #090a0f;padding-bottom:12px;margin-bottom:14px">
    <div>
      <div style="font-size:9pt;font-weight:700;letter-spacing:0.6px;color:#0b1a3d;text-transform:uppercase">
        Universiti Teknikal Malaysia Melaka (UTeM)
      </div>
      <h1 style="font-size:14pt;font-weight:700;margin:4px 0 2px;color:#090a0f">
        {{ $isMs ? 'PENYATA MICRO-CREDENTIAL MALAYSIA' : 'MALAYSIAN MICRO-CREDENTIAL STATEMENT' }}
      </h1>
      <div style="font-size:9pt;color:#475569">
        {{ $isMs ? 'No. Siri' : 'Serial No' }}: <strong style="color:#090a0f;font-family:monospace">{{ $c->number }}</strong>
        @if(($c->status ?? 'active') === 'revoked')
          &middot; <span style="color:#a2191f;font-weight:700">{{ $isMs ? 'DIBATALKAN' : 'REVOKED' }}</span>
        @elseif(($c->status ?? 'active') === 'replaced')
          &middot; <span style="color:#735700;font-weight:700">{{ $isMs ? 'DIGANTI' : 'SUPERSEDED' }}</span>
        @endif
      </div>
    </div>
    <div style="text-align:right;flex-shrink:0">
      {!! $qr !!}
      <div style="font-size:7.5pt;color:#475569;margin-top:2px">{{ $c->public_code }}</div>
    </div>
  </div>

  <table style="width:100%;border-collapse:collapse;font-size:9.5pt">
    <tbody>
      <tr>
        <th style="width:34%;text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'Nama' : 'Name' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1">{{ $learnerName }}</td>
      </tr>
      <tr>
        <th style="text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'No. Kad Pengenalan / Matrik' : 'NRIC / Matric No.' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1">{{ $learnerId }}</td>
      </tr>
      <tr>
        <th style="text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'Nama Kursus' : 'Name of Course' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1"><strong>{{ $courseName }}</strong></td>
      </tr>
      <tr>
        <th style="text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'Program (Asal Kursus)' : 'Programme (Course Origin)' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1">{{ $isStandAlone ? $na : ($programmeOrigin ?: $na) }}</td>
      </tr>
      <tr>
        <th style="text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'Pemindahan / Penganugerahan Kredit' : 'Credit transfer/award' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1">{{ $isNonCredit ? $na : ($creditTransferTarget ?: $na) }}</td>
      </tr>
      <tr>
        <th style="text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'Nama dan Status Institusi Penganugerah' : 'Name and status of awarding institution' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1">
          {{ $isMs
            ? 'Universiti Teknikal Malaysia Melaka (UTeM) — Universiti Awam di bawah Akta Universiti dan Kolej Universiti 1971 dengan kuasa menganugerahkan kelayakan di bawah MQF'
            : 'Universiti Teknikal Malaysia Melaka (UTeM) — Public University under the Universities and University Colleges Act 1971 with powers to award qualifications under the MQF' }}
        </td>
      </tr>
      <tr>
        <th style="text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'Bahasa Pengantar / Peperiksaan' : 'Language of instruction/ examination' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1">{{ $instructionLanguage }}</td>
      </tr>
      <tr>
        <th style="text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'Penyampaian' : 'Delivery' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1">{{ $deliveryMode }}</td>
      </tr>
      <tr>
        <th style="text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'Mod Pengajian' : 'Mode of study' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1">{{ $studyMode }}</td>
      </tr>
      <tr>
        <th style="text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'Tahap Kursus' : 'Level of the course' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1">{{ $isNonCredit ? $na : ($courseLevel ?: $na) }}</td>
      </tr>
      <tr>
        <th style="text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'Jam Kredit / Setara' : 'Credit hours /equivalent' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1">{{ $isNonCredit ? $na : (mcms_num($credits).' '.($isMs ? 'kredit' : 'credits')) }}</td>
      </tr>
      <tr>
        <th style="text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'Masa Pembelajaran Pelajar (SLT)' : 'Student learning time' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1">{{ $slt }} SLT</td>
      </tr>
      <tr>
        <th style="text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'Tempoh' : 'Duration' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1">{{ $duration }}</td>
      </tr>
      <tr>
        <th style="text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'Syarat Kemasukan' : 'Enrollment Requirements' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1">{{ $enrolmentReq }}</td>
      </tr>
      <tr>
        <th style="text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'Hasil Pembelajaran Kursus' : 'Course Learning Outcomes' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1">
          @if(count($outcomes))
            <ol style="margin:0;padding-left:18px">
              @foreach($outcomes as $lo)
                <li style="margin-bottom:3px">{{ $lo }}</li>
              @endforeach
            </ol>
          @else
            -
          @endif
        </td>
      </tr>
      <tr>
        <th style="text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'Pentaksiran' : 'Assessment' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1">
          @if(count($assessments))
            <ul style="margin:0;padding-left:18px">
              @foreach($assessments as $ass)
                <li>{{ $ass }}</li>
              @endforeach
            </ul>
          @else
            -
          @endif
        </td>
      </tr>
      <tr>
        <th style="text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'Sistem Gred & Penggredan' : 'Grade System & Grading System' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1">{{ $gradeDisplay }}</td>
      </tr>
      <tr>
        <th style="text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'Jaminan Kualiti' : 'Quality Assurance' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1">{{ $qaText }}</td>
      </tr>
      <tr>
        <th style="text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'Tarikh Cop / Mohor Rasmi Penganugerahan' : 'Date of official stamp/seal of award' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1">{{ $awardDate }}</td>
      </tr>
      <tr>
        <th style="text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'Tandatangan' : 'Signature' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1">{{ $signatory }}</td>
      </tr>
      <tr>
        <th style="text-align:left;padding:6px 10px;background:#f2f4f8;border:1px solid #cbd5e1;vertical-align:top">{{ $isMs ? 'Maklumat Hubungan untuk Pengesahan' : 'Contact information for verification' }}</th>
        <td style="padding:6px 10px;border:1px solid #cbd5e1">{{ $verifyContact }} &middot; {{ $url }}</td>
      </tr>
    </tbody>
  </table>

  <div style="margin-top:10px;font-size:8pt;color:#475569">
    {{ $isMs
      ? 'Nota: Micro-credential berdiri sendiri atau bukan kredit mungkin tidak mempunyai maklumat bagi semua medan bertanda Tidak Berkenaan.'
      : 'Note: Stand-alone or non-credit micro-credentials may not have information for all fields marked N/A.' }}
  </div>
</div>
@endsection
