<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Riparto;

use App\Enums\NaturaGestione;
use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Support\PeriodoCompetenza;

/**
 * La competenza **di base** con cui un piano rate va ripartito: il punto d'ingresso della cascata D3
 * (decisioni 11, 12, 19 e 20 del progetto `docs/subentro_e_competenza_temporale.md`), scritto una
 * volta sola e usato da chi genera (`GeneratePianoRateAction`) e da chi stampa in anteprima
 * (`DettaglioRiparto`): due copie della stessa aritmetica sono il difetto che il progetto vieta.
 *
 * - **La natura la decide la gestione** (`gestioni.tipo`, decisione 11), non `piani_rate.tipo`, che
 *   dice solo da dove arrivano i numeri (capitoli o fatture). Se i due non concordano si va avanti con
 *   la natura e lo si dichiara (`divergenzaTipoPiano`).
 * - **Ordinaria**: periodo della gestione se chiusa, altrimenti dell'esercizio. I tratti per capitolo
 *   (`competenze_capitolo`) li applica il motore conto per conto, e nel piano da fatture la competenza
 *   dichiarata sulla singola fattura la applica il motore fattura per fattura (decisione 26, 1.11.0-beta.35):
 *   qui c'è la base su cui ripiega.
 *   Il periodo della gestione conta **solo per la parte che cade nell'esercizio del piano**: il prodotto
 *   riusa la stessa gestione ordinaria su più esercizi senza spostarne le date (`CondominioService::
 *   createDefaultGestione`, importatore), e un piano 2026 su una gestione datata 2025 non deve ereditare
 *   il 2025 — escluderebbe l'acquirente di marzo (verifica indipendente S4, critico). Intersezione vuota
 *   o date mancanti → periodo dell'esercizio.
 * - **Straordinaria**: la data della delibera come periodo di un giorno (D2); per i lavori urgenti il giorno dei lavori scritto nel piano
 *   (Coda 688, {@see GiornoDellUrgenza}), come competenza dichiarata di un giorno, sulle due schede. Senza, l'esito dice
 *   `richiedeDelibera` e chi genera **si ferma** (decisione 12); la competenza dichiarata sulla singola
 *   fattura la applica il motore, fattura per fattura, e la fattura che non la dice prende il giorno dei lavori di qui.
 *
 * L'esercizio di riferimento è quello passato dal chiamante (i controller lo hanno dall'indirizzo);
 * senza, fra quelli della gestione, quello il cui periodo contiene la data di creazione del piano — un
 * piano nasce dentro il suo esercizio — poi il più recente fra gli attivi, poi il più recente. Una
 * gestione senza esercizio dà `null`: il calcolo resta atemporale, come nella beta.30, e nessuna riga
 * porta un periodo.
 */
class CompetenzaDelPiano
{
    /**
     * Le eccezioni temporanee di `comeSeFosseIn`, per id di piano: ogni valore è una lista di un esercizio solo (un esercizio non ancora
     * salvato ha l'`id` nullo). Vuota fuori dalle funzioni che la riempiono.
     *
     * @var array<int, array{0: Esercizio}>
     */
    private static array $comeSeFosse = [];

    public function __construct(private readonly RisolutoreCompetenza $risolutore = new RisolutoreCompetenza())
    {
    }

    /**
     * Esegue `$fai` leggendo il piano come se fosse dell'esercizio dato, senza salvare niente (decisione 1126: il ricalcolo in prova dei piani che
     * passano al nuovo esercizio). Vale solo dentro la funzione, per quel piano: `esercizioDelPiano` la guarda per prima, e con lei il già versato e le
     * voci impegnate dagli altri piani dello stesso esercizio (`CalcoloQuoteService`). Con un esercizio non salvato (`id` nullo) il piano non ha un
     * esercizio suo: conta solo il già versato «di tutti i piani». Alla fine, anche se la funzione lancia, il piano torna al suo esercizio.
     *
     * @template T
     * @param  callable(): T  $fai
     * @return T
     */
    public static function comeSeFosseIn(PianoRate $piano, Esercizio $esercizio, callable $fai): mixed
    {
        $id = (int) $piano->id;
        $prima = self::$comeSeFosse[$id] ?? null;
        self::$comeSeFosse[$id] = [$esercizio];
        try {
            return $fai();
        } finally {
            if ($prima === null) {
                unset(self::$comeSeFosse[$id]);
            } else {
                self::$comeSeFosse[$id] = $prima;
            }
        }
    }

