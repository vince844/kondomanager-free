{{--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
--}}
{{--
  La «Stampa del riporto»: una pagina per condòmino, da `StampaDelRiporto::dati()`. Che cosa passa dall'esercizio approvato al nuovo, scritto per chi lo
  riceve: «da versare» e «a suo credito» al posto del segno, come il foglio del conguaglio. Stessa carta «per la persona», con la firma.

  ⚠️ Blade: una direttiva attaccata a un carattere di parola NON viene compilata. Ogni `@if`/`@endif` qui ha uno spazio o un a-capo prima.
--}}
@php
    $euro = fn (?int $c) => '€' . "\u{00A0}" . number_format(abs((int) $c) / 100, 2, ',', '.');
    // Con le parole di chi riceve: «da versare € 300,00», «a suo credito € 50,00»; lo zero è «€ 0,00».
    $conIlVerbo = fn (int $c) => $c === 0 ? $euro(0) : ($c > 0 ? 'da versare ' : 'a suo credito ') . $euro($c);
    $c = $contesto;
    $unaSola = count($persone) === 1;
    $conStudio = isset($carta) && ($carta->haStudio() || $carta->cartaIntestata() !== null);
@endphp
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="UTF-8">
<title>{{ $titoloStampa }} – {{ $esercizio->nome }}</title>
@include('pdf.gestionale._rendiconto_stile')
<style>
    table.p { font-size: 7.5pt; }
    table.p td.k, table.p td.kn { border-top: 1.2px solid #0E2238; font-weight: bold; color: #0E2238; }
    table.p tr.tot td { border-bottom: 1px solid #0E2238; }
    .quando { margin-top: 10px; font-size: 8pt; color: #26313F; }
    .quando b { color: #0E2238; }
    .nota { font-size: 7.5pt; color: #5A6B7B; margin: 4px 0 0; }
</style>
</head>
<body>

@include('pdf.gestionale._rendiconto_testa', ['alla' => $alla, 'chi' => $unaSola ? $persone[0]['nome'] : null])

@foreach($persone as $p)
@php $sezione = 0; @endphp
@if(! $loop->first)
<pagebreak />
@if($conStudio)
@component('pdf._carta.testata_inter', ['carta' => $carta, 'condominio' => $condominio, 'att' => $titoloStampa])
<b class="forte">{{ $esercizio->nome }}</b> · dal <b class="forte">{{ $esercizio->data_inizio?->format('d/m/Y') }}</b> al <b class="forte">{{ $esercizio->data_fine?->format('d/m/Y') }}</b> · Stampato il <b class="forte">{{ ($data_emissione_stampe ?? \App\Helpers\DateHelper::adessoUtente())->format('d/m/Y') }}</b>
@endcomponent
@else
<table class="testata">
    <tr>
        <td>
            <div class="ente">{{ $condominio->nome }}</div>
            <div class="att">{{ $titoloStampa }}</div>
            <div class="rif">@if($condominio->indirizzo) {{ $condominio->indirizzo }} @endif</div>
        </td>
        <td class="doc">
            <b class="forte">{{ $esercizio->nome }}</b><br>
            dal <b class="forte">{{ $esercizio->data_inizio?->format('d/m/Y') }}</b> al <b class="forte">{{ $esercizio->data_fine?->format('d/m/Y') }}</b><br>
            Stampato il <b class="forte">{{ ($data_emissione_stampe ?? \App\Helpers\DateHelper::adessoUtente())->format('d/m/Y') }}</b>
        </td>
    </tr>
</table>
@endif
@endif

<h1>{{ $c['titolo'] }}</h1>
<p class="sotto">{{ $c['sotto'] }}</p>

<table class="dati">
    <tr>
        <td style="width: 28%;">
            <div class="dato-et">Per</div>
            <div class="dato-vl">{{ $p['nome'] }}</div>
            @if($p['indirizzo'] !== '')<div class="dato-sub">{{ $p['indirizzo'] }}</div>@endif
        </td>
        <td style="width: 24%;">
            <div class="dato-et">Passa {{ $c['nel_nuovo'] }}</div>
            <div class="dato-vl">{{ $conIlVerbo($p['passa']) }}</div>
            <div class="dato-sub">origine {{ $c['anno_vecchio'] }}</div>
        </td>
        <td style="width: 24%;">
            <div class="dato-et">Da dove viene</div>
            <div class="dato-vl">rendiconto {{ $p['da_dove']['rendiconto'] }}</div>
            @if($p['da_dove']['approvato_il'] !== null)<div class="dato-sub">approvato il {{ $p['da_dove']['approvato_il'] }}</div>@endif
        </td>
        <td style="width: 24%;">
            @if($p['quando'] !== null)
                <div class="dato-et">{{ $p['quando']['etichetta'] }}</div>
                <div class="dato-vl">{{ $p['quando']['valore'] }}</div>
                @if($p['quando']['sotto'] !== null)<div class="dato-sub">{{ $p['quando']['sotto'] }}</div>@endif
            @endif
        </td>
    </tr>
</table>

@if($p['nessuna'])
    <p class="chiusura">{{ ucfirst($c['nel_nuovo']) }} non passa niente {{ $c['dal_vecchio'] }}.</p>
@else
    <div class="chiusura"><b>Come leggere questo foglio.</b> {{ $p['come_leggere'] }}</div>
@endif

@foreach($p['sezioni'] as $s)
@php $sezione++; @endphp
<h2><span class="sec">§ {{ $sezione }}</span> {{ $s['titolo'] }}@if(filled($s['ruolo'] ?? null)) · {{ $s['ruolo'] }}@endif</h2>
<table class="p" style="page-break-inside: avoid;" autosize="1">
    <thead><tr><th style="width: 80%;">{{ ucfirst($c['dal_vecchio']) }}</th><th class="n" style="width: 20%;">Importo</th></tr></thead>
    <tbody>
        @foreach($s['righe'] as $r)
            <tr class="{{ $r['tipo'] === 'tot' ? 'tot' : '' }}">
                <td class="{{ in_array($r['tipo'], ['k', 'tot'], true) ? 'k' : '' }}">{{ $r['testo'] }}@if(filled($r['nota'] ?? null)) <span class="d">· {{ $r['nota'] }}</span>@endif</td>
                <td class="n {{ in_array($r['tipo'], ['k', 'tot'], true) ? 'kn' : '' }}">{{ ($r['verbo'] ?? false) ? $conIlVerbo((int) $r['importo']) : $euro((int) $r['importo']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
@endforeach

@if($p['restano'] !== null)
    <p class="chiusura">{{ $p['restano']['frase'] }}</p>
@endif
@if(($p['credito'] ?? null) !== null)
    <p class="chiusura">{{ $p['credito'] }}</p>
@endif

@if(($p['acconto_dopo'] ?? null) !== null)
<table class="p" style="page-break-inside: avoid;" autosize="1">
    <tbody>
        <tr>
            <td style="width: 80%;">{{ $p['acconto_dopo']['etichetta'] }} <span class="d">· versato in anticipo, non entra nel conguaglio né in ciò che passa; la prima rata lo propone allo scalo</span></td>
            <td class="n" style="width: 20%;">{{ $euro((int) $p['acconto_dopo']['importo']) }}</td>
        </tr>
    </tbody>
</table>
@endif

@if(($p['acconto_resta'] ?? null) !== null)
<table class="p" style="page-break-inside: avoid;" autosize="1">
    <tbody>
        <tr>
            <td style="width: 80%;">{{ $p['acconto_resta']['etichetta'] }} <span class="d">· resta un acconto, non entra nel conguaglio né in ciò che passa; la prima rata lo propone allo scalo</span></td>
            <td class="n" style="width: 20%;">{{ $euro((int) $p['acconto_resta']['importo']) }}</td>
        </tr>
    </tbody>
</table>
@endif

@if($p['nel_nuovo'] !== null)
@php $sezione++; @endphp
<h2><span class="sec">§ {{ $sezione }}</span> {{ ucfirst($p['nel_nuovo']['nel']) }}</h2>
<table class="p" style="page-break-inside: avoid;" autosize="1">
    <tbody>
        @foreach($p['nel_nuovo']['righe'] as $r)
            <tr>
                <td style="width: 80%;">{{ $r['testo'] }}@if(filled($r['nota'] ?? null)) <span class="d">· {{ $r['nota'] }}</span>@endif</td>
                <td class="n" style="width: 20%;">{{ $conIlVerbo((int) $r['importo']) }}</td>
            </tr>
        @endforeach
        <tr class="tot">
            <td class="k">Il suo saldo {{ $c['del_nuovo'] }} parte da</td>
            <td class="n kn">{{ $conIlVerbo((int) $p['nel_nuovo']['parte_da']) }}</td>
        </tr>
    </tbody>
</table>
@endif

@if($p['in_fondo'] !== null)
    <p class="quando">{{ $p['in_fondo'] }}</p>
@endif

@if(! empty($firma_stampe_absolute_path))
<table style="width: 100%; border-collapse: collapse; page-break-inside: avoid;">
    <tr><td style="border: 0; padding: 18px 0 4px 0; text-align: right; font-size: 7pt; letter-spacing: 1.1pt; text-transform: uppercase; color: #5A6B7B;">L'amministratore</td></tr>
    <tr><td style="border: 0; padding: 0; text-align: right;"><img src="{{ $firma_stampe_absolute_path }}" style="max-width: 150px; max-height: 56px;"></td></tr>
</table>
@endif
@endforeach

</body>
</html>
