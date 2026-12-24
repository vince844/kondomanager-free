<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Le tre percentuali di una voce del piano dei conti (proprietario, inquilino, usufruttuario) come arrivano dalle finestre «Nuova voce», «Modifica voce» e
 * «Associa tabella»: scritte a mano, anche con la virgola e con due decimali, e insieme fanno 100.
 */
final class PercentualiDeiSoggetti
{
    public const CAMPI = ['percentuale_proprietario', 'percentuale_inquilino', 'percentuale_usufruttuario'];

    /** Le regole di ognuna: al più due decimali, quanti ne tiene la colonna (33,333 tre volte farebbe 100 qui e 99,99 nel database). */
    public const REGOLE = 'numeric|min:0|max:100|decimal:0,2';

    /** @return array<string, string>  la frase di chi ne scrive tre */
    public static function messaggi(): array
    {
        return array_fill_keys(array_map(fn (string $campo) => "{$campo}.decimal", self::CAMPI), 'Scrivi la percentuale con al più due decimali, per esempio 33,33');
    }

    /** «33,33» diventa «33.33», prima delle regole e della somma. */
    public static function conIlPunto(Request $richiesta, string ...$altriCampi): void
    {
        foreach ([...self::CAMPI, ...$altriCampi] as $campo) {
            if ($richiesta->has($campo)) {
                $richiesta->merge([$campo => DecimaleItaliano::conIlPunto($richiesta->input($campo))]);
            }
        }
    }

    /**
     * La somma, a due decimali (33,33 + 33,33 + 33,34 è 100, e in virgola mobile non sempre). `null` se una non è un numero: la rifiuta la sua regola, e
     * sommarla sarebbe un errore del programma.
     *
     * @param  iterable<mixed>  $percentuali
     */
    public static function somma(iterable $percentuali): ?float
    {
        $somma = 0.0;
        foreach ($percentuali as $percentuale) {
            if ($percentuale === null || $percentuale === '') {
                continue;
            }
            if (! is_numeric($percentuale)) {
                return null;
            }
            $somma += (float) $percentuale;
        }

        return round($somma, 2);
    }
}
