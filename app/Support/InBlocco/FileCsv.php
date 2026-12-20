<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\InBlocco;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Il CSV di «Esporta CSV» negli elenchi dello studio (decisioni 943 e 946), come quello delle anagrafiche: BOM, `;`, e una
 * cella che comincia con `=`, `+`, `-`, `@`, tabulazione o a capo prende un apostrofo davanti, così un foglio di calcolo
 * non la legge come una formula.
 */
final class FileCsv
{
    /**
     * @param  list<list<string|int|float|null>>  $righe  la prima è l'intestazione
     */
    public static function risposta(string $nomeFile, array $righe): StreamedResponse
    {
        return response()->streamDownload(function () use ($righe) {
            $uscita = fopen('php://output', 'w');
            fwrite($uscita, "\xEF\xBB\xBF");
            foreach ($righe as $riga) {
                fputcsv($uscita, array_map(fn ($v) => self::cellaSicura((string) ($v ?? '')), $riga), ';', '"', '');
            }
            fclose($uscita);
        }, $nomeFile, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function cellaSicura(string $valore): string
    {
        return preg_match('/^[=+\-@\t\r\n]/', $valore) === 1 ? "'" . $valore : $valore;
    }
}
