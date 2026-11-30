<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Impostazioni;

use App\Enums\BackupStatus;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ConfermaPasswordRecente;
use App\Http\Requests\Settings\UpdateBackupSettingsRequest;
use App\Models\Backup;
use App\Services\Backup\BackupManager;
use App\Services\Backup\BackupPasswordStore;
use App\Services\Backup\BackupPreflight;
use App\Services\Backup\Destinations\DestinationManager;
use App\Services\Backup\Exceptions\BackupInProgressException;
use App\Services\Restore\MessaggiDelRipristino;
use App\Settings\BackupSettings;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Gestione backup dalla pagina impostazioni.
 *
 * La creazione avviene a passi riprendibili: store() crea il backup ed
 * esegue il primo step, poi il frontend richiama step() in sequenza finché
 * lo stato non diventa completed o failed (pattern step-runner, compatibile
 * con gli hosting condivisi).
 */
class BackupSettingsController extends Controller
{
    use HandleFlashMessages;

    /**
     * Con i backup disabilitati (config backup.enabled, es. demo pubblica o
     * installazioni gestite) tutte le rotte rispondono 404: l'archivio
     * conterrebbe il .env del server e non deve esistere come funzione.
     */
    private function ensureEnabled(): void
    {
        abort_unless((bool) config('backup.enabled', true), 404);
    }

    public function index(BackupSettings $settings, BackupManager $manager, BackupPreflight $preflight, BackupPasswordStore $passwordStore): Response
    {
        $this->ensureEnabled();
        Gate::authorize('manage', $settings);

        $manager->failStaleBackups();
        $manager->cleanupOrphanTmpDirs();

        $running = $manager->runningBackup();

        return Inertia::render('impostazioni/impostazioniBackups', [
            'backups' => Backup::query()
                ->with('creator')
                ->latest('id')
                ->paginate(10, ['*'], 'backups_page')
                ->withQueryString()
                ->through(fn (Backup $backup) => $this->presentBackup($backup)),
            'runningBackup' => $running ? $this->presentBackup($running) : null,
            'preflight' => $preflight->run(),
            'retention_keep_last' => $settings->retention_keep_last,
            // Solo se la password è impostata, MAI il valore in chiaro
            'backup_has_password' => $passwordStore->has(),
            // Con i documenti su un disco S3 (1.11.0-beta.33) l'archivio non li contiene: stanno
            // già fuori dalla macchina. Va detto qui, dove uno si aspetta di trovarli.
            'documenti_esterni' => config('kondomanager.disco_documenti', 'local') !== 'local',
        ]);
    }

    /**
     * Crea un nuovo backup ed esegue subito il primo step (endpoint JSON).
     */
    public function store(Request $request, BackupSettings $settings, BackupManager $manager, BackupPreflight $preflight, BackupPasswordStore $passwordStore): JsonResponse
    {
        $this->ensureEnabled();
        Gate::authorize('manage', $settings);

        $validated = $request->validate([
            'type' => 'nullable|string|in:full,db_only',
            // 'protect' = cifra l'archivio con la password salvata una volta
            // sola nelle impostazioni (nessuna password per-backup da digitare).
            'protect' => 'nullable|boolean',
            'description' => 'nullable|string|max:200',
        ], $this->messaggiDellaDescrizione());

        $type = $validated['type'] ?? Backup::TYPE_FULL;
        $check = $preflight->run();

        // Un backup "solo database" richiede molto meno spazio: viene valutato
        // con la propria soglia invece di quella del backup completo.
        $preflightOk = $type === Backup::TYPE_DB_ONLY ? $check['ok_db_only'] : $check['ok'];

        if (! $preflightOk) {
            return response()->json([
                'message' => __('impostazioni.backup_error_preflight'),
                'preflight' => $check,
            ], 422);
        }

        $password = null;

        if ($request->boolean('protect')) {
            if (! $check['encryption_supported']) {
                return response()->json(['message' => __('impostazioni.backup_error_encryption_unsupported')], 422);
            }

            $password = $passwordStore->get();

            // Toggle attivo ma nessuna password salvata: non si parte in chiaro
            // silenziosamente (l'utente crede di aver cifrato). Deve impostarla.
            if ($password === null) {
                return response()->json(['message' => __('impostazioni.backup_error_no_saved_password')], 422);
            }
        }

        try {
            $backup = $manager->start($request->user(), [
                'type' => $type,
                'password' => $password,
                'description' => $validated['description'] ?? null,
            ]);
        } catch (BackupInProgressException) {
            return response()->json(['message' => __('impostazioni.backup_error_in_progress')], 409);
        }

        $backup = $manager->runStep($backup);

        return response()->json(['backup' => $this->presentBackup($backup)]);
    }

    /**
     * Esegue lo step successivo di un backup in corso (endpoint JSON,
     * chiamato in sequenza dal frontend).
     */
    public function step(BackupSettings $settings, Backup $backup, BackupManager $manager): JsonResponse
    {
        $this->ensureEnabled();
        Gate::authorize('manage', $settings);

        $backup = $manager->runStep($backup);

        return response()->json(['backup' => $this->presentBackup($backup->refresh())]);
    }

