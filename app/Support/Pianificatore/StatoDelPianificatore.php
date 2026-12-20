<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Pianificatore;

use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Il solo lettore dello stato del pianificatore e della coda. Lo leggono la pagina «Automazione cloud», le comunicazioni programmate e la dashboard: una
 * misura sola.
 *
 * - **Vivo**: il battito (il lavoro `system-heartbeat`, ogni minuto) ha meno di {@see MINUTI_PER_VIVO} minuti; quello del pianificatore interno non conta
 *   più appena l'interruttore è spento.
 * - **Arretrato**: il lavoro più vecchio non ancora preso da un worker aspetta da più di {@see MINUTI_PER_ARRETRATO} minuti.
 * - **Fermo**: non è vivo, e non è acceso il «Pianificatore interno» (che gira a ogni richiesta di chi lavora, compresa quella che sta leggendo).
 * - **La sorgente** del battito si passa, non si deduce: chi lancia `schedule:run` dentro una richiesta la dice con {@see conLaSorgente()} («webhook»,
 *   «richiesta»); senza, «system» da riga di comando.
 */
final class StatoDelPianificatore
{
    public const MINUTI_PER_VIVO = 10;

    public const MINUTI_PER_ARRETRATO = 15;

    public const CHIAVE_BATTITO = 'system_cron_heartbeat';

    public const CHIAVE_SORGENTE = 'system_cron_source';

    /** L'ultimo giro venuto da fuori (cron, cron-job.org), con la sua sorgente: resta quando il pianificatore interno scrive sopra il battito. */
    public const CHIAVE_DA_FUORI = 'system_cron_battito_da_fuori';

    /** L'ora dell'ultimo battito, senza scadenza: dice da quando il pianificatore è fermo, dopo che il battito vero è scaduto. */
    public const CHIAVE_ULTIMO_BATTITO = 'system_cron_ultimo_battito';

    /** La sorgente dell'ultimo battito, senza scadenza: la scheda «Pianificatore» della dashboard dice con che cosa ha girato l'ultima volta. */
    public const CHIAVE_ULTIMA_SORGENTE = 'system_cron_ultima_sorgente';

    /** Il minuto dell'ultimo `schedule:run` lanciato dentro una richiesta (webhook o pianificatore alle richieste): un segno solo per le due vie. */
    public const CHIAVE_MINUTO = 'pianificatore_ultimo_minuto';

    private static ?string $sorgente = null;

    /**
     * `schedule:run` con la sorgente detta, al più una volta al minuto fra il webhook e il pianificatore alle richieste: chi arriva secondo nello stesso minuto
     * non lo rilancia (un lavoro «ogni minuto» o delle 08:15 girerebbe due volte). Si chiama sotto il blocco comune `scheduler_running`.
     *
     * @return bool vero se è partito
     */
    public static function unGiroAlMinuto(string $sorgente): bool
    {
        $minuto = now()->format('YmdHi');
        if (Cache::get(self::CHIAVE_MINUTO) === $minuto) {
            return false;
        }
        Cache::put(self::CHIAVE_MINUTO, $minuto, now()->addMinutes(2));
        self::conLaSorgente($sorgente, fn () => \Illuminate\Support\Facades\Artisan::call('schedule:run'));

        return true;
    }

    /**
     * Esegue il lavoro (di solito `schedule:run`) con la sorgente detta: il battito la scrive.
     *
     * @template T
     * @param Closure(): T $lavoro
     * @return T
     */
    public static function conLaSorgente(string $sorgente, Closure $lavoro): mixed
    {
        $prima = self::$sorgente;
        self::$sorgente = $sorgente;
        try {
            return $lavoro();
        } finally {
            self::$sorgente = $prima;
        }
    }

    public static function sorgenteDiQuestoGiro(): ?string
    {
        return self::$sorgente;
    }

    /** Scrive il battito: lo chiama il lavoro `system-heartbeat`. */
    public static function battiOra(): void
    {
        $sorgente = self::$sorgente ?? (PHP_SAPI === 'cli' ? 'system' : 'webhook');
        Cache::put(self::CHIAVE_BATTITO, now()->timestamp, now()->addMinutes(self::MINUTI_PER_VIVO));
        Cache::put(self::CHIAVE_SORGENTE, $sorgente, now()->addMinutes(self::MINUTI_PER_VIVO));
        Cache::forever(self::CHIAVE_ULTIMO_BATTITO, now()->timestamp);
        Cache::forever(self::CHIAVE_ULTIMA_SORGENTE, $sorgente);
        if ($sorgente !== 'richiesta') {
            Cache::put(self::CHIAVE_DA_FUORI, ['quando' => now()->timestamp, 'sorgente' => $sorgente], now()->addMinutes(self::MINUTI_PER_VIVO));
        }
        // Il segno dell'ora nel registro dei giri (decisione 1053): dentro `rescue`, non ferma mai il battito.
        RegistroDeiGiri::segnaIlMinuto();
    }

    /** Con che cosa ha girato l'ultima volta, anche giorni fa; `null` se non si sa. */
    public static function ultimaSorgente(): ?string
    {
        $valore = rescue(fn () => Cache::get(self::CHIAVE_ULTIMA_SORGENTE), null, false);

        return is_string($valore) ? $valore : null;
    }

