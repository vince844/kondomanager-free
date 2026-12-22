<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Console\Commands;

use App\Services\Gestionale\GiaVersatoInCassa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Il già versato dichiarato «ancora in cassa» che non corrisponde a ciò che è entrato nella sua cassa, in tutti i condomini o in uno.
 *
 * Due difetti di prima lasciano una cassa sbagliata:
 * - Coda 754 (9), fino alla 1.12.0: le righe salvate «registrata in cassa» senza l'accredito, perché mancava il conto di sistema «Fondo Passate Gestioni».
 *   Alla cassa manca tutto il già versato;
 * - Coda 1234, fino alla 1.13.0-beta.5: gli importi corretti dopo il primo salvataggio, o azzerati e riscritti, non muovevano la cassa o la accreditavano
 *   due volte, e il già versato del secondo esercizio non entrava. La cassa ha di più o di meno.
 *
 * Le cifre sono quelle della pagina «Già versato» (`GiaVersatoInCassa`). Dove il nome della voce non basta a riconoscere l'accredito di prima (una voce che
 * ha cambiato nome, due voci con lo stesso nome) la riga dice «da guardare», e si controlla sul mastrino della cassa.
 *
 * **Solo lettura, sempre**: elenca e non scrive niente; come sistemare lo dice la frase in fondo, e lo decide l'amministratore.
 */
class VerificaGiaVersatoInCassaCommand extends Command
{
    protected $signature = 'kondomanager:verifica-gia-versato-in-cassa
                            {--condominio= : ID del condominio (omesso = tutti)}';

    protected $description = 'Elenca il già versato «ancora in cassa» che non corrisponde a ciò che è entrato nella cassa (sola lettura, non modifica nulla).';

    public function handle(): int
    {
        $this->info('Già versato «ancora in cassa» e ciò che è entrato nella cassa — sola lettura, niente viene modificato.');

        $condomini = DB::table('condomini')->when($this->option('condominio'), fn ($q, $id) => $q->where('id', $id))->orderBy('id')->pluck('nome', 'id');
        $casse = DB::table('casse')->pluck('nome', 'id');
        $voci = DB::table('conti')->pluck('nome', 'id');
        $euro = fn (int $c) => number_format($c / 100, 2, ',', '.');

        $righe = [];
        foreach ($condomini as $id => $nome) {
            foreach (GiaVersatoInCassa::delCondominio((int) $id) as $voce => $perCassa) {
                foreach ($perCassa as $cassa => $c) {
                    $diPiu = $c['accreditato'] - $c['dichiarato'];
                    if ($c['certo'] && $diPiu === 0) {
                        continue;
                    }
                    $righe[] = ["#{$id} " . $nome, $voci[$voce] ?? '', $casse[$cassa] ?? 'cassa eliminata', $euro($c['dichiarato']), $c['certo'] ? $euro($c['accreditato']) : '—',
                        ! $c['certo'] ? 'da guardare' : $euro(abs($diPiu)) . ($diPiu > 0 ? ' in più' : ' in meno')];
                }
            }
        }

        $this->line('');
        if ($righe === []) {
            $this->info('Nessun già versato «ancora in cassa» diverso da ciò che è entrato nella cassa.');

            return self::SUCCESS;
        }

        $this->table(['Condominio', 'Voce', 'Cassa', 'Già versato (€)', 'Entrato in cassa (€)', 'La cassa ha (€)'], $righe);
        $this->warn(count($righe) . (count($righe) === 1 ? ' voce' : ' voci') . '. Niente è stato modificato. Per sistemarle: nella pagina «Già versato» della voce un avviso dice quanto c\'è in più o in meno, '
            . 'e «Salva» scrive la differenza sulla cassa. Se alla cassa manca tutto, prima chi gestisce l\'installazione controlla che ci sia il conto di sistema «Fondo Passate Gestioni» (2301). '
            . 'Le righe «da guardare» sono voci che hanno cambiato nome, o che hanno il nome di un\'altra, di oggi o di prima: si controllano sul mastrino della cassa.');

        return self::SUCCESS;
    }
}
