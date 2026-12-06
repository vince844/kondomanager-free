<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\PianoRate;

use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Enums\EventoTipo;
use App\Models\Evento;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RigaRiparto;
use App\Models\Gestionale\Conto;
use App\Models\Gestione;
use App\Models\Immobile;
use App\Models\Saldo;
use App\Models\Tabella;
use App\Exceptions\Gestionale\DestinatariCambiatiException;
use App\Exceptions\Gestionale\FatturaRettificataNelPianoException;
use App\Exceptions\Gestionale\FatturaStornataNelPianoException;
use App\Exceptions\Gestionale\ScopertiNonAccettatiException;
use App\Exceptions\Gestionale\SpesaNegativaNelPianoException;
use App\Models\Anagrafica;
use App\Models\Esercizio;
use App\Services\Riparto\CompetenzaDelPiano;
use App\Services\Riparto\SpeseNegativeNelPiano;
use App\Services\CalcoloQuoteService;
use App\Services\Gestionale\DeliberaDellOpera;
use App\Services\Gestionale\Inbox\IndirizzoDelCompito;
use App\Services\Gestionale\InboxService;
use App\Services\Gestionale\SaldoEsercizioService;
use App\Services\Subentro\DefuntoNelPiano;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Action responsabile della generazione fisica di un Piano Rate.
 * Coordina il calcolo delle quote per immobile, la gestione dei saldi,
 * il calcolo delle scadenze e la generazione finale delle rate.
 * Integra un gatekeeper per il blocco della generazione in presenza di quote non assegnabili (scoperti).
 */
class GeneratePianoRateAction
{
    public function __construct(
        private CalcoloQuoteService $calcolatore,
        private GenerateSaldiAction $saldiAction,
        private GenerateDateRateAction $dateRateAction,
        private GenerateRateQuotesAction $rateQuotesAction,
        private SaldoEsercizioService $saldoService,
    ) {}

    /**
     * Esegue la pipeline di generazione del Piano Rate.
     *
     * @param PianoRate $pianoRate Il piano rate da generare.
     * @param bool|null $forzaApplicazioneSaldi Se true/false forza o disabilita l'inclusione dei saldi. Se null, si usa l'impostazione della Gestione.
     * @param array $saldiConfig Array contenente la configurazione di applicazione personalizzata per i saldi.
     * @param bool $accettaScoperti Se true, ignora le quote non coperte (scoperti) e procede con la generazione.
     * @param string|null $notaScoperti Motivazione obbligatoria che giustifica la generazione con scoperti (salvata a DB).
     * @param bool $accettaDestinatari B2, cancello (2) della decisione 14: l'amministratore ha letto che la risoluzione per
     *                                 periodo cambia dei destinatari e procede comunque.
     * @param string|null $notaDestinatari La nota del cancello (2), congelata in `regole_calcolo.parametri.titolarita_alla`.
     * @param Esercizio|null $esercizio L'esercizio di riferimento della competenza (i controller lo hanno dall'indirizzo);
     *                                  senza, quello attivo della gestione.
     * @param bool $allaCreazione La richiesta è la creazione del piano: se il cancello (2) la ferma il piano non esiste, e la strada dei saldi
     *                            che il cancello indica è un'altra (registrarli e rimandare il modulo).
     * @param list<int> $appenaSincronizzate Le voci che «Sincronizza» ha appena scritto nel piano: se una è negativa il rifiuto non dice di toglierla dal piano,
     *                                        perché il rifiuto annulla la scrittura e nel piano non c'è nessuna copia.
     * @param bool $scriviLaRigaVuota Coda 489 (decisione 685 (3)): la generazione è il ricalcolo di un piano (`PianoRateGenerationController`): un piano
     *                                con la riga delle voci vuota si scrive le voci che il motore prende, senza importo (`scriviLaRigaVuota()`). Le altre
     *                                generazioni non la toccano.
     * @param bool $diSoliSaldi Il ricalcolo di un piano di soli saldi (`PianoRate::eDiSoliSaldi`, letto prima che le rate si cancellino): senza righe il
     *                          motore non gli dà voci, e la riga non si scrive.
     * @throws DestinatariCambiatiException Se la risoluzione temporale cambia dei destinatari e $accettaDestinatari è false.
     * @throws \App\Exceptions\Gestionale\RichiedeDeliberaException Straordinario senza data della delibera (decisione 12).
     *
     * @throws SpesaNegativaNelPianoException Se il piano contiene una voce di spesa con un importo negativo (il motore la addebiterebbe in positivo).
     * @throws ScopertiNonAccettatiException Se vi sono quote scoperte e $accettaScoperti è false.
     * @throws \RuntimeException Se il calcolo non produce alcuna quota (errore di configurazione tabelle/anagrafiche).
     *
     * @return array Statistiche di generazione (es: piano_rate_id, rate_create, quote_create).
     */
    /**
     * Gesto 2 del registro delle modifiche: la generazione è una riga sola, «Piano «Ordinario 2027» generato: 12 rate, 312 quote», con il rimando al piano;
     * le rate, le quote e le righe del riparto si contano nel lotto. Dentro una rigenerazione si conta nel gesto di quella.
     */
    public function execute(
        PianoRate $pianoRate,
        ?bool $forzaApplicazioneSaldi = null,
        array $saldiConfig = [],
        bool $accettaScoperti = false,
        ?string $notaScoperti = null,
        bool $accettaDestinatari = false,
        ?string $notaDestinatari = null,
        ?Esercizio $esercizio = null,
        bool $allaCreazione = false,
        array $appenaSincronizzate = [],
        bool $scriviLaRigaVuota = false,
        bool $diSoliSaldi = false,
    ): array {
        return RegistroModifiche::durante(GestiDelRegistro::pianoGenerato($pianoRate), fn () => $this->genera($pianoRate, $forzaApplicazioneSaldi,
            $saldiConfig, $accettaScoperti, $notaScoperti, $accettaDestinatari, $notaDestinatari, $esercizio, $allaCreazione, $appenaSincronizzate,
            $scriviLaRigaVuota, $diSoliSaldi));
    }

    private function genera(
        PianoRate $pianoRate, 
        ?bool $forzaApplicazioneSaldi = null, 
        array $saldiConfig = [],
        bool $accettaScoperti = false,
        ?string $notaScoperti = null,
        bool $accettaDestinatari = false,
        ?string $notaDestinatari = null,
        ?Esercizio $esercizio = null,
        bool $allaCreazione = false,
        array $appenaSincronizzate = [],
        bool $scriviLaRigaVuota = false,
        bool $diSoliSaldi = false,
    ): array
    {
        $pianoRate->refresh();

        // Il piano degli addebiti non ha capitoli né riparto: una generazione cancellerebbe gli addebiti e non ne rifarebbe nessuno.
        if (($rifiuto = $pianoRate->rifiutoDegliAddebiti()) !== null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['piano' => $rifiuto]);
        }

        Log::info("=== GENERAZIONE PIANO RATE ===");
        Log::info("▶ Tipo Piano: " . strtoupper($pianoRate->tipo));

        $pianoRate->load(['ricorrenza', 'fatture']);

        if (!$pianoRate->relationLoaded('gestione')) {
            $pianoRate->load('gestione');
        }
        $gestione = $pianoRate->gestione;

        // Una voce di spesa con un importo negativo il motore la addebita in positivo: ci si ferma prima di scrivere qualunque cosa, e il
        // rifiuto la nomina. Lo straordinario non ha voci, ma fatture.
        $speseNegative = app(SpeseNegativeNelPiano::class)->trova($pianoRate, $appenaSincronizzate);
        if ($speseNegative !== []) {
            throw new SpesaNegativaNelPianoException($pianoRate, $speseNegative, $allaCreazione);
        }

