<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Enums\TipoMovimentoContabile;
use App\Models\Gestionale\ScritturaContabile;

/**
 * Le gestioni che un incasso, una compensazione o il loro storno toccano, con quanto va a ognuna: il registro non dice più una gestione sola quando
 * l'incasso ne paga due.
 *
 * - Per ogni riga, la gestione della sua rata; se non ha una rata, l'intestazione della scrittura: come `StatoPatrimonialeService::perGestione` legge i
 *   crediti verso i condòmini.
 * - Il lato giusto è dove sono andati i soldi: l'**avere** per l'incasso e la compensazione (le righe che chiudono il debito), il **dare** per i loro storni.
 *   Le righe di una voce di spesa o di entrata (`voce_spesa_id`: il versamento di un interesse o di una spesa, che passa da «Accessori da incassare» alla sua
 *   voce) non contano: l'accessorio è già nella riga del suo credito, e contarlo ancora lo metterebbe due volte. La somma è l'importo versato.
 * - Vale anche per i movimenti già registrati: la divisione si legge dalle righe, non da un campo scritto. Con una gestione sola, che è quella dell'intestazione,
 *   il risultato è `null` e il registro dice la gestione di sempre; se invece la gestione delle righe è un'altra (l'intestazione la sceglie il programma, e
 *   conta anche il credito), il risultato è la lista con quella sola gestione: il registro non deve dire quella dell'intestazione.
 *
 * Le relazioni da caricare prima di chiamare {@see di()} sono {@see RELAZIONI}, più `gestione` e `padre` della scrittura (con `ChiDellaScrittura::RELAZIONI`
 * il padre c'è già): una query per riga, in un registro lungo, non è ammessa.
 */
final class GestioniDellaScrittura
{
    /** Le relazioni da caricare, oltre a `gestione` e `padre`. */
    public const RELAZIONI = ['righe.rata.pianoRate.gestione'];

    /** I movimenti che dividono il denaro fra le rate di una persona. */
    private const TIPI = [TipoMovimentoContabile::INCASSO_RATA, TipoMovimentoContabile::STORNO_CREDITO];

    /**
     * Il filtro «Gestione» degli elenchi, in SQL: la scrittura dell'alias dato conta per la gestione se una sua riga a credito (l'avere: la riga di una rata
     * pagata, non quella di una voce) è di una rata di quella gestione, oppure se ha una riga a credito senza rata e l'intestazione è quella gestione. È la stessa
     * lettura di {@see di()}, e nessuna query per riga. Conta il denaro: una gestione coperta solo dal credito non si trova fra le ricevute, ma fra gli avvisi di
     * compensazione, che sono il suo documento; l'elenco degli incassi invece la nomina, perché lì il movimento è uno solo.
     *
     * @param  \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder  $query
     * @param  string  $scrittura  l'alias o il nome della tabella delle scritture nella query
     */
    public static function filtraPerGestione($query, int $gestioneId, string $scrittura = 'scritture_contabili'): void
    {
        $query->whereRaw(
            "(EXISTS (SELECT 1 FROM righe_scritture gr JOIN rate gra ON gra.id = gr.rata_id JOIN piani_rate grp ON grp.id = gra.piano_rate_id"
            . " WHERE gr.scrittura_id = {$scrittura}.id AND gr.tipo_riga = 'avere' AND gr.voce_spesa_id IS NULL AND grp.gestione_id = ?)"
            . " OR ({$scrittura}.gestione_id = ? AND EXISTS (SELECT 1 FROM righe_scritture gs WHERE gs.scrittura_id = {$scrittura}.id AND gs.tipo_riga = 'avere'"
            . " AND gs.voce_spesa_id IS NULL AND gs.rata_id IS NULL)))",
            [$gestioneId, $gestioneId],
        );
    }

