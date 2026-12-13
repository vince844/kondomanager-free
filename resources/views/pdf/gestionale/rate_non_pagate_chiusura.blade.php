{{--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
--}}
{{--
  Le rate emesse e non pagate dell'esercizio al giorno del clic di «Approva il …», una riga per rata e il totale per persona: con «Vanno nel saldo» il clic le
  chiude, e questo foglio dice quali erano. La carta del rendiconto, in verticale, senza firma.

  ⚠️ Blade: una direttiva attaccata a un carattere di parola NON viene compilata. Ogni `@if`/`@endif` qui ha uno spazio o un a-capo prima.
--}}
@php
    use App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio as A;
    $per = collect($rate)->groupBy(fn ($x) => $x['nome'])->sortKeys(SORT_NATURAL | SORT_FLAG_CASE);
    $totale = (int) collect($rate)->sum('residuo');
    $giorno = fn (?string $g) => $g === null ? '' : \Carbon\CarbonImmutable::parse($g)->format('d/m/Y');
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
</style>
</head>
<body>

@include('pdf.gestionale._rendiconto_testa', ['alla' => $alla])

<h1>Rate non pagate {{ $del_vecchio }}</h1>
<p class="sotto">Al {{ $stampato->format('d/m/Y') }}, prima del clic: {{ count($rate) === 1 ? '1 rata' : count($rate) . ' rate' }}, {{ A::euro($totale) }}.</p>

<table class="p">
    <thead>
        <tr><th style="width: 30%;">Persona</th><th style="width: 12%;">Unità</th><th style="width: 18%;">Gestione</th><th class="n" style="width: 8%;">Rata</th><th style="width: 16%;">Scadenza</th><th class="n" style="width: 16%;">Da pagare</th></tr>
    </thead>
    <tbody>
        @foreach($per as $nome => $righe)
            @foreach($righe as $x)
                <tr>
                    <td>{{ $loop->first ? $nome : '' }}</td>
                    <td>{{ $x['unita'] }}</td>
                    <td>{{ $x['gestione'] }}</td>
                    <td class="n">{{ $x['numero'] }}</td>
                    <td>{{ $giorno($x['scadenza'] ?? null) }}</td>
                    <td class="n">{{ A::euro((int) $x['residuo']) }}</td>
                </tr>
            @endforeach
            @if($righe->count() > 1)
                <tr><td colspan="5" class="d">Totale di {{ $nome }}</td><td class="n">{{ A::euro((int) $righe->sum('residuo')) }}</td></tr>
            @endif
        @endforeach
        <tr class="tot"><td colspan="5">Totale</td><td class="n">{{ A::euro($totale) }}</td></tr>
    </tbody>
</table>

</body>
</html>
