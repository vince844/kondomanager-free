{{--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
--}}
{{--
  Il prospetto «chiusura e apertura» in tre tabelle, da `ProspettoChiusuraApertura::per()` (`$prospetto`): le voci con la loro differenza, i condòmini uno
  per uno (in ordine di unità, quando c'è una versione approvata) e i fornitori con un saldo aperto alla chiusura. Lo usano il riepilogo della chiusura e la
  stampa del prospetto da solo. Nessuna cifra si calcola qui, tranne i totali dei condòmini.

  Coda 1116: la stampa da sola può mostrare una parte dei condòmini (`$soloRighe`: chi non torna, chi deve, chi è a credito); i totali, «Chi deve»,
  «Chi è a credito», «Netto» e la frase finale restano di tutte le righe, e la frase sopra la tabella dice che cosa si vede. Il riepilogo della chiusura
  non la passa, e resta intero. Chi deve e chi è a credito si contano con `ProspettoChiusuraApertura::verso()`, la regola del menu e della stampa filtrata.

  ⚠️ Blade: una direttiva attaccata a un carattere di parola NON viene compilata. Ogni `@if`/`@endif` qui ha uno spazio o un a-capo prima.
--}}
@php
    use App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio as A;
    use App\Services\Gestionale\Esercizi\ProspettoChiusuraApertura as P;
    $pr = $prospetto;
    $scelta = $soloRighe ?? P::TUTTI;
    $m = fn (?int $c) => $c === null ? '' : A::euroConMeno($c);
    $daQuando = \Carbon\CarbonImmutable::parse($pr['da']['al'])->format('d/m/Y');
    $aQuando = \Carbon\CarbonImmutable::parse($pr['a']['dal'])->format('d/m/Y');
    $con = $pr['condomini'];
    $righe = $con['righe'] ?? [];
    // In ordine di unità, come nel registro: l'unità, il ruolo (il proprietario prima), il nome.
    $rango = fn (array $r) => str_starts_with((string) $r['ruolo'], 'proprietar') ? 0 : 1;
    usort($righe, fn (array $a, array $b) => [$a['immobile_id'] ?? PHP_INT_MAX, $rango($a), mb_strtolower($a['nome'])] <=> [$b['immobile_id'] ?? PHP_INT_MAX, $rango($b), mb_strtolower($b['nome'])]);
    $senzaPortato = $con !== null && $con['frase'] !== null;
    // Ogni colonna somma i suoi debiti e i suoi crediti, come le voci «Condòmini, a debito» e «a credito» in alto: una persona a credito nell'approvata
    // e a debito nel nuovo anno (una scelta del clic, una registrazione dopo) sta nell'una o nell'altra riga secondo la colonna. Le persone si contano nella
    // colonna di ciò che passa, o nell'approvata quando non passa niente.
    $somma = function (int $segno) use ($righe, $senzaPortato) {
        $tot = ['n' => 0, 'approvato' => 0, 'portato' => 0, 'oggi' => 0];
        foreach ($righe as $r) {
            foreach (['approvato', 'portato', 'oggi'] as $k) {
                $tot[$k] += $segno * (int) $r[$k] > 0 ? (int) $r[$k] : 0;
            }
            $tot['n'] += P::verso($r, $senzaPortato) === ($segno > 0 ? P::DEVE : P::CREDITO) ? 1 : 0;
        }

        return $tot;
    };
    $deve = $somma(1);
    $credito = $somma(-1);
    $voci = $pr['voci'];
    // Le righe che si vedono: tutte, o quelle scelte nella stampa da sola, nello stesso ordine di unità.
    $fraseDelleRighe = $con === null ? null : P::fraseDelleRighe($con, $scelta);
    $mostrate = $fraseDelleRighe === null ? $righe : P::righeScelte(['righe' => $righe, 'frase' => $con['frase']], $scelta);
@endphp
<table class="p">
    <thead>
        <tr><th style="width: 40%;">Che cosa</th><th class="n" style="width: 20%;">{{ $daQuando }}</th><th class="n" style="width: 20%;">{{ $aQuando }}</th><th class="n" style="width: 20%;">Differenza</th></tr>
    </thead>
    <tbody>
        @foreach($voci as $v)
            <tr @if(! $v['torna']) style="background-color: #FBF4DC;" @endif>
                <td>{{ $v['etichetta'] }}@if(! $v['torna']) <b>non torna</b>@endif</td>
                <td class="n">{{ $v['prima'] === null ? '—' : $m($v['prima']) }}</td>
                <td class="n">{{ $v['dopo'] === null ? '—' : $m($v['dopo']) }}</td>
                <td class="n">{{ $v['differenza'] === null ? '—' : $m($v['differenza']) }}</td>
            </tr>
            @if(filled($v['frase'] ?? null))
                <tr><td colspan="4" class="d">{{ $v['frase'] }}</td></tr>
            @endif
        @endforeach
    </tbody>
</table>

@if($con === null)
    <p class="eq">I condòmini si confrontano dopo l'approvazione del rendiconto {{ $pr['da']['anno'] }}.</p>
@else
    <p class="eq">I condòmini, uno per uno. Tre cifre che non si confondono: l'approvata dall'assemblea, quella passata {{ $senzaPortato ? 'nel nuovo esercizio' : 'nel ' . $pr['a']['anno'] }} e quella di oggi, il conto del {{ $pr['da']['anno'] }} rifatto in questo momento. Nel nuovo anno passa sempre l'approvata.</p>
    @if($senzaPortato)
        <p class="eq">{{ $con['frase'] }}</p>
    @endif
    @if($fraseDelleRighe !== null)
        <p class="eq"><b>{{ $fraseDelleRighe }}</b></p>
    @endif
    <table class="p">
        <thead>
            <tr><th style="width: 11%;">Unità</th><th style="width: 29%;">Condòmino</th><th style="width: 14%;">Ruolo</th><th class="n" style="width: 15%;">Approvata</th><th class="n" style="width: 15%;">Nel {{ $pr['a']['anno'] }}</th><th class="n" style="width: 16%;">Oggi</th></tr>
        </thead>
        <tbody>
            @foreach($mostrate as $r)
                <tr @if(! $r['torna']) style="background-color: #FBF4DC;" @endif>
                    <td>{{ $r['unita'] }}</td>
                    <td>{{ $r['nome'] }}@if(! $r['torna']) <b>non torna</b>@endif</td>
                    <td>{{ $r['ruolo'] }}</td>
                    <td class="n">{{ $m($r['approvato']) }}</td>
                    <td class="n">{{ $senzaPortato ? '' : $m($r['portato']) }}</td>
                    <td class="n">{{ $m($r['oggi']) }}</td>
                </tr>
                @if(filled($r['causa'] ?? null))
                    <tr><td colspan="6" class="d">{{ $r['causa'] }}</td></tr>
                @endif
            @endforeach
            <tr class="tot">
                <td colspan="3">Chi deve ({{ $deve['n'] === 1 ? '1 persona' : $deve['n'] . ' persone' }})</td>
                <td class="n">{{ $m($deve['approvato']) }}</td><td class="n">{{ $senzaPortato ? '' : $m($deve['portato']) }}</td><td class="n">{{ $m($deve['oggi']) }}</td>
            </tr>
            <tr>
                <td colspan="3">Chi è a credito ({{ $credito['n'] === 1 ? '1 persona' : $credito['n'] . ' persone' }})</td>
                <td class="n">{{ $m($credito['approvato']) }}</td><td class="n">{{ $senzaPortato ? '' : $m($credito['portato']) }}</td><td class="n">{{ $m($credito['oggi']) }}</td>
            </tr>
            <tr class="tot">
                <td colspan="3">Netto</td>
                <td class="n">{{ $m($deve['approvato'] + $credito['approvato']) }}</td><td class="n">{{ $senzaPortato ? '' : $m($deve['portato'] + $credito['portato']) }}</td><td class="n">{{ $m($deve['oggi'] + $credito['oggi']) }}</td>
            </tr>
        </tbody>
    </table>
    <p class="eq">{{ $con['totale'] }} condòmini: {{ $con['totale'] - $con['non_tornano'] }} {{ $con['totale'] - $con['non_tornano'] === 1 ? 'torna' : 'tornano' }}, {{ $con['non_tornano'] }} no.</p>
@endif

<p class="eq">I fornitori con un saldo aperto al {{ $daQuando }}, uno per uno.</p>
<table class="p">
    <thead>
        <tr><th style="width: 46%;">Fornitore</th><th class="n" style="width: 14%;">Fatture aperte</th><th class="n" style="width: 20%;">{{ $daQuando }}</th><th class="n" style="width: 20%;">{{ $aQuando }}</th></tr>
    </thead>
    <tbody>
        @foreach($pr['fornitori'] as $f)
            <tr>
                <td>{{ $f['fornitore'] }}</td>
                <td class="n">{{ $f['fatture'] }}</td>
                <td class="n">{{ $m($f['prima']) }}</td>
                <td class="n">{{ $m($f['dopo']) }}</td>
            </tr>
        @endforeach
        @if(count($pr['fornitori']) === 0)
            <tr><td colspan="4" class="d">Nessun fornitore con un saldo aperto.</td></tr>
        @else
            <tr class="tot">
                <td>Totale</td>
                <td class="n">{{ array_sum(array_column($pr['fornitori'], 'fatture')) }}</td>
                <td class="n">{{ $m(array_sum(array_column($pr['fornitori'], 'prima'))) }}</td>
                <td class="n">{{ $m(array_sum(array_column($pr['fornitori'], 'dopo'))) }}</td>
            </tr>
        @endif
    </tbody>
</table>
