{{--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
--}}
{{--
  Il prospetto «chiusura e apertura» stampato da solo, con le cifre di questo momento: i due anni accanto, poi le stesse tabelle del riepilogo della chiusura
  (il parziale `_prospetto_chiusura_apertura`). La carta del rendiconto, in verticale, senza firma.

  ⚠️ Blade: una direttiva attaccata a un carattere di parola NON viene compilata. Ogni `@if`/`@endif` qui ha uno spazio o un a-capo prima.
--}}
@php
    $pr = $prospetto;
    $daQuando = \Carbon\CarbonImmutable::parse($pr['da']['al'])->format('d/m/Y');
    $aQuando = \Carbon\CarbonImmutable::parse($pr['a']['dal'])->format('d/m/Y');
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
</style>
</head>
<body>

@include('pdf.gestionale._rendiconto_testa', ['alla' => $alla])

<h1>Chiusura e apertura</h1>
<p class="sotto">{{ $pr['da']['anno'] }} al {{ $daQuando }} · {{ $pr['a']['anno'] }} al {{ $aQuando }} · Stampato il {{ $stampato->format('d/m/Y') }} alle {{ $stampato->format('H:i') }}</p>
<p class="testo">Il {{ $daQuando }} letto dal {{ $pr['da']['anno'] }}, il {{ $aQuando }} letto dal {{ $pr['a']['anno'] }}. Le cifre di questo momento. Se un numero non torna, l'errore è in una registrazione datata in un anno e scritta nell'altro, o in un conguaglio.</p>

{{-- Coda 1116: le righe dei condòmini scelte nel menu «Stampa» (`$sceltaDelleRighe`); i totali restano di tutti. Il riepilogo della chiusura non la passa: resta intero. --}}
@include('pdf.gestionale._prospetto_chiusura_apertura', ['prospetto' => $pr, 'soloRighe' => $sceltaDelleRighe ?? 'tutti'])

</body>
</html>
