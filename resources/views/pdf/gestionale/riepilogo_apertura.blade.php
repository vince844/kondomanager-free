{{--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
--}}
{{--
  Il riepilogo dell'apertura (1.13.0-beta.2; decisione 1154): il foglio di com'erano le cose al clic di «Apri il 2027», conservato con il nuovo
  esercizio. Legge l'array di `RiepilogoDellApertura::dati()`: nessuna cifra si calcola qui.

  In testa i due esercizi, il termine del rendiconto e le rate da incassare; poi le gestioni portate e lasciate, il preventivo conservato e quello di
  partenza con la scelta del passo «Il preventivo», la parte del preventivo che nessun piano chiede, le rate da incassare per persona, i saldi liberi
  e le ritenute, e i controlli com'erano prima del clic. Ciò che farà l'approvazione del rendiconto si dice al futuro (1157).

  La carta del rendiconto, in verticale, con lo stile e la testa comuni delle sue stampe (`_rendiconto_stile`, `_rendiconto_testa`). Niente firma.

  ⚠️ Blade: una direttiva attaccata a un carattere di parola NON viene compilata. Ogni `@if`/`@endif` qui ha uno spazio o un a-capo prima.
--}}
@php
    $euro = fn (int $c) => \App\Helpers\MoneyHelper::format($c);
    $r = $riepilogo;
    $p = $r['preventivo'];
    $vecchio = $r['del_vecchio'];
    $nuovo = $r['del_nuovo'];
    $livelli = ['a_posto' => 'A posto', 'da_guardare' => 'Da guardare', 'per_sapere' => 'Per sapere'];
    $nonARate = $r['non_a_rate']['voci'] ?? [];
    $sec = 0;
