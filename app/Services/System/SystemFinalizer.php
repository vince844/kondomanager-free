<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\System;

use App\Console\Commands\AggiornaAtecoCommand;
use App\Models\CodiceAteco;
use App\Models\Comune;
use App\Services\UpdateService;
use Carbon\Carbon;
use Database\Seeders\AtecoSeeder;
use Database\Seeders\ComuniSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Exception;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Allinea l'installazione al codice corrente: migrazioni, versione nel
 * database, cache, symlink dello storage.
 *
 * È la logica di finalizzazione post-aggiornamento estratta da
 * SystemUpgradeController::run() per essere riusata dal RIPRISTINO dei
 * backup (beta.13, design doc §7-bis): dopo l'import di un backup più
 * vecchio, il database si trova ESATTAMENTE nella condizione post-update
 * ("file più nuovi del database") e la cura è la stessa. Il ripristino non
 * può affidarsi al middleware CheckForPendingUpdates (attivo solo con
 * run_installer=true e solo al login di un admin): chiama questo servizio
 * in modo sincrono nella fase di finalizzazione.
 */
class SystemFinalizer
{
    /**
     * I passi che non fermano l'aggiornamento quando non riescono, con il nome che si mostra e ciò che manca finché non riescono.
     * Migrazioni e versione non ci sono: se non riescono, l'aggiornamento fallisce.
     */
    public const PASSI_CHE_SI_SALTANO = [
        'ruoli_e_permessi' => [
            'nome' => 'Ruoli e permessi',
            'conseguenza' => 'chi lavora con te può non avere ancora i permessi nuovi di questa versione',
        ],
        'comuni' => [
            'nome' => 'Elenco dei comuni',
            'conseguenza' => 'la ricerca del Comune accanto ai campi può essere vuota o ferma alla versione di prima',
        ],
        'ateco' => [
            'nome' => 'Classificazione ATECO',
            'conseguenza' => 'la ricerca del codice ATECO può essere vuota o ferma alla versione di prima',
        ],
    ];

    /** Sotto queste righe l'elenco dei comuni o la classificazione ATECO sono incompleti: le soglie dei loro seeder. */
    private const COMUNI_MINIMI = 7000;

    private const CODICI_ATECO_MINIMI = 3000;

    /**
     * Esegue l'intera finalizzazione. Idempotente: rieseguirla su
     * un'installazione già allineata non fa danni (migrate senza migrazioni
     * pendenti è un no-op, la versione viene semplicemente riscritta).
     *
     * Restituisce i passi saltati (chiavi di `PASSI_CHE_SI_SALTANO`), vuoto se è
     * riuscito tutto, e li ricorda per la pagina delle novità.
     *
     * @return list<string>
     */
    public function finalize()
    {
        // Artisan::call gira nello stesso processo PHP della richiesta HTTP
        // e ne eredita il max_execution_time (60s tipici su hosting
        // condiviso/Windows): troppo poco per migration con data-migration.
        \App\Support\LimiteDiTempo::alza(0);
        if (function_exists('ini_set')) {
            @ini_set('max_execution_time', '0');
        }

        $migrazioniDiPrima = $this->migrazioniNelRegistro();
        $saltati = [];

        foreach ($this->passiDatabase() as $nome => $passo) {
            if ($passo() === false) {
                $saltati[] = $nome;
            }
        }
        $this->clearSystemCaches();
        $this->ensureStorageLink();
        $this->ricordaPassiSaltati($saltati, $this->migrazioniApplicate($migrazioniDiPrima));

        return $saltati;
    }

    /**
     * I passi che toccano il database, nell'ordine. **Un elenco solo, percorso da due vie**: da
     * `finalize()` (pagina di aggiornamento, ripristino) e da `kondomanager:aggiorna` (immagine
     * Docker a ogni avvio, `git pull`). Fino alla 1.11.0-beta.32 il comando li rielencava a mano:
     * un dato di riferimento nuovo agganciato a una sola delle due vie mancava all'altra, in
     * silenzio — lo stesso guasto della beta.55, in una forma che la suite non vedeva. Chi aggiunge
     * un seeder mirato lo mette qui, e basta.
     *
     * Le chiavi sono i nomi che il comando stampa; `AggiornaCommandTest` pretende che siano
     * esattamente questi, così un passo nuovo non può entrare senza che il test lo veda.
     * Un passo che restituisce `false` è stato saltato (`PASSI_CHE_SI_SALTANO`); ogni altro
     * valore vuol dire fatto.
     *
     * @return array<string, callable(): mixed>
     */
    public function passiDatabase(): array
    {
        return [
            'migrazioni' => fn () => $this->runMigrationsWithRetry(),
            'ruoli_e_permessi' => fn () => $this->sincronizzaRuoliEPermessi(),
            'comuni' => fn () => $this->caricaElencoComuni(),
            'ateco' => fn () => $this->caricaClassificazioneAteco(),
            'versione' => fn () => $this->alignDatabaseVersion(),
        ];
    }

