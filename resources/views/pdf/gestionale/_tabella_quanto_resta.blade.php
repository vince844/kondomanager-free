{{--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
--}}
{{--
    La tabella di «Solo quanto resta» nello scadenziario delle rate (Coda 1126, decisione 1598), con la frase sopra e le due righe del piede. È a parte
    da `_tabella_scadenziario`, che è anche della ripartizione spese: «Tutto il piano» non cambia.

    Variabili:
    - $forma:        le righe, i totali e la frase in testa (`PianoRatePrintController::quantoResta`)
    - $colonne:      chiave della colonna => [nome, sotto]: sotto il nome la scadenza e «· emessa», o i saldi dell'anno prima per la rata 0
    - $perSoggetto:  la forma per unità, con i suoi soggetti; senza, una riga per condòmino
    - $coloreTitoli: il colore della carta dello studio
--}}
@php
    $cifra = fn (int $c) => \App\Services\Gestionale\QuantoRestaDaPagare::cifra($c);
    $totali = $forma['totali'];
    $rigaAlterna = false;
@endphp

<div style="margin: 0 0 8px 0; padding: 6px 8px; background-color: #f5f8fc; border-left: 3px solid {{ $coloreTitoli }}; font-size: 8pt; color: #333; line-height: 1.5;">
    <strong>{{ $forma['frase']['testa'] }}</strong> {{ $forma['frase']['corpo'] }}
</div>