@endphp
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="UTF-8">
<title>{{ $titoloStampa }} – {{ $esercizio->nome }}</title>
@include('pdf.gestionale._rendiconto_stile')
<style>
    body { font-size: 9pt; }
    table.p td { font-size: 8pt; }
    p.testo { margin: 4px 0 8px; line-height: 1.35; font-size: 8.5pt; }
    .riga-del-controllo { margin: 2px 0 0 10px; font-size: 7.5pt; color: #26313F; }
</style>
</head>
<body>

@include('pdf.gestionale._rendiconto_testa', ['alla' => $alla])

<h1>{{ $titoloStampa }}</h1>
<p class="sotto">Aperto il {{ $r['quando'] }}@if($r['chi']) da {{ $r['chi'] }}@endif. Com'erano le cose al clic.</p>

<table class="dati">
    <tr>
        <td style="width: 27%;">
            <div class="dato-et">Il vecchio esercizio</div>
            <div class="dato-vl">{{ $r['uscente']['nome'] }}</div>
            <div class="dato-sub">{{ $r['uscente']['stato'] }} · dal {{ $r['uscente']['dal'] }} al {{ $r['uscente']['al'] }}</div>
        </td>
        <td style="width: 27%;">
            <div class="dato-et">Il nuovo esercizio</div>
            <div class="dato-vl">{{ $r['nuovo']['nome'] }}</div>
            <div class="dato-sub">{{ $r['nuovo']['stato'] }} · dal {{ $r['nuovo']['dal'] }} al {{ $r['nuovo']['al'] }}</div>
        </td>
        <td style="width: 23%;">
            <div class="dato-et">Il rendiconto {{ $r['rendiconto'] }}</div>
            {{-- Coda 985 (R6): un anno aperto dopo il termine lo dice. --}}
            @if(! empty($r['termine_passato']))
                <div class="dato-vl">andava presentato entro il {{ $r['termine'] }}</div>
                <div class="dato-sub">all'assemblea: il termine è passato</div>
            @else
                <div class="dato-vl">entro il {{ $r['termine'] }}</div>
                <div class="dato-sub">all'assemblea</div>
            @endif
        </td>
        <td style="width: 23%;">
            <div class="dato-et">Rate {{ $vecchio }} da incassare</div>
            <div class="dato-vl">{{ $euro($r['rate']['totale_cents']) }}</div>
            <div class="dato-sub">{{ $r['rate']['numero'] === 1 ? '1 rata' : $r['rate']['numero'] . ' rate' }}</div>
        </td>
    </tr>
</table>

{{-- § Le gestioni: portate con il periodo nel nuovo, o lasciate nel vecchio; il motivo è quello del passo «Le gestioni». --}}
<h2><span class="sec">§ {{ ++$sec }}</span> Le gestioni</h2>
<table class="p">
    <thead>
        <tr><th style="width: 30%;">Gestione</th><th style="width: 30%;">{{ ucfirst($r['nel_nuovo']) }}</th><th style="width: 40%;">Perché</th></tr>
    </thead>
    <tbody>
        @foreach($r['gestioni'] as $g)
            <tr>
                {{-- Il tipo, se il nome non lo dice già. --}}
                <td>{{ $g['nome'] }} @if(! str_contains(mb_strtolower($g['nome']), $g['tipo']))<span class="d">· {{ $g['tipo'] }}</span>@endif</td>
                <td>{{ $g['nel_nuovo'] }}</td>
                <td>{{ $g['motivo'] }}</td>
            </tr>
        @endforeach
        @if(count($r['gestioni']) === 0)
            <tr><td colspan="3" class="d">Nessuna gestione {{ $vecchio }}.</td></tr>
        @endif
    </tbody>
</table>

{{-- § Il preventivo: la scelta, voce per voce il conservato nel vecchio (la fotografia) e quello di partenza nel nuovo; le straordinarie tengono il loro. --}}
<h2><span class="sec">§ {{ ++$sec }}</span> Il preventivo</h2>
<p class="testo">
    @if($p['scelta'] === 'vuoto')
        Scelto al passo «Il preventivo»: <b>«Parti vuoto»</b>. Le voci delle ordinarie partono da € 0,00, e gli importi {{ $nuovo }} si scrivono nel piano dei conti.
    @else
        Scelto al passo «Il preventivo»: <b>«Parti dagli importi {{ $vecchio }}»</b>. Le voci dell'ordinaria partono dagli importi {{ $vecchio }}; le voci tecniche e i loro figli da € 0,00.
    @endif
    Il preventivo {{ $vecchio }} resta com'era al clic: il rendiconto {{ $r['rendiconto'] }} lo legge così, anche se gli importi {{ $nuovo }} cambiano.
</p>
<table class="p">
    <thead>
        <tr><th style="width: 40%;">Voce</th><th style="width: 24%;">Gestione</th><th class="n" style="width: 18%;">Conservato {{ $r['nel_vecchio'] }}</th><th class="n" style="width: 18%;">Di partenza {{ $r['nel_nuovo'] }}</th></tr>
    </thead>
    <tbody>
        @foreach($p['voci'] as $v)
            <tr>
                <td>{{ $v['nome'] }} @if($v['tecnica'])<span class="d">· voce tecnica</span>@elseif($v['entrata'])<span class="d">· entrata</span>@endif</td>
                <td>{{ $v['gestione'] }}</td>
                <td class="n">{{ $euro($v['conservato_cents']) }}</td>
                <td class="n">{{ $euro($v['partenza_cents']) }}</td>
            </tr>
        @endforeach
        @if(count($p['voci']) === 0)
            <tr><td colspan="4" class="d">Nessuna voce delle ordinarie con un importo.</td></tr>
        @endif
        <tr class="tot">
            <td colspan="2">Totale delle spese <span class="d">senza le voci tecniche</span></td>
            <td class="n">{{ $euro($p['totale_conservato_cents']) }}</td>
            <td class="n">{{ $euro($p['totale_partenza_cents']) }}</td>
        </tr>
    </tbody>
</table>
@foreach($p['straordinarie'] as $s)
    <p class="eq">«{{ $s['nome'] }}» tiene il suo preventivo: <b>{{ $euro($s['totale_cents']) }}</b>.</p>
@endforeach

{{-- § La parte del preventivo che nessun piano chiede (1159 (b), 1160), com'era al clic: la recupererà il conguaglio. --}}
@if(count($nonARate) > 0)
<h2><span class="sec">§ {{ ++$sec }}</span> La parte del preventivo {{ $r['rendiconto'] }} che nessun piano chiede</h2>
<p class="testo">
    {{ $euro($r['non_a_rate']['non_a_rate_cents']) }} del preventivo {{ $r['rendiconto'] }} non erano a rate. Dopo l'apertura non si mettono più a rate: li recupererà il conguaglio, quando si approverà il rendiconto {{ $r['rendiconto'] }}, da chi era condòmino {{ $r['nel_vecchio'] }}. Non entrano nel preventivo {{ $nuovo }}.
</p>
<table class="p">
    <thead>
        <tr><th style="width: 30%;">Voce</th><th class="n" style="width: 14%;">Preventivo</th><th class="n" style="width: 14%;">Chiesto dai piani</th><th class="n" style="width: 14%;">Speso</th><th class="n" style="width: 14%;">Non a rate</th><th class="n" style="width: 14%;">Da recuperare</th></tr>
    </thead>
    <tbody>
        @foreach($nonARate as $v)
            <tr>
                <td>{{ $v['nome'] }} @foreach($v['ceduti'] as $c)<br><span class="d">{{ $euro($c['importo_cents']) }} ceduti a «{{ $c['a'] }}» con «Sposta spesa»</span>@endforeach</td>
                <td class="n">{{ $euro($v['preventivo_cents']) }}</td>
                <td class="n">{{ $euro($v['chiesto_cents']) }}</td>
                <td class="n">{{ $euro($v['speso_cents']) }}</td>
                <td class="n">{{ $euro($v['non_a_rate_cents']) }}</td>
                <td class="n">{{ $euro($v['da_recuperare_cents']) }}</td>
            </tr>
        @endforeach
        <tr class="tot">
            <td colspan="4">Totale</td>
            <td class="n">{{ $euro($r['non_a_rate']['non_a_rate_cents']) }}</td>
            <td class="n">{{ $euro($r['non_a_rate']['da_recuperare_cents']) }}</td>
        </tr>
    </tbody>
</table>
@endif

{{-- § Le rate del vecchio a giornale e non pagate, per persona: restano incassabili sul loro piano. --}}
<h2><span class="sec">§ {{ ++$sec }}</span> Le rate {{ $vecchio }} da incassare, per persona</h2>
<p class="testo">Le rate emesse e non pagate al clic. Restano incassabili sul loro piano.</p>
<table class="p">
    <thead>
        <tr><th style="width: 60%;">Persona</th><th class="n" style="width: 15%;">Rate</th><th class="n" style="width: 25%;">Da incassare</th></tr>
    </thead>
    <tbody>
        @foreach($r['rate']['persone'] as $persona)
            <tr>
                <td>{{ $persona['nome'] }}</td>
                <td class="n">{{ $persona['numero'] }}</td>
                <td class="n">{{ $euro($persona['residuo_cents']) }}</td>
            </tr>
        @endforeach
        @if(count($r['rate']['persone']) === 0)
            <tr><td colspan="3" class="d">Nessuna rata {{ $vecchio }} da incassare.</td></tr>
        @else
            <tr class="tot">
                <td>Totale</td>
                <td class="n">{{ $r['rate']['numero'] }}</td>
                <td class="n">{{ $euro($r['rate']['totale_cents']) }}</td>
            </tr>
        @endif
    </tbody>
</table>
{{-- Coda 985 (R7): le rate degli esercizi di prima, emesse e non pagate, restano incassabili sui loro piani. --}}
@foreach($r['rate']['prima'] ?? [] as $prima)
    <p class="testo">{{ $prima['numero'] === 1 ? 'Resta da incassare anche 1 rata ' . $prima['esercizio'] : 'Restano da incassare anche ' . $prima['numero'] . ' rate ' . $prima['esercizio'] }} ({{ $euro($prima['totale_cents']) }}), {{ $prima['numero'] === 1 ? 'sul suo piano' : 'sui loro piani' }}.</p>
@endforeach

{{-- § I piani rate con tutte le rate nel nuovo periodo: quelli passati con le loro emissioni, e quelli rimasti con il perché. --}}
@if(count($r['piani']['passati']) > 0 || count($r['piani']['rimasti']) > 0)
    <h2><span class="sec">§ {{ ++$sec }}</span> I piani rate con tutte le rate {{ $r['nel_nuovo'] }}</h2>
    @if(count($r['piani']['passati']) > 0)
        <p class="testo">{{ count($r['piani']['passati']) === 1 ? 'Passa ' . $r['nel_nuovo'] . ' con le sue emissioni:' : 'Passano ' . $r['nel_nuovo'] . ' con le loro emissioni:' }}</p>
        <table class="p">
            <thead>
                <tr><th style="width: 40%;">Piano</th><th class="n" style="width: 12%;">Rate</th><th style="width: 28%;">Dal – al</th><th class="n" style="width: 20%;">Totale</th></tr>
            </thead>
            <tbody>
                @foreach($r['piani']['passati'] as $piano)
                    <tr>
                        <td>{{ $piano['nome'] }}</td>
                        <td class="n">{{ $piano['rate'] }}</td>
                        <td>{{ $piano['dal'] }} – {{ $piano['al'] }}</td>
                        <td class="n">{{ $euro($piano['totale_cents']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
    @if(count($r['piani']['rimasti']) > 0)
        <p class="testo">{{ count($r['piani']['rimasti']) === 1 ? 'Resta ' . $r['nel_vecchio'] . ' con le sue rate:' : 'Restano ' . $r['nel_vecchio'] . ' con le loro rate:' }}</p>
        <table class="p">
            <thead>
                <tr><th style="width: 40%;">Piano</th><th style="width: 60%;">Perché</th></tr>
            </thead>
            <tbody>
                @foreach($r['piani']['rimasti'] as $piano)
                    <tr>
                        <td>{{ $piano['nome'] }}</td>
                        <td>{{ mb_strtoupper(mb_substr($piano['motivo'], 0, 1)) . mb_substr($piano['motivo'], 1) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endif

{{-- § I saldi liberi, con quelli dei passaggi a parte (1156), e le ritenute: le frasi dei controlli. --}}
<h2><span class="sec">§ {{ ++$sec }}</span> I saldi e le ritenute</h2>
<table class="p">
    <tbody>
        <tr>
            <td style="width: 22%;"><b>Saldi liberi</b></td>
            <td style="width: 78%;">{{ $r['saldi'] ?? 'Nessun saldo libero ' . $vecchio . '.' }}</td>
        </tr>
        <tr>
            <td><b>Ritenute</b></td>
            <td>{{ $r['ritenute'] ?? 'Nessuna ritenuta da versare.' }}</td>
        </tr>
    </tbody>
</table>

{{-- § I controlli del passo 1, com'erano prima del clic: con le righe che la pagina mostrava. --}}
<h2><span class="sec">§ {{ ++$sec }}</span> I controlli, com'erano prima del clic</h2>
<table class="p">
    <thead>
        <tr><th style="width: 16%;">Livello</th><th style="width: 84%;">Controllo</th></tr>
    </thead>
    <tbody>
        @foreach($r['controlli'] as $c)
            <tr>
                <td>{{ $livelli[$c['livello']] ?? $c['livello'] }}</td>
                <td>
                    {{ $c['frase'] }}
                    @if(filled($c['dettaglio'] ?? null))<br><span class="d">{{ $c['dettaglio'] }}</span>@endif
                    @if(filled($c['motivo'] ?? null))<br><span class="d">{{ ucfirst($c['motivo']) }}</span>@endif
                    {{-- Le righe divise (1228): descrizione, data, importo, nota; un riepilogo scritto prima ha ancora la frase. --}}
                    @foreach($c['righe'] ?? [] as $riga)
                        <div class="riga-del-controllo">– {{ $riga['descrizione'] ?? ($riga['frase'] ?? '') }}@if(filled($riga['nota'] ?? null)) ({{ $riga['nota'] }})@endif @if(filled($riga['data'] ?? null))· {{ \Carbon\CarbonImmutable::parse($riga['data'])->format('d/m/Y') }} @endif @if(isset($riga['importo']))· {{ $euro((int) $riga['importo']) }}@endif</div>
                    @endforeach
                    {{-- Il riquadro «Per tipo»: una riga per tipo, con quante sono, il periodo e il totale. --}}
                    @foreach($c['gruppi'] ?? [] as $g)
                        <div class="riga-del-controllo">– {{ $g['numero'] }} {{ $g['etichetta'] }}, {{ $g['dal'] === $g['al'] ? 'il ' . \Carbon\CarbonImmutable::parse($g['dal'])->format('d/m/Y') : 'dal ' . \Carbon\CarbonImmutable::parse($g['dal'])->format('d/m/Y') . ' al ' . \Carbon\CarbonImmutable::parse($g['al'])->format('d/m/Y') }}: {{ $euro((int) $g['importo']) }}</div>
                    @endforeach
                    @if(($c['altre'] ?? 0) > 0)
                        <div class="riga-del-controllo d">e altre {{ $c['altre'] }}</div>
                    @endif
                </td>
            </tr>
        @endforeach
    </tbody>
</table>

<p class="riservato">Il riepilogo è conservato con {{ \App\Services\Gestionale\Esercizi\AperturaDellEsercizio::nominato($r['nuovo']['nome']) }}: si scarica dall'elenco degli esercizi.</p>

</body>
</html>