        // R1 della Fase 1-bis (1.11.0-beta.35): una fattura stornata quando lo storno non guardava i piani è rimasta nel
        // suo piano, e il motore non esclude le stornate. Ci si ferma prima di scrivere qualunque cosa.
        if ($pianoRate->tipo === 'straordinario') {
            $stornate = $pianoRate->fatture->filter(fn ($f) => ($f->dati_extra['is_stornata'] ?? false)
                || (is_object($f->stato_pagamento) ? $f->stato_pagamento->value : $f->stato_pagamento) === 'stornata');
            if ($stornate->isNotEmpty()) {
                throw new FatturaStornataNelPianoException($pianoRate, $stornate->values());
            }

            // Coda 165 (1.11.0-beta.36): la fattura rettificata da una nota del fornitore collegata. Il criterio è il
            // numero — i piani che la contengono chiedono più del suo netto? — non la presenza della nota: un piano fatto
            // dal carrello dopo la nota chiede già il netto, e si ricalcola.
            $netti = \App\Services\Gestionale\NettoNoteCollegate::perFatture($pianoRate->fatture->pluck('id')->all());
            $eccedenze = [];
            foreach ($pianoRate->fatture as $f) {
                if (! isset($netti[$f->id])) {
                    continue;
                }
                $f->loadMissing(['pianiRate', 'noteCollegate', 'righe', 'coperture']);
                $chiesto = $f->chiestoDaiPiani();
                if ($chiesto > $netti[$f->id]['netto']) {
                    $eccedenze[] = [
                        'numero' => (string) ($f->numero_documento ?? ('#' . $f->id)),
                        'note' => (string) $f->elencoNoteCollegate('di', true),
                        'netto' => $netti[$f->id]['netto'],
                        'chiesto' => $chiesto,
                        'piani' => $f->pianiRate->count(),
                    ];
                }
            }
            if ($eccedenze !== []) {
                throw new FatturaRettificataNelPianoException($pianoRate, $eccedenze);
            }
        }

        // =========================================================================
        // BIVIO ARCHITETTURALE
        // =========================================================================
        // B2 (1.11.0-beta.31): la competenza di base — la cascata D3 con la natura della gestione
        // (decisione 11) — la decide `CompetenzaDelPiano`, una volta sola per chi genera e chi stampa. Il
        // motore la raffina per capitolo (tratti dichiarati, decisione 20) e per fattura (competenza
        // dichiarata, decisione 12) e, dove il periodo cambia un destinatario o un peso, lo registra per
        // il cancello (2). Con una gestione senza esercizio la competenza è nulla e il calcolo resta
        // atemporale, com'era.
        // Il piano ricorda l'esercizio con cui è generato (migrazione 9): è ciò che il conguaglio del
        // passaggio e l'anteprima leggeranno, così la competenza è una sola per tutti (verifica S5, R8).
        // Un piano che ha già il suo esercizio resta in quello anche se si genera dalla pagina di un altro: l'elenco dei piani di un
        // esercizio mostra tutti i piani delle gestioni agganciate, e dalla Coda 438 l'esercizio del piano decide quale già versato toglie. Un piano senza il
        // suo esercizio, su una gestione usata in più esercizi, qui non arriva dal ricalcolo né dal cestino: lo rifiutano prima (`PianoRate::fraseDaRifare`,
        // decisione 192.1); quello che arriva prende l'esercizio della pagina.
        if ($esercizio !== null && $pianoRate->esercizio_id !== null && (int) $pianoRate->esercizio_id !== (int) $esercizio->id) {
            $esercizio = Esercizio::find($pianoRate->esercizio_id) ?? $esercizio;
        }
        if ($esercizio !== null && (int) $pianoRate->esercizio_id !== (int) $esercizio->id) {
            $pianoRate->esercizio_id = $esercizio->id;
            $pianoRate->save();
        }
        $competenza = app(CompetenzaDelPiano::class)->perPiano($pianoRate, $esercizio);

        // Coda 489 (decisione 685 (3)): al ricalcolo, il piano con la riga delle voci vuota (nato con le versioni di prima) si scrive nella riga le voci che
        // il motore sta per prendere, senza importo: con la riga scritta il motore prende le stesse voci con gli stessi importi, e da lì le impegna per gli
        // altri piani, per la creazione e per la guardia del già versato. Solo il ricalcolo (`$scriviLaRigaVuota`, dalla rotta «Ricalcola»): la creazione
        // la riga la scrive da sé. Nella transazione della generazione (`RegistroModifiche::durante`): se la generazione si ferma, la riga resta vuota.
        // Il piano di soli saldi non si scrive la riga: non prende voci (`$diSoliSaldi`, il motore lo sa).
        if ($scriviLaRigaVuota && ! $diSoliSaldi && $pianoRate->tipo !== 'straordinario') {
            $this->scriviLaRigaVuota($pianoRate, $gestione);
        }

        if ($pianoRate->tipo === 'straordinario') {
            $totaliPerImmobile = $this->calcolatore->calcolaDaFattureStraordinarie($pianoRate, $competenza);
        } else {
            $totaliPerImmobile = $this->calcolatore->calcolaPerGestione($gestione, $pianoRate, false, $competenza, diSoliSaldi: $diSoliSaldi);
        }
        // =========================================================================

        $scoperti = $this->calcolatore->getScoperti();

        // ⚠️ **Le righe senza millesimo entrano nello stesso cancello degli scoperti, ma non sono
        // scoperti.** Un'unità associata a una tabella e lasciata senza valore oggi sparisce dal
        // piano — non riceve nemmeno una riga da € 0,00 — e la sua quota la pagano le altre, in
        // silenzio, perché il motore normalizza sulla somma reale e il totale del piano resta
        // identico al preventivo. Misurato: dieci unità con una dimenticata, e ciascuna delle nove
        // paga **€ 1.111,11 invece di € 1.000,00**, col centesimo di resto su uno solo.
        //
        // `importo => 0` è dichiarato, non un ripiego: quanto avrebbe dovuto pagare quell'unità
        // **non è calcolabile**, perché il numero che serve è proprio quello che manca. La riga
        // dice chi e dove, non quanto — e la schermata la rende senza cifra.
        //
        // Accettando, l'aritmetica resta quella di sempre: non si corregge niente, si mette agli
        // atti che si è scelto di procedere sapendolo.
        foreach ($this->calcolatore->getMillesimiNonCompilati() as $riga) {
            $scoperti[] = [
                'immobile_id'     => $riga['immobile_id'],
                'conto_id'        => $riga['conto_id'],
                'tabella_id'      => $riga['tabella_id'],
                'ruolo_richiesto' => null,
                'importo'         => 0,
                'motivo'          => 'millesimo_non_compilato',
            ];
        }

        // Eccedenze del netting "già versato" (beta.26): unità che avevano versato
        // più del dovuto per una voce. Non bloccano la generazione — è denaro dei
        // condòmini, non un errore — ma resta nei log soltanto (invisibile
        // all'amministratore) finché non apriamo anche un task Inbox, sullo
        // stesso pattern usato qui sotto per gli scoperti.
        $eccedenze = $this->calcolatore->getEccedenzeCopertura();
        if (!empty($eccedenze)) {
            $totaleEccedenzeCents = array_sum(array_column($eccedenze, 'eccedenza'));

            Log::warning("GeneratePianoRate: eccedenze di copertura rilevate — versato più del dovuto, da restituire o conguagliare.", [
                'piano_rate_id' => $pianoRate->id,
                'totale_cents'  => $totaleEccedenzeCents,
                'unita'         => count($eccedenze),
            ]);
        }

        try {
            $this->allineaIlCompitoDelleEccedenze($pianoRate, $eccedenze);
        } catch (\Throwable $e) {
            // Non blocca la generazione se il task inbox fallisce — stesso
            // principio usato sotto per lo scoperto documentato.
            Log::warning("GeneratePianoRate: Impossibile creare task inbox per eccedenza già-versato.", [
                'piano_rate_id' => $pianoRate->id,
                'error'         => $e->getMessage(),
            ]);
        }

