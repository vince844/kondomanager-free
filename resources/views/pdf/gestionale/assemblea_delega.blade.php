{{--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
--}}
@extends('pdf.base')

{{--
  La delega per un'assemblea, da sola su una pagina (1.13.0-beta.5, tappa 15, decisione 1541). Due forme, dalla stessa istantanea dell'avviso della persona
  (`EmissioneDelleConvocazioni::avviso()`): **da firmare** («Scarica da firmare» del portale: chi delega è già scritto, il delegato, la data e la firma si
  scrivono a mano, con le righe del come si usa) e **firmata con l'accesso** (la delega data dal portale: il delegato, i punti e, al posto della firma, chi
  l'ha mandata, il giorno e l'ora; l'email dell'account no, decisione 1554 (1)). `$d` porta i testi; la vista non calcola niente.
--}}
@php
    $intestazione_propria = true;
    $piede_senza_data = true;
    $firma_stampe_absolute_path = null;
    $carta ??= app(\App\Services\PDF\CartaDiStampa::class)->perGruppo(\App\Services\PDF\GruppoCarta::RENDICONTO_E_ASSEMBLEA);
    $coloreTitoli = \App\Services\PDF\Carta::coloreDi($carta, '#1e3a5f');
    $condominioVia = trim((string) ($condominio->indirizzo ?? ''));
    $condominioCitta = trim(implode(' ', array_filter([$condominio->cap ?? null, $condominio->comune ?? null, filled($condominio->provincia ?? null) ? '(' . $condominio->provincia . ')' : null], 'filled')));
@endphp

@section('title', $d['titolo_del_file'])

@section('content')
    <table style="width: 100%; border-collapse: collapse; margin-bottom: 14px;">
        <tr>
            <td style="width: 60%; padding: 0; vertical-align: top;">
                <div style="font-size: 11pt; font-weight: bold; color: {{ $coloreTitoli }}; line-height: 1.25;">{{ $condominio->nome }}</div>
                <div style="font-size: 9pt; color: #333; margin-top: 2px; line-height: 1.45;">
                    @if($condominioVia !== ''){{ $condominioVia }}<br>@endif
                    @if($condominioCitta !== ''){{ $condominioCitta }}@endif
                </div>
            </td>
            <td style="padding: 0; vertical-align: top; text-align: right;">
                <div style="font-size: 11pt; font-weight: bold; color: #222; line-height: 1.3;">{{ $d['delegante'] }}</div>
                @if(filled($d['unita']))
                    <div style="font-size: 9pt; color: #333; margin-top: 2px; line-height: 1.4;">{{ $d['unita'] }}</div>
                @endif
            </td>
        </tr>
    </table>

    <div style="border-bottom: 2px solid {{ $coloreTitoli }}; padding-bottom: 6px; margin-bottom: 10px;">
        <h2 style="margin: 0; font-size: 14pt; color: {{ $coloreTitoli }}; letter-spacing: 0.5px;">{{ $d['titolo'] }}</h2>
        <div style="font-size: 9pt; color: #444; margin-top: 3px;">{{ $d['sottotitolo'] }}</div>
    </div>

    @if(!empty($d['come_si_usa']))
        <table style="width: 100%; border-collapse: collapse; margin-bottom: 10px;">
            <tr><td style="padding: 6px 8px; border: 1px solid #d1dbe8; background: #f9fafb; font-size: 9pt; line-height: 1.5;">
                @foreach($d['come_si_usa'] as $riga)
                    <div>{{ $riga }}</div>
                @endforeach
            </td></tr>
        </table>
    @endif

    <table style="width: 100%; border-collapse: collapse; font-size: 9.5pt; margin-bottom: 8px;">
        @foreach($d['sedute'] as $s)
            <tr>
                <td style="width: 34%; padding: 4px 6px; border-bottom: 1px solid #e3e8ef; font-weight: bold; color: {{ $coloreTitoli }};">{{ $s['nome'] }}</td>
                <td style="padding: 4px 6px; border-bottom: 1px solid #e3e8ef;">{{ $s['quando'] }}@if(filled($s['dove'] ?? null))<br><span style="color: #444;">{{ $s['dove'] }}</span>@endif</td>
            </tr>
        @endforeach
    </table>

    <div style="font-size: 10.5pt; font-weight: bold; color: {{ $coloreTitoli }}; margin: 10px 0 4px; letter-spacing: 0.3px;">{{ $d['titolo_ordine'] }}</div>
    <table style="width: 100%; border-collapse: collapse; font-size: 9.5pt; margin-bottom: 10px;">
        @foreach($d['punti'] as $p)
            <tr>
                <td style="width: 7mm; padding: 3px 4px 3px 0; vertical-align: top; font-weight: bold;">{{ $p['numero'] }}.</td>
                <td style="padding: 3px 0; vertical-align: top; line-height: 1.4;">{{ $p['testo'] }}</td>
            </tr>
        @endforeach
    </table>

    <div style="page-break-inside: avoid; margin-top: 8px; border: 1px solid #c9d3e0; padding: 10px 12px;">
        <div style="font-size: 11pt; font-weight: bold; color: {{ $coloreTitoli }}; text-align: center; margin-bottom: 6px; letter-spacing: 1px;">DELEGA</div>
        <div style="font-size: 10pt; line-height: 1.7;">{{ $d['testo'] }}</div>
        <div style="font-size: 10pt; line-height: 1.9; margin-top: 2px; @if($d['firmata']) font-weight: bold; @endif">{{ $d['delegato'] }}</div>
        <div style="font-size: 10pt; line-height: 1.6; margin-top: 2px;">{{ $d['poteri'] }}</div>
        @if(filled($d['quali_punti']))
            <div style="font-size: 10pt; line-height: 1.8; margin-top: 4px;">{{ $d['quali_punti'] }}</div>
        @endif
        @if($d['firmata'])
            <table style="width: 100%; border-collapse: collapse; margin-top: 12px;">
                <tr><td style="padding: 6px 8px; border: 1px solid #9fb3c8; background: #f4f7fb; font-size: 9pt; line-height: 1.5;">
                    @foreach($d['firmata'] as $riga)
                        <div>{{ $riga }}</div>
                    @endforeach
                </td></tr>
            </table>
        @else
            <table style="width: 100%; border-collapse: collapse; font-size: 10pt; margin-top: 18px;">
                <tr>
                    <td style="width: 50%; padding: 0;">Data ____________________</td>
                    <td style="width: 50%; padding: 0; text-align: right;">Firma ______________________________</td>
                </tr>
            </table>
        @endif
        <div style="font-size: 8pt; color: #555; margin-top: 10px;">{{ $d['avvertenza'] }}</div>
    </div>
@endsection
