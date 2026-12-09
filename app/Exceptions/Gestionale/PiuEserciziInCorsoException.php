<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Gestionale;

use App\Models\Esercizio;
use Illuminate\Support\Collection;

/**
 * Il condominio ha più di un esercizio in corso (scettico della tappa 1, B3): la data non sa in quale andare. La migrazione dei quattro momenti lo impedisce
 * (decisione 1093), ma l'importatore crea ancora esercizi in corso (tappa 4). Prima della 1.13.0-beta.2 il programma sceglieva in silenzio il più recente;
 * ora lo dice, con i nomi.
 */
final class PiuEserciziInCorsoException extends RifiutoDellEsercizioDellaData
{
    public const CODICE = 'esercizi_in_corso_piu_di_uno';

    /** @param Collection<int, Esercizio> $inCorso */
    public function __construct(public readonly Collection $inCorso)
    {
        $nomi = $inCorso->map(fn (Esercizio $e) => '«' . $e->nome . '»')->implode(', ');
        parent::__construct("Il condominio ha più di un esercizio in corso ({$nomi}): non si sa in quale registrare. In corso ne resta uno solo, il più recente.");
    }

    public function codice(): string
    {
        return self::CODICE;
    }
}