    /** L'ultimo giro del pianificatore, anche di giorni fa; `null` se non ha mai girato (o la cache è stata svuotata). */
    public static function ultimoBattito(): ?Carbon
    {
        $valore = rescue(fn () => Cache::get(self::CHIAVE_ULTIMO_BATTITO), null, false);

        return is_numeric($valore) ? Carbon::createFromTimestamp((int) $valore) : self::battito();
    }

    public static function battito(): ?Carbon
    {
        [$quando] = self::giroCheVale();

        return $quando !== null ? Carbon::createFromTimestamp($quando) : null;
    }

    public static function sorgente(): ?string
    {
        return self::giroCheVale()[1];
    }

    /**
     * Il giro che vale adesso, con la sua sorgente: l'ultimo. Quello del pianificatore interno vale solo finché è acceso (spento, nessuno lo rifà):
     * allora vale l'ultimo venuto da fuori, se c'è ancora.
     *
     * @return array{0: ?int, 1: ?string}
     */
    private static function giroCheVale(): array
    {
        $quando = rescue(fn () => Cache::get(self::CHIAVE_BATTITO), null, false);
        $sorgente = rescue(fn () => Cache::get(self::CHIAVE_SORGENTE), null, false);
        if ($sorgente === 'richiesta' && ! self::pianificatoreInternoAcceso()) {
            $daFuori = rescue(fn () => Cache::get(self::CHIAVE_DA_FUORI), null, false);
            $quando = $daFuori['quando'] ?? null;
            $sorgente = $daFuori['sorgente'] ?? null;
        }

        return [is_numeric($quando) ? (int) $quando : null, is_string($sorgente) ? $sorgente : null];
    }

    public static function vivo(): bool
    {
        $battito = self::battito();

        return $battito !== null && $battito->greaterThan(now()->subMinutes(self::MINUTI_PER_VIVO));
    }

    /** Vivo, e il battito viene da un cron vero (riga di comando) da meno di due minuti: allora il pianificatore alle richieste non serve. */
    public static function cronVeroVivo(): bool
    {
        $battito = self::battito();

        return self::sorgente() === 'system' && $battito !== null && $battito->greaterThan(now()->subMinutes(2)->subSeconds(30));
    }

    public static function pianificatoreInternoAcceso(): bool
    {
        return (bool) rescue(fn () => app(\App\Settings\GeneralSettings::class)->pianificatore_interno, false, false);
    }

    public static function fermo(): bool
    {
        return ! self::vivo() && ! self::pianificatoreInternoAcceso();
    }

    /** Il lavoro più vecchio non ancora preso da un worker, già disponibile. */
    public static function lavoroPiuVecchio(): ?Carbon
    {
        $creato = rescue(fn () => self::lavoriLiberi()->min('created_at'), null, false);

        return is_numeric($creato) ? Carbon::createFromTimestamp((int) $creato) : null;
    }

    public static function lavoriInAttesa(): int
    {
        return (int) rescue(fn () => self::lavoriLiberi()->count(), 0, false);
    }

    public static function arretrato(): bool
    {
        $vecchio = self::lavoroPiuVecchio();

        return $vecchio !== null && $vecchio->lessThan(now()->subMinutes(self::MINUTI_PER_ARRETRATO));
    }

    public static function emailFerme(): int
    {
        return (int) rescue(fn () => \App\Models\EmailFerma::query()->count(), 0, false);
    }

    /** Da quando c'è la più vecchia delle email ferme; `null` se non ce ne sono. */
    public static function emailFermeDal(): ?Carbon
    {
        // La data di quando l'email è stata mandata, come il compito, la finestra e il registro degli invii.
        $dal = rescue(fn () => \App\Models\EmailFerma::query()->min('accodata_il'), null, false);

        return $dal ? Carbon::parse($dal) : null;
    }

    /**
     * Tutto lo stato per una pagina (la dashboard, «Automazione cloud»), con le date in ISO.
     *
     * @return array{vivo: bool, fermo: bool, battito: ?string, sorgente: ?string, arretrato: bool, lavori_in_attesa: int, lavoro_piu_vecchio: ?string,
     *     email_ferme: int, email_ferme_dal: ?string, ultimo_battito: ?string, pianificatore_interno: bool, minuti_per_vivo: int,
     *     minuti_per_arretrato: int}
     */
    public static function perLaPagina(): array
    {
        return [
            'vivo' => self::vivo(),
            'fermo' => self::fermo(),
            'battito' => self::battito()?->toIso8601String(),
            'sorgente' => self::sorgente(),
            'arretrato' => self::arretrato(),
            'lavori_in_attesa' => self::lavoriInAttesa(),
            'lavoro_piu_vecchio' => self::lavoroPiuVecchio()?->toIso8601String(),
            'email_ferme' => self::emailFerme(),
            'email_ferme_dal' => self::emailFermeDal()?->toIso8601String(),
            'ultimo_battito' => self::ultimoBattito()?->toIso8601String(),
            'pianificatore_interno' => self::pianificatoreInternoAcceso(),
            'minuti_per_vivo' => self::MINUTI_PER_VIVO,
            'minuti_per_arretrato' => self::MINUTI_PER_ARRETRATO,
        ];
    }

    private static function lavoriLiberi(): \Illuminate\Database\Query\Builder
    {
        return DB::table((string) config('queue.connections.database.table', 'jobs'))
            ->whereNull('reserved_at')
            ->where('available_at', '<=', now()->timestamp);
    }
}
