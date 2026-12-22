{{--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
--}}
@extends('pdf.base')

{{--
  Le lettere ai condòmini: promemoria, sollecito, diffida, messa in mora. Ognuna comincia su una pagina nuova, anche quando il PDF ne porta
  molte. Ogni voce di `$lettere` è l'istantanea della lettera (`EmissioneLettere::voceDallaRiga()`, in centesimi): il tipo e il suo nome, che
  è il titolo; la persona com'era; il testo con i campi già riempiti; le righe con il residuo e il ritardo di allora; il totale; il termine;
  l'IBAN; il giorno della situazione. Di una rata coperta in parte da un accordo di rientro la riga dice la parte fuori dall'accordo
  (`da_versare`); la parte in accordo non è nella lettera.

  L'impaginazione è quella di una lettera: in alto a sinistra lo studio che scrive (se le impostazioni di stampa lo dicono), con il logo e tutti
  i suoi dati, e sotto il condominio con il codice fiscale; a destra il destinatario, con le righe allineate al margine destro. La colonna di
  sinistra è larga 112 mm meno il margine sinistro e va a capo 8 mm prima del destinatario. Con la carta intestata lo studio è sulla carta: in alto a
  sinistra «Amministratore del Condominio …». Il layout non
  scrive la sua intestazione né «Documento emesso il …»: la data sta sotto la testata. La firma: l'immagine per promemoria e sollecito; per diffida e messa in mora lo spazio per firmare a mano.
  `etichetta` ('ANTEPRIMA' o 'PROVA') dice in testa che il PDF non è una lettera mandata.

  Le gestioni che si pagano a parte (1.13.0-beta.6, decisione 1611 (4)): le loro righe stanno in un blocco loro, con il nome della gestione in testa e il
  loro totale, e il riquadro «Per i bonifici» dice una riga per bonifico, con la sua cifra e il suo IBAN (quello della gestione, o quello scelto se la
  gestione non ha un conto suo). Il totale della lettera resta quello di tutte le righe. Rossi: «€ 200,00 sull'IBAN IT60… (Intesa Sanpaolo)» e
  «Lavori facciata 2026: € 250,00 sull'IBAN IT12… (BCC)». Una lettera senza gestioni a parte (`a_parte` vuoto) è quella di prima, riga per riga.
--}}
@php
    $firmaLettera = $firma_stampe_absolute_path ?? null;
    $firma_stampe_absolute_path = null;
    $intestazione_propria = true;
    $piede_senza_data = true;
    $euro = fn (int $cents) => '€ ' . number_format($cents / 100, 2, ',', '.');
    $giorno = fn (?string $data) => $data ? \Carbon\Carbon::parse($data)->format('d/m/Y') : '';
    // Lo studio della carta delle lettere (la dà la stampa; resa da sola, la vista la chiede): in alto a sinistra con il logo e tutti i suoi dati.
    $carta ??= app(\App\Services\PDF\CartaDiStampa::class)->perGruppo(\App\Services\PDF\GruppoCarta::LETTERE);
    // I titoli, i loro filetti e il nome di chi scrive hanno il colore della carta dello studio; senza un colore, quello di sempre.
    $coloreTitoli = \App\Services\PDF\Carta::coloreDi($carta, '#1e3a5f');
    $condominioVia = trim((string) ($condominio->indirizzo ?? ''));
    $condominioCitta = trim(implode(' ', array_filter([$condominio->cap ?? null, $condominio->comune ?? null, filled($condominio->provincia ?? null) ? '(' . $condominio->provincia . ')' : null], 'filled')));
@endphp

@section('title', count($lettere) === 1 ? ($lettere[0]['titolo'] ?? 'Lettera') . ' — ' . ($lettere[0]['persona']['nome'] ?? '') : 'Lettere ai condòmini')