        if (!empty($scoperti) && !$accettaScoperti) {
            // Arricchisce gli scoperti con nomi leggibili per la UI (singola query per tipo)
            $immobiliIds = array_unique(array_column($scoperti, 'immobile_id'));
            $contiIds    = array_unique(array_column($scoperti, 'conto_id'));

            // Dalla beta.48 gli scoperti hanno tre forme, non una: la quota orfana per
            // immobile (`motivo` null, quella storica), il capitolo senza tabella
            // (`conto_senza_tabella`) e la tabella senza millesimi
            // (`tabella_senza_millesimi`). Le ultime due non riguardano un immobile —
            // `immobile_id` è null — e vanno nominate con la tabella, non con l'unità.
            $tabelleIds = array_unique(array_filter(array_column($scoperti, 'tabella_id')));

            $immobiliNomi = Immobile::whereIn('id', $immobiliIds)
                ->pluck('nome', 'id')
                ->toArray();
            $contiNomi = Conto::whereIn('id', $contiIds)
                ->pluck('nome', 'id')
                ->toArray();
            $tabelleNomi = empty($tabelleIds)
                ? []
                : Tabella::whereIn('id', $tabelleIds)->pluck('nome', 'id')->toArray();

            // Un'opera si divide con i millesimi dell'anno della delibera (Coda 1039): l'unità divisa dopo è ancora lì, e oggi può non avere più un titolare.
            $dellaDelibera = DeliberaDellOpera::unitaSenzaMillesimiOggi((int) $pianoRate->gestione_id, array_values(array_map('intval', array_filter($contiIds))));

            $scopertiArricchiti = array_map(fn ($s) => array_merge($s, [
                'della_delibera' => $s['immobile_id'] ? ($dellaDelibera[(int) $s['immobile_id']] ?? null) : null,
                // Senza immobile non si inventa un'etichetta: la schermata sa già che in
                // quel caso deve mostrare altro. «Immobile #» seguito da niente era il
                // testo che compariva prima, ed è peggio di un campo vuoto.
                'immobile_nome' => $s['immobile_id']
                    ? ($immobiliNomi[$s['immobile_id']] ?? 'Immobile #' . $s['immobile_id'])
                    : null,
                // Senza conto (la riga ad personam non ne ha uno) il nome è nullo, non «Conto #».
                'conto_nome'    => $s['conto_id'] ? ($contiNomi[$s['conto_id']] ?? 'Conto #' . $s['conto_id']) : null,
                'tabella_nome'  => ($s['tabella_id'] ?? null)
                    ? ($tabelleNomi[$s['tabella_id']] ?? 'Tabella #' . $s['tabella_id'])
                    : null,
            ]), $scoperti);

            throw new ScopertiNonAccettatiException($scopertiArricchiti);
        }

        // Se accettaScoperti è true, persiste la nota e crea task inbox promemoria
        if (!empty($scoperti) && $accettaScoperti && $notaScoperti) {
            $pianoRate->nota_scoperti = $notaScoperti;
            $pianoRate->save();

            // Calcola l'importo totale degli scoperti per il messaggio
            $importoScopertiCents = array_sum(array_column($scoperti, 'importo'));
            $importoFormattato    = '€ ' . number_format($importoScopertiCents / 100, 2, ',', '.');

            // ⚠️ **Questo task non nasceva mai**, e il difetto è stato trovato dalla revisione
            // avversariale della beta.61. La riga era `loadMissing('gestione.esercizio')`, ma
            // `Gestione` ha solo `esercizi()` al plurale: `loadMissing` solleva
            // `RelationNotFoundException`, che il `catch (\Throwable)` qui sotto inghiotte in un
            // `Log::warning`. Il promemoria che doveva riportare l'amministratore a sistemare gli
            // scoperti non è mai comparso in Inbox. Lo stesso file lo sapeva già: il commento a
            // riga 134-136, nel blocco delle eccedenze, dice esattamente «Gestione ha solo
            // esercizi(), plurale: un ->esercizio singolare non esiste».
            //
            // `condominio_id` è una colonna diretta su `piani_rate`, quindi non serve nessuna
            // catena di relazioni; per l'esercizio si riusa il fallback già collaudato sopra.
            $condominioId = $pianoRate->condominio_id;

            // Coda 75: l'esercizio del piano, come per il collegamento delle eccedenze.
            $esercizioIdScoperti = app(CompetenzaDelPiano::class)->esercizioDelPiano($pianoRate)?->id;

            // ⚠️ Il testo diceva una causa sola — «unità senza anagrafiche attive» — che dalla
            // beta.48 non è più l'unica, e dalla .61 nemmeno la più frequente. Ora nomina le cause
            // che ci sono davvero, e **tace sull'importo quando l'importo non esiste**: per un
            // millesimo non compilato la cifra è zero per costruzione, e scrivere «€ 0,00 in quote
            // non assegnabili» sarebbe una riga che si legge come un non-problema.
            $senzaMillesimo = count(array_filter($scoperti, fn ($s) => ($s['motivo'] ?? null) === 'millesimo_non_compilato'));
            $nonRipartibili = count($scoperti) - $senzaMillesimo;

            $causa = implode(' ', array_filter([
                $nonRipartibili > 0
                    ? "{$importoFormattato} in quote non ripartibili su {$nonRipartibili} " . ($nonRipartibili === 1 ? 'voce' : 'voci') . '.'
                    : null,
                $senzaMillesimo > 0
                    ? "{$senzaMillesimo} " . ($senzaMillesimo === 1 ? 'unità è associata a una tabella millesimale senza avere un millesimo' : 'unità sono associate a una tabella millesimale senza avere un millesimo')
                        . ' e ' . ($senzaMillesimo === 1 ? 'non compare' : 'non compaiono') . ' nel piano: la ' . ($senzaMillesimo === 1 ? 'sua quota è stata ripartita' : 'loro quota è stata ripartita') . ' fra le altre.'
                    : null,
            ]));

            // Crea il task inbox — rimane aperto finché l'admin non lo chiude manualmente
            try {
                InboxService::createTask(
                    tipo: EventoTipo::SCOPERTO_DOCUMENTATO,
                    title: "Quote non assegnate — {$pianoRate->nome}",
                    description: $causa
                        . " Motivazione registrata: \"{$notaScoperti}\"."
                        . ' Azione: compilare i millesimi mancanti o censire le anagrafiche, poi rigenerare il piano.',
                    scadenza: \App\Helpers\DateHelper::adessoComeSiLegge(),
                    createdByUserId: Auth::id(), // senza una persona, il programma (§7): mai l'utente 1
                    condominioId: $condominioId,
                    context: [
                        'piano_rate_id'      => $pianoRate->id,
                        'piano_rate_nome'    => $pianoRate->nome,
                        'importo_cents'      => $importoScopertiCents,
                        'senza_millesimo'    => $senzaMillesimo,
                        'non_ripartibili'    => $nonRipartibili,
                    ],
                    // Il percorso della pagina del piano (senza l'esercizio la pagina non c'è, e il compito resta senza collegamento).
                    actionUrl: $condominioId && $esercizioIdScoperti ? route('admin.gestionale.esercizi.piani-rate.show', [
                        'condominio' => $condominioId, 'esercizio' => $esercizioIdScoperti, 'pianoRate' => $pianoRate->id,
                    ], false) : null,
                    priorita: 'alta'
                );

                Log::info("GeneratePianoRate: Task inbox SCOPERTO_DOCUMENTATO creato per piano ID={$pianoRate->id}, importo={$importoScopertiCents} cents.");
            } catch (\Throwable $e) {
                // Non bloccare la generazione se il task inbox fallisce
                Log::warning("GeneratePianoRate: Impossibile creare task inbox per scoperto documentato.", [
                    'piano_rate_id' => $pianoRate->id,
                    'error'         => $e->getMessage(),
                ]);
            }
        }

        // =========================================================================
        // GUARD PRE-GENERAZIONE (fail-fast)
        // Blocca la generazione se il calcolo ha prodotto zero soggetti/importi.
        // Evita che il piano venga salvato come "completato" con quote_create=0
        // mascherando un errore di configurazione (millesimi mancanti, anagrafiche
        // non configurate, tabelle millesimali vuote).
        // =========================================================================
        // La guardia «nessuna quota calcolata» sta dopo i saldi: un piano di soli saldi iniziali (una gestione portata da un altro gestionale, senza
        // voci) non ha quote dalle voci, ma ha i saldi da incassare (`guardiaNessunaQuota`).
        // =========================================================================

        // =========================================================================
        // CANCELLO (2) — decisione 14 del progetto sul subentro (B2, 1.11.0-beta.31)
        // La risoluzione per periodo ha cambiato un destinatario o un peso rispetto a quella
        // atemporale — o il piano contiene una pregressa registrata senza periodo (decisione 26) —:
        // si mostra **chi** e **perché**, e si procede solo con spunta e nota. Viene dopo il cancello
        // degli scoperti, così i due non si sovrappongono nello stesso giro.
        // =========================================================================
        $risoluzione = $this->calcolatore->getRisoluzioneTemporale();
        $cambiamenti = $risoluzione['destinatari_cambiati'];
        // Se i saldi del Wallet entrano nelle quote di questo piano: una regola sola per il cancello, che lo dice, e per il corpo
        // della generazione, che lo fa (decisione 80, beta.51).
        $applicare = $this->saldiSiApplicano($pianoRate, $gestione, $forzaApplicazioneSaldi);
        // Beta.51, §6.2 (Coda 226): il defunto che questo piano calcola ancora. Dopo una successione con l'arretrato agli eredi, il
        // motore intesta ancora al defunto i suoi giorni fino al decesso, e nessuna riga li passa agli eredi: il cancello lo dice,
        // con la cifra, la parte di ogni erede e la strada. Non è una coppia che cambia: viene dopo i cambiamenti del motore.
        $defunti = app(DefuntoNelPiano::class)->per($pianoRate, $totaliPerImmobile, $applicare, $this->calcolatore->getRigheDettaglio(), $allaCreazione);
        if ((!empty($cambiamenti) || $defunti !== []) && !$accettaDestinatari) {
            throw new DestinatariCambiatiException($this->arricchisciCambiamenti(array_merge($cambiamenti, $defunti), $pianoRate));
        }
        $titolaritaAlla = self::titolaritaAlla($cambiamenti, $defunti, $notaDestinatari);

