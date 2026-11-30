<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Console\Commands;

use App\Services\Installer\ChiudiInstallazione;
use App\Services\Installer\CreaAmministratore;
use App\Services\Installer\PreparaDatabase;
use App\Services\Installer\ScriviImpostazioni;
use App\Support\Errori\CausaDellaConnessione;
use App\Support\RilevatoreDelLocale;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * L'installazione senza wizard: quello che il wizard chiede a una persona, qui arriva
 * dall'ambiente (o dalle opzioni). Serve a chi avvia KondoManager in un container — dove il
 * codice è in sola lettura e il `.env` non esiste — e a chi vuole un'installazione ripetibile.
 * Usa gli stessi servizi del wizard (App\Services\Installer): una logica sola.
 *
 * Idempotente per costruzione: su un'installazione già fatta, con il database che risponde, non
 * fa nulla e non fallisce, così l'entrypoint di un container può lanciarlo a ogni avvio. E prima
 * di scrivere qualunque cosa verifica di avere tutto: su un database vuoto senza le credenziali
 * dell'amministratore si ferma con un errore chiaro, senza creare nemmeno una tabella.
 *
 * «Già fatta» lo dice il database. Se la lettura che lo dice non riesce, il comando esce con
 * errore senza scrivere, come quando il database non risponde: «non so» non vale «no», e chi lo
 * lancia a ogni avvio riprova all'avvio dopo. Della cache si toglie solo quella dei permessi: su
 * un database che ha già le tabelle, il resto è dell'installazione che gira.
 *
 * Ordine dei passi, ed è un ordine che conta: migrazioni → ruoli → amministratore → seeder. Il
 * DatabaseSeeder, quando il wizard è spento, crea un amministratore di comodo con password nota
 * se non ne trova uno: creare il nostro PRIMA è ciò che lo tiene fuori.
 */
