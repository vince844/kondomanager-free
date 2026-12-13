{{--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
--}}
{{-- Una riga del conguaglio per persona (e il subtotale di chi ha più unità, in grassetto su fondo grigio): la usano il corpo della tabella e la sua coda.
     Chi ha avuto l'unità in più di un ruolo ha i giorni di ogni ruolo sotto il nome, dove vanno a capo: nella colonna dei giorni, che non va a capo,
     allargherebbero la colonna, e le due tabelle non avrebbero più le stesse colonne.
     `$quando`: la gestione è in corso e non propone ancora, «a fine stagione» o «a fine opera» al posto della proposta. --}}
@php use App\Services\Gestionale\ParoleDelConguaglio as P; @endphp
<tr @if($r['subtotale']) class="sub" @elseif(! empty($r['comprende'])) class="con" @endif>
    <td>{{ $r['unita'] ?? '—' }}</td>
    <td>{{ $r['nome'] }}@if(($r['giorni_per_ruolo'] ?? []) !== []) <br><span class="d">{{ \App\Services\Gestionale\ParoleDelConguaglio::giorni(null, $r['giorni_per_ruolo']) }}</span>@endif</td>
    <td class="n">{{ $r['giorni'] ?? '' }}</td>
    <td class="n">{{ $cella($r['a']) }}</td>
    <td class="n">{{ $cella($r['personali']) }}</td>
    <td class="nn">{{ $cella($r['b']) }} @if(($r['b_non_emesse'] ?? 0) !== 0) <br><span class="d">non ancora chieste {{ $euroNota($r['b_non_emesse']) }}</span> @endif</td>
    <td class="n">@if(($quando ?? null) !== null && (int) $r['conguaglio'] === 0)<span class="d">{{ $quando }}</span>@else<span class="v">{{ P::verso($r['conguaglio']) }}</span> <b>{{ P::senzaSegno($r['conguaglio']) }}</b>@endif</td>
    <td class="n">@if($gia($r) < 0)<span class="v">a credito</span> @endif{{ $gia($r) === 0 ? '' : P::senzaSegno($gia($r)) }}</td>
    <td class="nn">@if(($quando ?? null) === null || (int) $r['saldo'] !== 0)<span class="v">{{ P::verso($r['saldo']) }}</span> <b>{{ P::senzaSegno($r['saldo']) }}</b>@endif @if($quandoChieste($r['saldo'], $r['non_emesse'] ?? 0) !== '') <br><span class="d">{{ $quandoChieste($r['saldo'], $r['non_emesse']) }}</span> @endif</td>
</tr>
{{-- La stagione finita su più anni: quanto di ogni cifra viene da quale anno, «2026 € 900,00 · 2027 € 2.520,00». --}}
@if(! empty($r['anni']))
<tr class="con"><td></td><td class="d" colspan="8">{{ collect($r['anni'])->map(fn ($x) => $x['nome'].' '.$euroNota($x['importo']))->implode(' · ') }}</td></tr>
@endif
{{-- La parte dell'inquilino senza rate che la riga comprende, come sul foglio della persona: sotto la riga, a tutta larghezza. --}}
@foreach($r['comprende'] ?? [] as $frase)
<tr @if(! $loop->last) class="con" @endif><td></td><td class="d" colspan="8">{{ $frase }}</td></tr>
@endforeach
