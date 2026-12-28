<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestione;
use App\Services\Gestionale\SpesaPerVoceService;
use App\Services\Riparto\CompetenzaDelPiano;
use App\Services\Riparto\StagioneDelPiano;

/**
 * Di quali piani si conta il chiesto quando si guarda una voce in un esercizio. Una regola sola per il selettore delle voci, la creazione del piano (anche
 * lasciando vuoto), la sua pagina, «Sincronizza e ricalcola», il tetto sulle voci e la dashboard:
 *
 * - l'ordinaria conta i piani del suo esercizio (Coda 438): il preventivo è dell'anno, e il piano dell'anno prima non copre la voce nel nuovo;
 * - l'ordinaria a cavallo di due esercizi, come il riscaldamento, conta i piani di tutti gli esercizi della stagione (Code 987 e 1366): il preventivo è della
 *   stagione, e la voce già a rate nel piano dell'anno in cui comincia non si chiede di nuovo nell'anno dopo;
 * - la straordinaria conta i piani di tutti gli anni (decisione 1147): il suo preventivo è quello dei lavori, e quando continua nel nuovo esercizio la voce
 *   già a rate nel piano dell'anno prima resta coperta.
 */
final class CoperturaPerEsercizio
{
    /**
     * Gli id degli esercizi di cui si contano i piani, o null per contarli tutti. Della stagione solo i suoi: il riscaldamento usato di nuovo per la stagione
     * dopo, con le date spostate, ha anche il piano della stagione finita, che non copre questa.
     *
     * @return list<int>|null
     */
    public static function eserciziDeiPiani(Gestione $gestione, Esercizio $esercizio): ?array
    {
        return $gestione->tipo === 'straordinaria' ? null : array_map(fn (Esercizio $e) => (int) $e->id, self::eserciziDelloSpeso($gestione, $esercizio));
    }

    /** Se il piano è di uno degli esercizi dati (`eserciziDeiPiani`). @param list<int>|null $esercizi */
    public static function conta(PianoRate $piano, ?array $esercizi): bool
    {
        return $esercizi === null || in_array((int) (app(CompetenzaDelPiano::class)->esercizioDelPiano($piano)?->id ?? 0), $esercizi, true);
    }

    /**
     * Gli esercizi di cui si somma lo speso da confrontare con quel chiesto: tutti quelli della stagione, altrimenti quello guardato.
     *
     * @return list<Esercizio>
     */
    public static function eserciziDelloSpeso(Gestione $gestione, Esercizio $esercizio): array
    {
        return StagioneDelPiano::dellaGestione($gestione, $esercizio) === null ? [$esercizio] : StagioneDelPiano::riconosci($gestione, $esercizio)['esercizi'];
    }

    /**
     * Lo speso per voce in quegli esercizi (`SpesaPerVoceService::perEsercizio`); con `$soloSpese` senza gli incassi da terzi (`perTipo`).
     *
     * @param  list<int>|null  $voci
     * @return array<int, int>
     */
    public static function speso(Gestione $gestione, Esercizio $esercizio, ?array $voci = null, bool $soloSpese = false): array
    {
        return self::spesoNegli(self::eserciziDelloSpeso($gestione, $esercizio), $voci, $soloSpese);
    }

    /**
     * Lo speso che alza il tetto di una voce (`TettoSulleVoci`): come sopra, e per la straordinaria quello di tutti i suoi esercizi, come i piani che il tetto
     * conta. Una fattura del 2026 oltre il preventivo dei lavori alza il tetto anche per il piano del 2027.
     *
     * @param  list<int>|null  $voci
     * @return array<int, int>
     */
    public static function spesoDelTetto(Gestione $gestione, Esercizio $esercizio, ?array $voci = null): array
    {
        if ($gestione->tipo !== 'straordinaria') {
            return self::speso($gestione, $esercizio, $voci);
        }

        return self::spesoNegli([$esercizio, ...$gestione->esercizi()->get()->reject(fn (Esercizio $e) => (int) $e->id === (int) $esercizio->id)->all()], $voci, false);
    }

    /**
     * @param  list<Esercizio>  $esercizi
     * @param  list<int>|null  $voci
     * @return array<int, int>
     */
    private static function spesoNegli(array $esercizi, ?array $voci, bool $soloSpese): array
    {
        $servizio = app(SpesaPerVoceService::class);
        $totale = [];
        foreach ($esercizi as $esercizio) {
            $mappa = $servizio->perEsercizio($esercizio, $voci);
            foreach ($soloSpese ? $servizio->perTipo($mappa, $esercizio)['spese'] : $mappa as $voce => $importo) {
                $totale[(int) $voce] = ($totale[(int) $voce] ?? 0) + (int) $importo;
            }
        }

        return $totale;
    }
}