    /**
     * Migrazioni con tolleranza agli errori transitori (es. lock temporanei
     * del database): riprova fino a $maxAttempts prima di arrendersi.
     */
    public function runMigrationsWithRetry(int $maxAttempts = 3): void
    {
        \App\Support\LimiteDiTempo::alza(0);

        $attempts = 0;

        while ($attempts < $maxAttempts) {
            try {
                Artisan::call('migrate', ['--force' => true]);
                Log::info('Migrations completed on attempt '.($attempts + 1));

                return;
            } catch (\Throwable $e) {
                $attempts++;

                if ($attempts >= $maxAttempts) {
                    // L'eccezione originale resta attaccata: dice quale migrazione e in che riga (Coda 238).
                    throw new Exception("Migration failed after {$maxAttempts} attempts: ".$e->getMessage(), 0, $e);
                }

                Log::warning("Migration attempt {$attempts} failed, retrying...", [
                    'error' => $e->getMessage(),
                ]);

                sleep(2);
            }
        }
    }

    /**
     * Porta a database i permessi e la mappa dei ruoli che vivono nel codice.
     *
     * Permessi e assegnazioni stanno in `App\Enums\Permission` e `Role::permissions()`, e a
     * database ce li porta solo `RolesAndPermissionsSeeder` — che fino alla beta.55 girava
     * **soltanto dall'installer**. L'aggiornamento eseguiva le sole migrazioni, quindi ogni
     * permesso nuovo e ogni modifica alla mappa restavano nel codice: la 1.9.1-beta.8 aggiunse
     * tre assegnazioni ai ruoli `fornitore` e `utente` e chi aggiornava dal pannello non le ha
     * mai ricevute — senza errori, solo commenti che continuavano ad andare in moderazione.
     *
     * **Mirato, mai `db:seed` intero:** `DatabaseSeeder` chiama anche i quattro seeder delle
     * tabelle master, che con `firstOrCreate` farebbero risorgere le categorie che
     * l'amministratore ha cancellato di proposito.
     *
     * Non solleva: un aggiornamento non deve fallire perché i permessi non si sono riallineati.
     * Il difetto che ne resta è quello di prima, non uno nuovo; restituisce `false`, perché chi
     * aggiorna lo sappia.
     */
    public function sincronizzaRuoliEPermessi(): bool
    {
        try {
            Artisan::call('db:seed', [
                '--class' => RolesAndPermissionsSeeder::class,
                '--force' => true,
            ]);

            Log::info('Roles and permissions synchronised');

            return true;
        } catch (\Throwable $e) {
            Log::warning('Roles and permissions sync failed', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Porta a database l'elenco dei Comuni italiani, che viaggia come file nel repository.
     *
     * **Perché sta qui e non basta il seeder.** Questo metodo è *l'aggiornamento*: `db:seed` intero
     * non viene mai eseguito (vedi il metodo sopra), e `ComuniSeeder` è agganciato solo a
     * `DatabaseSeeder`, cioè alla **prima installazione**. Senza questa riga la migrazione della
     * beta.59 creerebbe la tabella `comuni` e la lascerebbe **vuota su ogni installazione
     * aggiornata**: il pulsante di ricerca accanto al campo del Comune non troverebbe mai niente,
     * per nessuno, senza un errore e senza un log. È lo stesso guasto silenzioso dei permessi
     * corretto nella beta.55, sulla funzione principale di questa.
     *
     * **Mirato, come sopra.** Si chiama la sola classe che serve, non `db:seed` intero.
     *
     * Non solleva: un aggiornamento non deve fallire perché un aiuto alla compilazione non si è
     * popolato. Il difetto che resterebbe è un campo da riempire a mano, cioè come si faceva prima.
     * Restituisce `false` se non è riuscito: il seeder, quando il caricamento fallisce, scrive un
     * avviso e ritorna senza sollevare, quindi dopo si guarda se la tabella è davvero completa.
     */
    public function caricaElencoComuni(): bool
    {
        try {
            Artisan::call('db:seed', [
                '--class' => ComuniSeeder::class,
                '--force' => true,
            ]);

            if (! $this->elencoComuniCompleto()) {
                Log::warning('Caricamento elenco comuni fallito', ['error' => 'la tabella non ha l\'elenco spedito col programma']);

                return false;
            }

            Log::info('Elenco comuni allineato');

            return true;
        } catch (\Throwable $e) {
            Log::warning('Caricamento elenco comuni fallito', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Porta a database la classificazione ATECO, che viaggia come file nel repository.
     *
     * **Perché sta qui e non basta il seeder.** Vale parola per parola quello che è scritto sopra per
     * i Comuni: `db:seed` intero non viene mai eseguito in aggiornamento, e `AtecoSeeder` è
     * agganciato a `DatabaseSeeder`, cioè alla **prima installazione**. Senza questa riga la
     * migrazione della 1.11.0-beta.8 creerebbe la tabella `codici_ateco` e la lascerebbe **vuota su
     * ogni installazione aggiornata**: il pulsante accanto al campo «Codice ATECO» non troverebbe
     * mai niente, per nessuno, senza un errore e senza un log.
     *
     * ⚠️ **E non è un timore teorico: è successo.** La prima stesura della beta.8 non aveva né questo
     * aggancio né quello in `DatabaseSeeder`, e l'ha trovato la revisione avversariale con la suite
     * verde — esattamente come per i Comuni nella beta.59.
     *
     * Non solleva: un aggiornamento non deve fallire perché un aiuto alla compilazione non si è
     * popolato. Il difetto che resterebbe è un campo da riempire a mano, cioè come si faceva prima.
     * Restituisce `false` se non è riuscito, anche quando il seeder ritorna senza sollevare.
     */
    public function caricaClassificazioneAteco(): bool
    {
        try {
            Artisan::call('db:seed', [
                '--class' => AtecoSeeder::class,
                '--force' => true,
            ]);

            if (! $this->classificazioneAtecoCompleta()) {
                Log::warning('Caricamento classificazione ATECO fallito', ['error' => 'la tabella non ha la revisione spedita col programma']);

                return false;
            }

            Log::info('Classificazione ATECO allineata');

            return true;
        } catch (\Throwable $e) {
            Log::warning('Caricamento classificazione ATECO fallito', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /** Lo stesso criterio di «già completo» del seeder dei comuni: abbastanza righe, alla data del file spedito col programma. */
    private function elencoComuniCompleto(): bool
    {
        $spedita = $this->datoDelFile(resource_path('data/comuni/comuni-italiani.json'), 'aggiornato_al');

        if ($spedita === null || ! Schema::hasTable('comuni') || Comune::count() < self::COMUNI_MINIMI) {
            return false;
        }

        $inTabella = Comune::max('fonte_al');

        return $inTabella !== null && Carbon::parse($inTabella)->toDateString() >= $spedita;
    }

    /** Lo stesso criterio del seeder ATECO: la revisione spedita col programma, con abbastanza righe. */
    private function classificazioneAtecoCompleta(): bool
    {
        $spedita = $this->datoDelFile(base_path(AggiornaAtecoCommand::ELENCO), 'versione');

        return $spedita !== null
            && Schema::hasTable('codici_ateco')
            && CodiceAteco::where('versione_fonte', $spedita)->count() >= self::CODICI_ATECO_MINIMI;
    }

    private function datoDelFile(string $percorso, string $chiave): ?string
    {
        $doc = is_file($percorso) ? json_decode((string) file_get_contents($percorso), true) : null;

        return is_array($doc) && isset($doc[$chiave]) ? (string) $doc[$chiave] : null;
    }

    /* ------------------------------------------------------------------
     | I passi saltati: il file che li ricorda, per la pagina delle novità
     | ------------------------------------------------------------------ */

    /**
     * Un file e non la cache, che l'aggiornamento stesso svuota; in `storage/app`, che git ignora
     * e che il volume dell'immagine conserva.
     */
    public static function fileDeiPassiSaltati(): string
    {
        return storage_path('app/aggiornamento_passi_saltati.json');
    }

    /**
     * Ricorda i passi saltati, o toglie il file se sono riusciti tutti. Non solleva: un aggiornamento non
     * fallisce perché l'elenco non si è potuto scrivere (il motivo di ogni passo è già nel registro).
     *
     * @param  list<string>  $saltati
     */
    public function ricordaPassiSaltati(array $saltati, ?int $migrazioniApplicate = null): void
    {
        try {
            File::delete(self::fileDeiPassiSaltati());

            if ($saltati !== []) {
                File::put(self::fileDeiPassiSaltati(), json_encode([
                    'saltati' => array_values($saltati),
                    'migrazioni_applicate' => $migrazioniApplicate,
                    'fatto_il' => now()->toIso8601String(),
                ]));
            }
        } catch (\Throwable $e) {
            Log::warning('Elenco dei passi saltati non scritto', ['error' => $e->getMessage()]);
        }
    }

    /** @return list<string> le chiavi dei passi saltati dall'ultimo aggiornamento */
    public function passiSaltati(): array
    {
        return $this->leggiPassiSaltati()['saltati'] ?? [];
    }

    /**
     * Per la pagina delle novità: i passi saltati con nome e conseguenza, e quante migrazioni ha applicato l'aggiornamento.
     *
     * @return array{saltati: list<array{chiave: string, nome: string, conseguenza: string}>, migrazioni_applicate: ?int, fatto_il: ?string}|null
     */
    public function esitoPerLaPagina(): ?array
    {
        $ricordato = $this->leggiPassiSaltati();

        if ($ricordato === null) {
            return null;
        }

        return [
            'saltati' => self::descrivi($ricordato['saltati']),
            'migrazioni_applicate' => $ricordato['migrazioni_applicate'],
            'fatto_il' => $ricordato['fatto_il'],
        ];
    }

    /**
     * Rilancia soltanto i passi saltati, e ricorda quelli che non riescono ancora.
     *
     * @return list<string> i passi ancora saltati
     */
    public function riprovaPassiSaltati(): array
    {
        $ricordato = $this->leggiPassiSaltati();

        if ($ricordato === null) {
            return [];
        }

        \App\Support\LimiteDiTempo::alza(0);

        $passi = $this->passiDatabase();
        $rimasti = array_values(array_filter($ricordato['saltati'], fn (string $nome) => $passi[$nome]() === false));

        $this->ricordaPassiSaltati($rimasti, $ricordato['migrazioni_applicate']);

        return $rimasti;
    }

    /**
     * @param  list<string>  $chiavi
     * @return list<array{chiave: string, nome: string, conseguenza: string}>
     */
    public static function descrivi(array $chiavi): array
    {
        return array_values(array_map(
            fn (string $chiave) => ['chiave' => $chiave] + self::PASSI_CHE_SI_SALTANO[$chiave],
            array_intersect($chiavi, array_keys(self::PASSI_CHE_SI_SALTANO))
        ));
    }

    /** Solo le chiavi che possono saltare: dal file non si lancia nient'altro. */
    private function leggiPassiSaltati(): ?array
    {
        $file = self::fileDeiPassiSaltati();
        $dati = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $saltati = array_values(array_intersect(
            array_keys(self::PASSI_CHE_SI_SALTANO),
            is_array($dati['saltati'] ?? null) ? $dati['saltati'] : []
        ));

        if ($saltati === []) {
            return null;
        }

        return [
            'saltati' => $saltati,
            'migrazioni_applicate' => isset($dati['migrazioni_applicate']) ? (int) $dati['migrazioni_applicate'] : null,
            'fatto_il' => isset($dati['fatto_il']) ? (string) $dati['fatto_il'] : null,
        ];
    }

    /** Quante migrazioni risultano applicate, o null se non si può leggere (database non ancora installato). */
    public function migrazioniNelRegistro(): ?int
    {
        try {
            return Schema::hasTable('migrations') ? DB::table('migrations')->count() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Quante migrazioni ha aggiunto l'aggiornamento rispetto al conteggio di prima. */
    public function migrazioniApplicate(?int $diPrima): ?int
    {
        $adesso = $this->migrazioniNelRegistro();

        return $diPrima === null || $adesso === null ? null : max(0, $adesso - $diPrima);
    }

    /**
     * Riallinea la versione registrata nel database a quella dei file.
     * Update diretto sulla tabella (bypass del singleton spatie): la cache
     * dei settings potrebbe contenere ancora la versione vecchia.
     */
    public function alignDatabaseVersion(): void
    {
        DB::table('settings')
            ->where('group', 'general')
            ->where('name', 'version')
            ->update(['payload' => json_encode(config('app.version'))]);
    }

    public function clearSystemCaches(): void
    {
        // I segni del recupero dei lavori saltati stanno in cache: si tengono, o il giro dopo l'aggiornamento non recupererebbe niente.
        $segni = \App\Support\Pianificatore\LavoriRecuperabili::segni();
        Artisan::call('optimize:clear');
        Artisan::call('view:clear');
        Artisan::call('route:clear');

        // Invalida il check del middleware CheckForPendingUpdates e la
        // cache del servizio aggiornamenti.
        Cache::forget('system.needs_upgrade');
        \App\Support\Pianificatore\AggiornamentoNonFinito::dimentica();
        \App\Support\Pianificatore\LavoriRecuperabili::rimetti($segni);
        app(UpdateService::class)->clearUpdateCache();
    }

    /**
     * Verifica e, se serve, ricrea il symlink public/storage: essenziale
     * dopo un aggiornamento (la cartella public può essere stata sostituita)
     * e dopo un ripristino/trasferimento su server nuovo.
     */
    public function ensureStorageLink(): void
    {
        $target = storage_path('app/public');
        $link = public_path('storage');

        if (! file_exists($link)) {
            if (@symlink($target, $link)) {
                Log::info('Storage symlink created');
            } else {
                Log::warning('Failed to create storage symlink - check permissions');
            }
        }
    }
}
