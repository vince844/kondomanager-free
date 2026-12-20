{{--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
--}}
@extends('pdf.base')

@section('title', 'Rapporto di importazione')

@section('content')
    {{--
        Il documento di consegna della migrazione. Non è una ricevuta: è la risposta scritta a
        «cosa è entrato, cosa no, e cosa resta da guardare» — la domanda che l'amministratore si
        sente fare dal successore, dal revisore o dall'assemblea.
    --}}
    <h1 style="font-size: 14pt; margin: 0 0 2mm;">Rapporto di importazione</h1>

    <p style="font-size: 9pt; color: #555; margin: 0 0 6mm;">
        {{ $lotto->condominio?->nome ?? 'Condominio non determinato' }}
        @if($lotto->completato_at) &middot; {{ \App\Helpers\DateHelper::istanteUtente($lotto->completato_at) }} @endif
        &middot; {{ $creati }} record creati
        <br>
        Riferimento lotto <span style="font-family: monospace;">{{ $lotto->uuid }}</span>
        {{--
            L'origine si legge dal tipo dei file del lotto, non da `sorgente`: quella colonna
            vale «danea» anche per il modello compilato a mano, e il foglio che si allega a un
            verbale non può dire «danea» per un'importazione che da Danea non è mai passata.
        --}}
        @php
            $tipiFile = $lotto->files->pluck('report_type')->filter()->unique();
            $origine = $tipiFile->isNotEmpty() && $tipiFile->every(fn ($t) => $t === \App\Services\Import\ReportType::ModelloManuale->value)
                ? 'modello di KondoManager'
                : 'Danea';
        @endphp
        &middot; origine: {{ $origine }}
    </p>

    {{--
        Tre stati, non due. `quadra` è `false` sia quando lo scarto non è zero sia quando **non
        è mai stato calcolato** (il riparto non portava la riga «TOTALE COMPLESSIVO»): con due
        soli rami, un file senza totale usciva rosso con scritto «non quadrano» in grassetto —
        cioè «verificato e sbagliato» al posto di «non ho potuto verificare».
        È la differenza fra un documento che accusa e uno che dichiara un limite, su un foglio
        che l'amministratore può allegare a un verbale.
    --}}
    @if($saldi)
        @php
            $verificabile = $saldi['scarto'] !== null;
            $sfondo = ! $verificabile ? '#fbf7ec' : ($saldi['quadra'] ? '#eefaf1' : '#fdecec');
            $bordo  = ! $verificabile ? '#dcc99a' : ($saldi['quadra'] ? '#9ad6ae' : '#e59b9b');
        @endphp
        <table style="width: 100%; margin-bottom: 6mm; font-size: 9pt;">
            <tr>
                <td style="padding: 2mm 3mm; background: {{ $sfondo }}; border: 1px solid {{ $bordo }};">
                    <strong>Quadratura dei saldi di apertura:</strong>
                    @if(! $verificabile)
                        <strong>non verificabile.</strong> Il riparto caricato non portava la riga
                        del totale complessivo, quindi non c&rsquo;era alcun numero con cui
                        confrontare la somma delle posizioni importate. Va confrontata a mano con
                        l&rsquo;ultimo rendiconto approvato, prima di emettere il primo piano rate.
                    @elseif($saldi['quadra'])
                        scarto {{ $saldi['scarto'] }} &mdash; la somma delle posizioni importate
                        coincide con il totale scritto nel riparto di origine.
                    @else
                        scarto {{ $saldi['scarto'] }} &mdash; <strong>non quadrano.</strong>
                    @endif
                </td>
            </tr>
        </table>
    @endif

    <h2 style="font-size: 11pt; margin: 0 0 2mm;">Cosa è entrato</h2>

    {{--
        I saltati divisi come nella pagina dell'esito (Coda 1128, `conti()` in `components/import/esito.ts`): c'erano già, ripetuti nei
        file, non entrati, da `SaltatiDelLotto::perLivello()`. Una colonna «Saltati» sola metteva insieme i saldi che c'erano già e quello
        con un'altra cifra («Saltati 4»), mentre la pagina dice «3 c'erano già, 1 non entrato». Il condominio e gli esercizi si leggono come
        nella pagina: i loro saltati c'erano già. Senza i conti (una vista resa senza `saltati`) le tre colonne dicono zero, come la pagina.
    --}}
    @php
        $niente = ['gia' => 0, 'ripetuti' => 0, 'fuori' => 0];
        $diviso = fn (array $l) => in_array($l['livello'] ?? null, ['condominio', 'esercizi'], true)
            ? ['gia' => (int) $l['saltati'], 'ripetuti' => 0, 'fuori' => 0]
            : (($saltati ?? [])[$l['livello'] ?? ''] ?? $niente);
    @endphp
    <table style="width: 100%; border-collapse: collapse; font-size: 9pt; margin-bottom: 6mm;">
        <thead>
            <tr style="background: #f2f5f8;">
                <th style="text-align: left; padding: 1.5mm 2mm; border-bottom: 1px solid #c0ccd8; white-space: nowrap;">Livello</th>
                <th style="text-align: right; padding: 1.5mm 2mm; border-bottom: 1px solid #c0ccd8; white-space: nowrap;">Nuovi</th>
                <th style="text-align: right; padding: 1.5mm 2mm; border-bottom: 1px solid #c0ccd8; white-space: nowrap;">Aggiornati</th>
                <th style="text-align: right; padding: 1.5mm 2mm; border-bottom: 1px solid #c0ccd8; white-space: nowrap;">C'erano già</th>
                <th style="text-align: right; padding: 1.5mm 2mm; border-bottom: 1px solid #c0ccd8; white-space: nowrap;">Ripetuti nei file</th>
                <th style="text-align: right; padding: 1.5mm 2mm; border-bottom: 1px solid #c0ccd8; white-space: nowrap;">Non entrati</th>
                <th style="text-align: left; padding: 1.5mm 2mm; border-bottom: 1px solid #c0ccd8; white-space: nowrap;">Esito</th>
            </tr>
        </thead>
        <tbody>
            @foreach($livelli as $l)
                @php($s = $diviso($l))
                <tr>
                    <td style="padding: 1.5mm 2mm; border-bottom: 1px solid #e6ebf0; white-space: nowrap;">{{ $l['etichetta'] }}</td>
                    <td style="padding: 1.5mm 2mm; border-bottom: 1px solid #e6ebf0; text-align: right;">{{ $l['creati'] }}</td>
                    <td style="padding: 1.5mm 2mm; border-bottom: 1px solid #e6ebf0; text-align: right;">{{ $l['uniti'] }}</td>
                    <td style="padding: 1.5mm 2mm; border-bottom: 1px solid #e6ebf0; text-align: right;">{{ $s['gia'] }}</td>
                    <td style="padding: 1.5mm 2mm; border-bottom: 1px solid #e6ebf0; text-align: right;">{{ $s['ripetuti'] }}</td>
                    <td style="padding: 1.5mm 2mm; border-bottom: 1px solid #e6ebf0; text-align: right;">{{ $s['fuori'] }}</td>
                    <td style="padding: 1.5mm 2mm; border-bottom: 1px solid #e6ebf0; white-space: nowrap;">
                        {{-- Gli stessi stati della schermata dell'esito (`ImportEsito.vue`): un livello
                             non fornito non è «fermato», e uno che nei file non c'era non è «a posto». I saldi con una
                             posizione che aveva già un'altra cifra sono «cifre diverse, da controllare» (Coda 1040 nella pagina,
                             Coda 1103 qui): «già in archivio» o «completo» direbbero che è tutto dentro. «già in archivio» è la parola
                             della pagina (Coda 1128): prima qui c'era «era già a posto». --}}
                        @if(! empty($l['per_scelta'])) non importati, per tua scelta
                        @elseif(! empty($l['saltato'])) non fornito
                        @elseif(! $l['riuscito']) fermato
                        @elseif(collect($l['avvisi'] ?? [])->contains(fn ($a) => in_array($a['codice'] ?? null, ['saldi.posto_gia_occupato', 'saldi.posto_occupato_nell_in_corso'], true))) cifre diverse, da controllare
                        @elseif($l['gia_a_posto'] && ! $l['creati'] && ! $l['uniti'] && ! $l['saltati']) non nei tuoi file
                        @elseif($l['gia_a_posto']) già in archivio
                        @else completo
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{-- Quello che non è entrato perché il file non c'era o per scelta: che cosa manca e chi lo scrive (come la schermata dell'esito). --}}
    @foreach($livelli as $l)
        @if(! empty($l['saltato']) && ! empty($l['prerequisiti_mancanti']))
            <p style="font-size: 9pt; margin: 0 0 1mm;"><strong>{{ $l['etichetta'] }}</strong></p>
            @foreach($l['prerequisiti_mancanti'] as $p)
                <p style="font-size: 9pt; margin: 0 0 1mm;">{{ $p['cosa_manca'] }}</p>
                <p style="font-size: 9pt; color: #666; margin: 0 0 3mm;">{{ $p['rimedio'] }}</p>
            @endforeach
        @endif
    @endforeach

    @if(count($controlli))
        <h2 style="font-size: 11pt; margin: 0 0 1mm;">Da controllare</h2>
        <p style="font-size: 8pt; color: #666; margin: 0 0 2mm;">
            Nessuna di queste ha impedito l'importazione. Lo stato è quello di oggi:
            le voci che il sistema sa verificare si chiudono da sole quando il problema sparisce.
        </p>

        <table style="width: 100%; border-collapse: collapse; font-size: 8.5pt;">
            @foreach($controlli as $c)
                <tr>
                    <td style="padding: 2mm; border-bottom: 1px solid #e6ebf0; vertical-align: top;">
                        <strong>{{ $c['titolo'] }}</strong>
                        @if($c['rimedio'])
                            <br><span style="color: #555;">{{ $c['rimedio'] }}</span>
                        @endif
                        @if($c['titolo'] !== $c['messaggio_originale'])
                            <br><span style="color: #888; font-size: 7.5pt;">
                                All'importazione: {{ $virgolette($c['messaggio_originale']) }}
                            </span>
                        @endif
                    </td>
                    <td style="padding: 2mm; border-bottom: 1px solid #e6ebf0; text-align: right;
                               vertical-align: top; white-space: nowrap; width: 28mm;">
                        {{ $etichetteStato[$c['stato']] ?? $c['stato'] }}
                    </td>
                </tr>
            @endforeach
        </table>
    @endif
@endsection