    public function download(Request $request, BackupSettings $settings, Backup $backup, DestinationManager $destinations): BinaryFileResponse|SymfonyResponse
    {
        $this->ensureEnabled();
        Gate::authorize('manage', $settings);

        // Il backup contiene tutto: chiede la password ridigitata da poco (Coda 261). Dalla pagina dei backup
        // il clic sull'icona di scarico chiede prima lo stato della conferma (`GET confirm-password/stato`): se
        // è scaduta apre la finestra della password sulla stessa pagina, e a conferma data il file parte da
        // solo. Il rimando alla pagina della conferma, qui sotto, vale per il collegamento aperto senza la
        // pagina (tasto centrale, senza JavaScript) e per uno stato che la pagina non ha potuto leggere; dopo
        // quella conferma si torna alla pagina dei backup e non all'indirizzo del file, che dentro il modulo
        // Inertia della conferma non si scaricherebbe.
        if (ConfermaPasswordRecente::scaduta($request)) {
            return ConfermaPasswordRecente::richiedi($request, 'impostazioni.backups');
        }

        abort_unless($backup->status === BackupStatus::COMPLETED && $backup->filename, 404);

        $path = $destinations->destination()->localPath($backup->filename);

        abort_unless($path !== null && is_file($path), 404);

        return response()->download($path, $backup->filename);
    }

    /**
     * Cambia la descrizione di un backup dall'elenco (Coda 836). L'archivio sul disco non si tocca: il suo manifest tiene
     * la descrizione di quando è nato.
     */
    public function update(Request $request, BackupSettings $settings, Backup $backup): RedirectResponse
    {
        $this->ensureEnabled();
        Gate::authorize('manage', $settings);

        // Un backup in corso scrive la descrizione nel manifest che sta chiudendo: si cambia quando è finito.
        abort_if($backup->isRunning(), 409, __('impostazioni.backup_error_in_progress'));

        $validated = $request->validate([
            'description' => 'present|nullable|string|max:200',
        ], $this->messaggiDellaDescrizione());

        $descrizione = trim((string) ($validated['description'] ?? ''));
        $backup->update(['description' => $descrizione === '' ? null : $descrizione]);

        return redirect()->back()->with(
            $this->flashSuccess(__('impostazioni.success_save_backup_description'))
        );
    }

    /**
     * Elimina un backup. Su un backup in corso equivale ad annullarlo.
     */
    public function destroy(BackupSettings $settings, Backup $backup, BackupManager $manager): RedirectResponse
    {
        $this->ensureEnabled();
        Gate::authorize('manage', $settings);

        $manager->delete($backup);

        return redirect()->back()->with(
            $this->flashSuccess(__('impostazioni.success_delete_backup'))
        );
    }

    public function updateSettings(UpdateBackupSettingsRequest $request, BackupSettings $settings, BackupPasswordStore $passwordStore): RedirectResponse|SymfonyResponse
    {
        $this->ensureEnabled();
        Gate::authorize('manage', $settings);

        $validated = $request->validated();

        // Una password nuova dei backup chiede la password dell'account ridigitata da poco, come
        // toglierla (Coda 261, decisione 127.7); la sola conservazione no: il modulo è uno solo per
        // le due cose.
        if (filled($validated['password'] ?? null) && ConfermaPasswordRecente::scaduta($request)) {
            return ConfermaPasswordRecente::richiedi($request, 'impostazioni.backups');
        }

        try {
            $settings->retention_keep_last = (int) $validated['retention_keep_last'];
            $settings->save();

            // Un unico "Salva impostazioni" per tutta la card: se il form
            // password è aperto e compilato, la (ri)imposta nello stesso colpo.
            if (filled($validated['password'] ?? null)) {
                $passwordStore->set((string) $validated['password']);
            }
        } catch (\Exception $e) {
            return redirect()->back()->with(
                $this->flashError(__('impostazioni.error_save_backup_settings'))
            );
        }

        return redirect()->back()->with(
            $this->flashSuccess(__('impostazioni.success_save_backup_settings'))
        );
    }

    /**
     * Rimuove la password di cifratura predefinita dei backup. L'impostazione
     * avviene invece insieme alle altre impostazioni (updateSettings).
     */
    public function removePassword(Request $request, BackupSettings $settings, BackupPasswordStore $passwordStore): RedirectResponse|SymfonyResponse
    {
        $this->ensureEnabled();
        Gate::authorize('manage', $settings);

        // Senza password i backup futuri escono in chiaro: chiede la password dell'account (Coda 261).
        if (ConfermaPasswordRecente::scaduta($request)) {
            return ConfermaPasswordRecente::richiedi($request, 'impostazioni.backups');
        }

        $request->validate([
            'remove' => 'required|accepted',
        ]);

        $passwordStore->clear();

        return redirect()->back()->with(
            $this->flashSuccess(__('impostazioni.success_remove_backup_password'))
        );
    }

    /** @return array<string, string> */
    private function messaggiDellaDescrizione(): array
    {
        return ['description.max' => __('impostazioni.backup_error_description_max')];
    }

    private function presentBackup(Backup $backup): array
    {
        return [
            'uuid' => $backup->uuid,
            'filename' => $backup->filename,
            'status' => $backup->status->value,
            'type' => $backup->type ?? Backup::TYPE_FULL,
            'encrypted' => (bool) $backup->encrypted,
            'description' => $backup->description,
            'progress' => $backup->progress,
            'size' => $backup->size,
            'checksum' => $backup->checksum,
            // Senza le cartelle del server anche l'errore salvato prima che `BackupManager::fail` lo passasse dalla rete.
            'error' => $backup->error === null ? null : MessaggiDelRipristino::senzaPercorsi($backup->error),
            'created_at' => $backup->created_at?->toIso8601String(),
            'completed_at' => $backup->completed_at?->toIso8601String(),
            'created_by' => $backup->relationLoaded('creator') ? $backup->creator?->name : null,
            'database_rows' => $backup->manifest['database']['rows'] ?? null,
            'files_count' => $backup->manifest['files']['count'] ?? null,
        ];
    }
}
