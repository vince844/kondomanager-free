{{--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
--}}
@extends('pdf.base')
{{-- I titoli e i loro filetti hanno il colore della carta dello studio; senza un colore, quello di sempre. --}}
@php
    $coloreTitoli = \App\Services\PDF\Carta::coloreDi($carta ?? null, '#1e3a5f');
    // Un esercizio chiuso in testa (solo la stampa della pagina lo passa): il saldo è quello della sua fine, e non si chiede di versarlo.
    $chiuso = $fasciaChiuso ?? null;
    $titoloSaldo = $chiuso ? 'Saldo al ' . $chiuso['fine'] : 'Saldo finale';
    $aDebito = $chiuso ? 'A DEBITO' : 'DA VERSARE';
@endphp

@section('title', 'Estratto Conto – ' . $anagrafica->nome)

@section('content')

{{-- INTESTAZIONE DOCUMENTO --}}
<div style="margin-bottom: 12px; border-bottom: 2px solid {{ $coloreTitoli }}; padding-bottom: 12px; padding-top: 5px;">
    <h2 style="margin: 0; padding: 0; font-size: 13pt; color: {{ $coloreTitoli }}; letter-spacing: 0.5px;">
        ESTRATTO CONTO — {{ strtoupper($anagrafica->nome) }}
    </h2>
    <div style="font-size: 8.5pt; color: #444; margin-top: 3px;">
        {{-- La stampa della pagina dice quali esercizi; quella di un esercizio solo (il fascicolo per il legale) il suo nome e le sue date, come sempre. --}}
        @isset($blocchi)
        {{ count($blocchi) > 1 ? 'Esercizi' : 'Esercizio' }}: <strong>{{ $titoloEsercizi }}</strong>
        @else
        Esercizio: <strong>{{ $esercizio->nome }}</strong>
        &nbsp;|&nbsp;
        (dal {{ $esercizio->data_inizio->format('d/m/Y') }} al {{ $esercizio->data_fine->format('d/m/Y') }})
        @endisset
        &nbsp;|&nbsp;
        Stampato il <strong>{{ \App\Helpers\DateHelper::adessoUtente()->format('d/m/Y H:i') }}</strong>
    </div>
</div>

{{-- L'ESERCIZIO CHIUSO: com'era alla sua fine, e la cifra di oggi --}}
@if($chiuso)
<div style="margin-bottom: 10px; font-size: 8.5pt; color: #2d3748;">
    Il {{ $chiuso['anno'] }} com'era il {{ $chiuso['fine'] }}.@if($chiuso['di_oggi']) <strong>{{ $chiuso['frase_oggi'] }}</strong>@endif
</div>
@endif