<table style="width: 100%; border-collapse: collapse; font-size: 7.5pt;">
    <thead>
        <tr style="background-color: #dce6f1; color: #1e3a5f; text-align: center;">
            @if($perSoggetto)
                <th style="padding: 5px 6px; border: 1px solid #b0c4de; text-align: left; min-width: 110px;">Unità</th>
                <th style="padding: 5px 6px; border: 1px solid #b0c4de; text-align: left;">Soggetto</th>
                <th style="padding: 5px 4px; border: 1px solid #b0c4de; width: 28px; text-align: center;">Ruolo</th>
            @else
                <th style="padding: 5px 6px; border: 1px solid #b0c4de; text-align: left; min-width: 150px;">Condòmino / Intestatario</th>
            @endif
            @foreach($colonne as $datiRata)
                <th style="padding: 5px 4px; border: 1px solid #b0c4de; text-align: center;">
                    {{ $datiRata['nome'] }}<br>
                    <span style="font-weight: normal; font-size: 6.5pt;">{{ $datiRata['sotto'] }}</span>
                </th>
            @endforeach
            @if($perSoggetto)
                <th style="padding: 5px 4px; border: 1px solid #b0c4de; background-color: #c8d8ee; width: 110px; text-align: right;">Resta del soggetto</th>
                <th style="padding: 5px 4px; border: 1px solid #b0c4de; background-color: #c8d8ee; width: 70px; text-align: right;">Resta dell'unità</th>
            @else
                <th style="padding: 5px 4px; border: 1px solid #b0c4de; background-color: #c8d8ee; width: 130px; text-align: right;">Resta da pagare</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @if($perSoggetto)
            @foreach($forma['righe'] as $unita)
                @php
                    $rigaAlterna = !$rigaAlterna;
                    $nSoggetti = max(1, count($unita['soggetti']));
                @endphp
                @foreach($unita['soggetti'] as $iSoggetto => $riga)
                    <tr style="background-color: {{ $rigaAlterna ? '#f7f9fb' : '#ffffff' }};">
                        @if($iSoggetto === 0)
                            <td rowspan="{{ $nSoggetti }}" style="padding: 4px 6px; border: 1px solid #dce3ea; vertical-align: middle; font-weight: 600; color: #1e1e1e;">
                                {{ $unita['etichetta'] }}
                                @if(!empty($unita['dettaglio']))
                                    <br><span style="font-weight: normal; font-size: 6.5pt; color: #666;">{{ $unita['dettaglio'] }}</span>
                                @endif
                            </td>
                        @endif
                        <td style="padding: 4px 6px; border: 1px solid #dce3ea; color: #1e1e1e; vertical-align: top;">
                            {{ $riga['nome'] }}
                            @if($riga['sotto'])
                                <br><span style="font-size: 6.5pt; color: #666;">{{ $riga['sotto'] }}</span>
                            @endif
                        </td>
                        <td style="padding: 4px; text-align: center; border: 1px solid #dce3ea; color: #555; vertical-align: top;">{{ $riga['ruolo'] }}</td>
                        @include('pdf.gestionale._celle_quanto_resta', ['riga' => $riga, 'colonne' => $colonne])
                        @if($iSoggetto === 0)
                            <td rowspan="{{ $nSoggetti }}" style="padding: 4px; text-align: right; vertical-align: middle; border: 1px solid #b0c4de; font-weight: bold; background-color: #e3ebf5; color: #1e3a5f;">
                                {{ $cifra($unita['resta']) }}
                            </td>
                        @endif
                    </tr>
                @endforeach
            @endforeach
        @else
            @foreach($forma['righe'] as $riga)
                @php $rigaAlterna = !$rigaAlterna; @endphp
                <tr style="background-color: {{ $rigaAlterna ? '#f7f9fb' : '#ffffff' }};">
                    <td style="padding: 4px 6px; border: 1px solid #dce3ea; font-weight: 600; color: #1e1e1e; vertical-align: top;">
                        {{ $riga['etichetta'] }}
                        @if($riga['sotto'])
                            <br><span style="font-weight: normal; font-size: 6.5pt; color: #666;">{{ $riga['sotto'] }}</span>
                        @endif
                    </td>
                    @include('pdf.gestionale._celle_quanto_resta', ['riga' => $riga, 'colonne' => $colonne])
                </tr>
            @endforeach
        @endif
    </tbody>
    <tfoot>
        {{-- Le cifre del piede non vanno a capo (Coda 794). --}}
        <tr style="background-color: #dce6f1; font-weight: bold; color: #1e3a5f;">
            <td @if($perSoggetto) colspan="3" @endif style="padding: 5px 6px; border: 1px solid #b0c4de; text-align: right; font-size: 8pt;">TOTALI</td>
            @foreach($colonne as $chiave => $datiRata)
                <td style="padding: 5px 4px; text-align: right; border: 1px solid #b0c4de; white-space: nowrap;">{{ $cifra($totali['colonne'][$chiave] ?? 0) }}</td>
            @endforeach
            @if($perSoggetto)
                <td style="padding: 5px 4px; text-align: right; border: 1px solid #b0c4de; background-color: #c8d8ee; white-space: nowrap;">{{ $cifra($totali['resta']) }}</td>
            @endif
            <td style="padding: 5px 4px; text-align: right; border: 2px solid #1e3a5f; background-color: #c8d8ee; color: #1e3a5f; white-space: nowrap;">{{ $cifra($totali['resta']) }}</td>
        </tr>
    </tfoot>
</table>

<div style="margin-top: 5px; font-size: 7pt; color: #666; line-height: 1.45;">
    @if($perSoggetto && !empty($forma['senza_unita']))
        {{ $forma['senza_unita'] }}<br>
    @endif
    @if($perSoggetto)
        Ruoli: <strong>P</strong> proprietario · <strong>NP</strong> nudo proprietario · <strong>U</strong> usufruttuario · <strong>I</strong> inquilino.
        Ogni soggetto paga la riga con il suo nome; quanto resta dell'unità è la somma delle righe dell'unità.<br>
    @endif
    * «pagata»: la rata è pagata tutta; «di € …»: la cifra della rata nel piano. Un credito ha il segno meno e si toglie dal totale della riga, come nella stampa «Tutto il piano».<br>
    Un acconto si toglie dalla rata da cui lo scalerà l'emissione; finché la rata non è emessa, nel piano la rata resta intera.
    @if($totali['riportati'] !== 0)
        <br>«riportata {{ \App\Services\Gestionale\QuantoRestaDaPagare::nel($totali['dove']) }}»: la chiusura dell'esercizio l'ha portata nei saldi {{ $totali['dove'] !== null ? 'del ' . $totali['dove'] : 'del nuovo esercizio' }}.
    @endif
</div>
