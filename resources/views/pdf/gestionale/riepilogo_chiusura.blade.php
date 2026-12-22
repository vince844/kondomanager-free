{{--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
--}}
{{--
  Il riepilogo della chiusura: il foglio di com'erano le cose al clic di «Approva il …», conservato con l'esercizio approvato. Legge l'array di
  `StampeDellaChiusura::dati()` (`$r`): nessuna cifra si calcola qui.

  Sei sezioni: la delibera e la versione, le scelte fatte nei passi, che cosa passa per persona, il prospetto «chiusura e apertura», i controlli com'erano
  al clic e le stampe conservate. Le righe che non tornano hanno il fondo giallo chiaro e l'etichetta «non torna»: sulla carta in bianco e nero resta
  l'etichetta.

  La carta del rendiconto, in verticale, con lo stile e la testa comuni delle sue stampe (`_rendiconto_stile`, `_rendiconto_testa`). Niente firma.

  ⚠️ Blade: una direttiva attaccata a un carattere di parola NON viene compilata. Ogni `@if`/`@endif` qui ha uno spazio o un a-capo prima.
--}}
@php
    use App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio as A;
    $m = fn (?int $c) => $c === null ? '' : A::euroConMeno($c);
    $vuota = fn (?int $c) => $c === null || $c === 0 ? '' : A::euroConMeno($c);
    $livelli = ['a_posto' => 'A posto', 'da_guardare' => 'Da guardare', 'per_sapere' => 'Per sapere'];
    $d = $r['delibera'];
    $t = $r['totali'];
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
    p.eq { margin: 8px 0 4px; }
    .riga-del-controllo { margin: 2px 0 0 10px; font-size: 7.5pt; color: #26313F; }
</style>
</head>
<body>

@include('pdf.gestionale._rendiconto_testa', ['alla' => $alla])

<h1>{{ $titoloStampa }}</h1>
<p class="sotto">Approvato il {{ $r['quando'] }}@if($r['chi']) da {{ $r['chi'] }}@endif. Com'erano le cose al clic.</p>

<table class="dati">
    <tr>
        <td style="width: 27%;">
            <div class="dato-et">L'esercizio approvato</div>
            <div class="dato-vl">{{ $r['vecchio']['nome'] }}</div>
            <div class="dato-sub">{{ $r['vecchio']['stato'] }} · dal {{ $r['vecchio']['dal'] }} al {{ $r['vecchio']['al'] }}</div>
        </td>
        <td style="width: 27%;">
            <div class="dato-et">Il nuovo esercizio</div>
            @if($r['nuovo'] !== null)
                <div class="dato-vl">{{ $r['nuovo']['nome'] }}</div>
                <div class="dato-sub">{{ $r['nuovo']['stato'] }} · dal {{ $r['nuovo']['dal'] }} al {{ $r['nuovo']['al'] }}</div>
            @endif
        </td>
        <td style="width: 23%;">
            <div class="dato-et">La delibera</div>
            @if($d !== null)
                <div class="dato-vl">{{ $d['box'] }}</div>
                <div class="dato-sub">{{ $d['box_sotto'] }}</div>
            @endif
        </td>
        <td style="width: 23%;">
            <div class="dato-et">Passa {{ $r['nel_nuovo'] }}</div>
            @if($r['rinviato'])
                <div class="dato-vl">il riporto aspetta</div>
                <div class="dato-sub">l'approvazione del riparto</div>
            @else
                <div class="dato-vl">{{ $m($r['passa']['totale']) }}</div>
                <div class="dato-sub">{{ $r['passa']['persone'] === 1 ? '1 persona' : $r['passa']['persone'] . ' persone' }} · origine {{ $r['vecchio']['anno'] }}</div>
            @endif
        </td>
    </tr>
</table>

{{-- § La delibera e la versione --}}
@if($d !== null)
<h2><span class="sec">§ {{ ++$sec }}</span> La delibera e la versione</h2>
<table class="p">
    <tbody>
        <tr><td style="width: 20%;"><b>Il rendiconto</b></td><td style="width: 80%;">{{ $d['rendiconto'] }}</td></tr>
        <tr><td><b>Il riparto</b></td><td>{{ $d['riparto'] }}</td></tr>
        @if(filled($d['dopo'] ?? null))
            <tr><td><b>Dopo la versione</b></td><td>{{ $d['dopo'] }}@if(! $r['rinviato']) {{ ucfirst($r['nel_nuovo']) }} passano le cifre approvate.@endif</td></tr>
        @endif
        @if(filled($d['blocco'] ?? null))
            <tr><td><b>Il blocco</b></td><td>{{ $d['blocco'] }}</td></tr>
        @endif
    </tbody>
</table>
@endif

{{-- § Le scelte fatte nei passi --}}
<h2><span class="sec">§ {{ ++$sec }}</span> Le scelte fatte nei passi</h2>
<table class="p">
    <thead>
        <tr><th style="width: 18%;">Passo</th><th style="width: 22%;">Scelta</th><th style="width: 60%;">Che cosa ha fatto</th></tr>
    </thead>
    <tbody>
        @foreach($r['scelte']['righe'] as $s)
            <tr><td>{{ $s['passo'] }}</td><td>{{ $s['scelta'] }}</td><td>{{ $s['cosa'] }}</td></tr>
        @endforeach
        @if($r['scelte']['non_c_erano'] !== null)
            <tr><td colspan="3" class="d">{{ $r['scelte']['non_c_erano'] }}</td></tr>
        @endif
    </tbody>
</table>

{{-- § Che cosa passa, per persona --}}
<h2><span class="sec">§ {{ ++$sec }}</span> Che cosa passa {{ $r['nel_nuovo'] }}, per persona</h2>
@if($r['rinviato'])
    <p class="testo">Il riporto aspetta l'approvazione del riparto.@if(isset($r['passa']['proposta']['totale'])) La proposta è di {{ $m((int) $r['passa']['proposta']['totale']) }} per {{ $r['passa']['proposta']['persone'] === 1 ? '1 persona' : $r['passa']['proposta']['persone'] . ' persone' }}.@endif Si riporta con «Riporta il conguaglio».</p>
@else
    <table class="p">
        <thead>
            {{-- La colonna del conguaglio già scritto a mano (Coda 1227) c'è solo quando serve: senza, la tabella è quella di sempre --}}
            @if($r['con_gia_scritto'] ?? false)
            <tr><th style="width: 9%;">Unità</th><th style="width: 21%;">Persona</th><th style="width: 12%;">Gestione</th><th class="n" style="width: 11%;">Conguaglio</th><th class="n" style="width: 11%;">Rate mai emesse</th><th class="n" style="width: 11%;">Rate non pagate</th><th class="n" style="width: 13%;">Già scritto a mano</th><th class="n" style="width: 12%;">Passa {{ $r['nel_nuovo'] }}</th></tr>
            @else
            <tr><th style="width: 9%;">Unità</th><th style="width: 25%;">Persona</th><th style="width: 14%;">Gestione</th><th class="n" style="width: 13%;">Conguaglio</th><th class="n" style="width: 13%;">Rate mai emesse</th><th class="n" style="width: 13%;">Rate non pagate</th><th class="n" style="width: 13%;">Passa {{ $r['nel_nuovo'] }}</th></tr>
            @endif
        </thead>
        <tbody>
            @foreach($r['persone'] as $p)
                <tr>
                    <td>{{ $p['unita'] }}</td>
                    <td>{{ $p['nome'] }}@if(filled($p['ruolo'] ?? null)) · {{ $p['ruolo'] }}@endif</td>
                    <td>{{ $p['gestione'] }}</td>
                    <td class="n">{{ $m((int) $p['conguaglio']) }}</td>
                    <td class="n">{{ $vuota((int) $p['mai_emesse']) }}</td>
                    <td class="n">{{ $vuota((int) $p['non_pagate']) }}</td>
                    @if($r['con_gia_scritto'] ?? false)<td class="n">{{ $vuota(-(int) ($p['gia_scritto'] ?? 0)) }}</td>@endif
                    <td class="n">{{ $m((int) $p['totale']) }}</td>
                </tr>
            @endforeach
            @if(count($r['persone']) === 0)
                <tr><td colspan="7" class="d">Nessuna persona ha qualcosa che passa.</td></tr>
            @else
                <tr class="tot">
                    <td colspan="3">Totale, origine {{ $r['vecchio']['anno'] }}</td>
                    <td class="n">{{ $m($t['conguaglio']) }}</td><td class="n">{{ $vuota($t['mai_emesse']) }}</td><td class="n">{{ $vuota($t['non_pagate']) }}</td>@if($r['con_gia_scritto'] ?? false)<td class="n">{{ $vuota(-$t['gia_scritto']) }}</td>@endif<td class="n">{{ $m($t['passa']) }}</td>
                </tr>
            @endif
        </tbody>
    </table>
    <p class="eq">A debito <b>{{ $m($t['a_debito']) }}</b> ({{ $t['n_debito'] === 1 ? '1 persona' : $t['n_debito'] . ' persone' }}) · a credito <b>{{ $m($t['a_credito']) }}</b> ({{ $t['n_credito'] === 1 ? '1 persona' : $t['n_credito'] . ' persone' }}) · netto <b>{{ $m($t['passa']) }}</b>.
        @if(count($r['senza_niente']) > 0) {{ implode(', ', $r['senza_niente']) }} {{ count($r['senza_niente']) === 1 ? 'non ha' : 'non hanno' }} niente che passa.@endif</p>
    @if($r['con_gia_scritto'] ?? false)<p class="eq">«Già scritto a mano» è il conguaglio che era già nei saldi {{ $r['nel_nuovo'] }} prima dell'approvazione: resta com'è, e passa solo la differenza.</p>@endif
    <p class="eq">I meno sono crediti. Ogni riga è un saldo {{ $r['nel_nuovo'] }} con l'anno d'origine {{ $r['vecchio']['anno'] }}.</p>
@endif
@if(count($r['fuori']) > 0)
    <p class="eq"><b>Rimaste fuori dal riporto</b></p>
    <table class="p">
        <tbody>
            @foreach($r['fuori'] as $f)
                <tr><td style="width: 30%;">{{ $f['nome'] }}@if(filled($f['unita'] ?? null)), {{ $f['unita'] }}@endif</td><td>{{ $f['frase'] ?? '' }}</td></tr>
            @endforeach
        </tbody>
    </table>
@endif

{{-- § Il prospetto «chiusura e apertura» --}}
@if($r['prospetto'] !== null)
<h2><span class="sec">§ {{ ++$sec }}</span> Il prospetto «chiusura e apertura»</h2>
<p class="testo">Il {{ \Carbon\CarbonImmutable::parse($r['prospetto']['da']['al'])->format('d/m/Y') }} letto dal {{ $r['prospetto']['da']['anno'] }}, il {{ \Carbon\CarbonImmutable::parse($r['prospetto']['a']['dal'])->format('d/m/Y') }} letto dal {{ $r['prospetto']['a']['anno'] }}, subito dopo il clic. Se un numero non torna, l'errore è in una registrazione datata in un anno e scritta nell'altro, o in un conguaglio.</p>
@include('pdf.gestionale._prospetto_chiusura_apertura', ['prospetto' => $r['prospetto']])
@endif

{{-- § I controlli, com'erano al clic --}}
<h2><span class="sec">§ {{ ++$sec }}</span> I controlli, com'erano al clic</h2>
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
                </td>
            </tr>
        @endforeach
        @if(count($r['controlli']) === 0)
            <tr><td colspan="2" class="d">I controlli non si sono potuti leggere al momento del clic.</td></tr>
        @endif
    </tbody>
</table>

{{-- § Le stampe conservate --}}
<h2><span class="sec">§ {{ ++$sec }}</span> Le stampe conservate con {{ $r['il_vecchio'] }}</h2>
<table class="p">
    <thead>
        <tr><th style="width: 28%;">Stampa</th><th style="width: 72%;">Che cosa</th></tr>
    </thead>
    <tbody>
        @foreach($r['stampe'] as $s)
            <tr><td>{{ $s['nome'] }}</td><td>{{ $s['cosa'] }}</td></tr>
        @endforeach
    </tbody>
</table>

<p class="riservato">Il riepilogo è conservato con {{ $r['il_vecchio'] }}: si scarica dall'elenco degli esercizi, dalla riga {{ $r['del_vecchio'] }}.</p>

</body>
</html>
