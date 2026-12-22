{{--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
--}}
@extends('pdf.base')
{{-- I titoli e i loro filetti hanno il colore della carta dello studio; senza un colore, quello di sempre. --}}
@php
    $coloreTitoli = \App\Services\PDF\Carta::coloreDi($carta ?? null, '#1e3a5f');
    // «Solo quanto resta» (Coda 1126, decisione 1598): null per «Tutto il piano», la stampa di sempre.
    $quantoResta = $quantoResta ?? null;
@endphp

@section('title', 'Scadenziario Rate')

@section('content')

{{-- INTESTAZIONE DOCUMENTO. Il periodo è quello della gestione del piano, quando le sue date dicono quello dell'esercizio (Coda 193). --}}
@php $periodoGestione = \App\Support\PeriodoDellaGestioneInStampa::per($pianoRate->gestione, $esercizio); @endphp
<div style="margin-bottom: 14px; border-bottom: 2px solid {{ $coloreTitoli }}; padding-bottom: 8px;">
    <h2 style="margin: 0; padding: 0; font-size: 13pt; color: {{ $coloreTitoli }}; letter-spacing: 0.5px;">
        SCADENZIARIO RATE{{ $quantoResta ? ' — QUANTO RESTA DA PAGARE AL ' . $quantoResta['al'] : '' }}
        @if($modalita === 'anagrafica') — PER CONDÒMINO
        @elseif($modalita === 'immobile') — PER UNITÀ IMMOBILIARE E PER SOGGETTO
        @else — PER CONDÒMINO E PER UNITÀ IMMOBILIARE
        @endif
    </h2>
    <div style="font-size: 8.5pt; color: #444; margin-top: 3px;">
        Piano rate: <strong>{{ $pianoRate->nome }}</strong> &nbsp;|&nbsp;
        Esercizio: <strong>{{ $esercizio->nome }}</strong>
        @unless($periodoGestione)(dal {{ $esercizio->data_inizio->format('d/m/Y') }} al {{ $esercizio->data_fine->format('d/m/Y') }})@endunless
        &nbsp;|&nbsp;
        Stato: <strong>{{ ucfirst($pianoRate->stato->value ?? $pianoRate->stato) }}</strong>
        &nbsp;|&nbsp;
        N° rate: <strong>{{ $pianoRate->numero_rate }}</strong>
        @if($periodoGestione)<br>Gestione: <strong>{{ $periodoGestione['nome'] }}</strong> (dal {{ $periodoGestione['dal'] }} al {{ $periodoGestione['al'] }})@endif
    </div>
</div>

{{-- =========================================================== --}}
{{-- TABELLA PER ANAGRAFICA                                       --}}
{{-- =========================================================== --}}
@if($matriceAnagrafica !== null)
    @if($modalita === 'entrambi')
        <h3 style="font-size: 10pt; color: {{ $coloreTitoli }}; margin: 0 0 6px 0; border-left: 4px solid {{ $coloreTitoli }}; padding-left: 8px;">
            Prospetto per Condòmino
        </h3>
    @endif

    @if(empty($matriceAnagrafica))
        <p style="color: #888; font-style: italic; text-align: center; margin: 20px 0;">
            Nessuna quota registrata per questo piano rate.
        </p>
    @elseif($quantoResta)
        @include('pdf.gestionale._tabella_quanto_resta', ['forma' => $quantoResta['perCondomino'], 'colonne' => $quantoResta['colonne'], 'perSoggetto' => false, 'coloreTitoli' => $coloreTitoli])
    @else
        @include('pdf.gestionale._tabella_scadenziario', [
            'matrice'    => $matriceAnagrafica,
            'colonneRate'=> $colonneRate,
            'labelColonna' => 'Condòmino / Intestatario',
            'hasSottoEtichetta' => false,
        ])

        <div style="font-size: 7pt; color: #666; margin-top: 4px;">
            * Ogni condòmino può avere più unità immobiliari: l'importo mostrato è la somma di tutte le sue quote.
        </div>
    @endif
@endif

{{-- =========================================================== --}}
{{-- SEPARATORE TRA LE DUE SEZIONI (solo in modalità "entrambi") --}}
{{-- =========================================================== --}}
@if($modalita === 'entrambi' && $matriceAnagrafica !== null && $matriceImmobile !== null)
    <div style="page-break-after: always;"></div>

    {{-- Ripeto header del documento sulla seconda pagina --}}
    <div style="margin-bottom: 14px; border-bottom: 2px solid {{ $coloreTitoli }}; padding-bottom: 8px;">
        <h2 style="margin: 0; padding: 0; font-size: 13pt; color: {{ $coloreTitoli }}; letter-spacing: 0.5px;">
            SCADENZIARIO RATE{{ $quantoResta ? ' — QUANTO RESTA DA PAGARE AL ' . $quantoResta['al'] : '' }} — PER CONDÒMINO E PER UNITÀ IMMOBILIARE
        </h2>
        <div style="font-size: 8.5pt; color: #444; margin-top: 3px;">
            Piano rate: <strong>{{ $pianoRate->nome }}</strong> &nbsp;|&nbsp;
            Esercizio: <strong>{{ $esercizio->nome }}</strong>
        </div>
    </div>
@endif

{{-- =========================================================== --}}
{{-- TABELLA PER IMMOBILE                                         --}}
{{-- =========================================================== --}}
@if($matriceImmobile !== null)
    @if($modalita === 'entrambi')
        <h3 style="font-size: 10pt; color: {{ $coloreTitoli }}; margin: 0 0 6px 0; border-left: 4px solid {{ $coloreTitoli }}; padding-left: 8px;">
            Prospetto per Unità Immobiliare
        </h3>
    @endif

    @if(empty($matriceImmobile['righe']))
        <p style="color: #888; font-style: italic; text-align: center; margin: 20px 0;">
            Nessuna unità immobiliare trovata in questo piano rate.
        </p>
    @elseif($quantoResta)
        @include('pdf.gestionale._tabella_quanto_resta', ['forma' => $quantoResta['perUnita'], 'colonne' => $quantoResta['perUnita']['colonne'], 'perSoggetto' => true, 'coloreTitoli' => $coloreTitoli])
    @else
        @include('pdf.gestionale._tabella_scadenziario', [
            'matrice'    => $matriceImmobile['righe'],
            'colonneRate'=> $matriceImmobile['colonne'],
            'labelColonna' => 'Unità',
            'perSoggetto' => true,
            'conPiani'   => false,
        ])

        <div style="font-size: 7pt; color: #666; margin-top: 4px;">
            * Ogni unità immobiliare ha una riga per ogni soggetto, con il suo ruolo e la sua parte rata per rata.
        </div>
    @endif
@endif

{{-- NOTE DELIBERA --}}
@if($pianoRate->data_delibera_assemblea)
<div style="margin-top: 14px; padding: 6px 8px; background-color: #f5f8fc; border-left: 3px solid #1e3a5f; font-size: 7.5pt; color: #444;">
    Piano rate approvato con delibera assembleare del
    <strong>{{ $pianoRate->data_delibera_assemblea->format('d/m/Y') }}</strong>
    @if($pianoRate->numero_verbale)
        – Verbale n. <strong>{{ $pianoRate->numero_verbale }}</strong>
    @endif
</div>
@endif

{{-- NOTE LEGALI --}}
<div style="margin-top: 12px; font-size: 7pt; color: #666; border-top: 1px solid #ccc; padding-top: 6px;">
    Documento redatto ai sensi dell'art. 63 disp. att. c.c. (riscossione dei contributi condominiali).
    Il mancato pagamento entro la scadenza indicata può comportare gli interessi di mora al tasso del condominio (artt. 1224 e 1282 c.c.).
</div>

@endsection