class InstallaCommand extends Command
{
    protected $signature = 'kondomanager:installa
        {--admin-nome= : nome dell\'amministratore (default INSTALL_ADMIN_NAME)}
        {--admin-email= : email dell\'amministratore (default INSTALL_ADMIN_EMAIL)}
        {--admin-password= : password iniziale, almeno 10 caratteri (default INSTALL_ADMIN_PASSWORD)}
        {--nome= : nome dell\'applicazione (default APP_NAME)}
        {--lingua= : lingua dell\'interfaccia, fra quelle disponibili (default APP_LOCALE)}
        {--dove= : «Dove installi KondoManager?»: questo_computer o server (default INSTALL_DOVE; senza, restano le impostazioni di serie)}
        {--attendi=120 : quanti secondi aspettare che il database risponda}';

    protected $aliases = ['km:install'];

    protected $description = 'Installa KondoManager senza il wizard, leggendo le impostazioni dall\'ambiente; non fa nulla se è già installato';

    public function handle(
        PreparaDatabase $prepara,
        CreaAmministratore $creaAmministratore,
        ScriviImpostazioni $scriviImpostazioni,
        ChiudiInstallazione $chiudi,
    ): int {
        // Il perché lo dice chi aspetta (Coda 235).
        if (! $this->attendiDatabase((int) $this->option('attendi'))) {
            return self::FAILURE;
        }

        // Il lock vale solo con un database che c'è: un volume conservato con un MySQL ricreato
        // vuoto ha il lock e niente altro, e va installato, non dichiarato pronto.
        if ($chiudi->installata()) {
            if (Schema::hasTable('migrations')) {
                $this->components->info('KondoManager è già installato (file di lock presente): nessuna modifica.');

                return self::SUCCESS;
            }

            $this->components->warn('File di lock presente ma database vuoto: si installa.');
        }

        try {
            $esisteUnAmministratore = $creaAmministratore->esisteUnAmministratore();
        } catch (\Throwable $e) {
            $this->components->error('Non si riesce a leggere dal database se KondoManager è già installato: nessuna scrittura. '.$e->getMessage());

            return self::FAILURE;
        }

        if ($esisteUnAmministratore) {
            // Installazione fatta da un'altra strada (wizard senza lock, sorgente): si chiude solo.
            $chiudi->esegui();
            $this->components->info('Installazione già presente (esiste un amministratore): scritto il file di lock, nessun\'altra modifica.');

            return self::SUCCESS;
        }

        // `?:` e non il default di env(): una variabile presente ma vuota vale come assente.
        $adminNome = (string) ($this->option('admin-nome') ?: env('INSTALL_ADMIN_NAME') ?: 'Amministratore');
        $adminEmail = (string) ($this->option('admin-email') ?: env('INSTALL_ADMIN_EMAIL', ''));
        $adminPassword = (string) ($this->option('admin-password') ?: env('INSTALL_ADMIN_PASSWORD', ''));
        $nome = (string) ($this->option('nome') ?: config('app.name', ''));
        $lingua = (string) ($this->option('lingua') ?: config('app.locale', ''));
        $dove = (string) ($this->option('dove') ?: env('INSTALL_DOVE', ''));
        $risposte = [RilevatoreDelLocale::SU_QUESTO_COMPUTER, RilevatoreDelLocale::SU_UN_SERVER];

        if ($dove !== '' && ! in_array($dove, $risposte, true)) {
            $this->components->error('INSTALL_DOVE (o --dove) vale '.implode(' o ', $risposte).': nessuna scrittura.');

            return self::INVALID;
        }

        // Nel contenitore il pianificatore lo fa girare il contenitore e il portale si spegne dalla pagina Impostazioni:
        // la risposta non cambia niente. Fuori, senza risposta non si cambia niente da sé (i comportamenti del locale
        // sono spenti di serie): se l'indirizzo sembra di questo computer, il comando dice come accenderli.
        $nelContenitore = (bool) config('kondomanager.container', false);
        $dove = $nelContenitore || $dove === '' ? null : $dove;
        $sembraLocale = ! $nelContenitore && $dove === null
            && (RilevatoreDelLocale::dove((string) config('app.url'))['dove'] ?? null) === RilevatoreDelLocale::SU_QUESTO_COMPUTER;

        // Le stesse regole del wizard, ma PRIMA di toccare il database: un errore qui non lascia
        // tabelle a metà. La password non compare mai nell'output.
        try {
            Validator::make(
                ['name' => trim($adminNome), 'email' => trim($adminEmail), 'password' => $adminPassword],
                ['name' => 'required|string|min:2', 'email' => 'required|email', 'password' => ['required', Password::defaults()]],
                [],
                ['name' => 'INSTALL_ADMIN_NAME', 'email' => 'INSTALL_ADMIN_EMAIL', 'password' => 'INSTALL_ADMIN_PASSWORD'],
            )->validate();
        } catch (ValidationException $e) {
            foreach ($e->validator->errors()->all() as $messaggio) {
                $this->components->error($messaggio);
            }
            $this->components->error('Mancano i dati dell\'amministratore: nessuna scrittura.');

            if ($this->laravel->configurationIsCached()) {
                $this->components->warn('La configurazione è in cache e il file .env non viene letto: `php artisan config:clear`, oppure passa i dati come opzioni.');
            }

            return self::INVALID;
        }

        $this->components->task('Migrazioni', fn () => $prepara->migra(fresh: false));
        $this->components->task('Cache dei permessi', fn () => $prepara->pulisciCache());

        // Da qui alle impostazioni è tutto DML, e va in una transazione sola: un errore a metà
        // (un container fermato dall'orchestratore durante il seed, una connessione caduta)
        // non deve lasciare un amministratore senza dati iniziali — che al secondo avvio
        // passerebbe per un'installazione fatta. Con la transazione, il secondo avvio trova lo
        // schema e nient'altro, e rifà tutto.
        try {
            DB::transaction(function () use ($prepara, $creaAmministratore, $scriviImpostazioni, $adminNome, $adminEmail, $adminPassword, $nome, $lingua, $dove) {
                $this->components->task('Ruoli e permessi', fn () => $prepara->seedRuoli());
                $this->components->task("Amministratore {$adminEmail}", fn () => $creaAmministratore->esegui($adminNome, $adminEmail, $adminPassword));
                $this->components->task('Dati iniziali', fn () => $prepara->seed());
                $this->components->task('Impostazioni', function () use ($scriviImpostazioni, $nome, $lingua, $dove) {
                    $scriviImpostazioni->esegui($nome ?: null, $lingua ?: null);
                    $scriviImpostazioni->dove($dove);
                });
            });
        } catch (ValidationException $e) {
            foreach ($e->validator->errors()->all() as $messaggio) {
                $this->components->error($messaggio);
            }

            return self::INVALID;
        } catch (\Throwable $e) {
            // Solo il messaggio: la traccia dell'eccezione originale porta gli argomenti dei
            // frame, e uno di quelli è la password dell'amministratore.
            throw new \RuntimeException('Installazione interrotta, nessun dato scritto: '.$e->getMessage());
        }

        $this->components->task('Collegamento storage', fn () => $prepara->collegaStorage());
        $this->components->task('Chiusura', fn () => $chiudi->esegui());

        $this->line(match (true) {
            $nelContenitore => 'Nel contenitore «Dove installi KondoManager?» non cambia niente: il pianificatore lo fa girare il contenitore, il portale dei condòmini si spegne in Impostazioni generali.',
            $dove === RilevatoreDelLocale::SU_QUESTO_COMPUTER => 'Su questo computer: portale dei condòmini spento, pianificatore interno acceso; si cambiano in Impostazioni generali.',
            $dove === RilevatoreDelLocale::SU_UN_SERVER => 'Su un server: portale dei condòmini acceso, pianificatore interno spento; si cambiano in Impostazioni generali.',
            $sembraLocale => 'L\'indirizzo APP_URL sembra di questo computer: portale dei condòmini e pianificatore restano come di serie. Per spegnere il portale e accendere il pianificatore interno: Impostazioni generali (o --dove=questo_computer all\'installazione).',
            default => 'Portale dei condòmini e pianificatore restano come di serie; si cambiano in Impostazioni generali.',
        });

        $this->components->info("KondoManager installato. Accedi con {$adminEmail}.");

        return self::SUCCESS;
    }

    /**
     * Aspetta che il database risponda, dicendo perché non risponde (Coda 235): alla prima mancata risposta e poi ogni trenta
     * secondi. Un guasto che aspettare non guarisce (utente, password, database) ferma subito.
     */
    protected function attendiDatabase(int $secondi): bool
    {
        $inizio = time();
        $scadenza = $inizio + max(0, $secondi);
        $ultimoAvviso = null;

        do {
            try {
                DB::connection()->getPdo();

                return true;
            } catch (\Throwable $e) {
                $causa = CausaDellaConnessione::di($e);

                if ($causa['definitiva']) {
                    $this->diciPerche('Il database rifiuta la connessione: aspettare non serve', $causa['frase'], $e);

                    return false;
                }

                if (time() >= $scadenza) {
                    $this->diciPerche("Il database non risponde dopo {$secondi} secondi", $causa['frase'], $e);

                    return false;
                }

                if ($ultimoAvviso === null) {
                    $this->line("Il database non risponde ancora: {$causa['frase']}. Riprovo per {$secondi} secondi.");
                    $ultimoAvviso = time();
                } elseif (time() - $ultimoAvviso >= 30) {
                    $this->line('Il database non risponde ancora dopo '.(time() - $inizio)." secondi su {$secondi}: {$causa['frase']}.");
                    $ultimoAvviso = time();
                }

                sleep(2);
            }
        } while (true);
    }

    /** Host e porta sono di chi installa e sono la prima cosa da controllare; la password e il DSN non si stampano mai. */
    private function diciPerche(string $cheCosa, string $frase, \Throwable $e): void
    {
        $chiave = 'database.connections.'.config('database.default');
        $host = config("{$chiave}.host");
        $dove = $host ? ' (host '.(is_array($host) ? implode(', ', $host) : $host).', porta '.config("{$chiave}.port").')' : '';
        $driver = CausaDellaConnessione::senzaPassword($e->getMessage(), (string) config("{$chiave}.password"));

        $this->error(OutputFormatter::escape("{$cheCosa}{$dove}. Ultimo errore: {$frase} — {$driver}. Nessuna scrittura."));
    }
}
