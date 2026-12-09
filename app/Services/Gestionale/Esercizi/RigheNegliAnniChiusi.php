<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Models\Esercizio;
use Illuminate\Support\Facades\DB;

/**
 * Le cascate delle chiavi esterne (1.13.0-beta.2, tappa 2, B6; scettico del progetto, M6 e K84). Eliminare il genitore di una chiave che cancella o mette
 * a null righe di `righe_scritture` o di `saldi` cambia quelle righe senza passare dalla guardia dei modelli: una voce eliminata toglie la voce alle righe del
 * giornale, un fornitore eliminato toglie il fornitore al suo debito iniziale (e la riga diventa il saldo di un condòmino). Se una di quelle righe sta in un
 * esercizio approvato o bloccato, l'eliminazione si rifiuta con la frase. L'elenco delle chiavi, con la guardia di ognuna, è in
 * `tests/Support/Gestionale/chiavi_verso_il_giornale.php`.
 */
final class RigheNegliAnniChiusi
{
    /** Il primo esercizio approvato o bloccato (per data) con una riga di `$tabella` che ha `$colonna` = `$id`; null se nessuno. */
    public static function primoEsercizio(string $tabella, string $colonna, int $id): ?Esercizio
    {
        $esercizi = match ($tabella) {
            'righe_scritture' => DB::table('righe_scritture as r')->join('scritture_contabili as s', 's.id', '=', 'r.scrittura_id')
                ->where('r.' . $colonna, $id)->select('s.esercizio_id'),
            'saldi', 'scritture_contabili' => DB::table($tabella)->where($colonna, $id)->select('esercizio_id'),
        };

        return Esercizio::query()->whereIn('id', $esercizi)->whereNotIn('stato', Esercizio::SCRIVIBILI)->orderBy('data_inizio')->first();
    }

    /**
     * La frase del rifiuto, o null se si elimina. Caso: «La voce «Pulizie» ha righe nel giornale dell'esercizio «Esercizio 2026», bloccato, che non
     * cambia più: eliminata, quelle righe resterebbero senza la voce. Lasciala nel piano dei conti.»
     *
     * @param  string  $chi  «La voce «Pulizie»»
     * @param  string  $che  «righe nel giornale»
     * @param  string  $dopo  «eliminata, quelle righe resterebbero senza la voce. Lasciala nel piano dei conti.»
     */
    public static function rifiuto(string $tabella, string $colonna, int $id, string $chi, string $che, string $dopo): ?string
    {
        $esercizio = self::primoEsercizio($tabella, $colonna, $id);

        return $esercizio === null ? null : $chi . ' ha ' . $che . ' dell\'esercizio ' . $esercizio->nomeEStato() . ', che non cambia più: ' . $dopo;
    }
}