        // 3. GESTIONE SALDI
        //
        // `$applicare` l'ha deciso `saldiSiApplicano()` prima del cancello (2); l'ordine di precedenza è nel suo commento.

        if ($pianoRate->tipo === 'straordinario') {
            Log::info("▶ Piano Straordinario: Saldi ignorati di default (salvo override esplicito).");
        }

        if ($applicare) {
            // La ripartizione manuale dei saldi solidali (Art. 63) arriva dal form
            // solo alla creazione. Senza il fallback su quanto persistito, ogni
            // ricalcolo la sostituirebbe in silenzio con il riparto pro-quota
            // automatico: stessi soggetti, importi diversi, nessun avviso.
            $configEffettiva = !empty($saldiConfig)
                ? $saldiConfig
                : ($pianoRate->saldi_config ?? []);

            $saldi = $this->saldiAction->execute($pianoRate, $gestione, $configEffettiva);
            Log::info("Generazione: Saldi INCLUSI (" . count($saldi) . " anagrafiche)");
        } else {
            $saldi = [];
            Log::info("Generazione: Saldi ESCLUSI (Array vuoto)");
        }

        $this->guardiaNessunaQuota($pianoRate, $gestione, $totaliPerImmobile, $saldi, $scoperti);

        // 4. Generazione Date
        $dateRate = $this->dateRateAction->execute($pianoRate, $gestione);
        // Un piano di soli saldi con «Rata 0»: i saldi stanno tutti nella rata 0, e le rate ordinarie sarebbero a zero.
        if ($totaliPerImmobile === [] && $pianoRate->regolaPregresso('debiti')['modo'] === 'rata_zero'
            && $pianoRate->regolaPregresso('crediti')['modo'] === 'rata_zero') {
            $dateRate = [];
        }

        // 5. Creazione Rate Fisiche
        $stats = $this->rateQuotesAction->execute(
            $pianoRate,
            $totaliPerImmobile,
            $dateRate,
            $saldi,
            // Il dettaglio del riparto (beta.29): le righe che spiegano i totali, scritte con le quote.
            $this->calcolatore->getRigheDettaglio(),
            // B2 (decisione 15): come sono stati risolti i titolari, e la nota del cancello (2).
            $titolaritaAlla,
            // L'eccedenza del già versato, scritta con le righe del riparto: il piano dopo sulla voce non la ridà.
            $eccedenze
        );

        // 5-bis. Le quote non assegnate di questa generazione, a rate scritte (Coda 414). Qui gli scoperti o non ci sono o sono accettati:
        // senza la presa d'atto il cancello qui sopra si è già fermato.
        $this->registraQuoteNonAssegnate($pianoRate, $scoperti, presaDAtto: $accettaScoperti && filled($notaScoperti));

        // 6. LUCCHETTO SALDI
        // Chi genera le quote è anche l'unico che chiude (o riapre) il lucchetto,
        // e lo fa a proprio nome: così lo stato del wallet non può divergere da
        // ciò che il piano contiene davvero.
        if ($gestione) {
            [$saldiConsumatiIds, $totaleSaldi] = $this->riepilogaSaldiConsumati($saldi, isset($pianoRate->regole_rate['pregresso']));

            $this->saldoService->sincronizzaLucchetti(
                $pianoRate,
                $gestione,
                $saldiConsumatiIds,
                empty($saldiConsumatiIds) ? null : $totaleSaldi
            );
        }

        // =========================================================================
        // AUTO-CHIUSURA TASK "EMISSIONE RATA SOPRAVVENIENZA"
        // =========================================================================
        try {
            Log::info("▶ START AUTO-CHIUSURA INBOX per Piano Rate ID: {$pianoRate->id}");

            if ($pianoRate->tipo === 'straordinario' && $pianoRate->fatture->isNotEmpty()) {
                $fattureIds = $pianoRate->fatture->pluck('id')->toArray();
            } else {
                if (!$pianoRate->relationLoaded('capitoli')) {
                    $pianoRate->load('capitoli');
                }
                $capitoliIds = $pianoRate->capitoli->pluck('id')->toArray();

                $fattureIds = DB::table('fattura_coperture')
                    ->where('tipo_copertura', 'sopravvenienza')
                    ->whereIn('conto_id', $capitoliIds)
                    ->pluck('fattura_passiva_id')
                    ->unique()
                    ->toArray();
            }

            if (!empty($fattureIds)) {
                $eventiChiusi = 0;

                foreach ($fattureIds as $fattId) {
                    $evento = Evento::where('meta->type', 'emissione_rata_sopravvenienza')
                        ->where('meta->context->fattura_id', $fattId)
                        ->where('meta->requires_action', true)
                        ->first();

                    if ($evento) {
                        $meta = $evento->meta;
                        $meta['requires_action'] = false;
                        $meta['is_completed']    = true;
                        $evento->meta = $meta;
                        $evento->save();
                        $eventiChiusi++;
                    }
                }

                Log::info("AUTO-CHIUSURA INBOX completata. Task risolti: {$eventiChiusi}");
            }
        } catch (\Exception $e) {
            Log::error("Errore Auto-chiusura Inbox: " . $e->getMessage());
        }
        // =========================================================================