{{-- SCHEDA ANAGRAFICA --}}
<table style="width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 8.5pt;">
    <tr>
        <td style="width: 60%; vertical-align: top; padding: 6px 8px; background: #f5f8fc; border: 1px solid #d1dbe8; border-radius: 3px;">
            <div style="font-size: 7pt; font-weight: bold; text-transform: uppercase; color: #888; letter-spacing: 0.5px; margin-bottom: 3px;">Anagrafica</div>
            <div style="font-size: 11pt; font-weight: bold; color: #1e3a5f;">{{ $anagrafica->nome }}</div>
            @if($anagrafica->codice_fiscale)
                <div style="font-size: 7.5pt; color: #666; margin-top: 2px;">CF: {{ $anagrafica->codice_fiscale }}</div>
            @endif
            @if($anagrafica->email)
                <div style="font-size: 7.5pt; color: #555; margin-top: 1px;">✉ {{ $anagrafica->email }}</div>
            @endif
        </td>
        <td style="width: 40%; vertical-align: top; padding: 6px 8px; background: #f5f8fc; border: 1px solid #d1dbe8; border-left: none;">
            <div style="font-size: 7pt; font-weight: bold; text-transform: uppercase; color: #888; letter-spacing: 0.5px; margin-bottom: 3px;">Unità Immobiliari</div>
            @foreach($anagrafica->immobili as $imm)
                <div style="font-size: 8pt; color: #333; margin-bottom: 1px;">
                    {{-- `etichetta` e non «Int. {interno}»: con l'interno facoltativo questa riga stampava
                         «Int. » e nient'altro su un documento consegnato al condòmino. L'accessore ripiega
                         sul nome dell'unità, che è obbligatorio. Reperto «alta» della revisione della .58. --}}
                    {{ $imm->etichetta }}{{ $imm->piano ? ' — P. ' . $imm->piano : '' }}
                    <span style="color: #888; font-size: 7pt;">({{ $imm->pivot->tipologia ?? '' }} · {{ $imm->pivot->quota ?? '' }}%)</span>
                </div>
            @endforeach
        </td>
    </tr>
</table>

{{-- RIEPILOGO SALDI (4 card) --}}
<table style="width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 8pt;">
    <tr>
        {{-- Saldo iniziale --}}
        <td style="width: 25%; padding: 6px 8px; border: 1px solid #d1dbe8; border-radius: 3px; background: #f9fafb;">
            <div style="font-size: 6.5pt; font-weight: bold; text-transform: uppercase; color: #999; letter-spacing: 0.5px; margin-bottom: 2px;">Saldo iniziale</div>
            <div style="font-size: 10pt; font-weight: bold; color: {{ $saldoInizialeCents > 0 ? '#c53030' : ($saldoInizialeCents < 0 ? '#276749' : '#4a5568') }};">
                {{ $stats['saldo_iniziale'] }}
            </div>
            <div style="font-size: 6pt; font-weight: bold; text-transform: uppercase; margin-top: 1px; color: {{ $saldoInizialeCents > 0 ? '#c53030' : ($saldoInizialeCents < 0 ? '#276749' : '#718096') }};">
                {{ $saldoInizialeCents > 0 ? 'A DEBITO' : ($saldoInizialeCents < 0 ? 'A CREDITO' : 'PAREGGIO') }}
            </div>
            {{-- Gli esercizi prima di quelli stampati stanno nel saldo iniziale: quanto. --}}
            @if(!empty($stats['saldo_iniziale_precedenti']))
            <div style="font-size: 6.5pt; margin-top: 2px; color: #4a5568;">{{ $stats['saldo_iniziale_precedenti'] }}</div>
            @endif
        </td>
        <td style="width: 3px;"></td>
        {{-- Totale addebiti --}}
        <td style="width: 25%; padding: 6px 8px; border: 1px solid #d1dbe8; border-radius: 3px; background: #f9fafb;">
            <div style="font-size: 6.5pt; font-weight: bold; text-transform: uppercase; color: #999; letter-spacing: 0.5px; margin-bottom: 2px;">Totale addebiti</div>
            <div style="font-size: 10pt; font-weight: bold; color: #1a202c;">{{ $stats['totale_addebiti'] }}</div>
            <div style="font-size: 6pt; text-transform: uppercase; margin-top: 1px; color: #aaa;">{{ $stats['addebiti_frase'] ?? 'Rate emesse e addebiti' }}</div>
        </td>
        <td style="width: 3px;"></td>
        {{-- Totale versato --}}
        <td style="width: 25%; padding: 6px 8px; border: 1px solid #d1dbe8; border-radius: 3px; background: #f9fafb;">
            <div style="font-size: 6.5pt; font-weight: bold; text-transform: uppercase; color: #999; letter-spacing: 0.5px; margin-bottom: 2px;">Totale versato</div>
            <div style="font-size: 10pt; font-weight: bold; color: #276749;">{{ $stats['totale_versamenti'] }}</div>
            <div style="font-size: 6pt; text-transform: uppercase; margin-top: 1px; color: #aaa;">{{ $stats['versato_frase'] ?? 'Incassi registrati' }}</div>
        </td>
        <td style="width: 3px;"></td>
        {{-- Saldo finale --}}
        @php $saldoRaw = $stats['saldo_raw']; @endphp
        <td style="width: 25%; padding: 6px 8px; border: 1px solid {{ $saldoRaw > 0 ? '#fc8181' : ($saldoRaw < 0 ? '#68d391' : '#d1dbe8') }}; border-radius: 3px; background: {{ $saldoRaw > 0 ? '#fff5f5' : ($saldoRaw < 0 ? '#f0fff4' : '#f9fafb') }};">
            <div style="font-size: 6.5pt; font-weight: bold; text-transform: uppercase; color: {{ $saldoRaw > 0 ? '#c53030' : ($saldoRaw < 0 ? '#276749' : '#999') }}; letter-spacing: 0.5px; margin-bottom: 2px;">{{ $titoloSaldo }}</div>
            <div style="font-size: 11pt; font-weight: bold; color: {{ $saldoRaw > 0 ? '#c53030' : ($saldoRaw < 0 ? '#276749' : '#4a5568') }};">
                {{ $stats['saldo_finale'] }}
            </div>
            <div style="font-size: 6pt; font-weight: bold; text-transform: uppercase; margin-top: 1px; color: {{ $saldoRaw > 0 ? '#c53030' : ($saldoRaw < 0 ? '#276749' : '#718096') }};">
                {{ $saldoRaw > 0 ? $aDebito : ($saldoRaw < 0 ? 'A CREDITO' : 'PAREGGIO') }}
            </div>
            {{-- Il versato su una rata ancora in bozza: il saldo lo conta, la rata no, finché non è emessa. --}}
            @if(!empty($stats['versato_su_bozze_frase']) && empty($fasciaChiuso))
            <div style="font-size: 6.5pt; margin-top: 2px; color: #4a5568;">{{ $stats['versato_su_bozze_frase'] }}</div>
            @endif
        </td>
    </tr>
</table>

{{-- CREDITO DISPONIBILE (B2, S6): è denaro del condòmino, e questo è il documento che gli si consegna --}}
{{-- Un esercizio passato in testa si stampa com'era alla sua fine: il credito di oggi non è suo. --}}
@if(($stats['credito_disponibile_raw'] ?? 0) > 0 && ($creditoDiOggi ?? true) && empty($fasciaChiuso))
<table style="width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 8pt;">
    <tr>
        <td style="padding: 6px 8px; border: 1px solid #90cdf4; border-radius: 3px; background: #ebf8ff;">
            <span style="font-size: 6.5pt; font-weight: bold; text-transform: uppercase; color: #2b6cb0; letter-spacing: 0.5px;">Credito disponibile</span>
            &nbsp;&nbsp;<span style="font-size: 10pt; font-weight: bold; color: #2b6cb0;">{{ $stats['credito_disponibile'] }}</span>
            <span style="font-size: 7pt; color: #4a5568;">
                &nbsp;— compensabile sulle prossime rate o rimborsabile{{ !empty($stats['compensabile_frase']) ? '. ' . $stats['compensabile_frase'] : '.' }}
                @if(!empty($stats['credito_conguaglio']) && ($stats['credito_conguaglio_dei_passaggi'] ?? true))
                    Compreso il conguaglio del passaggio di proprietà: {{ $stats['credito_conguaglio'] }}{{ empty($stats['credito_conguaglio_non_emesse']) ? '' : ', meno ' . $stats['credito_conguaglio_non_emesse'] . ' di rate non ancora emesse' }}.
                @elseif(!empty($stats['credito_conguaglio']))
                    Compresi i saldi non ancora in un piano rate: {{ $stats['credito_conguaglio'] }}{{ empty($stats['credito_conguaglio_non_emesse']) ? '' : ', meno ' . $stats['credito_conguaglio_non_emesse'] . ' di rate non ancora emesse' }}.
                @endif
            </span>
        </td>
    </tr>
</table>
@endif
{{-- Il credito e il debito per gestione, quando sono su gestioni diverse: il credito di una gestione copre da sé solo le rate della sua. --}}
@if(count($stats['credito_per_gestione'] ?? []) > 1)
<table style="width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 9pt;">
    <tr>
        <td style="padding: 6px 8px; border: 1px solid #e2e8f0; background: #f8fafc; color: #2d3748;">
            <b>Per gestione</b>
            @foreach($stats['credito_per_gestione'] as $g)
                <br>{{ $g['gestione_nome'] }}: {{ $g['frase'] }}
            @endforeach
            <br><span style="color: #4a5568;">Il credito di una gestione copre le rate della stessa gestione.</span>
        </td>
    </tr>
</table>
@endif

{{-- CHI RISPONDE IN SOLIDO (B2, S7): la nota dell'art. 63 co. 4, calcolata dai passaggi registrati — non una quota --}}
@foreach(($solidarieta ?? []) as $nota)
<table style="width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 7.5pt;">
    <tr>
        <td style="padding: 6px 8px; border: 1px solid #fbd38d; border-radius: 3px; background: #fffaf0; color: #7b341e;">
            <span style="font-size: 6.5pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5px;">Chi risponde in solido · {{ $nota['immobile'] }}</span><br>
            {{ $nota['testo'] }}
        </td>
    </tr>
</table>
@endforeach

{{-- VERSAMENTI PER CONTO DI ALTRI (Coda 167, beta.40): sono nel conto di chi doveva o ha l'acconto, non nel saldo di questa persona --}}
@if(!empty($versamentiPerAltri))
<table style="width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 7.5pt;">
    <tr>
        <td style="padding: 6px 8px; border: 1px solid #90cdf4; border-radius: 3px; background: #ebf8ff; color: #2a4365;">
            <span style="font-size: 6.5pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5px;">Versamenti per conto di altri</span><br>
            Rate e acconti di altre persone versati da {{ $anagrafica->nome }}: sono nel conto di quelle persone e non cambiano il saldo dei movimenti qui sotto.
            @foreach($versamentiPerAltri as $v)
                <br>Versato il {{ $v['data'] }}: {{ $v['importo_formattato'] }} per conto di {{ $v['per_conto_di'] }}@if($v['protocollo']) (prot. {{ $v['protocollo'] }})@endif @if($v['stornato'])<strong>— stornato</strong>@endif
            @endforeach
        </td>
    </tr>
</table>
@endif

{{-- TITOLO SEZIONE MOVIMENTI --}}
<div style="font-size: 8pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5px; color: #1e3a5f; border-bottom: 1px solid #cbd5e0; padding-bottom: 3px; margin-bottom: 5px; display: flex; justify-content: space-between;">
    Movimenti contabili
    <span style="font-weight: normal; text-transform: none; color: #888; font-size: 7.5pt;">{{ isset($blocchi) ? (count($blocchi) > 1 ? 'Esercizi ' : 'Esercizio ') . $titoloEsercizi : $esercizio->nome }}</span>
</div>

{{-- TABELLA MOVIMENTI --}}
<table style="width: 100%; border-collapse: collapse; font-size: 7.5pt;">
    <thead>
        <tr style="background: #eef2f8;">
            <th style="padding: 4px 5px; font-size: 6.5pt; font-weight: bold; text-transform: uppercase; color: #555; border-bottom: 1.5px solid #b8c5d6; white-space: nowrap; text-align: left; width: 70px;">Data</th>
            <th style="padding: 4px 5px; font-size: 6.5pt; font-weight: bold; text-transform: uppercase; color: #555; border-bottom: 1.5px solid #b8c5d6; text-align: left; width: 90px;">Protocollo</th>
            <th style="padding: 4px 5px; font-size: 6.5pt; font-weight: bold; text-transform: uppercase; color: #555; border-bottom: 1.5px solid #b8c5d6; text-align: left;">Descrizione</th>
            <th style="padding: 4px 5px; font-size: 6.5pt; font-weight: bold; text-transform: uppercase; color: #555; border-bottom: 1.5px solid #b8c5d6; text-align: right; width: 80px;">Addebiti<br><span style="font-weight: normal; font-size: 5.5pt; text-transform: none;">(Dare)</span></th>
            <th style="padding: 4px 5px; font-size: 6.5pt; font-weight: bold; text-transform: uppercase; color: #555; border-bottom: 1.5px solid #b8c5d6; text-align: right; width: 80px;">Pagamenti<br><span style="font-weight: normal; font-size: 5.5pt; text-transform: none;">(Avere)</span></th>
            <th style="padding: 4px 5px; font-size: 6.5pt; font-weight: bold; text-transform: uppercase; color: #555; border-bottom: 1.5px solid #b8c5d6; text-align: right; width: 85px; background: #e8eef7;">Saldo</th>
        </tr>
    </thead>
    <tbody>
        {{-- La sequenza delle righe. La stampa della pagina: per ogni esercizio, dal più recente, il titolo, il saldo iniziale, i movimenti in ordine di
             data, il saldo di chiusura, e la differenza con l'esercizio sotto quando c'è. Quella di un esercizio solo (il fascicolo): il saldo iniziale e
             i movimenti, come sempre. --}}
        @php
            $sequenza = [];
            if (isset($blocchi)) {
                foreach ($blocchi as $blocco) {
                    $sequenza[] = ['k' => 'gruppo', 'testo' => $blocco['esercizio']['nome'] . ' · ' . $blocco['esercizio']['stato']];
                    $prec = $blocco['precedente'];
                    $sequenza[] = ['k' => 'apertura', 'data' => $blocco['esercizio']['inizio'], 'testo' => 'Saldo iniziale', 'cents' => $blocco['apertura_raw'], 'importo' => $blocco['apertura'],
                        'sotto' => $prec === null ? null : ('Riportato dall\'esercizio ' . $prec['anno'] . ($prec['mostrato'] ? ', qui sotto' : ''))];
                    foreach ($blocco['righe'] as $r) {
                        $sequenza[] = ['k' => 'riga', 'riga' => $r];
                    }
                    if (count($blocco['righe']) === 0) {
                        $sequenza[] = ['k' => 'vuoto'];
                    }
                    $sequenza[] = ['k' => 'chiusura', 'testo' => $blocco['etichetta_chiusura'], 'cents' => $blocco['chiusura_raw'], 'importo' => $blocco['chiusura']];
                    if ($blocco['differenza'] !== null) {
                        $sequenza[] = ['k' => 'differenza', 'testo' => $blocco['differenza']['frase']];
                    }
                }
            } else {
                $sequenza[] = ['k' => 'apertura', 'data' => $esercizio->data_inizio->format('d/m/Y'), 'testo' => 'Saldo iniziale esercizio', 'cents' => $saldoInizialeCents,
                    'importo' => $stats['saldo_iniziale'], 'sotto' => null];
                foreach ($timeline as $r) {
                    $sequenza[] = ['k' => 'riga', 'riga' => $r];
                }
            }
            $numeroRiga = 0;
        @endphp
        @foreach($sequenza as $voce)
        @if($voce['k'] === 'gruppo')
        <tr style="background: #eef2f8;">
            <td colspan="6" style="padding: 4px 5px; font-weight: bold; color: #1e3a5f; border-top: 1px solid #b8c5d6;">{{ $voce['testo'] }}</td>
        </tr>
        @elseif($voce['k'] === 'apertura')
        {{-- Riga Saldo Iniziale --}}
        <tr style="background: #fffbeb; border-bottom: 0.3px solid #e2e8f0;">
            <td style="padding: 4px 5px; color: #666; white-space: nowrap;">{{ $voce['data'] }}</td>
            <td style="padding: 4px 5px; font-size: 6.5pt; color: #aaa;">—</td>
            <td style="padding: 4px 5px; font-weight: 600; color: #1e3a5f;">{{ $voce['testo'] }}@if($voce['sotto'] !== null)<div style="font-size: 6.5pt; font-weight: normal; color: #666; margin-top: 1px;">{{ $voce['sotto'] }}</div>@endif</td>
            <td style="padding: 4px 5px; text-align: right; color: #ccc;">—</td>
            <td style="padding: 4px 5px; text-align: right; color: #ccc;">—</td>
            <td style="padding: 4px 5px; text-align: right; font-weight: bold; background: #f5f7fa; color: {{ $voce['cents'] > 0 ? '#c53030' : ($voce['cents'] < 0 ? '#276749' : '#718096') }};">
                {{ $voce['importo'] }}
            </td>
        </tr>
        @elseif($voce['k'] === 'vuoto')
        <tr>
            <td colspan="6" style="padding: 10px; text-align: center; color: #aaa; font-style: italic;">Nessun movimento registrato per questo esercizio.</td>
        </tr>
        @elseif($voce['k'] === 'chiusura')
        <tr style="border-bottom: 0.3px solid #cbd5e0;">
            <td colspan="5" style="padding: 4px 5px; text-align: right; font-weight: 600; color: #1e3a5f;">{{ $voce['testo'] }}</td>
            <td style="padding: 4px 5px; text-align: right; font-weight: bold; background: #f5f7fa; white-space: nowrap; color: {{ $voce['cents'] > 0 ? '#c53030' : ($voce['cents'] < 0 ? '#276749' : '#718096') }};">{{ $voce['importo'] }}</td>
        </tr>
        @elseif($voce['k'] === 'differenza')
        <tr>
            <td colspan="6" style="padding: 4px 5px; font-size: 7pt; color: #7b341e; background: #fffaf0;">{{ $voce['testo'] }}</td>
        </tr>
        @else
        @php $riga = $voce['riga']; $numeroRiga++; @endphp
        {{-- Righe Movimenti --}}
        <tr style="border-bottom: 0.3px solid #edf2f7; {{ $numeroRiga % 2 === 0 ? 'background: #fafbfc;' : '' }}">
            <td style="padding: 4px 5px; color: #444; white-space: nowrap; vertical-align: top;">{{ $riga['data'] }}</td>
            <td style="padding: 4px 5px; font-size: 6.5pt; color: #999; vertical-align: top;">{{ $riga['protocollo'] ?? '—' }}</td>
            <td style="padding: 4px 5px; vertical-align: top;">
                <div style="font-weight: 600; color: #1e3a5f;">
                    {{ $riga['descrizione'] }}
                    @if($riga['gestione'])
                        <span style="font-size: 6pt; background: #f1f5f9; color: #555; border-radius: 2px; padding: 0 3px; margin-left: 3px; font-weight: normal;">{{ $riga['gestione'] }}</span>
                    @endif
                </div>
                @if($riga['note'])
                    <div style="font-size: 6.5pt; color: #3182ce; font-style: italic; margin-top: 1px;">{{ $riga['note'] }}</div>
                @endif
                @foreach($riga['dettagli'] ?? [] as $det)
                    <div style="font-size: 6.5pt; color: #666; margin-top: 1px;">
                        • {{ $det['text'] }}
                        @if(!empty($det['status']))
                            @php
                                $statoStyles = [
                                    'pagata'             => 'background:#f0fff4;color:#276749;border:0.3px solid #9ae6b4;',
                                    'parzialmente_pagata'=> 'background:#fffaf0;color:#7b341e;border:0.3px solid #fbd38d;',
                                    'partial'            => 'background:#fffaf0;color:#7b341e;border:0.3px solid #fbd38d;',
                                    'da_pagare'          => 'background:#fff5f5;color:#9b2c2c;border:0.3px solid #feb2b2;',
                                    'pending'            => 'background:#fff5f5;color:#9b2c2c;border:0.3px solid #feb2b2;',
                                    'credito'            => 'background:#ebf8ff;color:#2b6cb0;border:0.3px solid #90cdf4;',
                                    'credito_puro'       => 'background:#ebf8ff;color:#2b6cb0;border:0.3px solid #90cdf4;',
                                    'stornata'           => 'background:#f7fafc;color:#718096;border:0.3px solid #cbd5e0;',
                                    'stornato'           => 'background:#f7fafc;color:#718096;border:0.3px solid #cbd5e0;',
                                    'riportata'          => 'background:#f7fafc;color:#718096;border:0.3px solid #cbd5e0;',
                                    'acconto'            => 'background:#fffaf0;color:#7b341e;border:0.3px solid #fbd38d;',
                                ];
                                $statoLabels = [
                                    'pagata'             => 'PAGATA',
                                    'parzialmente_pagata'=> 'PARZIALE',
                                    'partial'            => 'PARZIALE',
                                    'da_pagare'          => 'NON PAGATA',
                                    'pending'            => 'NON PAGATA',
                                    'credito'            => 'COMPENSATA',
                                    'credito_puro'       => 'CREDITO',
                                    'stornata'           => 'STORNATA',
                                    'stornato'           => 'STORNATA',
                                    'riportata'          => 'RIPORTATA',
                                    'acconto'            => 'ACCONTO',
                                ];
                                $stile = $statoStyles[$det['status']] ?? '';
                                $label = $statoLabels[$det['status']] ?? strtoupper($det['status']);
                            @endphp
                            @if($stile)
                                <span style="font-size: 5.5pt; font-weight: bold; padding: 0 2.5px; border-radius: 1.5px; {{ $stile }}">{{ $label }}</span>
                            @endif
                        @endif
                    </div>
                @endforeach
            </td>
            <td style="padding: 4px 5px; text-align: right; vertical-align: top; white-space: nowrap;">
                @if($riga['dare'] > 0)
                    <span style="color: #1a202c; font-weight: 600;">€ {{ number_format($riga['dare'] / 100, 2, ',', '.') }}</span>
                @else
                    <span style="color: #ccc;">—</span>
                @endif
            </td>
            <td style="padding: 4px 5px; text-align: right; vertical-align: top; white-space: nowrap;">
                @if($riga['avere'] > 0)
                    <span style="color: #276749; font-weight: bold;">€ {{ number_format($riga['avere'] / 100, 2, ',', '.') }}</span>
                @else
                    <span style="color: #ccc;">—</span>
                @endif
            </td>
            <td style="padding: 4px 5px; text-align: right; vertical-align: top; background: #f5f7fa; white-space: nowrap;">
                @php $saldoRiga = $riga['saldo']; @endphp
                <span style="font-weight: bold; color: {{ $saldoRiga > 0 ? '#c53030' : ($saldoRiga < 0 ? '#276749' : '#718096') }};">
                    € {{ number_format(abs($saldoRiga) / 100, 2, ',', '.') }}
                    {{ $saldoRiga > 0 ? '▲' : ($saldoRiga < 0 ? '▼' : '') }}
                </span>
            </td>
        </tr>
        @endif
        @endforeach

        @if(!isset($blocchi) && count($timeline) === 0)
        <tr>
            <td colspan="6" style="padding: 20px; text-align: center; color: #aaa; font-style: italic;">
                Nessun movimento registrato per questo esercizio.
            </td>
        </tr>
        @endif
    </tbody>
</table>

{{-- RIEPILOGO FINALE: celle larghe e senza a capo, così «€ 1.581,15» resta su una riga --}}
@php $saldoRaw = $stats['saldo_raw']; @endphp
<table style="width: 100%; border-collapse: collapse; margin-top: 6px; border-top: 2px solid #1e3a5f; font-size: 8pt;">
    <tr>
        <td style="padding: 6px 5px;"></td>
        <td style="width: 130px; padding: 6px 8px; text-align: right; vertical-align: bottom; white-space: nowrap;">
            <div style="font-size: 6pt; text-transform: uppercase; color: #888; font-weight: 600; letter-spacing: 0.5px;">Totale addebiti</div>
            <div style="font-size: 9pt; font-weight: bold; color: #1a202c;">{{ $stats['totale_addebiti'] }}</div>
        </td>
        <td style="width: 130px; padding: 6px 8px; text-align: right; vertical-align: bottom; white-space: nowrap;">
            <div style="font-size: 6pt; text-transform: uppercase; color: #888; font-weight: 600; letter-spacing: 0.5px;">Totale versato</div>
            <div style="font-size: 9pt; font-weight: bold; color: #276749;">{{ $stats['totale_versamenti'] }}</div>
        </td>
        <td style="width: 170px; padding: 6px 10px; text-align: right; vertical-align: bottom; white-space: nowrap; background: {{ $saldoRaw > 0 ? '#fff5f5' : ($saldoRaw < 0 ? '#f0fff4' : '#f5f8fc') }}; border: 1px solid {{ $saldoRaw > 0 ? '#fc8181' : ($saldoRaw < 0 ? '#68d391' : '#cbd5e0') }}; border-radius: 3px;">
            <div style="font-size: 6.5pt; text-transform: uppercase; color: #1e3a5f; font-weight: 800; letter-spacing: 0.5px;">{{ $titoloSaldo }}</div>
            <div style="font-size: 11pt; font-weight: bold; color: {{ $saldoRaw > 0 ? '#c53030' : ($saldoRaw < 0 ? '#276749' : '#4a5568') }};">{{ $stats['saldo_finale'] }}</div>
            <div style="font-size: 5.5pt; font-weight: bold; text-transform: uppercase; color: {{ $saldoRaw > 0 ? '#c53030' : ($saldoRaw < 0 ? '#276749' : '#718096') }};">
                {{ $saldoRaw > 0 ? $aDebito : ($saldoRaw < 0 ? 'A CREDITO' : 'PAREGGIO') }}
            </div>
        </td>
    </tr>
</table>

{{-- NOTE LEGALI --}}
<div style="margin-top: 12px; font-size: 6.5pt; color: #888; border-top: 0.5px solid #ccc; padding-top: 5px;">
    Documento redatto ai sensi dell'art. 63 disp. att. c.c. (riscossione dei contributi condominiali).
    Il mancato pagamento entro la scadenza indicata può comportare gli interessi di mora al tasso del condominio (artt. 1224 e 1282 c.c.).
</div>

@endsection
