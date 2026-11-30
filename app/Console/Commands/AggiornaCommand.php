<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Console\Commands;

use App\Services\System\SystemFinalizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Terminal;

/**
 * Allinea un database già installato al codice in esecuzione: quello che la pagina di
 * aggiornamento fa dopo aver deployato uno zip, per chi il codice lo cambia in un altro modo —
 * un'immagine Docker nuova, un `git pull`. Sono i passi di `SystemFinalizer` che toccano il
 * database: migrazioni, permessi e mappa dei ruoli, elenco dei comuni, classificazione ATECO,
 * versione registrata. Non le cache né il collegamento di storage: chi chiama (l'entrypoint
 * dell'immagine) le fa da sé, nell'ordine giusto per il suo ambiente.
 *
 * Perché non basta `migrate`: permessi, comuni e ATECO vivono nel codice e arrivano a database
 * solo con i loro seeder mirati — e `db:seed` intero non si rilancia mai su un'installazione
 * esistente (farebbe risorgere le categorie cancellate). Un'immagine nuova che aggiunge un
 * permesso, senza questo passo, lo lascerebbe nel codice: è il guasto silenzioso della beta.55,
 * che la revisione della beta.32 ha visto ripresentarsi nel container.
 *
 * I passi non sono elencati qui: sono `SystemFinalizer::passiDatabase()`, lo stesso elenco che
 * percorre `finalize()`. Dalla 1.11.0-beta.33, dopo che la rilettura del flusso ha trovato le due
 * vie con due elenchi diversi.
 *
 * Idempotente: su un database già allineato non cambia niente. Su un database vuoto si ferma:
 * quello è lavoro per `kondomanager:installa`.
 *
 * Un passo che non riesce senza fermare l'aggiornamento (permessi, comuni, ATECO) si scrive «SALTATO», con la frase di che cosa
 * manca e come rilanciarlo; il comando esce comunque con 0.
 */
class AggiornaCommand extends Command
{
    protected $signature = 'kondomanager:aggiorna';

    protected $description = 'Allinea il database al codice in esecuzione (migrazioni, permessi, comuni, ATECO, versione); non fa nulla se è già allineato';

    private const ETICHETTE = [
        'migrazioni' => 'Migrazioni',
        'ruoli_e_permessi' => 'Ruoli e permessi',
        'comuni' => 'Elenco dei comuni',
        'ateco' => 'Classificazione ATECO',
        'versione' => 'Versione registrata',
    ];

    public function handle(SystemFinalizer $finalizer): int
    {
        if (! Schema::hasTable('migrations') || ! Schema::hasTable('users')) {
            $this->components->error('Il database non è installato: prima `php artisan kondomanager:installa`.');

            return self::FAILURE;
        }

        // L'elenco è del finalizer, non di questo comando: le due vie d'aggiornamento percorrono
        // gli stessi passi per costruzione (vedi SystemFinalizer::passiDatabase()).
        $migrazioniDiPrima = $finalizer->migrazioniNelRegistro();
        $saltati = [];

        foreach ($finalizer->passiDatabase() as $nome => $passo) {
            if (! $this->eseguiPasso(self::ETICHETTE[$nome] ?? $nome, $passo)) {
                $saltati[] = $nome;
            }
        }

        $finalizer->ricordaPassiSaltati($saltati, $finalizer->migrazioniApplicate($migrazioniDiPrima));
        $this->spiegaPassiSaltati($saltati);

        // Un passo saltato non è un fallimento: l'entrypoint dell'immagine gira con `set -e`, e un'uscita diversa da zero
        // fermerebbe l'avvio di un'installazione che funziona.
        return self::SUCCESS;
    }

    /** Come `components->task`, con «SALTATO» al posto di «DONE» per un passo che restituisce `false`. */
    private function eseguiPasso(string $etichetta, callable $passo): bool
    {
        $this->output->write("  {$etichetta} ", false);
        $inizio = microtime(true);

        try {
            $riuscito = $passo() !== false;
        } catch (\Throwable $e) {
            $this->chiudiRiga($etichetta, $inizio, '<fg=red;options=bold>FAIL</>');

            throw $e;
        }

        $this->chiudiRiga($etichetta, $inizio, $riuscito ? '<fg=green;options=bold>DONE</>' : '<fg=yellow;options=bold>SALTATO</>');

        return $riuscito;
    }

    private function chiudiRiga(string $etichetta, float $inizio, string $esito): void
    {
        $tempo = ' '.number_format((microtime(true) - $inizio) * 1000, 2).'ms';
        $larghezza = min((new Terminal)->getWidth(), 150);
        $punti = max($larghezza - mb_strlen($etichetta) - mb_strlen($tempo) - 12, 2);

        $this->output->writeln('<fg=gray>'.str_repeat('.', $punti).$tempo.'</> '.$esito);
    }

    /** @param  list<string>  $saltati */
    private function spiegaPassiSaltati(array $saltati): void
    {
        if ($saltati === []) {
            return;
        }

        $descritti = SystemFinalizer::descrivi($saltati);
        $nomi = implode(', ', array_column($descritti, 'nome'));
        $quanti = [2 => 'Due', 3 => 'Tre'][count($descritti)] ?? count($descritti);

        $this->newLine();
        $this->warn(count($descritti) === 1 ? "Un passo non è riuscito: {$nomi}." : "{$quanti} passi non sono riusciti: {$nomi}.");
        $this->line('L\'installazione funziona, ma '.implode('; ', array_column($descritti, 'conseguenza')).'.');
        $this->line('Rilancia: php artisan kondomanager:aggiorna (il motivo è nel registro degli errori).');
    }
}
