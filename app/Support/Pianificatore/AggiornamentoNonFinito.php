<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Pianificatore;

use App\Services\UpdateService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vero quando un aggiornamento non è ancora finito: i file sono nuovi e il database no. In quella finestra nessun lavoro vecchio parte (né la coda né il
 * pianificatore): aspetta, e niente va perso.
 *
 * - il ponte dell'aggiornamento c'è ({@see UpdateService::isUpgradeInProgress()}) o l'applicazione è in manutenzione;
 * - la tabella `email_ferme` non c'è ancora (le migrazioni della 1.12.0-beta.16 non sono girate: il fermo delle email non potrebbe scrivere);
 * - con l'aggiornamento automatico acceso, la versione del database è più vecchia di quella dei file: le migrazioni le lancia chi preme il pulsante dopo il
 *   backup, e fino ad allora l'aggiornamento non è finito (la stessa verifica di {@see \App\Http\Middleware\CheckForPendingUpdates}).
 *
 * La parte del database si tiene per pochi secondi: la chiede ogni lavoro della coda. Il ponte e la manutenzione si guardano ogni volta.
 */
final class AggiornamentoNonFinito
{
    public const CHIAVE = 'aggiornamento_non_finito';

    public const SECONDI = 10;

    public static function adesso(): bool
    {
        if (app()->isDownForMaintenance() || (bool) rescue(fn () => app(UpdateService::class)->isUpgradeInProgress(), false, false)) {
            return true;
        }

        return (bool) rescue(fn () => Cache::remember(self::CHIAVE, self::SECONDI, fn () => self::databaseIndietro()), true, false);
    }

    public static function dimentica(): void
    {
        rescue(fn () => Cache::forget(self::CHIAVE), null, false);
    }

    private static function databaseIndietro(): bool
    {
        if (! Schema::hasTable('email_ferme')) {
            return true;
        }
        if (config('installer.run_installer', false) !== true) {
            return false;
        }
        $nelDatabase = DB::table('settings')->where('group', 'general')->where('name', 'version')->value('payload');
        $nelDatabase = is_string($nelDatabase) ? json_decode($nelDatabase, true) : null;
        if (! is_string($nelDatabase) || $nelDatabase === '') {
            return true;
        }

        return version_compare((string) config('app.version'), $nelDatabase, '>');
    }
}
