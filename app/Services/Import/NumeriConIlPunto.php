<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Import;

use App\Helpers\MoneyHelper;

/**
 * I numeri scritti come «1.000»: cifre a gruppi di tre separati dal punto, senza decimali.
 *
 * Possono voler dire mille (il punto delle migliaia, come scrive Excel in italiano) o uno (il punto dei decimali, «1.000» millesimi
 * scritti con tre decimali). Arrivano così dal CSV (`MigliaiaComeTesto`). Negli **importi** sono sempre migliaia: un importo in euro non
 * ha tre decimali. Nei **millesimi** sono migliaia se il file scrive i decimali con la virgola; altrimenti non si sa, e lo decide chi ha
 * scritto il file.
 */
final class NumeriConIlPunto
{
    private const MIGLIAIA = '/^[+-]?\d{1,3}(\.\d{3})+$/';

    public static function soloMigliaia(string $valore): bool
    {
        return preg_match(self::MIGLIAIA, trim($valore)) === 1;
    }

    /**
     * La cella è testo nella forma «1.000». Un numero vero (una cella di Excel) non lo è mai: 1.234 letto da un `.xls` è un euro e ventitré
     * centesimi e mezzo, non milleduecentotrentaquattro.
     */
    public static function testoDelleMigliaia(mixed $cella): bool
    {
        return is_string($cella) && self::soloMigliaia($cella);
    }

    /** L'importo in centesimi, con il segno del file: il testo «1.000» è mille euro; ogni altra forma come la legge `MoneyHelper::toCents()`. */
    public static function centesimi(mixed $cella): int
    {
        $grezzo = trim((string) ($cella ?? ''));

        return MoneyHelper::toCents(self::testoDelleMigliaia($cella) ? str_replace('.', '', $grezzo) : $grezzo);
    }

    /**
     * Nei millesimi «1.000» è mille solo se il file scrive i decimali con la virgola e nessuno con il punto. Senza nessuna virgola, o con
     * virgole e punti decimali insieme, non si capisce.
     *
     * @param  iterable<mixed>  $valori  le celle dei millesimi del file
     */
    public static function milleNeiMillesimi(iterable $valori): bool
    {
        $virgola = false;
        $punto = false;

        foreach ($valori as $v) {
            if (is_float($v) && floor($v) !== $v) {
                $punto = true;
            } elseif (is_string($v)) {
                $v = trim($v);
                $virgola = $virgola || preg_match('/^[+-]?[\d.]*\d,\d+$/', $v) === 1;
                $punto = $punto || (preg_match('/^[+-]?\d*\.\d+$/', $v) === 1 && ! self::soloMigliaia($v));
            }
        }

        return $virgola && ! $punto;
    }
}
