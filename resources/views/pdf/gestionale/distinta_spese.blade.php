{{--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
--}}
@extends('pdf.base')
{{-- I titoli e i loro filetti hanno il colore della carta dello studio; senza un colore, quello di sempre. --}}
@php
    $coloreTitoli = \App\Services\PDF\Carta::coloreDi($carta ?? null, '#1e3a5f');
@endphp

@section('title', 'Distinta delle Spese')

@section('content')

{{-- INTESTAZIONE DOCUMENTO. Il periodo è quello della gestione del piano, quando le sue date dicono quello dell'esercizio (Coda 193). --}}
@php $periodoGestione = \App\Support\PeriodoDellaGestioneInStampa::per($pianoConto->gestione, $esercizio); @endphp
<div style="margin-bottom: 18px; border-bottom: 2px solid {{ $coloreTitoli }}; padding-bottom: 10px;">
    <h2 style="margin: 0; padding: 0; font-size: 14pt; color: {{ $coloreTitoli }}; letter-spacing: 0.5px;">
        DISTINTA DELLE SPESE
    </h2>
    <div style="font-size: 9pt; color: #444; margin-top: 4px;">
        Piano dei conti: <strong>{{ $pianoConto->nome }}</strong> &nbsp;|&nbsp;
        Esercizio: <strong>{{ $esercizio->nome }}</strong>
        @unless($periodoGestione)(dal {{ $esercizio->data_inizio->format('d/m/Y') }} al {{ $esercizio->data_fine->format('d/m/Y') }})@endunless
        @if($periodoGestione)<br>Gestione: <strong>{{ $periodoGestione['nome'] }}</strong> (dal {{ $periodoGestione['dal'] }} al {{ $periodoGestione['al'] }})@endif
    </div>
</div>

{{-- Con almeno una voce di entrata le entrate stanno sotto il loro titolo, senza il meno, e le righe delle spese sommano al totale scritto
     (Coda 578, R27: prima l'entrata era una riga di spesa col meno, il totale era delle sole spese, e chi sommava i gruppi trovava un'altra
     cifra). In fondo: il totale delle spese, le entrate, e la differenza da ripartire. Ogni riga porta il valore del calcolo delle quote
     (`Conto::partiDelTipo`): una spesa scritta con il meno da una versione vecchia si addebita in positivo, la riga lo dice («scritta con il meno»)
     e una nota in fondo la nomina. --}}
@php
    $conEntrate = ($totaleEntrate ?? 0) > 0;
    $eEntrata = fn ($voce) => $conEntrate && \App\Models\Gestionale\Conto::segnoDelTipo((string) $voce->tipo) < 0;
    $importoDi = function ($voce) {
        $parti = \App\Models\Gestionale\Conto::partiDelTipo((string) $voce->tipo, (int) ($voce->importo ?? 0));

        return $parti['spese'] - $parti['entrate'];
    };
    $scrittaColMeno = fn ($voce) => \App\Models\Gestionale\Conto::eSpesaNegativa((string) $voce->tipo, (int) ($voce->importo ?? 0));
    $mostra = fn ($centesimi) => number_format($centesimi / 100, 2, ',', '.');

    // Le voci di un capitolo: i suoi sottoconti, o il capitolo stesso se non ne ha.
    $vociDi = function ($padre) {
        $sotto = $padre->sottoconti->where('is_tecnico', false);

        return ($sotto->isEmpty() ? collect([$padre]) : $sotto)->values();
    };
    $capitoli = $conti->reject(fn ($c) => $c->is_tecnico)->values();
    $gruppiDiSpesa = $capitoli->map(fn ($c) => ['padre' => $c, 'voci' => $vociDi($c)->reject(fn ($v) => $eEntrata($v))->values()])
        ->filter(fn ($g) => $g['voci']->isNotEmpty())->values();
    $vociDiEntrata = $capitoli->flatMap(fn ($c) => $vociDi($c)->filter(fn ($v) => $eEntrata($v))
        ->map(fn ($v) => ['voce' => $v, 'capitolo' => $v->is($c) ? null : $c->nome]))->values();
@endphp

{{-- TABELLA VOCI DI SPESA --}}
<table style="width: 100%; border-collapse: collapse; font-size: 9pt;">
    <thead>
        <tr style="background-color: #dce6f1; color: #1e3a5f;">
            <th style="padding: 6px 8px; text-align: left; border: 1px solid #b0c4de;">{{ $conEntrate ? 'Voce' : 'Voce di spesa' }}</th>
            <th style="padding: 6px 8px; text-align: right; border: 1px solid #b0c4de; width: 120px;">Importo (€)</th>
            <th style="padding: 6px 8px; text-align: right; border: 1px solid #b0c4de; width: 120px;">Totale gruppo (€)</th>
        </tr>
    </thead>
    <tbody>
        @foreach($gruppiDiSpesa as $gruppo)
            @php $padre = $gruppo['padre']; $totaleGruppo = 0; @endphp

            {{-- RIGA CAPITOLO PRINCIPALE --}}
            <tr style="background-color: #eef3fa;">
                <td style="padding: 6px 8px; font-weight: bold; color: #1e3a5f; border: 1px solid #b0c4de;" colspan="3">
                    {{ mb_strtoupper($padre->nome) }}
                </td>
            </tr>

            @foreach($gruppo['voci'] as $voce)
                <tr>
                    <td style="padding: 5px 8px 5px 20px; border-bottom: 1px solid #e2e8f0; border-left: 1px solid #b0c4de; border-right: 1px solid #b0c4de;">
                        {{ $voce->nome }}@if($scrittaColMeno($voce)) (scritta con il meno)@endif
                        @if($voce->note && ! $voce->is($padre))
                            <br><span style="font-size: 7.5pt; color: #666;">{{ $voce->note }}</span>
                        @endif
                    </td>
                    <td style="padding: 5px 8px; text-align: right; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #b0c4de;">
                        {{ $mostra($importoDi($voce)) }}
                    </td>
                    <td style="padding: 5px 8px; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #b0c4de;"></td>
                </tr>
                @php $totaleGruppo += $importoDi($voce); @endphp
            @endforeach

            {{-- RIGA TOTALE GRUPPO --}}
            <tr style="background-color: #f5f8fd;">
                <td style="padding: 5px 8px; text-align: right; border: 1px solid #b0c4de; font-size: 8.5pt; color: #444; font-style: italic;">
                    Totale {{ $padre->nome }}
                </td>
                <td style="padding: 5px 8px; border: 1px solid #b0c4de;"></td>
                <td style="padding: 5px 8px; text-align: right; border: 1px solid #b0c4de; font-weight: bold; color: #1e3a5f;">
                    {{ $mostra($totaleGruppo) }}
                </td>
            </tr>

            <tr><td colspan="3" style="height: 8px;"></td></tr>
        @endforeach

        {{-- LE ENTRATE, sotto il loro titolo e senza il meno --}}
        @if($vociDiEntrata->isNotEmpty())
            <tr style="background-color: #eef3fa;">
                <td style="padding: 6px 8px; font-weight: bold; color: #1e3a5f; border: 1px solid #b0c4de;" colspan="3">
                    ENTRATE (riducono la spesa)
                </td>
            </tr>
            @php $totaleDelleEntrate = 0; @endphp
            @foreach($vociDiEntrata as $riga)
                <tr>
                    <td style="padding: 5px 8px 5px 20px; border-bottom: 1px solid #e2e8f0; border-left: 1px solid #b0c4de; border-right: 1px solid #b0c4de;">
                        {{ $riga['voce']->nome }}
                        @if($riga['capitolo'])
                            <br><span style="font-size: 7.5pt; color: #666;">{{ $riga['capitolo'] }}</span>
                        @endif
                        @if($riga['voce']->note && $riga['capitolo'])
                            <br><span style="font-size: 7.5pt; color: #666;">{{ $riga['voce']->note }}</span>
                        @endif
                    </td>
                    <td style="padding: 5px 8px; text-align: right; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #b0c4de;">
                        {{ $mostra(-$importoDi($riga['voce'])) }}
                    </td>
                    <td style="padding: 5px 8px; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #b0c4de;"></td>
                </tr>
                @php $totaleDelleEntrate += -$importoDi($riga['voce']); @endphp
            @endforeach
            <tr style="background-color: #f5f8fd;">
                <td style="padding: 5px 8px; text-align: right; border: 1px solid #b0c4de; font-size: 8.5pt; color: #444; font-style: italic;">
                    Totale entrate
                </td>
                <td style="padding: 5px 8px; border: 1px solid #b0c4de;"></td>
                <td style="padding: 5px 8px; text-align: right; border: 1px solid #b0c4de; font-weight: bold; color: #1e3a5f;">
                    {{ $mostra($totaleDelleEntrate) }}
                </td>
            </tr>
            <tr><td colspan="3" style="height: 8px;"></td></tr>
        @endif
    </tbody>
</table>

{{-- TOTALI FINALI --}}
<table style="width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 9.5pt;">
    <tr style="background-color: #dce6f1; font-weight: bold; color: #1e3a5f;">
        <td style="padding: 7px 8px; border: 2px solid #1e3a5f;">{{ $conEntrate ? 'TOTALE DELLE SPESE (senza le entrate)' : 'TOTALE PREVENTIVO' }}</td>
        <td style="padding: 7px 8px; text-align: right; border: 2px solid #1e3a5f; width: 140px;">
            € {{ $mostra($totalePreventivo) }}
        </td>
    </tr>
    @if($conEntrate)
    <tr style="background-color: #eef3fa; font-weight: bold; color: #1e3a5f;">
        <td style="padding: 7px 8px; border: 1px solid #b0c4de;">ENTRATE</td>
        <td style="padding: 7px 8px; text-align: right; border: 1px solid #b0c4de;">
            € {{ $mostra($totaleEntrate) }}
        </td>
    </tr>
    <tr style="background-color: #dce6f1; font-weight: bold; color: #1e3a5f;">
        <td style="padding: 7px 8px; border: 2px solid #1e3a5f;">DA RIPARTIRE FRA I CONDÒMINI (spese meno entrate)</td>
        <td style="padding: 7px 8px; text-align: right; border: 2px solid #1e3a5f;">
            € {{ $mostra($totaleDaRipartire) }}
        </td>
    </tr>
    @endif
    @if($totaleSopravvenienze > 0)
    <tr style="background-color: #fdf6e8; font-weight: bold; color: #7a5c00;">
        <td style="padding: 7px 8px; border: 1px solid #b0c4de;">SOPRAVVENIENZE</td>
        <td style="padding: 7px 8px; text-align: right; border: 1px solid #b0c4de;">
            € {{ number_format($totaleSopravvenienze / 100, 2, ',', '.') }}
        </td>
    </tr>
    <tr style="background-color: #e8f0f8; font-weight: bold; font-size: 10.5pt; color: #1e3a5f;">
        <td style="padding: 7px 8px; border: 2px solid #1e3a5f;">TOTALE GENERALE ({{ $conEntrate ? 'da ripartire' : 'preventivo' }} + sopravvenienze)</td>
        <td style="padding: 7px 8px; text-align: right; border: 2px solid #1e3a5f;">
            € {{ $mostra(($conEntrate ? $totaleDaRipartire : $totalePreventivo) + $totaleSopravvenienze) }}
        </td>
    </tr>
    @endif
</table>

{{-- NOTE LEGALI --}}
<div style="margin-top: 24px; font-size: 7.5pt; color: #666; border-top: 1px solid #ccc; padding-top: 8px;">
    Documento generato ai sensi dell'art. 1135 c.c.: è il preventivo di spesa, non il rendiconto.<br>
    Gli importi sono espressi in Euro (€) e si riferiscono al preventivo di spesa.
    @if($conEntrate)
        <br>Le entrate si sottraggono alle spese: il preventivo da ripartire fra i condòmini è la differenza.
    @endif
    @foreach($speseNegative ?? [] as $negativa)
        <br>La voce «{{ $negativa['nome'] }}» ha nel piano dei conti un importo negativo (meno € {{ $mostra(abs($negativa['importo'])) }}): il calcolo delle quote la addebita in positivo, e così la conta questa distinta.
    @endforeach
</div>

@endsection