    public function perPiano(PianoRate $pianoRate, ?Esercizio $esercizio = null): ?EsitoCompetenza
    {
        $gestione = $pianoRate->gestione;
        if ($gestione === null) {
            return null;
        }

        $natura = NaturaGestione::daStringa($gestione->tipo);
        $divergenza = ($natura === NaturaGestione::Straordinaria) !== ($pianoRate->tipo === 'straordinario');

        if ($natura === NaturaGestione::Straordinaria) {
            // Coda 688: i lavori urgenti non hanno una delibera, hanno il giorno dei lavori scritto nel piano (sulle voci e sulle fatture). Vale come
            // competenza dichiarata di un giorno, al posto della delibera: chi era titolare quel giorno paga tutto, e la cascata non cambia (decisione 12).
            // Sulle fatture è la base: la fattura con il suo periodo tiene il suo (`CalcoloQuoteService::calcolaDaFattureStraordinarie`).
            $giorno = $pianoRate->data_delibera_assemblea === null ? GiornoDellUrgenza::delPiano($pianoRate) : null;
            if ($giorno !== null) {
                return $this->risolutore->perStraordinaria($giorno, $giorno, null, $divergenza);
            }

            return $this->risolutore->perStraordinaria(null, null, $pianoRate->data_delibera_assemblea, $divergenza);
        }

        $esercizio ??= $this->esercizioDelPiano($pianoRate);
        $periodoEsercizio = $esercizio ? PeriodoCompetenza::daEsercizio($esercizio) : null;
        if ($periodoEsercizio === null) {
            return null;
        }
        $periodoGestione = PeriodoCompetenza::daGestione($gestione)?->intersezione($periodoEsercizio);

        return $this->risolutore->perOrdinaria(null, $periodoGestione, $periodoEsercizio, null, $divergenza);
    }

    /**
     * La competenza del piano per il passaggio (Coda 983, decisione 1189): come `perPiano`, ma il piano di un'ordinaria a cavallo di due esercizi (una
     * stagione, `StagioneDelPiano`) conta il periodo intero della gestione, non solo i giorni dentro l'esercizio. Solo il passaggio la chiede: chi genera,
     * chi stampa e il consuntivo restano su `perPiano`.
     */
    public function perPassaggio(PianoRate $pianoRate, ?Esercizio $esercizio = null): ?EsitoCompetenza
    {
        $esercizio ??= $this->esercizioDelPiano($pianoRate);
        $stagione = StagioneDelPiano::di($pianoRate, $esercizio);
        if ($stagione === null) {
            return $this->perPiano($pianoRate, $esercizio);
        }
        $divergenza = $pianoRate->tipo === 'straordinario';

        return $this->risolutore->perOrdinaria(null, $stagione['stagione'], PeriodoCompetenza::daEsercizio($esercizio), null, $divergenza);
    }

    /**
     * L'esercizio del piano, senza l'indirizzo: **quello con cui è stato generato** (`piani_rate.esercizio_id`,
     * migrazione 9, scritto da `GeneratePianoRateAction`); per i piani vecchi senza colonna, la deduzione —
     * quello della gestione che contiene la data di creazione del piano, altrimenti il più recente fra gli
     * attivi (pivot `esercizio_gestione.attiva`), altrimenti il più recente. «Il primo» era sbagliato per
     * le gestioni riusate su più esercizi. `esercizioDedotto()` dice se si è dovuto dedurre.
     */
    public function esercizioDelPiano(PianoRate $pianoRate): ?Esercizio
    {
        if (isset(self::$comeSeFosse[(int) $pianoRate->id])) {
            return self::$comeSeFosse[(int) $pianoRate->id][0];
        }
        if ($pianoRate->esercizio_id !== null) {
            $persistito = Esercizio::find($pianoRate->esercizio_id);
            if ($persistito !== null) {
                return $persistito;
            }
        }
        $gestione = $pianoRate->gestione;
        if ($gestione === null) {
            return null;
        }
        $esercizi = $gestione->esercizi()->orderByDesc('esercizi.data_inizio')->get();
        if ($esercizi->isEmpty()) {
            return null;
        }
        $creato = $pianoRate->created_at?->toDateString();
        if ($creato !== null) {
            $contiene = $esercizi->first(fn (Esercizio $e) => $e->data_inizio && $e->data_fine
                && $creato >= substr((string) $e->data_inizio, 0, 10) && $creato <= substr((string) $e->data_fine, 0, 10));
            if ($contiene) {
                return $contiene;
            }
        }

        return $esercizi->first(fn (Esercizio $e) => (bool) $e->pivot->attiva) ?? $esercizi->first();
    }

    /** Vero se il piano non ricorda il suo esercizio e la competenza è stata dedotta (piani generati prima della migrazione 9). */
    public function esercizioDedotto(PianoRate $pianoRate): bool
    {
        if (isset(self::$comeSeFosse[(int) $pianoRate->id])) {
            return false;
        }
        return $pianoRate->esercizio_id === null || Esercizio::find($pianoRate->esercizio_id) === null;
    }
}
