<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\Gestionale\Movimenti;

use App\Enums\NaturaStorno;
use Carbon\CarbonImmutable;
use App\Enums\TipoMovimentoContabile;
use App\Helpers\DateHelper;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\ScritturaContabile;
use App\Services\Gestionale\DoubleEntryValidator;
use App\Exceptions\Gestionale\RifiutoDellEsercizioDellaData;
use App\Services\Gestionale\Esercizi\EsercizioDellaData;
use App\Services\Gestionale\Esercizi\EsitoDellaData;
use App\Services\Gestionale\Esercizi\GuardiaDegliEsercizi;
use App\Services\Gestionale\RiallineaCreditiService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lo storno di un incasso rate o di un rimborso di credito: per ogni scrittura della famiglia una `rettifica` che ne è lo specchio
 * (stessi conti, versi invertiti), la pivot delle quote rovesciata, l'originale sigillata «annullata». Il giornale si corregge
 * con scritture in aggiunta, mai riscrivendo.
 *
 * La famiglia (1.11.0-beta.49): l'incasso, le sue figlie (la compensazione `storno_credito`) e le rettifiche del riallineamento
 * dei crediti figlie di quelle figlie (`RiallineaCreditiService`, contrasto 3 del progetto): la rettifica sposta il credito della
 * compensazione da «Crediti verso condomini» a «Passate gestioni», e senza il suo specchio lo storno lascerebbe il credito uscito
 * da lì due volte.
 *
 * Il credito riportato restituito (decisione 76.3, contrasto 2): una compensazione o un rimborso presi da una quota a credito
 * mentre la sua rata era in bozza sono usciti da «Passate gestioni»; se nel frattempo la rata è andata a giornale, l'emissione
 * ha portato fra i crediti verso condomini solo il credito che restava allora. Lo specchio rimette la parte restituita fra le
 * «Passate gestioni», dove la quota non la cercherà più: una scrittura figlia di quell'emissione la porta fra i crediti, come
 * avrebbe fatto l'emissione senza l'uso. Se l'emissione si annulla, la figlia se ne va con lei (`EmissioneRateController`).
 * Non «la rettifica sul conto dove il credito sta adesso»: misurata, sbagliava dopo un annullamento dell'emissione e sui dati
 * della 1.10. Vale anche quando la quota è rimasta senza scrittura in una rata andata a giornale per gli altri, perché il suo
 * credito era stato usato tutto prima dell'emissione (rilievi K4 e LDA-1 della Fase 1-bis) o perché una versione di prima l'ha
 * lasciata fuori: se ha il dettaglio del calcolo, la figlia la scrive con le regole dell'emissione e la lega, così il suo
 * credito sta fra i crediti verso condomini come per ogni quota a giornale. Lo specchio da solo lasciava il credito fra le
 * «Passate gestioni» in una rata a giornale (la forma DC2-b).
 * Non una quota a credito, o a zero, senza il dettaglio del calcolo (piani della 1.7.x, `RataQuote::fermaSenzaDettaglio`): la
 * tengono ferma l'emissione e il comando (decisione 76.3, ritoccata l'11/10/2026), perché il programma non sa quanta parte è
 * spesa e quanta credito riportato, e la tiene ferma anche lo storno. Basta lo specchio: il credito torna fra le «Passate
 * gestioni», dove la quota lo cerca, e la card «Crediti da riallineare» continua a elencarla (giro stretto sulle correzioni
 * della Fase 1-bis, G1: la figlia la scriveva con spesa 0 e tutto l'importo come riporto).
 * Il credito delle entrate dell'anno (la spesa negativa di una voce di tipo «entrata», rilievo K2) non passa da «Passate
 * gestioni»: lo specchio lo rimette fra i crediti verso condomini, e la figlia non serve.
 *
 * La natura dello storno di un incasso (1.12.0-beta.3, decisione 217, D1) la dice chi storna, e decide le date:
 * - **errore di registrazione** (il versamento non c'è mai stato): ogni rettifica della famiglia ha la data della scrittura che storna, e
 *   la riga negativa della pivot la stessa; la figlia dell'emissione la data più tarda fra quella dell'emissione e quella dell'incasso.
 *   Un errore non si retrodata dentro un esercizio approvato o bloccato: se l'esercizio che **contiene la data** lo è, vale dal primo giorno
 *   dell'in corso (decisione 1096; fino alla 1.13.0-beta.1, da oggi);
 * - **versamento tornato indietro**: la rettifica, la riga negativa della pivot e la figlia hanno la data dello storno.
 * «Oggi» è il giorno dell'amministratore. La natura si scrive sull'incasso stornato; la rettifica e la figlia dicono chi ha stornato.
 * Dalla 1.13.0-beta.2 la data e l'esercizio della rettifica li dice sempre il servizio (`EsercizioDellaData::perLoStorno`, M1 e G13 della tabella
 * stato × azione), non solo con l'anno chiuso: la rettifica sta nell'esercizio della sua data, e non più per scelta in quello dell'incasso.
 * Lo storno di un rimborso non ha natura: dalla 1.13.0-beta.2 ha la data del rimborso, come un errore, e la riga negativa della pivot la stessa.
 *
 * Una scrittura della famiglia in un esercizio approvato o bloccato (decisioni 1081 e 1096; tabella stato × azione, righe G13, G14, G15 e X07): l'anno
 * chiuso non cambia. La sua rettifica va dove dice l'esercizio della data (`EsercizioDellaData`), cioè nell'in corso, al più presto al suo primo giorno,
 * e la riga negativa della pivot ha la stessa data; l'originale resta «registrata», e la natura sta sulla rettifica. Il legame resta nella rettifica
 * (`scrittura_padre_id`), ed è da lì che si riconosce lo storno già fatto (`giaStornata`). Lo stesso per la figlia dell'emissione che riporta il credito:
 * se l'emissione sta in un anno chiuso, la figlia va nell'in corso. Dalla decisione 1141 (b) l'originale resta «registrata» anche per un versamento
 * tornato con la rettifica in un esercizio diverso dal suo (l'assegno del 10/12/2026 tornato il 15/01/2027, con il 2026 terminato).
 */
class StornoIncassoRateAction
{
    /**
     * @throws \InvalidArgumentException se si storna un incasso senza dire la natura: è l'unica porta, e il programma non sceglie per chi storna
     */
    /**
     * Gli scali di acconto tolti dall'ultimo storno (decisione 1311, scettico della tappa 5): dove l'acconto stornato era già stato scalato da una rata.
     *
     * @var list<array{persona_id:int, rata_id:int, numero_rata:int, data:string, importo:int}>
     */
    public array $scaliTolti = [];

    public function execute(ScritturaContabile $scrittura, Condominio $condominio, ?NaturaStorno $natura = null): void
    {
        $this->scaliTolti = [];
        // 1. GUARD CLAUSE: Preveniamo lo "Storno dello Storno" (Inception contabile)
        // tipo_movimento è castato all'enum: il confronto con la stringa era sempre
        // falso, quindi questa protezione non scattava mai.
        if ($scrittura->tipo_movimento === TipoMovimentoContabile::RETTIFICA) {
            throw new \RuntimeException('Non è possibile stornare una scrittura di rettifica.');
        }

        // Lo spostamento di un acconto (Coda 1078) si storna solo se ciò che ha fatto si può disfare: le rate non portate nel nuovo da una chiusura, l'acconto
        // arrivato nella destinazione non ancora scalato né rimborsato.
        if ($scrittura->tipo_movimento === TipoMovimentoContabile::SPOSTAMENTO_ACCONTO && ! self::giaStornata((int) $scrittura->id)
            && ($rifiuto = self::rifiutoDelloSpostamento($scrittura)) !== null) {
            throw new \DomainException($rifiuto);
        }

        // La natura vale solo per un incasso; un rimborso resta com'era (decisione 218, punto 5).
        $incasso = $scrittura->tipo_movimento === TipoMovimentoContabile::INCASSO_RATA;
        if ($incasso && $natura === null) {
            throw new \InvalidArgumentException('Lo storno di un incasso dice la sua natura: registrazione sbagliata o versamento tornato indietro.');
        }
        $natura = $incasso ? $natura : null;
        $oggi = DateHelper::oggiUtente();
        $radice = $scrittura->data_competenza?->format('Y-m-d') ?? $oggi;

        DB::transaction(function () use ($scrittura, $condominio, $natura, $oggi, $radice) {
            // 2. Il blocco contro il doppio storno concorrente (1.11.0-beta.49, P4): la scrittura bloccata e il suo stato riletto
            // dal database, non preso dal modello che arriva. Una seconda richiesta partita con la scrittura ancora valida aspetta
            // la prima, poi la trova annullata e non scrive niente: prima scriveva un'altra rettifica (e un'altra figlia
            // dell'emissione), con la cassa e le quote rovesciate due volte.
            ScritturaContabile::whereKey($scrittura->id)->lockForUpdate()->first();
            if (self::giaStornata((int) $scrittura->id)) {
                return;
            }
            // Coda 1078 (scettico, 2): chi ha un acconto in questa famiglia si blocca come lo bloccano «Sposta» e «Rimborsa», e la guardia dello spostamento
            // si rilegge qui dentro. Uno storno e un rimborso partiti insieme non lasciano il conto degli anticipi sotto zero: il secondo aspetta il primo e
            // rilegge il saldo (lo scalo tolto più sotto, e il suo rifiuto, leggono già dopo il blocco).
            $personeDegliAnticipi = DB::table('righe_scritture')->whereIn('scrittura_id', $this->famiglia($scrittura)->pluck('id'))
                ->whereIn('conto_contabile_id', \App\Services\Gestionale\AccontiDellePersone::contiDegliAnticipi((int) $condominio->id) ?: [0])
                ->whereNotNull('anagrafica_id')->distinct()->pluck('anagrafica_id')->map(fn ($id) => (int) $id)->sort()->values();
            if ($personeDegliAnticipi->isNotEmpty()) {
                \App\Models\Anagrafica::whereIn('id', $personeDegliAnticipi)->orderBy('id')->lockForUpdate()->get(['id']);
            }
            if ($scrittura->tipo_movimento === TipoMovimentoContabile::SPOSTAMENTO_ACCONTO && ($rifiuto = self::rifiutoDelloSpostamento($scrittura->fresh())) !== null) {
                throw new \DomainException($rifiuto);
            }

            $stornate = collect();

            foreach ($this->famiglia($scrittura) as $scr) {

                // Protezione contro i doppi click, sullo stato riletto e sulle rettifiche già scritte
                if (self::giaStornata((int) $scr->id)) continue;

                // L'esercizio e la data della rettifica: sempre dall'esercizio della data, con la data della natura (compito della tappa 2, «la data
                // giusta»; scettico della tappa 1, M1): l'errore di registrazione dalla data del versamento, il versamento tornato da oggi. Così l'errore
                // del 2026 terminato resta nel 2026 alla data del versamento, il versamento tornato il 15/01/2027 va nel 2027, e l'errore di un anno
                // approvato o bloccato va nell'in corso al suo primo giorno (1096). Lo storno di un rimborso non ha natura (decisione 218, punto 5) e dalla
                // 1.13.0-beta.2 segue la stessa regola dell'errore (B10 della tappa 2): la data del rimborso, poi l'esercizio di quella data; prima aveva la
                // data di oggi, e il rimborso del 2026 terminato stornato a gennaio finiva nel 2027. La riga negativa della pivot ha la data della
                // rettifica; quella del rimborso la data del rimborso, ma non prima del primo giorno dell'esercizio della rettifica quando il rimborso sta
                // in un anno che non cambia più.
                $dove = EsercizioDellaData::perLoStorno((int) $condominio->id, $natura, $scr->data_competenza?->format('Y-m-d') ?? $oggi, $oggi);
                $esercizioRettifica = (int) $dove->esercizio->id;
                $dataRettifica = $dove->dataNelGiornale;
                // L'originale si segna «annullata» solo se si può ancora cambiare: il suo esercizio riceve registrazioni e la sua data non è nel periodo di un
                // anno approvato o bloccato (decisioni 1081, 1129; tabella stato × azione, riga X07).
                $chiuso = ! GuardiaDegliEsercizi::siCambia($scr);
                // Il versamento tornato con la rettifica in un altro esercizio lascia l'originale «registrata», come nell'anno chiuso (decisione 1141 (b)): il
                // denaro è entrato nell'anno dell'incasso e uscito in quello della rettifica (1099), e ognuno dei due lo legge nel suo. Lo storno si riconosce
                // dalla rettifica figlia (`giaStornata`).
                $restaRegistrata = $chiuso || ($natura === NaturaStorno::VERSAMENTO_TORNATO && $esercizioRettifica !== (int) $scr->esercizio_id);
                $dataPivot = $natura === null ? substr((string) $scr->data_competenza, 0, 10) : $dataRettifica;
                if ($natura === null && $chiuso) {
                    $dataPivot = max($dataPivot, $dove->esercizio->data_inizio->toDateString());
                }

                // 3. Creiamo la Scrittura speculare di Rettifica
                $rettifica = ScritturaContabile::create([
                    'condominio_id'      => $condominio->id,
                    'esercizio_id'       => $esercizioRettifica,
                    'gestione_id'        => $scr->gestione_id,
                    'scrittura_padre_id' => $scr->id, // 🟢 LINK DIRETTO ALLA SCRITTURA ORIGINALE
                    'data_registrazione' => DateHelper::oggiUtente(),
                    // ⚠️ **La rettifica ha la data in cui viene fatta, non quella dell'incasso.**
                    // Era l'unico storno del gestionale a retrodatare (giroconto, regolazione
                    // immediata, pagamento fornitore e F24 usano tutti `now()`), e nel registro
                    // di contabilità — ordinato per data effettiva — la rettifica si infilava
                    // subito dopo l'incasso: ogni saldo progressivo fra le due date era quello
                    // di un conto su cui quel denaro non era mai entrato, mentre c'era. Chi
                    // legge le rettifiche non dipende da questa data: l'estratto conto per
                    // anagrafica ordina per `created_at` e `scrittura_id`, il sigillo si ancora
                    // a `created_at`. Punto aperto di Coda 93, chiuso dalla revisione della
                    // beta.24. Il giorno è quello dell'amministratore (1.12.0-beta.3), non il giorno UTC del server: alle 00:30
                    // del 01/01 a Roma `now()` è ancora il 31/12, e lo storno finiva nell'anno prima.
                    // Con la natura (1.12.0-beta.3, decisione 217): così vale per un versamento tornato indietro; un errore di
                    // registrazione ha invece la data della scrittura che storna, se il suo esercizio è aperto (`valeDal`).
                    'data_competenza'    => $dataRettifica,
                    // La causale del giornale tiene 255 caratteri, e quella dell'incasso può già averne 255 (lente sicurezza della chiusura della
                    // 1.13.0-beta.4, R1): su MySQL una più lunga fermava lo storno e «Rimetti in ordine» con un errore del database.
                    'causale'            => mb_substr(self::CAUSALE . $scr->causale, 0, 255),
                    'tipo_movimento'     => 'rettifica',
                    'stato'              => 'registrata',
                    'note'               => 'Annullamento prot. ' . $scr->numero_protocollo,
                    // Chi ha stornato: «Stornato da» nel riquadro dello storno della pagina dell'incasso.
                    'created_by'         => auth()->id(),
                ]);

                // 4. Invertiamo le righe (Partita Doppia): lo specchio, sugli stessi conti
                foreach ($scr->righe as $riga) {
                    $rettifica->righe()->create([
                        'conto_contabile_id' => $riga->conto_contabile_id,
                        'cassa_id'           => $riga->cassa_id,
                        'anagrafica_id'      => $riga->anagrafica_id,
                        'rata_id'            => $riga->rata_id,
                        'immobile_id'        => $riga->immobile_id,
                        // La voce di una riga (gli interessi e le spese versati, che passano da «Accessori da incassare» alla voce): lo specchio la
                        // porta, perché il consuntivo per voce la tolga.
                        'voce_spesa_id'      => $riga->voce_spesa_id,
                        'tipo_riga'          => $riga->tipo_riga === 'dare' ? 'avere' : 'dare',
                        'importo'            => $riga->importo,
                    ]);
                }

                // 5. Ripristiniamo il debito/credito sulle quote (Metodo Audit-Safe)
                foreach ($scr->quotePagate as $quota) {

                    // Sfruttiamo il caricamento Eager per leggere il dato storico dalla pivot
                    $importoStorico = $quota->pivot->importo_pagato;

                    // Attach() con importo negativo per stornare
                    // La riga negativa ha la data da cui vale lo storno: quella del versamento per un errore, quella dello storno per un
                    // versamento tornato indietro (prima era sempre retroattiva). Lo storno di un rimborso resta com'era.
                    $quota->pagamenti()->attach($rettifica->id, [
                        'importo_pagato' => -$importoStorico,
                        'data_pagamento' => $dataPivot,
                    ]);

                    // Ricalcolo dello stato leggendo la nuova pivot aggiornata
                    $quota->ricalcolaStato();
                }

                // La rettifica è il mirror esatto dell'originale: se l'originale
                // quadrava deve quadrare anche lei. Verificarlo qui intercetta
                // un'inversione incompleta prima che entri nel giornale.
                DoubleEntryValidator::validateOrFail($rettifica->id);

                // 6. Sigilliamo la scrittura originale. La natura sta sull'incasso stornato, una riga sola da leggere. In un esercizio approvato o
                // bloccato l'originale non si tocca: «annullata» lo toglierebbe dalle letture di quell'anno (l'estratto conto della persona, la
                // ricevuta), e la natura va sulla rettifica (decisione 1081; tabella stato × azione, riga X07).
                $laNatura = $scr->id === $scrittura->id && $natura !== null ? ['natura_storno' => $natura->value] : [];
                if ($restaRegistrata) {
                    if ($laNatura !== []) {
                        $rettifica->update($laNatura);
                    }
                } else {
                    $scr->update(['stato' => 'annullata'] + $laNatura);
                }
                $stornate->push($scr);
            }

            // 7. Il credito riportato restituito, se la sua rata è ormai a giornale (vedi il docblock della classe). La figlia non sta
            // prima della rettifica che restituisce il credito, né prima dell'emissione di cui è figlia: con l'errore la data più tarda fra
            // l'emissione e il giorno da cui vale la rettifica dell'incasso (che con l'esercizio del versamento chiuso è oggi), dentro un
            // esercizio aperto; altrimenti la più tarda fra l'emissione e oggi.
            // Lo storno di un rimborso, senza natura, va come l'errore (B10 della tappa 2): la figlia segue la sua rettifica.
            $comeErrore = $natura !== NaturaStorno::VERSAMENTO_TORNATO;
            $valeLaRettifica = $comeErrore ? self::valeDal($condominio->id, NaturaStorno::ERRORE_REGISTRAZIONE, $radice, $oggi)['vale_dal'] : $oggi;
            $dataFiglia = fn (?string $emissione) => $comeErrore
                ? max((string) $emissione, self::valeDal($condominio->id, NaturaStorno::ERRORE_REGISTRAZIONE, max((string) $emissione, $valeLaRettifica), $oggi)['vale_dal'])
                : max((string) $emissione, $oggi);
            $this->riportaFraICrediti($stornate, $condominio, $dataFiglia);

            // Decisione 1311: l'acconto già scalato da una rata non può sparire con il denaro. Se dopo lo storno il conto degli anticipi della persona, in
            // quella gestione, va sotto zero, lo scalo si toglie qui, nella stessa transazione: la rata torna da pagare per quella cifra. Non c'è un gesto
            // dell'amministratore che tolga solo lo scalo: l'annullamento dell'emissione della rata toglie tutta la rata, e non si fa con incassi sopra.
            $acconti = app(\App\Services\Gestionale\AccontiDellePersone::class);
            $conti = \App\Services\Gestionale\AccontiDellePersone::contiDegliAnticipi((int) $condominio->id);
            foreach ($stornate as $x) {
                foreach ($x->righe->filter(fn ($r) => $r->tipo_riga === 'avere' && $r->anagrafica_id !== null && in_array((int) $r->conto_contabile_id, $conti, true))->pluck('anagrafica_id')->unique() as $personaId) {
                    $netto = $acconti->nettoDi((int) $condominio->id, (int) $personaId, (int) $x->gestione_id);
                    if ($netto < 0) {
                        array_push($this->scaliTolti, ...app(\App\Services\Gestionale\ScaloDegliAcconti::class)
                            ->toglieDellaPersona((int) $condominio->id, (int) $personaId, (int) $x->gestione_id, -$netto));
                    }
                }
            }

            // Decisione 529: il versamento di un erede sul debito ereditato aveva portato una coppia nel Wallet (l'erede − y, il defunto + y). Senza il denaro
            // la coppia non vale più: si toglie se nessun piano l'ha presa, altrimenti si scrive quella rovescia, che il piano dopo compensa. Le letture del
            // giornale non contano più il versamento da sé: l'incasso è annullato, e la sua rettifica non porta il legame all'erede.
            if ($stornate->contains(fn (ScritturaContabile $x) => (int) $x->id === (int) $scrittura->id)) {
                // Il portale non dice più dove è andato un versamento che non c'è più.
                app(\App\Services\Gestionale\SegnalazioneDelBonifico::class)->stornato((int) $scrittura->id);
                app(\App\Services\Gestionale\Accessori\VersamentoDegliEredi::class)->storna($scrittura, $oggi);
            }
        });
    }

    /**
     * Perché lo storno di uno spostamento di acconto si rifiuta, o null se si può fare (Coda 1078). Per le rate (2a) il pagamento delle quote si toglie e
     * la rata torna da pagare, salvo una quota che una chiusura dell'esercizio ha portato nel nuovo. Per «resta acconto» (2b) l'acconto arrivato nella
     * destinazione dev'esserci ancora per intero: se una rata l'ha scalato o è stato rimborsato o spostato più avanti, prima si annulla quel movimento.
     */
    public static function rifiutoDelloSpostamento(ScritturaContabile $spostamento): ?string
    {
        $spostamento->loadMissing(['quotePagate', 'figlie.righe', 'righe']);
        foreach ($spostamento->quotePagate as $quota) {
            if ($quota->chiusura_id !== null) {
                return 'La chiusura dell\'esercizio ha portato nel nuovo la rata ' . (int) $quota->rata?->numero_rata . ' pagata con questo spostamento: per annullarlo si annulla prima l\'approvazione dell\'esercizio.';
            }
        }
        $acconti = app(\App\Services\Gestionale\AccontiDellePersone::class);
        $conti = \App\Services\Gestionale\AccontiDellePersone::contiDegliAnticipi((int) $spostamento->condominio_id);
        foreach ($spostamento->figlie->filter(fn (ScritturaContabile $f) => $f->stato !== 'annullata' && ! self::giaStornata((int) $f->id)) as $dentro) {
            foreach ($dentro->righe->filter(fn ($r) => $r->tipo_riga === 'avere' && $r->anagrafica_id !== null && in_array((int) $r->conto_contabile_id, $conti, true)) as $r) {
                if ($acconti->nettoDi((int) $dentro->condominio_id, (int) $r->anagrafica_id, (int) $dentro->gestione_id) < (int) $r->importo) {
                    $gestione = (string) DB::table('gestioni')->where('id', $dentro->gestione_id)->value('nome');
                    $nome = (string) \App\Models\Anagrafica::whereKey($r->anagrafica_id)->value('nome');

                    return "L'acconto di {$nome} spostato nella " . \App\Services\Subentro\FrasiObbligati::gestione($gestione) . " non c'è più per intero: è stato scalato da una rata, rimborsato o spostato di nuovo. Annulla prima quel movimento, poi lo spostamento.";
                }
            }
        }

        return null;
    }

    /** Che cosa fa lo storno di uno spostamento, in una frase per la conferma: dove torna l'acconto e, se ci sono, quali rate tornano da pagare. */
    public static function fraseDelloSpostamento(ScritturaContabile $spostamento): string
    {
        $spostamento->loadMissing(['quotePagate.rata', 'righe']);
        $gestione = (string) DB::table('gestioni')->where('id', $spostamento->gestione_id)->value('nome');
        $rate = $spostamento->quotePagate->map(fn ($q) => (int) $q->rata?->numero_rata)->unique()->sort()->values();
        if ($rate->isEmpty()) {
            return "Con lo storno l'acconto torna nella " . \App\Services\Subentro\FrasiObbligati::gestione($gestione) . ", dov'era prima dello spostamento.";
        }

        return "Con lo storno l'acconto torna nella " . \App\Services\Subentro\FrasiObbligati::gestione($gestione) . ' e ' . ($rate->count() > 1 ? 'le rate ' : 'la rata ') . $rate->implode(', ') . ($rate->count() > 1 ? ' tornano da pagare.' : ' torna da pagare.');
    }

    /** L'inizio della causale della rettifica di uno storno: la distingue dalle rettifiche dei riallineamenti, che hanno il loro marcatore. */
    public const CAUSALE = 'Storno: ';

    /**
     * Se la scrittura è già stornata: l'originale «annullata», o una sua rettifica di storno. In un esercizio approvato o bloccato l'originale resta
     * «registrata» e lo storno si riconosce dalla rettifica figlia (`scrittura_padre_id`, decisione 1081; tabella stato × azione, riga X07).
     */
    public static function giaStornata(int $scritturaId): bool
    {
        return ScritturaContabile::withTrashed()->whereKey($scritturaId)->whereRaw(self::stornataSql('scritture_contabili.id', 'scritture_contabili.stato'))->exists();
    }

    /**
     * Le scritture stornate fra quelle date, con una query sola: lo stesso predicato di `giaStornata`, per i lettori che ne guardano tante (l'estratto
     * conto, l'elenco delle ricevute).
     *
     * @param iterable<int|string> $ids
     * @return array<int, true> id => true
     */
    public static function stornateFra(iterable $ids): array
    {
        $ids = collect($ids)->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        if ($ids === []) {
            return [];
        }

        return array_fill_keys(ScritturaContabile::withTrashed()->whereIn('id', $ids)
            ->whereRaw(self::stornataSql('scritture_contabili.id', 'scritture_contabili.stato'))->pluck('id')->map(fn ($id) => (int) $id)->all(), true);
    }

    /**
     * «Stornata» in SQL, sulle colonne date (1.13.0-beta.2, B9 della tappa 2): l'originale «annullata», o una sua rettifica figlia con la causale dello
     * storno, che è il segno quando l'originale sta in un anno approvato o bloccato e resta «registrata» (decisione 1081). È il predicato solo: lo
     * chiedono `giaStornata`, `stornateFra`, il quarto ramo di `RegistroContabilitaService::stornataSql` e i lettori di «annullata» (le ricevute, gli
     * avvisi di compensazione, l'estratto conto, la nota di solidarietà, i versamenti per conto di altri, il riallineamento dei crediti). Le altre
     * rettifiche (i riallineamenti) non hanno quella causale e restano fuori.
     *
     * `$finoAl` è per le letture di un periodo (decisione 1141 (a)): lo storno conta solo se la sua rettifica ha la data entro quel giorno. Un esercizio
     * approvato o bloccato non cambia lettura dopo la sua fine (I29): l'incasso del 10/12/2026 stornato il 15/01/2027 resta nei fatti del 2026. Un'originale
     * «annullata» senza una rettifica di storno (dati di prima) conta come prima. Senza `$finoAl` è lo stato di oggi: la ricevuta, gli avvisi, le notifiche
     * in coda e l'elenco delle ricevute dicono «stornato» qualunque sia la data.
     */
    public static function stornataSql(string $colonnaId, string $colonnaStato, ?string $finoAl = null): string
    {
        if ($finoAl === null) {
            return '(' . $colonnaStato . " = 'annullata' OR " . self::rettificaDiStornoSql($colonnaId) . ')';
        }

        return '((' . $colonnaStato . " = 'annullata' AND NOT " . self::rettificaDiStornoSql($colonnaId, $finoAl, dopo: true) . ') OR '
            . self::rettificaDiStornoSql($colonnaId, $finoAl) . ')';
    }

    /**
     * La sola rettifica di storno figlia della scrittura nella colonna data: il quarto ramo del registro di contabilità. Con `$finoAl`, solo quella con la
     * data entro quel giorno (o, con `$dopo`, quella con la data dopo).
     */
    public static function rettificaDiStornoSql(string $colonnaId, ?string $finoAl = null, bool $dopo = false): string
    {
        $causale = str_replace("'", "''", self::CAUSALE) . '%';
        // Il giorno dopo, in una forma che il database confronta come testo e come data allo stesso modo: la colonna può avere anche l'ora.
        $data = $finoAl === null ? ''
            : ' AND storno_rettifica.data_competenza ' . ($dopo ? '>=' : '<') . " '" . CarbonImmutable::parse($finoAl)->addDay()->toDateString() . "'";

        return 'EXISTS (SELECT 1 FROM scritture_contabili storno_rettifica WHERE storno_rettifica.scrittura_padre_id = ' . $colonnaId
            . " AND storno_rettifica.tipo_movimento = '" . TipoMovimentoContabile::RETTIFICA->value . "'"
            . " AND storno_rettifica.causale LIKE '" . $causale . "' AND storno_rettifica.deleted_at IS NULL" . $data . ')';
    }

    /**
     * Da quale data vale lo storno di una scrittura con quella data, per la natura: l'errore di registrazione dalla data stessa, se
     * l'esercizio che la contiene è aperto (`esercizi.data_inizio ≤ data ≤ data_fine`, non l'esercizio della scrittura, che è quello aperto quando la si è registrata); altrimenti,
     * e per un versamento tornato indietro, da oggi. La usa anche la conferma dello storno, per scriverlo accanto a ogni scelta.
     *
     * @return array{vale_dal: string, esercizio_chiuso: bool}
     */
    public static function valeDal(int $condominioId, NaturaStorno $natura, string $data, ?string $oggi = null): array
    {
        $oggi ??= DateHelper::oggiUtente();
        // La data che dà l'esercizio della data (tappa 2, M1): l'errore dalla data del versamento se il suo anno è in corso o terminato, altrimenti
        // nell'in corso al suo primo giorno (1096); il versamento tornato da oggi. Un rifiuto del servizio (oggi oltre la fine dell'in corso, nessun in
        // corso) qui non ferma niente: la pagina che chiede la data mostra oggi, e lo storno dirà il rifiuto.
        try {
            $esito = EsercizioDellaData::perLoStorno($condominioId, $natura, $data, $oggi);
        } catch (RifiutoDellEsercizioDellaData) {
            return ['vale_dal' => $oggi, 'esercizio_chiuso' => $natura === NaturaStorno::ERRORE_REGISTRAZIONE];
        }
        $nelSuoAnno = in_array($esito->regola, [EsitoDellaData::IN_CORSO, EsitoDellaData::TERMINATO], true);

        return ['vale_dal' => $esito->dataNelGiornale, 'esercizio_chiuso' => $natura === NaturaStorno::ERRORE_REGISTRAZIONE && ! $nelSuoAnno];
    }

    /**
     * La scrittura da stornare, le sue figlie e le rettifiche del riallineamento dei crediti figlie delle figlie: rettifiche la cui
     * causale comincia con il marcatore (`RiallineaCreditiService::MARCATORE`) e il cui padre è una compensazione, come le
     * riconosce l'estratto conto.
     *
     * @return Collection<int, ScritturaContabile>
     */
    private function famiglia(ScritturaContabile $scrittura): Collection
    {
        $figlie = $scrittura->figlie;
        $compensazioni = $figlie->filter(fn (ScritturaContabile $f) => ($f->tipo_movimento instanceof \BackedEnum ? $f->tipo_movimento->value : $f->tipo_movimento) === 'storno_credito');
        $riallineamenti = $compensazioni->isEmpty() ? collect() : ScritturaContabile::whereIn('scrittura_padre_id', $compensazioni->pluck('id'))
            ->where('tipo_movimento', TipoMovimentoContabile::RETTIFICA->value)
            ->where('causale', 'like', RiallineaCreditiService::MARCATORE . '%')
            ->with(['righe', 'quotePagate'])
            ->orderBy('id')
            ->get();

        return collect([$scrittura])->merge($figlie)->merge($riallineamenti);
    }

    /**
     * Per ogni quota a credito (persona, rata, unità) a cui le scritture stornate hanno restituito del credito su «Passate
     * gestioni» — il netto delle loro righe su quel conto, in DARE — e la cui rata è ormai a giornale: una scrittura figlia
     * dell'emissione porta quel credito fra i crediti verso condomini, AVERE «Crediti verso condomini» a nome della persona e DARE
     * «Passate gestioni».
     * - La quota ha la sua scrittura: la figlia porta il credito restituito.
     * - La quota è senza scrittura in una rata a giornale (letto dal giornale, `Rata::aGiornale`, non dallo stato): il suo credito
     *   era uscito tutto prima dell'emissione, o una versione di prima l'ha lasciata fuori. Se ha il dettaglio del calcolo, la
     *   figlia la scrive come l'emissione (`RataQuote::scritturaDiEmissione`, dopo lo specchio) e la lega, figlia dell'emissione
     *   della rata; senza il legame un nuovo uso del credito lo preleverebbe di nuovo da «Passate gestioni» (rilievi K4 e LDA-1).
     * Lo specchio basta con la rata ancora in bozza (il credito è tornato dove la quota lo cerca, e l'emissione lo porterà) e con
     * una quota ferma della 1.7.x (`RataQuote::fermaSenzaDettaglio`, decisione 76.3 ritoccata): resta fuori anche dopo lo storno,
     * con il credito fra le «Passate gestioni», come la tengono l'emissione e il comando.
     * La figlia ha la data dello storno, non quella dell'emissione: i periodi già passati non cambiano; ma non sta prima dell'emissione
     * di cui è figlia (un'emissione con data futura). Con lo storno di un errore di registrazione, la data più tarda fra quella
     * dell'emissione e quella da cui vale la rettifica dell'incasso stornato: se il versamento non c'è mai stato, l'emissione avrebbe
     * portato quel credito allora; se l'esercizio del versamento è chiuso, la rettifica vale da oggi e la figlia non la precede
     * (`$dataFiglia`).
     *
     * @param Collection<int, ScritturaContabile> $stornate
     */
    private function riportaFraICrediti(Collection $stornate, Condominio $condominio, \Closure $dataFiglia): void
    {
        $passate = (int) ContoContabile::where('condominio_id', $condominio->id)->where('ruolo', 'passate_gestioni')->whereNull('deleted_at')->value('id');
        if ($passate === 0 || $stornate->isEmpty()) {
            return;
        }

        $netto = [];
        foreach ($stornate as $scr) {
            foreach ($scr->righe as $riga) {
                if ((int) $riga->conto_contabile_id !== $passate || ! $riga->anagrafica_id || ! $riga->rata_id) {
                    continue;
                }
                $chiave = $riga->rata_id . '|' . $riga->anagrafica_id . '|' . ($riga->immobile_id ?? '');
                $netto[$chiave] = ($netto[$chiave] ?? 0) + ($riga->tipo_riga === 'dare' ? (int) $riga->importo : -(int) $riga->importo);
            }
        }

        $crediti = null;
        foreach ($netto as $chiave => $restituito) {
            if ($restituito <= 0) {
                continue;
            }
            [$rataId, $anagraficaId, $immobileId] = explode('|', $chiave);
            $quote = RataQuote::where('rata_id', (int) $rataId)->where('anagrafica_id', (int) $anagraficaId)
                ->when($immobileId === '', fn ($q) => $q->whereNull('immobile_id'), fn ($q) => $q->where('immobile_id', (int) $immobileId))
                ->where('importo', '<', 0)
                ->orderBy('id')
                ->get();
            $quota = $quote->first(fn (RataQuote $q) => $q->scrittura_contabile_id !== null);
            if ($quota === null) {
                $this->scriviLaQuotaRimastaFuori($quote->first(), (int) $rataId, $passate, $condominio, $dataFiglia);

                continue;
            }

            $crediti ??= ContoContabile::where('condominio_id', $condominio->id)->where('ruolo', 'crediti_condomini')->firstOrFail();
            $emissione = ScritturaContabile::findOrFail($quota->scrittura_contabile_id);
            [$esercizioFiglia, $dataDellaFiglia] = self::doveLaFiglia($condominio, $emissione, $dataFiglia($emissione->data_competenza?->format('Y-m-d')));
            $figlia = ScritturaContabile::create([
                'condominio_id'      => $condominio->id,
                'esercizio_id'       => $esercizioFiglia,
                'gestione_id'        => $emissione->gestione_id,
                'scrittura_padre_id' => $emissione->id,
                'data_registrazione' => DateHelper::oggiUtente(),
                'data_competenza'    => $dataDellaFiglia,
                'causale'            => mb_substr('Credito riportato restituito da uno storno — ' . $emissione->causale, 0, 255),
                'tipo_movimento'     => 'emissione_rata',
                'stato'              => 'registrata',
                'note'               => 'Il credito riportato usato prima dell\'emissione della rata è tornato con lo storno: si porta fra i crediti verso condomini, come avrebbe fatto l\'emissione.',
                'created_by'         => auth()->id(),
            ]);
            $figlia->righe()->create([
                'conto_contabile_id' => $crediti->id,
                'anagrafica_id'      => (int) $anagraficaId,
                'rata_id'            => (int) $rataId,
                'immobile_id'        => $immobileId === '' ? null : (int) $immobileId,
                'tipo_riga'          => 'avere',
                'importo'            => $restituito,
                'note'               => 'Credito riportato restituito dallo storno',
            ]);
            $figlia->righe()->create([
                'conto_contabile_id' => $passate,
                'tipo_riga'          => 'dare',
                'importo'            => $restituito,
                'note'               => 'Credito riportato restituito dallo storno',
            ]);
            DoubleEntryValidator::validateOrFail($figlia->id);
        }
    }

    /**
     * L'esercizio e la data della figlia dell'emissione: quelli dell'emissione, con la data che dice lo storno; se l'emissione sta in un esercizio approvato
     * o bloccato, dove dice l'esercizio della data, cioè l'in corso, al più presto al suo primo giorno (decisioni 1081 e 1096; tabella stato × azione,
     * righe G14 e G15).
     *
     * @return array{0: int, 1: string}
     */
    private static function doveLaFiglia(Condominio $condominio, ScritturaContabile $emissione, string $data): array
    {
        // Sempre dall'esercizio della data (tappa 2): la figlia ha la data più tarda fra l'emissione e la rettifica, e con un versamento tornato nel 2027
        // quella data è del 2027 anche se l'emissione è del 2026 terminato. Nell'esercizio dell'emissione sarebbe fuori dal suo periodo (I28).
        $dove = EsercizioDellaData::per((int) $condominio->id, $data);

        return [(int) $dove->esercizio->id, $dove->dataNelGiornale];
    }

    /**
     * La quota a credito senza scrittura in una rata già a giornale, a cui lo storno ha restituito credito su «Passate gestioni»
     * (rilievi K4 e LDA-1): la figlia dell'emissione della rata la scrive con le righe dell'emissione, calcolate dopo lo specchio
     * (il credito restituito non conta più come uscito), e la lega. Con la rata ancora in bozza non fa niente: la porterà
     * l'emissione. Non fa niente neanche per una quota senza il dettaglio del calcolo (piani della 1.7.x): l'emissione la ferma
     * (decisione 76.3 ritoccata), e scriverla qui vorrebbe dire indovinare spesa 0 e tutto l'importo come riporto (giro stretto
     * sulle correzioni della Fase 1-bis, G1, LT-1 e GS-1).
     */
    private function scriviLaQuotaRimastaFuori(?RataQuote $quota, int $rataId, int $passate, Condominio $condominio, \Closure $dataFiglia): void
    {
        if ($quota === null || $quota->scrittura_contabile_id !== null || $quota->fermaSenzaDettaglio()) {
            return;
        }
        // L'emissione della rata: la scrittura di un'altra sua quota, risalendo al padre se quella è a sua volta una figlia.
        $legate = RataQuote::where('rata_id', $rataId)->whereNotNull('scrittura_contabile_id')->orderBy('id')->pluck('scrittura_contabile_id');
        $emissione = $legate->isEmpty() ? null : ScritturaContabile::whereIn('id', $legate)->where('tipo_movimento', 'emissione_rata')
            ->orderByRaw('scrittura_padre_id IS NOT NULL')->orderBy('id')->first();
        if ($emissione !== null && $emissione->scrittura_padre_id !== null) {
            $emissione = ScritturaContabile::where('id', $emissione->scrittura_padre_id)->where('tipo_movimento', 'emissione_rata')->first() ?? $emissione;
        }
        if ($emissione === null) {
            return; // la rata è ancora in bozza
        }
        // Coda 313 (decisione 160, limite L1): la quota con una spesa ad personam che lo storno della fattura o una nota di credito, passati
        // con le versioni di prima, hanno già tolto dall'unità: la chiusura la toglierebbe una seconda volta. Basta lo specchio, come per una
        // quota senza il dettaglio del calcolo, e la card «Crediti da riallineare» la elenca con la strada.
        if (RataQuote::quoteFuoriConSpesaTolta($quota->rata, [$quota], $passate) !== []) {
            return;
        }

        $calcolo = RataQuote::scritturaDiEmissione([$quota], $passate)[(int) $quota->id];
        // La stessa regola dell'emissione (`ScritturaDiEmissione::scrivi`): una quota senza righe a nome della persona va a giornale lo
        // stesso se ha una parte ad personam da chiudere (Coda 426).
        if ($calcolo['righe'] === [] && $calcolo['anticipazione'] <= 0) {
            return;
        }

        $crediti = ContoContabile::where('condominio_id', $condominio->id)->where('ruolo', 'crediti_condomini')->firstOrFail();
        $gestioneRate = ContoContabile::where('condominio_id', $condominio->id)->where('ruolo', 'gestione_rate')->first();
        $descrizione = (string) $quota->rata?->descrizione;
        [$esercizioFiglia, $dataDellaFiglia] = self::doveLaFiglia($condominio, $emissione, $dataFiglia($emissione->data_competenza?->format('Y-m-d')));
        $figlia = ScritturaContabile::create([
            'condominio_id'      => $condominio->id,
            'esercizio_id'       => $esercizioFiglia,
            'gestione_id'        => $emissione->gestione_id,
            'scrittura_padre_id' => $emissione->id,
            'data_registrazione' => DateHelper::oggiUtente(),
            'data_competenza'    => $dataDellaFiglia,
            'causale'            => mb_substr('Credito riportato restituito da uno storno — ' . $emissione->causale, 0, 255),
            'tipo_movimento'     => 'emissione_rata',
            'stato'              => 'registrata',
            'note'               => 'La quota era rimasta fuori dall\'emissione della rata: il credito tornato con lo storno va a giornale con lei, come l\'avrebbe scritta l\'emissione.',
            'created_by'         => auth()->id(),
        ]);
        foreach ($calcolo['righe'] as $i => [$verso, $importoRiga]) {
            $figlia->righe()->create([
                'conto_contabile_id' => $crediti->id,
                'anagrafica_id'      => $quota->anagrafica_id,
                'rata_id'            => $rataId,
                'immobile_id'        => $quota->immobile_id,
                'tipo_riga'          => $verso,
                'importo'            => $importoRiga,
                'note'               => $quota->notaDiEmissione($i, $verso, $descrizione),
            ]);
        }
        foreach ([[$gestioneRate?->id, $calcolo['gestione'], 'Totale emissione '], [$passate, $calcolo['pregresso'], 'Riporto esercizi precedenti — ']] as [$conto, $totale, $nota]) {
            if ($totale === 0) {
                continue;
            }
            if ($conto === null) {
                throw new \RuntimeException('Manca il conto «Gestione rate» del condominio.');
            }
            $figlia->righe()->create([
                'conto_contabile_id' => $conto,
                'tipo_riga'          => $totale > 0 ? 'avere' : 'dare',
                'importo'            => abs($totale),
                'note'               => $nota . $descrizione,
            ]);
        }
        // Coda 313: la parte ad personam della quota chiude l'anticipazione della fattura, come nell'emissione (con l'unità e la rata,
        // senza persona), invece di andare su «Gestione rate».
        foreach (RataQuote::righeDiChiusura([(int) $quota->id => $calcolo], [$quota], (int) $crediti->id, (int) $rataId, (string) $descrizione) as $riga) {
            $figlia->righe()->create($riga);
        }
        DoubleEntryValidator::validateOrFail($figlia->id);
        $quota->update(['scrittura_contabile_id' => $figlia->id]);
    }
}
