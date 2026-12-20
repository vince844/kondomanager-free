{{--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
--}}
{{-- La stampa di un elenco dello studio (condomini, anagrafiche, fornitori; decisione 1466): il titolo, il numero delle righe e i filtri usati, poi la
     tabella con le colonne scelte, il nome sempre e in grassetto. Le righe vanno a blocchi, come nel registro delle modifiche. I valori sempre con {{ }}. --}}
@extends('pdf.base')
@php
    $coloreTitoli = \App\Services\PDF\Carta::coloreDi($carta ?? null, '#1e3a5f');
@endphp

@section('title', $titolo)

@section('content')
<div style="margin-bottom: 10px; border-bottom: 2px solid {{ $coloreTitoli }}; padding-bottom: 6px;">
    <h2 style="margin: 0; padding: 0; font-size: 13pt; color: {{ $coloreTitoli }};">{{ $titolo }}</h2>
    <div style="font-size: 8.5pt; color: #444; margin-top: 3px;">
        {{ $quante }}@foreach($filtri as $nome => $valore) &nbsp;|&nbsp; {{ $nome }}: {{ $valore }}@endforeach
    </div>
</div>

<style>
    th.t { padding: 3px 4px; border-bottom: 1px solid #c0ccd8; text-align: left; }
    td.c { padding: 3px 4px; border-bottom: 1px solid #e3e8ef; vertical-align: top; }
</style>
@foreach($blocchi as $blocco)
@if(! $loop->first)<pagebreak />@endif
<table style="width: 100%; border-collapse: collapse; font-size: 8pt;">
    <thead>
        <tr style="background: #eef2f7; color: #1e3a5f;">
            @foreach($intestazioni as $colonna)
                <th class="t" style="width: {{ $colonna['larghezza'] }}%;">{{ $colonna['etichetta'] }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach($blocco as $riga)
            <tr>
                @foreach($riga as $valore)
                    <td class="c">@if($loop->first)<b>{{ $valore }}</b>@else{{ $valore }}@endif</td>
                @endforeach
            </tr>
        @endforeach
        @if($nessuna_riga)
            <tr><td colspan="{{ count($intestazioni) }}" style="padding: 10px; text-align: center; color: #777;">{{ $testo_nessuna_riga }}</td></tr>
        @endif
    </tbody>
</table>
@endforeach
@endsection
