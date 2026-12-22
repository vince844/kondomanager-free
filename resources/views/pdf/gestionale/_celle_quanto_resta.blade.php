{{--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
--}}
{{--
    Le celle delle rate di una riga di «Solo quanto resta» e la cella di quanto resta, con la riga piccola del perché (`_tabella_quanto_resta`).
    Una cella vuota è «—»; «pagata», «riportata nel 2027» e «credito usato» sono grigie e contano zero; sotto una cifra cambiata «di € 300,00»,
    sotto un credito «credito».
--}}
@foreach($colonne as $chiave => $datiRata)
    @php $c = $riga['celle'][$chiave] ?? null; @endphp
    <td style="padding: 4px; text-align: right; border: 1px solid #dce3ea; vertical-align: top;{{ $c !== null && $c['grigia'] ? ' color: #8a96a3; font-size: 6.8pt;' : '' }}">
        @if($c === null)
            <span style="color: #bbb;">—</span>
        @else
            {{ $c['testo'] }}
            @if($c['sotto'])
                <br><span style="font-size: 6pt; color: {{ $c['conta'] < 0 ? '#1d6b3a' : '#777' }};">{{ $c['sotto'] }}</span>
            @endif
        @endif
    </td>
@endforeach
<td style="padding: 4px; text-align: right; border: 1px solid #b0c4de; font-weight: bold; background-color: #edf2f8; color: #1e3a5f; vertical-align: top;">
    {{ \App\Services\Gestionale\QuantoRestaDaPagare::cifra($riga['resta']) }}
    @if($riga['piccola'])
        <br><span style="font-weight: normal; font-size: 6pt; color: #555;">{{ $riga['piccola'] }}</span>
    @endif
</td>
