<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Movimenti;

use App\Services\Gestionale\Inbox\CompitoPagareDellaFattura;
use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Services\Gestionale\Esercizi\AggancioDellaGestione;
use App\Services\Gestionale\Esercizi\AggancioDelloStorno;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\ScritturaContabile;
use App\Services\Gestionale\Duplicati\CollisioneUnicaFattura;
use App\Services\Gestionale\FatturaPassivaService;
use App\Traits\HandleFlashMessages;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;

class StornoFatturaController extends Controller
{
    use HandleFlashMessages;

    public function __invoke(Request $request, Condominio $condominio, FatturaPassiva $fattura, FatturaPassivaService $service)
    {
        // Le guardie stanno sul model — `FatturaPassiva::motivoBloccoStorno()` — con i loro perché: l'elenco mostra lo
        // stesso motivo che applica il server, come per l'eliminazione. Dalla 1.11.0-beta.35 guardano anche i piani rate
        // (R1 della Fase 1-bis): una fattura annullata restava nel suo piano, e le rate la chiedevano ancora.
        // withErrors e non flash: in una visita Inertia il flash impostato da back() non arriva a schermo, e
        // l'operazione veniva rifiutata in silenzio. Il canale degli errori di validazione è quello che il frontend
        // riceve sempre.
        if ($motivo = $fattura->motivoBloccoStorno()) {
            return back()->withErrors(['storno_vietato' => $motivo]);
        }

        // La ritenuta del documento già versata con un pagamento poi stornato: lo storno della fattura passa, e il messaggio dice la cifra e che
        // cosa succede registrandola di nuovo (`RitenuteGiaVersateDelleFatture` lega la fattura nuova solo con lo stesso numero e la stessa data).
        $ritenutaVersata = app(\App\Services\Gestionale\F24\RitenuteGiaVersateDelleFatture::class)->leggi((int) $condominio->id, null, [(int) $fattura->id]);
        $fraseRitenuta = ($ritenutaVersata['versata'][$fattura->id] ?? 0) > 0 ? sprintf(
            ' La ritenuta di %s di questa fattura è già stata versata con la delega F24 del %s: se registri di nuovo la fattura con lo stesso numero, la stessa '
            .'data e la ritenuta, il suo pagamento la riconosce e non entra in una delega nuova; con un altro numero, un\'altra data o senza la ritenuta non la '
            .'riconosce, e la ritenuta versata resta un credito verso l\'Erario.',
            \App\Helpers\MoneyHelper::format((int) $ritenutaVersata['versata'][$fattura->id]),
            ($ritenutaVersata['data_versata'][$fattura->id] ?? null) === null ? '—' : \Carbon\Carbon::parse($ritenutaVersata['data_versata'][$fattura->id])->format('d/m/Y'),
        ) : '';

        // Il registro delle modifiche: lo storno è un gesto solo (la nota di credito, le scritture, la fattura congelata nel lotto). Il gesto si prepara
        // prima della transazione (i nomi si leggono qui: dentro, la prima lettura del condominio è il blocco); un rollback lo lascia da solo.
        $gestoDelloStorno = GestiDelRegistro::fatturaStornata($fattura);

        try {
            DB::beginTransaction();
            RegistroModifiche::apriGesto($gestoDelloStorno);

            // Coda 165 (1.11.0-beta.36): la guardia qui sopra legge senza lucchetto. Una nota del fornitore collegata
            // nello stesso istante da un'altra scheda («Collega a una fattura» blocca la fattura) passava lo stesso, e il
            // credito verso il fornitore contava due volte. Si rilegge la fattura bloccata e si riguarda (Fase 1-bis).
            $bloccata = FatturaPassiva::lockForUpdate()->find($fattura->id);
            if ($bloccata === null || ($motivo = $bloccata->motivoBloccoStorno())) {
                DB::rollBack();

                return back()->withErrors(['storno_vietato' => $motivo ?? 'La fattura non esiste più.']);
            }

            // --- AUTOGENERAZIONE SICURA PROTOCOLLO (Es. NC-2026-0001) ---
            // Dentro la transazione e con il condominio bloccato: due storni di due fatture nello stesso istante leggevano lo stesso ultimo numero, e il
            // secondo finiva sull'indice unico. L'anno è quello del giorno dell'amministratore, come ogni protocollo: alle 00:30 di Roma del 01/01 è già
            // l'anno nuovo.
            DB::table('condomini')->where('id', $condominio->id)->lockForUpdate()->first();
            $annoInCorso = \App\Helpers\DateHelper::adessoUtente()->format('Y');
            $ultimoProtocollo = DB::table('scritture_contabili')
                ->where('condominio_id', $condominio->id)
                ->where('numero_protocollo', 'like', "NC-{$annoInCorso}-%")
                ->orderBy('id', 'desc')
                ->value('numero_protocollo');

            if ($ultimoProtocollo && preg_match('/-(\d+)$/', $ultimoProtocollo, $matches)) {
                $nextNum = str_pad((int)$matches[1] + 1, 4, '0', STR_PAD_LEFT);
                $protocolloNC = "NC-{$annoInCorso}-{$nextNum}";
            } else {
                $protocolloNC = "NC-{$annoInCorso}-0001";
            }

            // FIX 1: LO SVUOTA-CESTINO
            // Eliminiamo fisicamente le vecchie scritture "soft-deleted" che bloccano la chiave univoca
            // X04 (1.13.0-beta.2): solo le scritture degli esercizi che ricevono ancora registrazioni; quelle di un anno approvato o bloccato restano.
            ScritturaContabile::onlyTrashed()
                ->where('condominio_id', $condominio->id)
                ->whereIn('esercizio_id', Esercizio::query()->where('condominio_id', $condominio->id)->whereIn('stato', Esercizio::SCRIVIBILI)->select('id'))
                ->forceDelete();

            // G19 (decisione 1098): lo storno va dove dice la data della scrittura della fattura, come ogni correzione senza natura. Nel terminato
            // resta nel suo anno alla sua data; in un anno approvato o bloccato va nell'in corso, al suo primo giorno (1096).
            $dove = AggancioDelloStorno::dove($fattura);

            // Coda 981 (decisione 1190): se l'in corso non ha la gestione della fattura, lo storno la aggancia come «Aggancia al …» (1161), e la finestra
            // lo ha detto prima della conferma (`AggancioDelloStorno::frase`). Senza, il servizio rifiuterebbe la nota con la frase delle pagine.
            // Le voci fermate e le tecniche si dicono come dopo «Aggancia al …».
            $agganciata = AggancioDelloStorno::daAgganciare($fattura, $dove->esercizio);
            $fraseAggancio = '';
            if ($agganciata !== null) {
                ['periodo' => $periodo, 'fermate' => $fermate, 'tecniche' => $tecniche] = AggancioDellaGestione::aggancia($agganciata, $dove->esercizio);
                $fraseAggancio = ' «' . $agganciata->nome . '» ora è anche nel ' . AggancioDellaGestione::anni($dove->esercizio)
                    . AggancioDellaGestione::quando($agganciata, $dove->esercizio, $periodo) . '.'
                    . ($fermate > 0 ? ' Negli esercizi di prima le sue voci restano con gli importi di oggi.' : '')
                    . AggancioDellaGestione::fraseDelleTecniche($tecniche, $dove->esercizio);
            }

            // Coda 687 (decisione 507): la nota dello storno va sulla gestione della fattura, che la fattura ricorda (la colonna, o la sua scrittura); per
            // i dati di prima, una gestione dell'esercizio della nota (Coda 981).
            $gestioneId = AggancioDelloStorno::gestione($fattura, $dove->esercizio);

            $stornoData = [
                'fornitore_id'               => $fattura->fornitore_id,
                'esercizio_id'               => $dove->esercizio->id,
                'giorno_nel_giornale'        => $dove->dataNelGiornale,
                'conto_corrente_id'          => $fattura->conto_corrente_id,
                'tipo_documento'             => 'nota_credito',
                'numero_documento'           => 'STORNO-' . ($fattura->numero_documento ?? $fattura->id),
                'numero_protocollo'          => $protocolloNC, 
                // Il giorno dell'amministratore, come l'anno del protocollo: alle 00:30 di Roma del 01/01 in UTC è ancora il 31/12.
                'data_documento'             => \App\Helpers\DateHelper::oggiUtente(),
                'data_scadenza'              => \App\Helpers\DateHelper::oggiUtente(),
                'importo_imponibile'         => abs($fattura->importo_imponibile / 100),
                'importo_iva'                => abs($fattura->importo_iva / 100),
                'importo_ritenuta'           => abs($fattura->importo_ritenuta / 100),
                'totale_documento'           => abs($fattura->totale_documento / 100),
                'netto_a_pagare'             => abs($fattura->netto_a_pagare / 100),
                'is_pregresso'               => $fattura->is_pregresso,
                // ⚠️ **Si leggono le colonne vere, non due attributi che non esistono**
                // (Fase 1-bis della beta.18, rilievo 4). `imponibile_pregresso` e
                // `aliquota_iva_pregressa` venivano scritte da `registraFattura()` ma non sono
                // colonne di `fatture_passive` (29 colonne, nessuna migrazione le crea) e il
                // modello ha `$guarded = ['id']`: Eloquent le scartava in silenzio, quindi
                // rileggerle dava **sempre null**. Lo storno di una fattura pregressa nasceva
                // così a zero: la fattura veniva marcata stornata e il giornale non veniva
                // toccato — il debito restava a bilancio senza che niente lo segnalasse.
                'imponibile_pregresso'       => abs((int) $fattura->importo_imponibile) / 100,
                // L'aliquota si ricava dal rapporto fra i due importi salvati: è il verso
                // inverso del calcolo che l'ha prodotta (`iva = imponibile * aliquota / 100`),
                // e torna al centesimo perché entrambi sono colonne reali.
                'aliquota_iva_pregressa'     => (int) $fattura->importo_imponibile !== 0
                    ? round(abs((int) $fattura->importo_iva) / abs((int) $fattura->importo_imponibile) * 100, 2)
                    : 0,
                // ⚠️ **L'aliquota qui sopra e un ripiego, non un dato.** Si ricava dal rapporto
                // fra i due importi salvati, e dalla beta.19 quel rapporto puo non essere piu
                // un'aliquota vera: l'imposta di una fattura importata e quella che il documento
                // dichiara, non `imponibile x aliquota`. Se il numero dichiarato e stato
                // conservato, lo si passa e vince; l'aliquota resta solo per i documenti vecchi.
                'imposta_pregressa'          => $fattura->dati_extra['fiscal']['imposta_pregressa_dichiarata'] ?? null,

                // ⚠️ **I riepiloghi del documento si tramandano alla nota di credito.**
                // Senza, la nota nasceva senza memoria: le righe copiate 1:1 portano
                // `importo_iva_dichiarata` e quindi il primo salvataggio è giusto, ma
                // `dati_extra.fiscal.riepiloghi_dichiarati` restava vuoto — e bastava riaprire
                // la nota per correggere una data perché l'IVA tornasse al calcolo per riga:
                // € 100,14 contro una fattura da € 100,15, con un centesimo di credito verso il
                // fornitore che nessuno chiude. Lo stesso ripiego che la modifica di una fattura
                // ha già, e che alla nota mancava. Trovato dalla Fase 1-bis della beta.19.
                'riepiloghi'                 => $fattura->dati_extra['fiscal']['riepiloghi_dichiarati'] ?? null,
                'modalita_pagamento'         => $fattura->modalita_pagamento,
                'gestione_id'                => $gestioneId,
                'stato_approvazione'         => 'approvata',
                // Design §8 punto 2: forzare false qui lasciava un DARE fantasma su
                // 2201 e un AVERE residuo su 2202 quando l'originale aveva ritenuta.
                // Propaghiamo il fatto dall'originale: se aveva ritenuta, lo storno
                // deve stornarla assieme al resto.
                'applica_ritenuta'           => $fattura->importo_ritenuta > 0,
                // FIX (revisione avversariale): FISSA l'importo dell'originale invece
                // di farlo ricalcolare da RitenutaService sullo stato ATTUALE del
                // fornitore. Se l'anagrafica del fornitore cambia fra la
                // registrazione e lo storno (es. diventa forfetario, o cambia
                // aliquota), ricalcolare produrrebbe un importo diverso da quello
                // davvero registrato — riaprendo lo stesso residuo fantasma su
                // 2201/2202 che questo storno deve chiudere. Lo storno annulla
                // l'importo REALE, non un importo "ricalcolato secondo le regole di oggi".
                'ritenuta_override' => $fattura->importo_ritenuta > 0 ? [
                    'importo_cents' => abs($fattura->importo_ritenuta),
                    'aliquota' => $fattura->dati_extra['fiscal']['ritenuta_details']['aliquota'] ?? null,
                    'codice_tributo' => $fattura->dati_extra['fiscal']['ritenuta_details']['codice_tributo'] ?? null,
                    'imponibile_calcolo' => $fattura->dati_extra['fiscal']['ritenuta_details']['imponibile_calcolo'] ?? null,
                ] : null,

                // ⚠️ **Niente `abs()` qui: lo storno deve essere lo specchio dell'originale,
                // non la somma dei suoi valori assoluti** (Fase 1-bis della beta.18, rilievo 1).
                // Una fattura ordinaria può contenere una riga negativa — lo storno «Oneri di
                // sistema» che ogni bolletta gas porta dentro il documento — e la beta.18 la
                // registra correttamente. Prendendo il valore assoluto riga per riga, la nota
                // di credito diventava **più grande** della fattura che deve annullare: su una
                // bolletta da € 109,80 (riga +€ 100,00 e storno −€ 10,00) nasceva una NC da
                // € 134,20: restavano € 24,40 di credito verso il fornitore a cui non
                // corrisponde nessun denaro, e un capitolo con spesa NEGATIVA che entra nel
                // rendiconto e si ripartisce ai condòmini. Lo scarto era esattamente 2 × il
                // lordo della riga negativa: la stessa firma aritmetica del difetto corretto
                // nel servizio, migrata qui.
                //
                // `DoubleEntryValidator` non poteva vederlo: le due scritture quadrano ciascuna
                // per sé, lo sbilancio è **fra** i due documenti.
                //
                // Il segno lo mette il moltiplicatore −1 del servizio, che riceve queste righe
                // come le riceverebbe da un modulo: naturali.
                'righe' => $fattura->righe->map(fn($r) => [
                    // Nei 1000 caratteri della colonna (Coda 1093): una riga lunga con «[STORNO] » davanti si accorcia, con «…» (Coda 1111).
                    'descrizione'        => self::rigaDelloStorno((string) $r->descrizione),
                    'importo_imponibile' => (float) $r->importo_imponibile / 100,
                    'aliquota_iva'       => (float) $r->aliquota_iva,
                    'importo_iva'        => (float) $r->importo_iva / 100,
                    // ⚠️ **Lo storno replica l'imposta registrata, non la ricalcola.**
                    // Dalla beta.19 l'IVA di una fattura importata è quella che il documento
                    // dichiara nei propri `DatiRiepilogo`, distribuita fra le righe: non
                    // corrisponde più a `round(imponibile × aliquota / 100)`. Ricalcolarla qui
                    // farebbe una nota di credito da € 100,14 contro una fattura da € 100,15,
                    // e `DoubleEntryValidator` non se ne accorgerebbe — le due scritture
                    // quadrano ciascuna per sé, e resterebbe un centesimo di credito verso il
                    // fornitore che nessuno chiude. `importo_iva` da solo non basta: il
                    // servizio lo ignora per costruzione, e questa chiave è il canale esplicito.
                    'importo_iva_dichiarata' => (float) $r->importo_iva / 100,
                    // La riga di un'unità porta la voce dell'addebito (`conto_addebito_id`): il servizio la riceve come la voce scelta nel modulo e la
                    // rimette sulla riga della nota, con la voce comune vuota.
                    'conto_id'           => $r->conto_id ?? ($r->immobile_id !== null ? $r->conto_addebito_id : null),
                    'immobile_id'        => $r->immobile_id,
                    // Propagati dall'originale per far tornare l'importo di ritenuta
                    // storncato esattamente identico a quello versato in origine.
                    'concorre_base_ritenuta' => $r->concorre_base_ritenuta,
                    'natura_riga_ritenuta'   => $r->natura_riga_ritenuta?->value,
                ])->toArray(),
                
                // --- INIZIO FIX: RIMBORSO FONDO E COPERTURE ---
                // Passiamo le stesse coperture. Il Service, essendo una Nota di Credito, 
                // invertirà il DARE/AVERE rimborsando automaticamente il Fondo Riserva!
                // ⚠️ **`conto_id` viaggia col proprio nome, oltre che dentro `fonte_id`.**
                // `fonte_id` appiattisce tre campi diversi — saldo, conto, fondo — in uno solo, e a
                // valle non è più possibile sapere quale dei tre fosse. Per una copertura di
                // **sopravvenienza** quel campo è il **capitolo di spesa** che la fattura pregressa
                // ha fatto creare, e serve per scriverne la contropartita sul mastro giusto: senza,
                // il costo di quel capitolo sopravviveva allo storno e continuava a ripartirsi ai
                // condòmini per un documento annullato. Coda 145.
                'coperture' => $fattura->coperture->map(fn($c) => [
                    'tipo_copertura' => $c->tipo_copertura,
                    'importo'        => abs($c->importo / 100),
                    'fonte_id'       => $c->saldo_id ?? $c->conto_id ?? $c->fondo_id,
                    'conto_id'       => $c->conto_id,
                ])->toArray(),
                // --- FINE FIX ---

                // --- INIZIO FIX: AUDIT TRAIL ---
                'dati_extra' => [
                    'nota_storno' => "Storno automatico a compensazione della fattura ID: {$fattura->id}",
                    'audit_trail' => [
                        'evento' => 'storno_fattura',
                        'fattura_originale_id' => $fattura->id,
                        'utente_id' => Auth::id(),
                        'data' => now()->toIso8601String(),
                        'azioni_generate' => ['storno_scritture', 'ricalcolo_budget', 'ripristino_coperture']
                    ]
                ]
            ];

            // GENERIAMO IL CLONE TRAMITE IL SERVICE
            // Coda 313 (decisione 160): la nota nasce da uno storno, non è una nota del fornitore senza fattura: la guardia della spesa
            // ad personam dello storno è `FatturaPassiva::motivoBloccoStorno`, qui sopra.
            $notaCredito = $service->registraFattura($stornoData, $condominio->id, null, (int) $fattura->id);

            // FIX 2: IL POST-PROCESSING CHIRURGICO
            // Il Service forza 'fattura_acquisto' e 'FTP-'. Noi li correggiamo all'istante.
            $scritturaNC = $notaCredito->scritture()->first();
            if ($scritturaNC) {
                $scritturaNC->update([
                    'tipo_movimento'    => 'storno_fattura', // Valore che hai aggiunto nella migration!
                    'numero_protocollo' => $protocolloNC,
                    'causale'           => 'Storno Fattura n. ' . ($fattura->numero_documento ?? $fattura->id)
                ]);
            }
            
            // La nota dello storno non occupa il suo numero nell'indice unico (`chiave_storno` = il suo id): un secondo storno dello stesso giorno di
            // una fattura con lo stesso numero fa un'altra «STORNO-<numero>» con la stessa data, e deve passare.
            $notaCredito->update(['numero_protocollo' => $protocolloNC, 'chiave_storno' => $notaCredito->id]);

            // FIX 3 (revisione avversariale): RIENTRO DEL BUDGET "RATA INTEGRATIVA"
            // Se la fattura originale aveva alzato conto->importo automaticamente
            // (beta.27, strategia_rientro='rata_integrativa' — vedi FatturaPassivaService::
            // registraFattura(), che registra ogni bump in dati_extra.rata_integrativa_bump
            // con l'importo PRECEDENTE), lo storno lo ripristina esattamente. Senza questo,
            // un budget mai ratificato in assemblea per l'eccedenza restava permanentemente
            // "approvato": una fattura futura fino al vecchio importo gonfiato non avrebbe
            // più generato alcun allarme di sforo, aggirando in silenzio la garanzia di
            // ratifica (Art. 1135 c.c.) che l'intero flusso ModalOverrideBudget protegge.
            // Ripristino ESATTO, non ricalcolo dalle righe_fattura residue: dopo uno storno
            // completo quella somma tornerebbe a 0, cancellando un budget deliberato
            // legittimamente più alto del semplice speso reale (es. €5.000 deliberati anche
            // se questa era l'unica fattura mai registrata su quella voce).
            foreach (($fattura->dati_extra['rata_integrativa_bump'] ?? []) as $bump) {
                $contoDaRipristinare = Conto::lockForUpdate()->find($bump['conto_id'] ?? null);
                // Decisione 1122: se l'esercizio della fattura ha la fotografia della voce, il bump si riporta lì e `conti.importo` (il preventivo
                // dell'esercizio dopo) non si tocca. Decide la fotografia che c'è adesso, non il campo del bump: la rata integrativa scritta con il 2026
                // in corso è già dentro la fotografia fatta all'apertura del 2027 (scettico della tappa 2, M1).
                $esercizioDellaFoto = $fattura->esercizio_id ?? ($bump['fotografia_esercizio_id'] ?? null);
                $nellaFotografia = $contoDaRipristinare && $esercizioDellaFoto !== null
                    && \App\Services\Gestionale\ImportoDellaVoce::fotografia((int) $esercizioDellaFoto, [(int) $contoDaRipristinare->id]) !== [];
                if ($nellaFotografia) {
                    \App\Services\Gestionale\ImportoDellaVoce::scriviNellaFotografia((int) $esercizioDellaFoto, (int) $contoDaRipristinare->id,
                        (int) $bump['importo_precedente_cents']);
                } elseif ($contoDaRipristinare) {
                    $contoDaRipristinare->importo = (int) $bump['importo_precedente_cents'];
                    $contoDaRipristinare->save();
                }
            }

            // ⚠️ **E il capitolo che la fattura si era INVENTATA torna a zero anche come fabbisogno.**
            //
            // Il blocco qui sopra ripristina i capitoli che la fattura aveva solo *alzato*. Un
            // capitolo di sopravvenienza invece la fattura lo **crea**, con
            // `creaContoDinamicoSopravvenienza()`, e gli scrive dentro `importo = importoCent`:
            // per quello il valore precedente è zero, e nessun `rata_integrativa_bump` lo nomina.
            //
            // 📏 **Misurato a video sulla beta.22**, dopo la correzione del giornale: il consuntivo
            // della voce tornava a «—» e il totale calava di € 610,00, ma `conti.importo` restava
            // 61000 e l'intestazione del piano dei conti continuava a dire «Sopravvenienze:
            // € 610,00». La scheda della Coda 145 nominava **due** misure — `SpesaPerVoceService`
            // e `conti.importo` — e la correzione del giornale ne chiudeva una sola.
            //
            // ⚠️ **Qui il ricalcolo è giusto, al contrario del blocco sopra.** Lì si ripristina il
            // valore esatto perché un budget più alto può essere stato **deliberato in assemblea** e
            // ricalcolarlo dallo speso lo cancellerebbe. Un capitolo di sopravvenienza non è mai
            // stato deliberato: nasce dalla fattura e vale quanto quella fattura. Se sopra non è
            // rimasto nulla, non vale più niente.
            //
            // La guardia è la misura, non la fiducia: si azzera solo se sul capitolo **non resta
            // costo a giornale**, perché un'altra fattura può esservi stata addebitata dopo.
            foreach ($fattura->coperture as $coperturaOriginale) {
                if ($coperturaOriginale->tipo_copertura !== 'sopravvenienza' || ! $coperturaOriginale->conto_id) {
                    continue;
                }

                $costoResiduo = (int) DB::table('righe_scritture')
                    ->where('voce_spesa_id', $coperturaOriginale->conto_id)
                    ->selectRaw("COALESCE(SUM(CASE WHEN tipo_riga = 'dare' THEN importo ELSE -importo END), 0) as saldo")
                    ->value('saldo');

                if ($costoResiduo !== 0) {
                    continue;
                }

                $capitoloInventato = Conto::lockForUpdate()->find($coperturaOriginale->conto_id);
                // Decisione 1122, come la rata integrativa qui sopra: con la fotografia della voce nell'esercizio della fattura si azzera la fotografia,
                // dove la fattura del terminato ha scritto il suo importo, e `conti.importo` (l'esercizio dopo) non si tocca (scettico della tappa 2, B8).
                if ($capitoloInventato && $fattura->esercizio_id !== null
                    && \App\Services\Gestionale\ImportoDellaVoce::fotografia((int) $fattura->esercizio_id, [(int) $capitoloInventato->id]) !== []) {
                    \App\Services\Gestionale\ImportoDellaVoce::scriviNellaFotografia((int) $fattura->esercizio_id, (int) $capitoloInventato->id, 0);
                } elseif ($capitoloInventato) {
                    $capitoloInventato->importo = 0;
                    $capitoloInventato->save();
                }
            }

            // CONGELAMENTO FATTURA ORIGINALE
            $datiExtra = $fattura->dati_extra ?? [];
            $datiExtra['is_stornata'] = true;
            $datiExtra['stornata_da_id'] = $notaCredito->id;
            
            // E la fattura stornata lascia libero il suo numero: lo stesso documento si registra di nuovo, con lo stesso numero e la stessa data.
            $fattura->update([
                'dati_extra'      => $datiExtra,
                'stato_pagamento' => 'stornata',
                'chiave_storno'   => $fattura->id,
            ]);

            // Il «Pagare» della fattura stornata si chiude con la frase; la nota non ne ha uno (Coda 947, decisione 1032).
            app(CompitoPagareDellaFattura::class)->segui($fattura);
            // Rilievo M2 dello scettico delle correzioni: i compiti dello sforo («Convocare Assemblea» e «Ratifica Assemblea») si chiudono con lo storno: la
            // fattura registrata di nuovo ha i suoi, e quelli della stornata restavano aperti a chiedere una ratifica che non c'è più.
            \App\Services\Assemblee\ChiusuraDeiCompiti::delloSforo($fattura, \App\Services\Assemblee\ChiusuraDeiCompiti::FRASE_STORNATA);

            RegistroModifiche::chiudiGesto($protocolloNC);
            DB::commit();
            $fatto = "Storno eseguito! Nota di Credito n. {$protocolloNC} generata.{$fraseAggancio}" . self::fraseDelleRigheAccorciate($fattura->righe);

            return back()->with($fraseRitenuta === '' ? $this->flashSuccess($fatto) : $this->flashWarning($fatto.$fraseRitenuta));

        } catch (UniqueConstraintViolationException $e) {
            DB::rollBack();

            // Le note dello storno non occupano più il loro numero (`chiave_storno`), quindi due storni dello stesso giorno non collidono fra loro.
            // Resta un caso: un documento vivo dello stesso fornitore registrato proprio con il numero «STORNO-<numero>» e la data di oggi. Il
            // messaggio grezzo di `$e->getMessage()` porterebbe a video host, porta e nome del database: resta nel log, non in faccia all'amministratore.
            Log::error("Errore Storno Fattura ID {$fattura->id} (indice unico): " . $e->getMessage());

            if (! CollisioneUnicaFattura::rilevata($e)) {
                return back()->with($this->flashError('Impossibile stornare il documento: errore tecnico durante il salvataggio.'));
            }

            return back()->with($this->flashError(
                'Esiste già un documento di questo fornitore con il numero «STORNO-'.($fattura->numero_documento ?? $fattura->id).'» e la data di oggi: '
                .'la nota dello storno non si può registrare con lo stesso numero. Controlla quel documento nell\'elenco delle fatture.'
            ));

        } catch (\App\Exceptions\Gestionale\RifiutoDellEsercizioDellaData $e) {
            // Il rifiuto della data (1095, 1121 (e)) torna alla pagina sotto il suo codice (1125).
            DB::rollBack();
            throw $e->perLaPagina();
        } catch (\Illuminate\Validation\ValidationException $e) {
            // La regola del servizio (Coda 981): la gestione non è dell'esercizio dove va la nota, e lì «Aggancia al …» non porta. La frase è quella delle
            // pagine, nella finestra degli storni rifiutati.
            DB::rollBack();

            return back()->withErrors(['storno_vietato' => collect($e->errors())->flatten()->first() ?? $e->getMessage()]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Errore Storno Fattura ID {$fattura->id}: " . $e->getMessage());
            return back()->with($this->flashError("Impossibile stornare il documento: " . \App\Support\Errori\MessaggioPerLaPagina::di($e, 'StornoFatturaController@__invoke')));
        }
    }

    /**
     * La causale di una riga della nota di credito: «[STORNO] » davanti alla riga della fattura, nei 1000 caratteri della colonna. Se non ci sta finisce con
     * «…» (Coda 1111), così nella nota si vede che è accorciata; la riga della fattura resta intera.
     */
    private static function rigaDelloStorno(string $descrizione): string
    {
        $riga = '[STORNO] ' . $descrizione;
        $massima = \App\Http\Requests\Gestionale\Movimenti\StoreFatturaRequest::CAUSALE_RIGA_MASSIMA;

        return mb_strlen($riga) <= $massima ? $riga : mb_substr($riga, 0, $massima - 1) . '…';
    }

    /**
     * Nel messaggio dello storno, quando una riga si è accorciata (Coda 1111): il caso è una riga da 1.000 caratteri, che con «[STORNO] » davanti ne avrebbe
     * 1.009. Vuota se nessuna riga si accorcia.
     */
    private static function fraseDelleRigheAccorciate(iterable $righe): string
    {
        $quante = collect($righe)->filter(fn ($r) => self::rigaDelloStorno((string) $r->descrizione) !== '[STORNO] ' . $r->descrizione)->count();

        return match (true) {
            $quante === 0 => '',
            $quante === 1 => ' La causale di una riga, con «[STORNO]» davanti, supera i 1.000 caratteri: nella nota di credito finisce con «…», e la fattura la tiene intera.',
            default => " Le causali di {$quante} righe, con «[STORNO]» davanti, superano i 1.000 caratteri: nella nota di credito finiscono con «…», e la fattura le tiene intere.",
        };
    }
}
