{{--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
--}}
{{-- Una riga del consuntivo per tabella, un'unità e un soggetto: la usano i blocchi di righe e la tabella in fondo. --}}
<tr>
    <td>{{ $r['unita'] }}</td>
    {{-- I giorni di chi ha avuto l'unità per una parte dell'anno; con più ruoli, quelli di ogni ruolo con il ruolo. --}}
    <td>{{ $r['nome'] }}@if(($giorniDellaRiga = \App\Services\Gestionale\ParoleDelConguaglio::giorni($r['giorni'], $r['giorni_per_ruolo'] ?? [])) !== null) <span class="d">({{ $giorniDellaRiga }})</span>@endif</td>
    <td style="text-align: center;">{{ $r['ruolo'] }}</td>
    @foreach($tabelleBlocco as $tid => $t)
        {{-- La stagione finita su più anni: una riga per anno, con i millesimi di quell'anno e la sua parte. --}}
        @if(! empty($r['tabelle'][$tid]['anni']))
            <td class="n ml mill">@foreach($r['tabelle'][$tid]['anni'] as $anno){{ $anno['nome'] }} {{ $mill($anno['quota'] ?? null) }}@if(! $loop->last)<br>@endif @endforeach</td>
            <td class="n">@foreach($r['tabelle'][$tid]['anni'] as $anno){{ $cella($anno['importo']) }}@if(! $loop->last)<br>@endif @endforeach</td>
        @else
        <td class="n ml mill">{{ $mill($r['tabelle'][$tid]['quota'] ?? null) }}</td>
        <td class="n">{{ $cella($r['tabelle'][$tid]['importo'] ?? 0) }}</td>
        @endif
    @endforeach
    @if($ultimoBlocco)
        @if($conVersato)<td class="n ml">{{ $cella($r['gia_versato']) }}</td>@endif
        <td class="n ml"><b>{{ $euro($r['totale']) }}</b></td>
    @endif
</tr>