@section('content')
@foreach($lettere as $i => $l)
    @if($i > 0)
        <pagebreak resetpagenum="1" />
    @endif
    @php
        $promemoria = ($l['tipo'] ?? '') === 'promemoria';
        $aMano = in_array($l['tipo'] ?? '', ['diffida', 'messa_in_mora'], true);
        // La riga a parte del termine: solo se il testo non usa già [termine] (la scrive la voce della lettera).
        $termine = $l['riga_del_termine'] ?? null;
        $luogoData = trim(($l['luogo'] ? $l['luogo'] . ', ' : '') . $l['emessa_il']);
        $ibanTesto = filled($l['iban'] ?? null) ? 'IBAN ' . $l['iban'] . (filled($l['intestatario'] ?? null) ? ', intestato a ' . $l['intestatario'] : '') : null;
        // Le gestioni a parte: un gruppo di righe per bonifico. Senza, un gruppo solo con tutte le righe, senza testa né totale suo: la tabella di prima.
        $blocchi = array_values((array) ($l['a_parte'] ?? []));
        $gruppi = [];
        if ($blocchi === []) {
            $gruppi[] = ['righe' => $l['righe'], 'testa' => null, 'totale' => null];
        } else {
            $gestioniAParte = array_map(fn ($b) => (int) $b['gestione_id'], $blocchi);
            $altre = array_values(array_filter($l['righe'], fn ($r) => ! in_array((int) ($r['a_parte'] ?? 0), $gestioniAParte, true)));
            if ($altre !== []) {
                $gruppi[] = ['righe' => $altre, 'testa' => null, 'totale' => ['Da versare con un bonifico', (int) ($l['totale_altre'] ?? 0)]];
            }
            foreach ($blocchi as $b) {
                $gruppi[] = ['righe' => array_values(array_filter($l['righe'], fn ($r) => (int) ($r['a_parte'] ?? 0) === (int) $b['gestione_id'])),
                    'testa' => $b['nome'] . ': si paga a parte, con un bonifico suo', 'totale' => ['Da versare con il bonifico a parte', (int) $b['totale']]];
            }
            // Con un gruppo solo (tutte le righe di una gestione a parte) il suo totale è il totale della lettera: non si ripete.
            if (count($gruppi) === 1) {
                $gruppi[0]['totale'] = null;
            }
            // Una riga per bonifico: le altre righe sull'IBAN scelto, ogni gestione a parte sul suo, o sull'IBAN scelto se non ne ha uno suo.
            $coordinate = function (?string $iban, ?string $banca, ?string $intestatario): ?string {
                return filled($iban) ? "sull'IBAN " . $iban . (filled($banca) ? ' (' . $banca . ')' : '') . (filled($intestatario) ? ', intestato a ' . $intestatario : '') : null;
            };
            $bonifici = [];
            if ($altre !== [] && filled($l['iban'] ?? null)) {
                $bonifici[] = $euro((int) ($l['totale_altre'] ?? 0)) . ' ' . $coordinate($l['iban'], $l['banca'] ?? null, $l['intestatario'] ?? null);
            }
            foreach ($blocchi as $b) {
                $proprio = filled($b['iban'] ?? null);
                $dove = $proprio ? $coordinate($b['iban'], $b['banca'] ?? null, $b['intestatario'] ?? null)
                    : $coordinate($l['iban'] ?? null, $l['banca'] ?? null, $l['intestatario'] ?? null);
                $bonifici[] = $b['nome'] . ': ' . $euro((int) $b['totale']) . ($dove !== null ? ' ' . $dove : '') . ($proprio ? '' : ', con un bonifico a parte');
            }
            // Il riquadro c'è se almeno un bonifico ha l'IBAN, come prima senza gestioni a parte.
            $conIban = filled($l['iban'] ?? null) || collect($blocchi)->contains(fn ($b) => filled($b['iban'] ?? null));
            $ibanTesto = $conIban ? $bonifici : null;
        }
    @endphp

    @if(!empty($l['etichetta']))
        <table style="width: 100%; border-collapse: collapse; margin-bottom: 8px;">
            <tr>
                <td style="padding: 6px 10px; border: 1.5px dashed #9c4221; color: #9c4221; font-size: 11pt; font-weight: bold; text-align: center;">{{ $l['etichetta'] }} — non è una lettera mandata</td>
            </tr>
        </table>
    @endif

    {{-- `overflow: wrap`: una parola più larga della colonna (una PEC, un sito) va a capo dove la colonna finisce, e la colonna non si allarga. --}}
    <table style="width: 100%; border-collapse: collapse; margin-bottom: 16px; overflow: wrap;">
        <tr>
            <td style="width: {{ \App\Services\PDF\Carta::larghezzaMittente($carta) }}; padding: 0 {{ \App\Services\PDF\Carta::SPAZIO_PRIMA_DEL_DESTINATARIO }}mm 0 0; vertical-align: top;">
                {{-- Con la carta intestata lo studio è stampato sulla carta: sotto, come dopo il blocco dello studio, chi scrive per il condominio. --}}
                @if($carta->haStudio() || $carta->cartaIntestata() !== null)
                    @if($carta->haStudio())
                        @include('pdf._carta.mittente')
                    @endif
                    <div style="font-size: 9pt; color: #333; line-height: 1.4;">
                        {{-- Il nome del condominio va sotto «Amministratore del» solo quando non ci sta sulla stessa riga (decisione 1627), invece di spezzarsi a metà. --}}
                        Amministratore del
                        @if(\App\Services\PDF\Carta::nomeACapo($carta, \App\Services\Gestionale\Lettere\TestiLettere::condominioConNome((string) $condominio->nome)))<br>@endif
                        <strong>{{ \App\Services\Gestionale\Lettere\TestiLettere::condominioConNome((string) $condominio->nome) }}</strong>
                        @if($condominioVia !== '')<br>{{ $condominioVia }}@endif
                        @if($condominioCitta !== '')<br>{{ $condominioCitta }}@endif
                        @if(filled($condominio->codice_fiscale ?? null))<br>C.F. {{ $condominio->codice_fiscale }}@endif
                    </div>
                @else
                    <div style="font-size: 11pt; font-weight: bold; color: {{ $coloreTitoli }}; line-height: 1.25;">{{ $condominio->nome }}</div>
                    <div style="font-size: 9pt; color: #333; margin-top: 2px; line-height: 1.45;">
                        @if($condominioVia !== ''){{ $condominioVia }}<br>@endif
                        @if($condominioCitta !== ''){{ $condominioCitta }}<br>@endif
                        @if(filled($condominio->codice_fiscale ?? null))C.F. {{ $condominio->codice_fiscale }}@endif
                    </div>
                @endif
            </td>
            <td style="padding: 0; vertical-align: top; text-align: right;">
                <div style="font-size: 11pt; font-weight: bold; color: #222; line-height: 1.3;">{{ $l['persona']['nome'] ?? '' }}</div>
                @if(filled($l['persona']['indirizzo'] ?? null))
                    <div style="font-size: 9.5pt; color: #333; margin-top: 2px; line-height: 1.4;">{{ $l['persona']['indirizzo'] }}</div>
                @endif
            </td>
        </tr>
    </table>

    <div style="font-size: 9pt; color: #444; margin-bottom: 8px;">{{ $luogoData }}</div>

    <div style="border-bottom: 2px solid {{ $coloreTitoli }}; padding-bottom: 6px; margin-bottom: 10px;">
        <h2 style="margin: 0; font-size: 14pt; color: {{ $coloreTitoli }}; letter-spacing: 0.5px;">{{ $l['titolo'] }}</h2>
        {{-- Il nome con «Condominio» davanti una volta sola: un nome che comincia già con la parola non la ripete. --}}
        <div style="font-size: 9pt; color: #444; margin-top: 3px;">{{ $condominio_nel_titolo ?? \App\Services\Gestionale\Lettere\TestiLettere::condominioConNome((string) $condominio->nome) }}</div>
    </div>

    @if(filled($l['testo']))
        <div style="font-size: 10pt; line-height: 1.5; margin-bottom: 12px;">{!! nl2br(e($l['testo'])) !!}</div>
    @endif

    <table style="width: 100%; border-collapse: collapse; font-size: 9pt; margin-bottom: 6px;">
        <thead>
            <tr style="background: #eef2f7; color: #1e3a5f;">
                <th style="text-align: left; padding: 4px; border-bottom: 1px solid #c0ccd8;">Unità</th>
                <th style="text-align: left; padding: 4px; border-bottom: 1px solid #c0ccd8;">Rata</th>
                <th style="text-align: left; padding: 4px; border-bottom: 1px solid #c0ccd8;">Scadenza</th>
                <th style="text-align: right; padding: 4px; border-bottom: 1px solid #c0ccd8;">Da versare</th>
                @if(!$promemoria)
                    <th style="text-align: left; padding: 4px; border-bottom: 1px solid #c0ccd8;">Ritardo</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach($gruppi as $gruppo)
            @if($gruppo['testa'] !== null)
                <tr>
                    <td colspan="{{ $promemoria ? 4 : 5 }}" style="padding: 6px 4px 3px; font-weight: bold; color: #1e3a5f; border-bottom: 1px solid #c0ccd8;">{{ $gruppo['testa'] }}</td>
                </tr>
            @endif
            @foreach($gruppo['righe'] as $r)
                @php
                    $nomeRata = ((int) ($r['numero_rata'] ?? 0)) === 0 ? 'Rata 0 (pregresso)' : 'Rata ' . $r['numero_rata'];
                    $nomeRata .= filled($r['piano'] ?? null) ? ' — ' . $r['piano'] : '';
                    // Un addebito a una persona sola si chiama con la sua causale: «Rata 1» si confonderebbe con la rata 1 del preventivo.
                    $nomeRata = filled($r['addebito'] ?? null) ? \App\Models\Gestionale\PianoRate::nomeDellAddebito($r['addebito']) : $nomeRata;
                @endphp
                <tr>
                    <td style="padding: 3px 4px; border-bottom: 1px solid #e3e8ef;">{{ $r['unita'] ?? '' }}</td>
                    <td style="padding: 3px 4px; border-bottom: 1px solid #e3e8ef;">{{ $nomeRata }}@if(filled($r['ereditato'] ?? null))<br><span style="font-size: 8pt; color: #555;">{{ $r['ereditato'] }}</span>@endif</td>
                    <td style="padding: 3px 4px; border-bottom: 1px solid #e3e8ef;">{{ $giorno($r['scadenza'] ?? null) }}</td>
                    <td style="padding: 3px 4px; border-bottom: 1px solid #e3e8ef; text-align: right; white-space: nowrap;">{{ $euro((int) ($r['da_versare'] ?? $r['residuo'] ?? 0)) }}</td>
                    @if(!$promemoria)
                        <td style="padding: 3px 4px; border-bottom: 1px solid #e3e8ef;">{{ $r['ritardo'] ?? '' }}</td>
                    @endif
                </tr>
            @endforeach
            @if($gruppo['totale'] !== null)
                <tr>
                    <td colspan="3" style="padding: 3px 4px; text-align: right;">{{ $gruppo['totale'][0] }}</td>
                    <td style="padding: 3px 4px; text-align: right; white-space: nowrap;">{{ $euro($gruppo['totale'][1]) }}</td>
                    @if(!$promemoria)<td></td>@endif
                </tr>
            @endif
            @endforeach
            <tr>
                <td colspan="3" style="padding: 4px; text-align: right; font-weight: bold;">Totale</td>
                <td style="padding: 4px; text-align: right; font-weight: bold; white-space: nowrap;">{{ $euro((int) $l['totale']) }}</td>
                @if(!$promemoria)<td></td>@endif
            </tr>
        </tbody>
    </table>
    <div style="font-size: 8pt; color: #555; margin-bottom: 10px;">Situazione al {{ $giorno($l['alla']) }}: i versamenti registrati dopo non sono compresi.</div>

    @if($termine !== null)
        <div style="font-size: 9.5pt; margin-bottom: 6px;">Termine per il versamento: <strong>{{ $termine }}</strong>.</div>
    @endif

    @if(is_array($ibanTesto))
        <table style="width: 100%; border-collapse: collapse; font-size: 9pt; margin-top: 4px;">
            <tr>
                <td style="padding: 6px 8px; border: 1px solid #d1dbe8; background: #f9fafb;">
                    <span style="font-size: 7pt; font-weight: bold; text-transform: uppercase; color: #888;">{{ count($ibanTesto) === 1 ? 'Per il bonifico' : 'Per i bonifici' }}</span>
                    @foreach($ibanTesto as $bonifico)
                        <br>{{ $bonifico }}
                    @endforeach
                </td>
            </tr>
        </table>
    @elseif($ibanTesto !== null)
        <table style="width: 100%; border-collapse: collapse; font-size: 9pt; margin-top: 4px;">
            <tr>
                <td style="padding: 6px 8px; border: 1px solid #d1dbe8; background: #f9fafb;">
                    <span style="font-size: 7pt; font-weight: bold; text-transform: uppercase; color: #888;">Per il bonifico</span><br>
                    {{ $ibanTesto }}
                </td>
            </tr>
        </table>
    @endif

    @if($aMano)
        <div style="margin-top: 32px; text-align: right; page-break-inside: avoid;">
            <div style="font-size: 10pt; margin-bottom: 30px; color: #1e3a5f;">L'Amministratore</div>
            <div style="font-size: 8pt; color: #666;">Firma dell'amministratore ______________________________</div>
        </div>
    @elseif(!empty($firmaLettera))
        <div style="margin-top: 24px; text-align: right; page-break-inside: avoid;">
            <div style="font-size: 10pt; margin-bottom: 8px; color: #1e3a5f;">L'Amministratore</div>
            <img src="{{ $firmaLettera }}" style="max-width: 180px; max-height: 80px;">
        </div>
    @else
        <div style="margin-top: 24px; text-align: right; font-size: 10pt; color: #1e3a5f;">L'Amministratore</div>
    @endif
@endforeach
@endsection
