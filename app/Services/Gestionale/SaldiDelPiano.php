<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Helpers\MoneyHelper;
use App\Models\Esercizio;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use App\Models\Gestionale\PianoRate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Quali saldi liberi prende un piano (decisione 1106, la «X» della Coda 332). Il piano prende i saldi liberi del suo esercizio e quelli degli esercizi
 * che l'amministratore ha spuntato nella creazione («€ 100,00 di saldi del 2026: includili»); i saldi già suoi li tiene sempre. Uno spuntato entra con
 * il suo esercizio (la riga del Wallet non si sposta, e la quota dice da quale esercizio viene); uno non spuntato resta libero.
 *
 * La scelta vive nel piano, in `saldi_config`, come una voce sua (`esercizi_dei_saldi`) accanto ai riparti a mano dei saldi: un piano creato senza
 * «genera subito» la ritrova quando le rate si generano, e ogni ricalcolo rifà la stessa scelta. Un piano senza la voce (quelli di prima della
 * 1.13.0-beta.2, o una creazione che non la manda) prende i saldi liberi di ogni esercizio, come prima: è la scelta che la pagina propone, già spuntata.
 * La leggono la generazione (`GenerateSaldiAction`) e il cancello del defunto con la sua fermata (`DefuntoNelPiano::righeCheEntrano`, `righeLegate`).
 */
final class SaldiDelPiano
{
    public const CHIAVE = 'esercizi_dei_saldi';

    /** Gli esercizi spuntati nella creazione, o null se il piano non ha la scelta. */
    public static function eserciziScelti(PianoRate $piano): ?array
    {
        foreach ((array) ($piano->saldi_config ?? []) as $conf) {
            if (is_array($conf) && array_key_exists(self::CHIAVE, $conf)) {
                return array_values(array_unique(array_map('intval', (array) $conf[self::CHIAVE])));
            }
        }

        return null;
    }

    /** Gli esercizi da cui il piano prende i saldi liberi: il suo più gli spuntati; null = tutti (piano senza scelta o senza esercizio). */
    public static function eserciziDelPiano(PianoRate $piano): ?array
    {
        $scelti = self::eserciziScelti($piano);
        if ($scelti === null || $piano->esercizio_id === null) {
            return null;
        }

        return array_values(array_unique(array_merge([(int) $piano->esercizio_id], $scelti)));
    }

    /** I saldi che il piano prende: liberi negli esercizi del piano, o già suoi. */
    public static function filtra(Builder $q, PianoRate $piano): Builder
    {
        $esercizi = self::eserciziDelPiano($piano);

        return $q->where(fn ($q) => $q
            ->where(fn ($q) => $q->where('is_applicato', false)->when($esercizi !== null, fn ($q) => $q->whereIn('esercizio_id', $esercizi ?: [0])))
            ->orWhere('piano_rate_id', $piano->id));
    }

    /**
     * La voce di `saldi_config` con la scelta della creazione: gli esercizi spuntati, senza quello del piano.
     *
     * @param  list<int>  $esercizi
     */
    public static function voce(array $esercizi, int $esercizioDelPiano): array
    {
        return [self::CHIAVE => array_values(array_diff(array_unique(array_map('intval', $esercizi)), [$esercizioDelPiano]))];
    }

    /**
     * I saldi liberi della gestione in esercizi diversi da quello del piano, per esercizio in ordine di data: la riga «includili» della creazione.
     * Senza i debiti verso i fornitori, come la generazione. Caso: la coppia Ugo → Elsa del 01/07/2026 nel piano 2027 dà una riga del 2026 con
     * € 100,00 a debito, € 100,00 a credito e due saldi.
     *
     * @return list<array{esercizio_id: int, nome: string, stato: string, debito: int, credito: int, righe: int, frase: string}>
     */
    public static function liberiDiAltriEsercizi(int $gestioneId, int $esercizioDelPiano): array
    {
        $righe = DB::table('saldi')->where('gestione_id', $gestioneId)->where('esercizio_id', '!=', $esercizioDelPiano)
            ->where('is_applicato', false)->whereNull('fornitore_id')->where('saldo_iniziale', '!=', 0)
            ->selectRaw('esercizio_id, SUM(CASE WHEN saldo_iniziale > 0 THEN saldo_iniziale ELSE 0 END) as debito, '
                . 'SUM(CASE WHEN saldo_iniziale < 0 THEN -saldo_iniziale ELSE 0 END) as credito, COUNT(*) as righe')
            ->groupBy('esercizio_id')->get()->keyBy('esercizio_id');
        if ($righe->isEmpty()) {
            return [];
        }

        return Esercizio::whereIn('id', $righe->keys()->all())->orderBy('data_inizio')->get()
            ->map(function (Esercizio $e) use ($righe) {
                $r = $righe[$e->id];
                [$debito, $credito] = [(int) $r->debito, (int) $r->credito];
                $cifre = implode(' e ', array_filter([
                    $debito > 0 ? MoneyHelper::format($debito) . ' a debito' : null,
                    $credito > 0 ? MoneyHelper::format($credito) . ' a credito' : null,
                ]));

                return ['esercizio_id' => (int) $e->id, 'nome' => (string) $e->nome, 'stato' => (string) $e->stato, 'debito' => $debito, 'credito' => $credito,
                    'righe' => (int) $r->righe,
                    // Il nome come nelle altre frasi (`AperturaDellEsercizio::nominato`): «dell'«Esercizio 2026»», «dell'esercizio «2026»».
                    'frase' => $cifre . ' di saldi ' . AperturaDellEsercizio::nominato((string) $e->nome, 'del') . ', ' . Esercizio::statoInParole($e->stato) . ': includili nel piano'];
            })->values()->all();
    }
}
