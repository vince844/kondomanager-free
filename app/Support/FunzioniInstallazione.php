<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support;

use App\Services\UpdateService;
use App\Settings\GeneralSettings;

/**
 * Cosa questa installazione sa fare e cosa non fa, detto in un posto solo (1.11.0-beta.33).
 *
 * Alcune funzioni si accendono o spengono da fuori — dallo zip, dal `.env`, dall'ambiente del
 * container — e ognuna era letta dove serviva, con la sua chiave. Qui c'è la mappa, condivisa
 * al frontend come `funzioni`: la pagina «Questa installazione» la mostra, e chi deve nascondere
 * una voce di menù o una scheda ha una domanda sola da fare. Nessuna parola «piano» o «SaaS»:
 * sono fatti dell'installazione, uguali per chi si autoospita.
 */
final class FunzioniInstallazione
{
    /** @return array<string, bool> */
    public static function mappa(): array
    {
        return [
            // Wizard, controllo degli aggiornamenti e aggiornamento dal pannello: la stessa chiave
            // (config/installer.php, INSTALLER_ENABLED).
            'aggiornamenti_in_app' => config('installer.run_installer', false) === true,
            // Il solo «è uscita una versione nuova?» dove l'aggiornamento automatico è spento (l'immagine Docker): una richiesta
            // al giorno che la pagina «Questa installazione» dichiara.
            'controllo_versione_nuova' => app(UpdateService::class)->controllaSoloLaVersione(),
            // Il pianificatore chiamato da fuori (cron-job.org e simili) invece del cron del server. Dove lo fa girare chi gestisce
            // l'installazione non si usa, anche se è rimasto acceso nel database.
            'pianificatore_esterno' => ! self::pianificatoreDellInstallazione() && self::pianificatoreEsterno(),
            // Il pianificatore lo fa girare chi gestisce l'installazione (PIANIFICATORE_DELL_INSTALLAZIONE): niente scheda
            // «Automazione cloud», e il rimedio a un pianificatore fermo è avvisare chi gestisce.
            'pianificatore_dell_installazione' => self::pianificatoreDellInstallazione(),
            // I backup interni (BACKUP_ENABLED): spenti dove li fa l'infrastruttura.
            'backup' => (bool) config('backup.enabled', true),
            // I documenti su un disco S3 (DOCUMENTI_DISK=s3) invece che sul server.
            'archiviazione_esterna' => config('kondomanager.disco_documenti', 'local') !== 'local',
            // La posta normale la prepara chi gestisce l'installazione (POSTA_DELL_INSTALLAZIONE): la card della posta in «Configurazione
            // email» è di sola lettura. La casella PEC la imposta sempre lo studio.
            'posta_dell_installazione' => self::postaDellInstallazione(),
        ];
    }

    /** La posta normale la prepara chi gestisce l'installazione: lo studio non la imposta né la prova (decisione 572). */
    public static function postaDellInstallazione(): bool
    {
        return (bool) config('kondomanager.posta_dell_installazione', false);
    }

    /** Il pianificatore lo fa girare chi gestisce l'installazione: lo studio non ha niente da configurare. */
    public static function pianificatoreDellInstallazione(): bool
    {
        return (bool) config('kondomanager.pianificatore_dell_installazione', false);
    }

    private static function pianificatoreEsterno(): bool
    {
        try {
            return (bool) app(GeneralSettings::class)->external_cron_enabled;
        } catch (\Throwable) {
            // Prima dell'installazione la tabella delle impostazioni non c'è: la mappa non deve
            // rompere niente.
            return false;
        }
    }
}