    /**
     * Le gestioni delle righe di un lato della scrittura, con quanto va a ognuna, dalla più pagata: per ogni riga la gestione della sua rata, altrimenti
     * l'intestazione; le righe di una voce (`voce_spesa_id`) non contano. Sempre la lista, anche con una gestione sola: la ricevuta dice «Di cui» solo con
     * più d'una, ma la sua cifra la legge da qui.
     *
     * @param  string  $lato  `avere` per l'incasso e la compensazione, `dare` per i loro storni
     * @return list<array{id:int, nome:string, importo:int}>
     */
    public static function elenco(ScritturaContabile $scrittura, string $lato = 'avere'): array
    {
        $perGestione = [];
        foreach ($scrittura->righe as $riga) {
            if ($riga->tipo_riga !== $lato || $riga->voce_spesa_id !== null) {
                continue;
            }

            $gestione = $riga->rata?->pianoRate?->gestione ?? $scrittura->gestione;
            if ($gestione === null) {
                continue;
            }

            $perGestione[(int) $gestione->id] ??= ['id' => (int) $gestione->id, 'nome' => (string) $gestione->nome, 'importo' => 0];
            $perGestione[(int) $gestione->id]['importo'] += (int) $riga->importo;
        }

        uasort($perGestione, fn (array $a, array $b) => [$b['importo'], $a['id']] <=> [$a['importo'], $b['id']]);

        return array_values($perGestione);
    }

    /**
     * L'importo di un incasso, di una compensazione o del loro storno come lo dice l'elenco delle scritture: il denaro versato, non il dare di tutte le righe
     * (Coda 1059, decisione 1315). Un incasso con interessi ha due coppie di righe, banca in dare e credito della rata in avere, poi «Accessori da incassare» in
     * dare e la voce in avere: sommare tutto il dare conta gli interessi due volte (€ 120,00 per un versamento di € 110,00). Si somma il lato dove sono andati i
     * soldi senza le righe di una voce, lo stesso di {@see elenco()}, e il risultato è uguale alla somma delle gestioni. Nel dettaglio i totali di dare e avere
     * restano interi: lì servono alla quadratura.
     *
     * `null` per ogni altra scrittura, e per un incasso senza righe di una voce: lì il dare è già la cifra giusta e non si cambia niente.
     * Le righe sono già caricate (nessuna query).
     */
    public static function importoVersato(ScritturaContabile $scrittura): ?int
    {
        $rettifica = $scrittura->tipo_movimento === TipoMovimentoContabile::RETTIFICA;

        if ($rettifica ? ! in_array($scrittura->padre?->tipo_movimento, self::TIPI, true) : ! in_array($scrittura->tipo_movimento, self::TIPI, true)) {
            return null;
        }

        if (! $scrittura->righe->contains(fn ($riga) => $riga->voce_spesa_id !== null)) {
            return null;
        }

        return (int) $scrittura->righe->where('tipo_riga', $rettifica ? 'dare' : 'avere')->whereNull('voce_spesa_id')->sum('importo');
    }

    /**
     * @return list<array{id:int, nome:string, importo:int}>|null  dalla più pagata alla meno pagata, in centesimi; `null` con la sola gestione dell'intestazione,
     *                                                             o per un movimento che non è un incasso, una compensazione o un loro storno
     */
    public static function di(ScritturaContabile $scrittura): ?array
    {
        $rettifica = $scrittura->tipo_movimento === TipoMovimentoContabile::RETTIFICA;

        if ($rettifica ? ! in_array($scrittura->padre?->tipo_movimento, self::TIPI, true) : ! in_array($scrittura->tipo_movimento, self::TIPI, true)) {
            return null;
        }

        $perGestione = self::elenco($scrittura, $rettifica ? 'dare' : 'avere');

        if ($perGestione === [] || (count($perGestione) === 1 && $perGestione[0]['id'] === (int) $scrittura->gestione_id)) {
            return null;
        }

        return $perGestione;
    }
}
