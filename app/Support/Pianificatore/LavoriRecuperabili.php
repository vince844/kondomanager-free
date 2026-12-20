<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Pianificatore;

use Cron\CronExpression;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Il recupero dei lavori a orario saltati: un portatile chiuso alle 04:00 UTC, un contenitore fermo a cavallo di un orario. Laravel guarda solo se un lavoro
 * è dovuto in questo minuto (`Event::isDue()`): quello saltato non torna. Qui ogni lavoro di {@see NOMI} scrive un segno quando parte; il lavoro
 * `recupero-lavori-saltati`, ogni minuto e registrato per ultimo, esegue una volta quello il cui ultimo orario dovuto (letto con il suo fuso) è dopo il segno.
 *
 * - Saltato più giorni di fila: una sola esecuzione (il segno si scrive alla partenza).
 * - La prima volta, senza un segno, si scrive il segno e non si esegue niente: un'installazione nuova non fa tutto insieme.
 * - I filtri del lavoro valgono (il ripristino in corso lo ferma) e anche il blocco contro le sovrapposizioni.
 * - I lavori di ogni minuto o di ogni cinque minuti non si recuperano: girano al primo giro utile. Nemmeno `update-cron-ips`.
 */
final class LavoriRecuperabili
{
    /** @var list<string> */
    public const NOMI = ['check-updates', 'system-prune', 'pulizia-cache-scaduta', 'conserva-registro-modifiche', 'promemoria-convocazioni'];

    private const PREFISSO = 'pianificatore_ultimo_giro:';

    public static function segna(string $nome, ?Carbon $quando = null): void
    {
        Cache::forever(self::PREFISSO.$nome, ($quando ?? now())->getTimestamp());
    }

    /**
     * I segni di tutti i lavori, per rimetterli dopo uno svuotamento delle cache ({@see rimetti()}): alla fine di un aggiornamento `optimize:clear` li
     * toglierebbe, e al giro dopo il recupero scriverebbe solo il segno, senza recuperare niente.
     *
     * @return array<string, int>
     */
    public static function segni(): array
    {
        $segni = [];
        foreach (self::NOMI as $nome) {
            $valore = rescue(fn () => Cache::get(self::PREFISSO.$nome), null, false);
            if (is_numeric($valore)) {
                $segni[$nome] = (int) $valore;
            }
        }

        return $segni;
    }

    /** @param array<string, int> $segni */
    public static function rimetti(array $segni): void
    {
        foreach ($segni as $nome => $quando) {
            if (in_array($nome, self::NOMI, true) && Cache::get(self::PREFISSO.$nome) === null) {
                Cache::forever(self::PREFISSO.$nome, (int) $quando);
            }
        }
    }

    public static function ultimoGiro(string $nome): ?Carbon
    {
        $valore = Cache::get(self::PREFISSO.$nome);

        return is_numeric($valore) ? Carbon::createFromTimestamp((int) $valore) : null;
    }

    /** Aggancia il segno alla partenza di ogni lavoro recuperabile: lo chiama `routes/console.php` dopo averli registrati. */
    public static function agganciaISegni(Schedule $schedule): void
    {
        foreach ($schedule->events() as $evento) {
            if (in_array($evento->description, self::NOMI, true)) {
                $nome = (string) $evento->description;
                $evento->before(fn () => self::segna($nome));
            }
        }
    }

    /** L'ultimo orario in cui il lavoro era dovuto, prima di adesso, con il suo fuso. */
    public static function ultimoDovuto(Event $evento): Carbon
    {
        $fuso = $evento->timezone instanceof \DateTimeZone ? $evento->timezone->getName() : (string) ($evento->timezone ?: config('app.timezone'));
        $precedente = (new CronExpression($evento->expression))->getPreviousRunDate(now()->setTimezone($fuso), 0, true, $fuso);

        return Carbon::instance($precedente)->utc();
    }

    /** Il giro del recupero: esegue una volta i lavori saltati. Dice quali. @return list<string> */
    public static function recupera(Schedule $schedule): array
    {
        $eseguiti = [];
        foreach ($schedule->events() as $evento) {
            $nome = (string) $evento->description;
            if (! in_array($nome, self::NOMI, true)) {
                continue;
            }
            $ultimo = self::ultimoGiro($nome);
            if ($ultimo === null) {
                self::segna($nome);

                continue;
            }
            if ($ultimo->greaterThanOrEqualTo(self::ultimoDovuto($evento)) || ! $evento->filtersPass(app())) {
                continue;
            }
            try {
                // Il registro dei giri lo scrive come recuperato, sull'orario saltato (decisione 1053).
                RegistroDeiGiri::comeRecupero(fn () => $evento->run(app()));
                $eseguiti[] = $nome;
            } catch (\Throwable $e) {
                self::segna($nome);
                Log::error('Recupero del lavoro pianificato non riuscito', ['lavoro' => $nome, 'errore' => $e->getMessage()]);
            }
        }

        return $eseguiti;
    }
}