        return array_merge([
            'piano_rate_id' => $pianoRate->id,
            'rate_create'   => $stats['rate_create'] ?? count($dateRate),
        ], $stats);
    }

    /**
     * Le quote non assegnate dell'ultima generazione, in `piani_rate.quote_non_assegnate` (Coda 414, decisione 153.6).
     *
     * Si scrive a rate scritte, a ogni generazione, e dipende dagli scoperti, non dalla nota: «Rimuovi voce e ricalcola»
     * (`PianoRateController::detachCapitolo`) rigenera accettando gli scoperti senza una nota nuova, e se la scrittura stesse sotto la nota
     * la colonna terrebbe le quote della generazione di prima, anche una che con la voce tolta non c'è più. Senza scoperti la colonna e la
     * nota si svuotano: il riquadro della pagina e lo «scoperto documentato» del cruscotto leggono la nota, e dopo il censimento e il
     * ricalcolo direbbero una quota che non c'è più.
     *
     * Lo scarto registrato è quello vero, `atteso − generato` di `PianoRateQuoteService` letto sul piano appena scritto, e non la somma delle
     * quote: il motore toglie dalla voce un arrotondamento solo e registra ogni quota con il suo, e le due cifre possono differire di un
     * centesimo. È la fotografia di questa generazione: lo stato del piano la confronta con lo scarto di adesso.
     *
     * Le voci portano i nomi di unità, voce e tabella com'erano alla generazione, e una chiave stabile (motivo, unità, voce, tabella, ruolo,
     * riga) a cui un addebito futuro possa riferirsi.
     *
     * Ogni voce porta il segno della sua voce del piano (`segno`: 1 spesa, −1 entrata): il motore registra la cifra in valore assoluto, e la
     * quota di una voce di entrata è un credito che nessuno riceve, che lo scarto conta con il meno.
     *
     * Senza una presa d'atto in questa generazione («Rimuovi voce e ricalcola» accetta senza chiedere) una quota è accettata solo se la
     * generazione di prima l'aveva già accettata, con la stessa chiave: una quota nuova (un titolare tolto dopo la generazione) porta
     * `accettata` false, e il piano è disallineato finché «Ricalcola» non chiede la presa d'atto.
     *
     * @param list<array<string, mixed>> $scoperti gli scoperti del motore, con le righe senza millesimo (`importo` 0)
     * @param bool $presaDAtto la generazione ha la presa d'atto dell'amministratore, con la nota
     */
    /**
     * Il compito dell'Inbox sull'eccedenza del già versato di questo piano: ne resta uno solo, con la cifra del calcolo di adesso. Nasce se non c'è,
     * si aggiorna se è aperto (il piano rimesso in bozza lo tiene, Coda 858), si chiude se l'eccedenza non c'è più. Un compito che l'amministratore
     * ha chiuso a mano non si riscrive: se le persone e le cifre sono ancora quelle, resta l'unico; se sono cambiate rispetto all'ultimo chiuso, ne
     * nasce uno nuovo, perché quei soldi non li ha ancora visti (decisione 867).
     *
     * Senza il controllo ogni «Ricalcola» di un piano ancora in bozza (la rotta `.regenerate`, senza limite di volte) apriva un compito identico.
     *
     * @param  list<array<string, mixed>>  $eccedenze  quelle del motore (`getEccedenzeCopertura`)
     */
    private function allineaIlCompitoDelleEccedenze(PianoRate $pianoRate, array $eccedenze): void
    {
        $compiti = Evento::where('meta->type', EventoTipo::ECCEDENZA_GIA_VERSATO_RILEVATA->value)
            ->where('meta->context->piano_rate_id', $pianoRate->id)
            ->where('meta->requires_action', true)
            ->get();
        $aperti = $compiti->reject(fn (Evento $e) => (bool) $e->is_completed);

        if ($eccedenze === []) {
            foreach ($aperti as $compito) {
                $compito->update(['meta' => array_merge($compito->meta, ['requires_action' => false]), 'is_completed' => true, 'completed_at' => now()]);
            }
            if ($aperti->isNotEmpty()) {
                InboxService::clearAdminCache();
            }

            return;
        }

        if ($compiti->isNotEmpty() && $aperti->isEmpty()
            && self::personeECifre($eccedenze) === self::personeECifre((array) ($compiti->sortByDesc('id')->first()->meta['context']['eccedenze'] ?? []))) {
            return;
        }

        $totaleEccedenzeCents = array_sum(array_column($eccedenze, 'eccedenza'));
        // condominio_id è una colonna diretta su piani_rate — più affidabile della catena gestione->esercizio (Gestione ha solo esercizi(), plurale:
        // un ->esercizio singolare non esiste).
        $condominioIdEccedenze = $pianoRate->condominio_id;
        // Coda 75: il collegamento porta al piano dentro il suo esercizio, quello con cui il piano è generato (`piani_rate.esercizio_id`, scritto qui
        // sopra e alla creazione del piano), non nel «primo attivo» del pivot: la gestione riusata su più esercizi li ha attivi tutti. Solo un piano
        // senza esercizio scritto lo deduce (`CompetenzaDelPiano::esercizioDelPiano`): quello che contiene la data di creazione, o il più recente fra
        // gli attivi, o il più recente. Una gestione con degli esercizi dà sempre un esercizio: l'indirizzo non ha un segmento vuoto.
        $esercizioAttivoId = app(CompetenzaDelPiano::class)->esercizioDelPiano($pianoRate)?->id;

        $immobiliNomiEcc = Immobile::whereIn('id', array_column($eccedenze, 'immobile_id'))->pluck('nome', 'id')->toArray();
        // B2 (decisione 17): l'eccedenza può essere di una PERSONA — chi ha versato più della sua quota, o non è più fra i destinatari (ha venduto) —
        // e allora si dice il nome, non solo l'unità (Fase 1-bis S8-6): quel denaro è suo e va restituito a lui.
        $nomiPersoneEcc = Anagrafica::whereIn('id', array_filter(array_column($eccedenze, 'anagrafica_id')))->pluck('nome', 'id')->toArray();
        $dettaglioUnita = collect($eccedenze)
            ->map(function ($e) use ($immobiliNomiEcc, $nomiPersoneEcc) {
                $unita = $immobiliNomiEcc[$e['immobile_id']] ?? "Immobile #{$e['immobile_id']}";
                $persona = ! empty($e['anagrafica_id']) ? ' — '.($nomiPersoneEcc[$e['anagrafica_id']] ?? "anagrafica #{$e['anagrafica_id']}").(($e['dovuto'] ?? 0) === 0 ? ' (non più destinatario)' : '') : '';

                return $unita.$persona.': € '.number_format($e['eccedenza'] / 100, 2, ',', '.');
            })
            ->implode(', ');

        $titolo = "Eccedenza già-versato — {$pianoRate->nome}";
        $descrizione = '€ '.number_format($totaleEccedenzeCents / 100, 2, ',', '.')
            .' versati in più del dovuto su '.count($eccedenze).' unità, per una o più voci con '
            .'già-versato registrato. La quota non è mai andata sotto zero, ma questo denaro dei '
            .'condòmini resta da restituire o conguagliare a fine gestione. Dettaglio: '.$dettaglioUnita;
        $contesto = [
            'piano_rate_id' => $pianoRate->id,
            'piano_rate_nome' => $pianoRate->nome,
            'totale_cents' => $totaleEccedenzeCents,
            'eccedenze' => $eccedenze,
        ];
        // Il percorso della pagina del piano (senza l'esercizio la pagina non c'è, e il compito resta senza collegamento).
        $indirizzo = $condominioIdEccedenze && $esercizioAttivoId ? route('admin.gestionale.esercizi.piani-rate.show', [
            'condominio' => $condominioIdEccedenze, 'esercizio' => $esercizioAttivoId, 'pianoRate' => $pianoRate->id,
        ], false) : null;

        if ($compito = $aperti->first()) {
            $compito->update(['title' => $titolo, 'description' => $descrizione,
                'meta' => array_merge($compito->meta, ['context' => $contesto, 'action_url' => IndirizzoDelCompito::percorso($indirizzo)])]);
            InboxService::clearAdminCache();

            return;
        }

        InboxService::createTask(
            tipo: EventoTipo::ECCEDENZA_GIA_VERSATO_RILEVATA,
            title: $titolo,
            description: $descrizione,
            // Il giorno di Roma, scritto come l'agenda scrive le ore: alle 00:30 il compito è di oggi, non di ieri.
            scadenza: \App\Helpers\DateHelper::adessoComeSiLegge(),
            createdByUserId: Auth::id(), // senza una persona, il programma (§7): mai l'utente 1
            condominioId: $condominioIdEccedenze,
            context: $contesto,
            actionUrl: $indirizzo,
            priorita: 'normale'
        );
    }

    /**
     * Chi ha l'eccedenza e quanta, sommata per unità e persona (senza persona è la parte dell'unità): è ciò che il promemoria chiede di restituire,
     * e con cui si confronta l'ultimo chiuso a mano. La stessa cifra distribuita diversamente fra le voci non è un'altra cifra.
     *
     * @param  array<int, array<string, mixed>>  $eccedenze
     * @return array<string, int>
     */
    private static function personeECifre(array $eccedenze): array
    {
        $somme = [];
        foreach ($eccedenze as $e) {
            $chiave = (int) ($e['immobile_id'] ?? 0).'|'.(int) ($e['anagrafica_id'] ?? 0);
            $somme[$chiave] = ($somme[$chiave] ?? 0) + (int) ($e['eccedenza'] ?? 0);
        }
        ksort($somme);

        return $somme;
    }

    /**
     * Coda 489: la riga delle voci di un piano che non ne ha, scritta con le voci che il motore prende senza righe (`CalcoloQuoteService::vociDellaRigaVuota`),
     * senza importo. Niente se il piano ha già delle righe, se non c'è nessuna voce da prendere, o se la riga non si può scrivere uguale a ciò che il
     * motore prende: allora il piano resta com'era.
     */
    private function scriviLaRigaVuota(PianoRate $pianoRate, ?Gestione $gestione): void
    {
        if ($gestione === null || DB::table('piano_rate_capitoli')->where('piano_rate_id', $pianoRate->id)->exists()) {
            return;
        }
        $voci = $this->calcolatore->vociDellaRigaVuota($pianoRate, $gestione);
        if ($voci === null || $voci === []) {
            return;
        }

        RegistroModifiche::legame($pianoRate, 'capitoli', 'Capitoli', fn () => $pianoRate->capitoli()->attach(
            array_fill_keys($voci, ['importo' => null, 'note' => 'Scritta dal ricalcolo del piano senza voci'])
        ));
        $pianoRate->unsetRelation('capitoli');
    }

    private function registraQuoteNonAssegnate(PianoRate $pianoRate, array $scoperti, bool $presaDAtto = true): void
    {
        if ($scoperti === []) {
            if ($pianoRate->quote_non_assegnate !== null || $pianoRate->nota_scoperti !== null) {
                $pianoRate->quote_non_assegnate = null;
                $pianoRate->nota_scoperti = null;
                $pianoRate->save();
            }

            return;
        }

        $immobiliNomi = Immobile::whereIn('id', array_filter(array_column($scoperti, 'immobile_id')))->pluck('nome', 'id')->all();
        $conti = Conto::whereIn('id', array_filter(array_column($scoperti, 'conto_id')))->get(['id', 'nome', 'tipo'])->keyBy('id');
        $contiNomi = $conti->map(fn (Conto $c) => $c->nome)->all();
        $giaAccettate = $presaDAtto ? [] : collect($pianoRate->quote_non_assegnate['voci'] ?? [])
            ->filter(fn ($v) => ($v['accettata'] ?? true) !== false)->pluck('chiave')->all();
        $tabelleIds = array_filter(array_map(fn ($s) => $s['tabella_id'] ?? null, $scoperti));
        $tabelleNomi = $tabelleIds === [] ? [] : Tabella::whereIn('id', $tabelleIds)->pluck('nome', 'id')->all();

        $chiavi = [];
        $voci = array_map(function (array $s) use ($immobiliNomi, $contiNomi, $tabelleNomi, $conti, $presaDAtto, $giaAccettate, &$chiavi) {
            $immobileId = isset($s['immobile_id']) ? (int) $s['immobile_id'] : null;
            $contoId = isset($s['conto_id']) ? (int) $s['conto_id'] : null;
            $tabellaId = isset($s['tabella_id']) ? (int) $s['tabella_id'] : null;
            $riga = $s['riga_descrizione'] ?? null;

            $chiave = implode('|', [
                $s['motivo'] ?? 'senza_titolare', $immobileId ?? '', $contoId ?? '', $tabellaId ?? '', $s['ruolo_richiesto'] ?? '',
                $riga !== null ? substr(md5((string) $riga), 0, 10) : '',
            ]);
            // Due quote con gli stessi dati (due righe uguali di una fattura): la seconda porta il suo numero, e la chiave resta unica.
            $chiavi[$chiave] = ($chiavi[$chiave] ?? 0) + 1;
            if ($chiavi[$chiave] > 1) {
                $chiave .= '#'.$chiavi[$chiave];
            }

            return [
                'chiave'           => $chiave,
                'motivo'           => $s['motivo'] ?? null,
                'immobile_id'      => $immobileId,
                'immobile_nome'    => $immobileId !== null ? ($immobiliNomi[$immobileId] ?? null) : null,
                'conto_id'         => $contoId,
                'conto_nome'       => $contoId !== null ? ($contiNomi[$contoId] ?? null) : null,
                'tabella_id'       => $tabellaId,
                'tabella_nome'     => $tabellaId !== null ? ($tabelleNomi[$tabellaId] ?? null) : null,
                'ruolo_richiesto'  => $s['ruolo_richiesto'] ?? null,
                'importo_cents'    => (int) ($s['importo'] ?? 0),
                'giorni'           => isset($s['giorni']) ? (int) $s['giorni'] : null,
                'riga_descrizione' => $riga,
                'segno'            => $contoId !== null && isset($conti[$contoId]) ? Conto::segnoDelTipo((string) ($conti[$contoId]->tipo ?? 'spesa')) : 1,
                'accettata'        => $presaDAtto || in_array($chiave, $giaAccettate, true),
            ];
        }, array_values($scoperti));

        // Il piano riletto: le rate appena scritte, e nessuna relazione caricata prima della generazione.
        $scritto = PianoRate::find($pianoRate->id);

        $pianoRate->quote_non_assegnate = [
            'voci'          => $voci,
            'scarto_cents'  => app(\App\Services\PianoRateQuoteService::class)->scartoCents($scritto),
            'registrate_il' => now()->toIso8601String(),
            'registrate_da' => Auth::id(),
        ];
        $pianoRate->save();
    }

    /**
     * I parametri `titolarita_alla` congelati nelle quote (decisione 15): come sono stati risolti i titolari e la nota del cancello (2).
     * Atemporale se il motore non ha cambiamenti né ci sono defunti da dire. Altrimenti la forma del cancello — `risoluzione` temporale,
     * `destinatari_cambiati`, `nota_cancello`, `coppie` — anche quando i cambiamenti sono solo voci del defunto, più la chiave `defunti`
     * (persona, unità e cifra di ogni voce), che c'è solo se ce ne sono: i test che fissano la forma per intero non la conoscono.
     *
     * Le coppie (unità, ruolo) cambiate, non le voci: una coppia compare in una voce per conto. La pregressa senza periodo
     * (decisione 26) non è una coppia: chiede la nota, ma non cambia nessun destinatario. Né lo è la voce del defunto: dice una cifra
     * che il piano calcola ancora, non un destinatario che cambia.
     *
     * @param list<array<string, mixed>> $cambiamenti i cambiamenti del motore
     * @param list<array<string, mixed>> $defunti le voci di `DefuntoNelPiano`
     * @return array<string, mixed>
     */
    public static function titolaritaAlla(array $cambiamenti, array $defunti, ?string $notaDestinatari): array
    {
        if (empty($cambiamenti) && $defunti === []) {
            return GenerateRateQuotesAction::TITOLARITA_ATEMPORALE;
        }

        return [
            'risoluzione'          => 'temporale',
            'destinatari_cambiati' => true,
            'nota_cancello'        => $notaDestinatari,
            'coppie'               => count(array_unique(array_map(fn ($c) => $c['immobile_id'].'|'.$c['tipologia'], array_filter($cambiamenti, fn ($c) => ($c['motivo'] ?? null) !== 'pregressa_senza_periodo')))),
        ] + ($defunti === [] ? [] : [
            'defunti'              => array_map(fn (array $d) => ['anagrafica_id' => (int) $d['defunto']['id'], 'immobile_id' => (int) $d['immobile_id'], 'cifra' => (int) $d['cifra']], $defunti),
        ]);
    }

    /**
     * Ferma la generazione che non ha prodotto niente: nessuna quota dalle voci e nessun saldo da incassare. Un piano di soli saldi (le voci non ci sono,
     * i saldi sì) passa: la sua rata chiede i saldi. Senza voci e senza saldi il messaggio lo dice, e non parla di millesimi.
     *
     * @param  array  $saldi  il formato di `GenerateSaldiAction`: [anagrafica][immobile] => ['importo', …]
     */
    private function guardiaNessunaQuota(PianoRate $pianoRate, Gestione $gestione, array $totaliPerImmobile, array $saldi, array $scoperti = []): void
    {
        if ($totaliPerImmobile !== [] || $this->conSaldiDaIncassare($saldi, isset($pianoRate->regole_rate['pregresso']))) {
            return;
        }
        Log::error("GeneratePianoRate: GUARD — totaliPerImmobile vuoto per piano_rate_id={$pianoRate->id}. Generazione bloccata.", [
            'piano_rate_id' => $pianoRate->id,
            'tipo'          => $pianoRate->tipo,
            'gestione_id'   => $gestione->id,
        ]);

        if ($pianoRate->tipo !== 'straordinario' && ! $this->haVociDaRipartire($pianoRate, $gestione)) {
            throw new \RuntimeException('Impossibile generare il piano rate: la gestione «' . $gestione->nome . '» non ha voci da ripartire né saldi da incassare. '
                . 'Scrivi le voci nel piano dei conti della gestione, o i saldi iniziali nella pagina dei saldi.');
        }

        // Le quote non assegnate dicono già quale voce, tabella o unità manca: il rifiuto le nomina, con la pagina dove si corregge, invece delle tre cause.
        $cause = $pianoRate->tipo === 'straordinario' ? '' : $this->causeDelleQuoteMancanti($scoperti);
        if ($cause !== '') {
            throw new \RuntimeException('Impossibile generare il piano rate: nessuna quota calcolata. ' . $cause);
        }

        $dettaglio = $pianoRate->tipo === 'straordinario'
            ? "Per i piani straordinari verificare che ogni fattura collegata abbia importo finanziato (> 0) e "
                . "componenti straordinari validi: righe imprevisto/ad personam per le fatture correnti, "
                . "oppure una copertura di tipo 'sopravvenienza' agganciata a un capitolo con tabella millesimale "
                . "per le fatture pregresse."
            : "Verificare che (1) le tabelle millesimali abbiano i millesimi inseriti per ogni immobile, "
                . "(2) ogni immobile abbia almeno un condòmino attivo associato, "
                . "(3) ogni voce di spesa sia collegata a una tabella millesimale.";

        throw new \RuntimeException(
            "Impossibile generare il piano rate: nessuna quota calcolata. " . $dettaglio
        );
    }

    /**
     * Le cause per cui nessuna quota è stata calcolata, dalle quote non assegnate del motore, raggruppate per motivo: la voce senza tabella millesimale,
     * la tabella senza millesimi, le unità senza un condòmino attivo. Al massimo tre nomi per frase, poi «e altre N». Vuota se le quote non assegnate non
     * spiegano tutte le voci (allora restano le tre verifiche di sempre).
     *
     * @param  list<array<string, mixed>>  $scoperti
     */
    private function causeDelleQuoteMancanti(array $scoperti): string
    {
        if ($scoperti === []) {
            return '';
        }
        $euro = fn (int $c) => '€ ' . number_format($c / 100, 2, ',', '.');
        $elenco = function (array $nomi): string {
            $nomi = array_values(array_unique($nomi));
            $visti = array_map(fn ($n) => '«' . $n . '»', array_slice($nomi, 0, 3));
            $altri = count($nomi) - count($visti);
            if ($altri > 0) {
                return implode(', ', $visti) . ' e altre ' . $altri;
            }

            return count($visti) > 1 ? implode(', ', array_slice($visti, 0, -1)) . ' e ' . $visti[count($visti) - 1] : ($visti[0] ?? '');
        };
        $conti = \App\Models\Gestionale\Conto::whereIn('id', array_filter(array_column($scoperti, 'conto_id')))->pluck('nome', 'id');
        $tabelle = \App\Models\Tabella::whereIn('id', array_filter(array_column($scoperti, 'tabella_id')))->pluck('nome', 'id');
        $unita = Immobile::whereIn('id', array_filter(array_column($scoperti, 'immobile_id')))->pluck('nome', 'id');
        $frasi = [];

        $senzaTabella = array_values(array_filter($scoperti, fn ($r) => ($r['motivo'] ?? null) === 'conto_senza_tabella'));
        if ($senzaTabella !== []) {
            $perVoce = collect($senzaTabella)->groupBy('conto_id')->map(fn ($r, $id) => ($conti[$id] ?? 'Voce') . '» (' . $euro((int) $r->sum('importo')) . ')');
            $nomi = $perVoce->values()->all();
            $frasi[] = count($nomi) === 1
                ? 'La voce «' . $nomi[0] . ' non è collegata a nessuna tabella millesimale: collegala dal piano dei conti.'
                : 'Le voci ' . $elenco(collect($senzaTabella)->pluck('conto_id')->map(fn ($id) => $conti[$id] ?? 'Voce')->all()) . ' non sono collegate a nessuna tabella millesimale: collegale dal piano dei conti.';
        }

        $senzaMillesimi = array_values(array_filter($scoperti, fn ($r) => ($r['motivo'] ?? null) === 'tabella_senza_millesimi'));
        foreach (collect($senzaMillesimi)->groupBy('tabella_id') as $tabellaId => $righe) {
            $voci = $righe->pluck('conto_id')->map(fn ($id) => $conti[$id] ?? 'Voce')->all();
            $frasi[] = 'La tabella «' . ($tabelle[$tabellaId] ?? 'senza nome') . '» non ha millesimi per '
                . (count(array_unique($voci)) === 1 ? 'la voce «' . $voci[0] . '» (' . $euro((int) $righe->sum('importo')) . ')' : 'le voci ' . $elenco($voci))
                . ': inseriscili dalla pagina delle tabelle millesimali.';
        }

        $senzaCondomino = array_values(array_filter($scoperti, fn ($r) => ! empty($r['immobile_id']) && in_array($r['motivo'] ?? null, [null, 'nessun_titolare'], true)));
        foreach (collect($senzaCondomino)->groupBy('conto_id') as $contoId => $righe) {
            $nomi = $righe->pluck('immobile_id')->map(fn ($id) => $unita[$id] ?? 'Unità')->all();
            $frasi[] = (count(array_unique($nomi)) === 1 ? 'L\'unità ' . $elenco($nomi) . ' non ha' : 'Le unità ' . $elenco($nomi) . ' non hanno')
                . ' un condòmino attivo per la voce «' . ($conti[$contoId] ?? 'Voce') . '»: associalo dalla pagina dell\'unità.';
        }

        // Una causa che le frasi non sanno dire (i giorni senza titolare, l'addebito senza titolare): restano le tre verifiche.
        $dette = count($senzaTabella) + count($senzaMillesimi) + count($senzaCondomino);

        return $dette === count($scoperti) ? implode(' ', $frasi) : '';
    }

    /** Almeno un saldo diverso da zero entra nelle quote. */
    private function conSaldiDaIncassare(array $saldi, bool $regoleSeparate): bool
    {
        foreach ($saldi as $perImmobile) {
            foreach ((array) $perImmobile as $dati) {
                if ((int) ($dati['importo'] ?? 0) !== 0) {
                    return true;
                }
                if ($regoleSeparate && array_filter($dati['meta_storico'], fn (array $meta) => $meta['importo_assegnato'] !== 0)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Il piano tiene delle voci, o il piano dei conti della gestione ne ha con un importo. */
    private function haVociDaRipartire(PianoRate $pianoRate, Gestione $gestione): bool
    {
        if (\Illuminate\Support\Facades\DB::table('piano_rate_capitoli')->where('piano_rate_id', $pianoRate->id)->exists()) {
            return true;
        }
        $pianoConto = $gestione->pianoConto;

        return $pianoConto !== null && $pianoConto->conti()->where('importo', '!=', 0)->exists();
    }

    /**
     * Se i saldi del Wallet entrano nelle quote di questo piano alla prossima generazione (decisione 80, beta.51). Una regola sola
     * per il corpo della generazione e per il cancello (2): quest'ultimo dice all'amministratore se un saldo registrato dal Wallet
     * passerà la parte del defunto agli eredi, e non può promettere ciò che il piano non fa. Pura: una sola lettura, nessuna
     * scrittura.
     *
     * Ordine di precedenza, dal più esplicito al più debole:
     *   a) l'override passato dal chiamante (creazione del piano);
     *   b) il piano possiede già dei saldi — un ricalcolo non può perderli
     *      per strada, è esattamente il bug del "lucchetto orfano";
     *   c) i piani straordinari non assorbono pregressi se nessuno lo chiede
     *      esplicitamente: è ciò che il log di `execute()` dichiara da sempre, ma
     *      che senza questo ramo non era vero per i piani generati in differita;
     *   d) la scelta persistita alla creazione (piani generati più tardi);
     *   e) il vecchio flag di gestione, per i piani antecedenti alla beta.32.
     */
    public function saldiSiApplicano(PianoRate $pianoRate, Gestione $gestione, ?bool $forzaApplicazioneSaldi = null): bool
    {
        $possiedeSaldi = Saldo::where('piano_rate_id', $pianoRate->id)->exists();

        return match (true) {
            $forzaApplicazioneSaldi !== null      => $forzaApplicazioneSaldi,
            $possiedeSaldi                        => true,
            $pianoRate->tipo === 'straordinario'  => false,
            $pianoRate->applica_saldi !== null    => (bool) $pianoRate->applica_saldi,
            default                               => (bool) $gestione->fresh()->saldo_applicato,
        };
    }

    /**
     * Estrae dalla distribuzione le righe della tabella `saldi` realmente
     * consumate e il loro totale netto in centesimi.
     *
     * @param array $saldi Formato di GenerateSaldiAction: [anagrafica][immobile] => ['importo', 'meta_storico']
     * @return array{0: int[], 1: int}
     */
    private function riepilogaSaldiConsumati(array $saldi, bool $regoleSeparate): array
    {
        $ids = [];
        $aZero = [];
        $totale = 0;

        foreach ($saldi as $immobiliSaldi) {
            foreach ($immobiliSaldi as $dati) {
                $metaStorico = $dati['meta_storico'] ?? [];
                if ($regoleSeparate) {
                    // Anche con un netto a zero, le regole distinte conservano gli importi assegnati nelle quote.
                    $metaStorico = array_filter($metaStorico, fn (array $meta) => $meta['importo_assegnato'] !== 0);
                }
                $suoi = array_filter(array_map(fn ($meta) => (int) ($meta['saldo_origine_id'] ?? 0), $metaStorico));
                // Con il metodo storico una coppia compensata non produce quote.
                // I conguagli di chiusura vanno comunque passati alla rata nel giornale.
                if (! $regoleSeparate && (int) ($dati['importo'] ?? 0) === 0) {
                    $aZero = [...$aZero, ...$suoi];

                    continue;
                }

                $totale += (int) $dati['importo'];
                $ids = [...$ids, ...$suoi];
            }
        }
        if ($aZero !== []) {
            $dellaChiusura = Saldo::whereIn('id', $aZero)->whereNotNull('chiusura_id')->get(['anagrafica_id', 'immobile_id'])
                ->map(fn (Saldo $s) => [(int) $s->anagrafica_id, (int) $s->immobile_id])->all();
            foreach ($dellaChiusura as [$aid, $iid]) {
                foreach ($saldi[$aid][$iid]['meta_storico'] ?? [] as $meta) {
                    $ids[] = (int) ($meta['saldo_origine_id'] ?? 0);
                }
            }
            $ids = array_filter($ids);
        }

        return [array_values(array_unique($ids)), $totale];
    }

    /**
     * I cambiamenti del motore, con i nomi che la pagina mostra: l'unità, il conto, il ruolo e le
     * persone. Stessa forma di lavoro dell'arricchimento degli scoperti qui sopra: una query per tipo.
     *
     * @param list<array<string,mixed>> $cambiamenti
     * @return list<array<string,mixed>>
     */
    private function arricchisciCambiamenti(array $cambiamenti, PianoRate $pianoRate): array
    {
        // Le pregresse senza periodo (decisione 26): la finestra le nomina, e il solo numero non basta a riconoscerle —
        // fornitore, data, importi e voce, più il collegamento alla fattura (richiesta di Vincenzo a video, 27/09/2026).
        $fattureIds = array_values(array_unique(array_filter(array_map(
            fn (array $c) => ($c['motivo'] ?? null) === 'pregressa_senza_periodo' ? (int) ($c['fattura_id'] ?? 0) : null,
            $cambiamenti,
        ))));
        $pregresse = empty($fattureIds) ? collect() : FatturaPassiva::with('fornitore')->whereIn('id', $fattureIds)->get()->keyBy('id');
        $nelPiano = empty($fattureIds) ? [] : DB::table('piano_rate_fatture')->where('piano_rate_id', $pianoRate->id)
            ->whereIn('fattura_passiva_id', $fattureIds)->pluck('importo_collegato', 'fattura_passiva_id')->all();
        $vociCopertura = empty($fattureIds) ? collect() : DB::table('fattura_coperture')
            ->join('conti', 'conti.id', '=', 'fattura_coperture.conto_id')
            ->whereIn('fattura_coperture.fattura_passiva_id', $fattureIds)->where('fattura_coperture.tipo_copertura', 'sopravvenienza')
            ->pluck('conti.nome', 'fattura_coperture.fattura_passiva_id');

        $immobiliIds = array_unique(array_filter(array_column($cambiamenti, 'immobile_id')));
        $contiIds    = array_unique(array_filter(array_column($cambiamenti, 'conto_id')));
        $righeIds    = [];
        $anagraficheIds = [];
        foreach ($cambiamenti as $c) {
            foreach ($c['righe'] ?? [] as $r) {
                $righeIds[] = (int) $r['riga_id'];
            }
            foreach ($c['ripiego']['righe'] ?? [] as $r) {
                $righeIds[] = (int) $r['riga_id'];
            }
            foreach ($c['anagrafiche_escluse'] ?? [] as $aid) {
                $anagraficheIds[] = (int) $aid;
            }
        }

        $immobiliNomi = Immobile::whereIn('id', $immobiliIds)->pluck('nome', 'id')->all();
        $contiNomi    = Conto::whereIn('id', $contiIds)->pluck('nome', 'id')->all();
        $righe = empty($righeIds) ? collect() : DB::table('anagrafica_immobile')
            ->join('anagrafiche', 'anagrafiche.id', '=', 'anagrafica_immobile.anagrafica_id')
            ->whereIn('anagrafica_immobile.id', $righeIds)
            ->get(['anagrafica_immobile.id', 'anagrafica_immobile.anagrafica_id', 'anagrafica_immobile.data_inizio', 'anagrafica_immobile.data_fine', 'anagrafica_immobile.quota', 'anagrafiche.nome'])
            ->keyBy('id');
        $anagraficheNomi = empty($anagraficheIds) ? [] : Anagrafica::whereIn('id', $anagraficheIds)->pluck('nome', 'id')->all();

        // Il periodo che lascia fuori un titolare (`fuori_periodo`): chi paga la voce su quell'unità e ruolo, e quanto, dalle righe del riparto di questa
        // generazione. Senza, il riquadro elencava solo chi non paga (la fattura di un giorno solo, scritto o scelto con «A chi va», va per intero a uno).
        $pagantiDi = [];
        if (in_array('fuori_periodo', array_column($cambiamenti, 'motivo'), true)) {
            foreach ($this->calcolatore->getRigheDettaglio() as $r) {
                if (! in_array($r['tipo'] ?? null, [RigaRiparto::TIPO_RIPARTO, RigaRiparto::TIPO_AD_PERSONAM], true) || empty($r['anagrafica_id']) || empty($r['immobile_id'])) {
                    continue;
                }
                $k = (int) $r['immobile_id'] . '|' . (int) ($r['conto_id'] ?? 0) . '|' . (string) ($r['ruolo_risolto'] ?? $r['ruolo_richiesto'] ?? '');
                $pagantiDi[$k][(int) $r['anagrafica_id']] = ($pagantiDi[$k][(int) $r['anagrafica_id']] ?? 0) + (int) $r['importo'];
            }
        }
        $nomiPaganti = Anagrafica::whereIn('id', array_merge([0], ...array_map('array_keys', array_values($pagantiDi))))->pluck('nome', 'id')->all();

        return array_map(function (array $c) use ($immobiliNomi, $contiNomi, $righe, $anagraficheNomi, $pregresse, $nelPiano, $vociCopertura, $pagantiDi, $nomiPaganti) {
            if (($c['motivo'] ?? null) === 'fuori_periodo') {
                $suoi = $pagantiDi[(int) ($c['immobile_id'] ?? 0) . '|' . (int) ($c['conto_id'] ?? 0) . '|' . (string) ($c['tipologia'] ?? '')] ?? [];
                $c['paganti'] = array_values(array_map(fn (int $aid, int $importo) => ['anagrafica_id' => $aid, 'anagrafica_nome' => (string) ($nomiPaganti[$aid] ?? ''),
                    'importo' => $importo], array_keys(array_filter($suoi)), array_filter($suoi)));
            }
            if (($c['motivo'] ?? null) === 'pregressa_senza_periodo' && ($f = $pregresse->get((int) ($c['fattura_id'] ?? 0)))) {
                $c['fattura'] = [
                    'id'                   => (int) $f->id,
                    'numero'               => (string) $f->numero_documento,
                    'fornitore'            => $f->fornitore?->ragione_sociale,
                    'data_documento'       => $f->data_documento?->format('d/m/Y'),
                    'totale_formattato'    => \App\Helpers\MoneyHelper::format((int) abs((int) $f->totale_documento)),
                    'nel_piano_formattato' => isset($nelPiano[$f->id]) ? \App\Helpers\MoneyHelper::format((int) $nelPiano[$f->id]) : null,
                    'voce'                 => $f->dati_extra['log_legale_sopravvenienza']['nome_voce'] ?? $vociCopertura->get($f->id),
                    'url'                  => route('admin.gestionale.fatture.show', [$f->condominio_id, $f->id]),
                ];
            }
            $c['immobile_nome'] = $c['immobile_id'] ? ($immobiliNomi[$c['immobile_id']] ?? 'Immobile #' . $c['immobile_id']) : null;
            $c['conto_nome'] = ($c['conto_id'] ?? null) ? ($contiNomi[$c['conto_id']] ?? 'Conto #' . $c['conto_id']) : null;
            $c['righe'] = array_map(function (array $r) use ($righe) {
                $riga = $righe->get($r['riga_id']);

                return $r + [
                    'anagrafica_id'   => $riga?->anagrafica_id,
                    'anagrafica_nome' => $riga?->nome,
                    'data_inizio'     => $riga?->data_inizio ? substr((string) $riga->data_inizio, 0, 10) : null,
                    'data_fine'       => $riga?->data_fine ? substr((string) $riga->data_fine, 0, 10) : null,
                    'quota'           => $riga?->quota,
                ];
            }, $c['righe'] ?? []);
            $c['anagrafiche_escluse'] = array_map(fn ($aid) => ['anagrafica_id' => $aid, 'anagrafica_nome' => $anagraficheNomi[$aid] ?? 'Anagrafica #' . $aid], $c['anagrafiche_escluse'] ?? []);
            // Decisione 22: chi ha preso i giorni scoperti, con il nome.
            if (isset($c['ripiego']['righe'])) {
                $c['ripiego']['righe'] = array_map(fn (array $r) => $r + ['anagrafica_id' => $righe->get($r['riga_id'])?->anagrafica_id, 'anagrafica_nome' => $righe->get($r['riga_id'])?->nome], $c['ripiego']['righe']);
            }

            return $c;
        }, $cambiamenti);
    }
}
