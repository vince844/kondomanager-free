<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Pianificatore;

use Closure;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Il registro dei giri del pianificatore (decisione 1053): ciò che serve alla scheda «Pianificatore» della dashboard per dire quando ha girato e
 * com'è andato ogni lavoro. Lo legge `SchedaDelPianificatore`.
 *
 * - **Un segno per minuto**: il battito ({@see StatoDelPianificatore::battiOra()}) aggiunge un giro all'ora in corso, al più uno al minuto anche se nello
 *   stesso minuto girano il cron e il pianificatore alle richieste.
 * - **Gli esiti dei lavori a orario** (di ogni giorno, di ogni settimana): una riga quando partono, con l'orario che coprono, e l'esito quando finiscono.
 *   Il recupero di un lavoro saltato ({@see LavoriRecuperabili::recupera()}) scrive la riga come recuperata, con l'orario saltato.
 * - **I lavori di ogni minuto** e di ogni cinque minuti non hanno righe (sarebbero decine di migliaia al mese): il loro ultimo giro e il suo esito stanno
 *   nella cache.
 * - **30 giorni**: una volta al giorno il primo segno toglie ciò che è più vecchio.
 *
 * Niente di quello che scrive può fermare un lavoro: ogni scrittura è dentro `rescue`, e una tabella che non c'è ancora (il codice nuovo prima delle
 * migrazioni, durante un aggiornamento) non scrive niente.
 *
 * Le due tabelle, `pianificatore_ore` e `pianificatore_esiti`, si scrivono per nome: la guardia del registro delle modifiche legge il nome nel testo
 * (`GuardiaDelRegistroTest`), e con una costante non saprebbe che non sono tabelle del registro.
 */
final class RegistroDeiGiri
{
    public const GIORNI = 30;

    /**
     * I lavori della scheda, nell'ordine in cui li mostra: prima quelli di ogni minuto, poi quelli di ogni giorno per orario, poi quello della domenica.
     * Il battito, il recupero, il worker degli hosting condivisi e i lavori dell'istanza non ci sono: non sono lavori dello studio.
     * Non c'è `update-cron-ips`: dalla 1.13.0-beta.3 (Coda 1007) parte solo con il cron esterno acceso, e dove il suo filtro non passa non nasce una
     * riga: il suo orario si conterebbe «saltato» ogni giorno.
     *
     * @var list<string>
     */
    public const LAVORI = [
        'pubblica-comunicazioni-programmate',
        'sigilla-registro-modifiche',
        'system-prune',
        'conserva-registro-modifiche',
        'check-updates',
        'promemoria-convocazioni',
        'pulizia-cache-scaduta',
    ];

    private const PREFISSO_MINUTO = 'pianificatore_minuto_segnato:';

    private const PREFISSO_POTATURA = 'pianificatore_registro_potato:';

    private const PREFISSO_ULTIMO = 'pianificatore_ultimo_esito:';

    private static bool $recupero = false;

    /** @var array<string, int> le righe aperte dei lavori partiti in questo processo, per nome */
    private static array $righeAperte = [];

    /** Un giro in più per l'ora in corso, al più uno al minuto; una volta al giorno toglie ciò che ha più di {@see GIORNI} giorni. */
    public static function segnaIlMinuto(): void
    {
        rescue(function () {
            $adesso = now();
            if (! Cache::add(self::PREFISSO_MINUTO.$adesso->format('YmdHi'), 1, 180)) {
                return;
            }
            DB::table('pianificatore_ore')->upsert(
                [['ora' => $adesso->copy()->utc()->startOfHour()->format('Y-m-d H:i:s'), 'giri' => 1]],
                ['ora'],
                ['giri' => DB::raw('giri + 1')],
            );
            if (Cache::add(self::PREFISSO_POTATURA.$adesso->format('Ymd'), 1, 60 * 60 * 48)) {
                self::pota();
            }
        }, null, false);
    }

    /** Toglie le ore e gli esiti più vecchi di {@see GIORNI} giorni (più uno: il primo giorno della finestra resta intero). */
    public static function pota(): void
    {
        $limite = now()->utc()->subDays(self::GIORNI + 1)->startOfDay()->format('Y-m-d H:i:s');
        DB::table('pianificatore_ore')->where('ora', '<', $limite)->delete();
        DB::table('pianificatore_esiti')->where('partito_il', '<', $limite)->delete();
    }

    /** Aggancia la partenza e la fine di ogni lavoro della scheda: lo chiama `routes/console.php` dopo averli registrati, prima del blocco del ripristino. */
    public static function agganciaGliEsiti(Schedule $schedule): void
    {
        foreach ($schedule->events() as $evento) {
            $nome = (string) $evento->description;
            if (! in_array($nome, self::LAVORI, true)) {
                continue;
            }
            $evento->before(fn () => self::partito($nome, $evento));
            $evento->then(fn () => self::finito($nome, $evento));
        }
    }

    /**
     * Esegue il lavoro come recupero di un orario saltato: la sua riga dice «recuperato» e copre l'ultimo orario dovuto.
     *
     * @template T
     * @param Closure(): T $lavoro
     * @return T
     */
    public static function comeRecupero(Closure $lavoro): mixed
    {
        $prima = self::$recupero;
        self::$recupero = true;
        try {
            return $lavoro();
        } finally {
            self::$recupero = $prima;
        }
    }

    public static function partito(string $nome, Event $evento): void
    {
        rescue(function () use ($nome, $evento) {
            $adesso = now();
            if (! self::aOrario($evento)) {
                Cache::forever(self::PREFISSO_ULTIMO.$nome, ['partito' => $adesso->getTimestamp(), 'esito' => null]);

                return;
            }
            $dovuto = self::$recupero ? LavoriRecuperabili::ultimoDovuto($evento) : $adesso->copy()->startOfMinute();
            self::$righeAperte[$nome] = (int) DB::table('pianificatore_esiti')->insertGetId([
                'lavoro' => $nome,
                'dovuto_il' => $dovuto->copy()->utc()->format('Y-m-d H:i:s'),
                'partito_il' => $adesso->copy()->utc()->format('Y-m-d H:i:s'),
                'recuperato' => self::$recupero,
            ]);
        }, null, false);
    }

    public static function finito(string $nome, Event $evento): void
    {
        rescue(function () use ($nome, $evento) {
            [$esito, $messaggio] = self::esitoDi($evento);
            if (! self::aOrario($evento)) {
                $prima = Cache::get(self::PREFISSO_ULTIMO.$nome);
                Cache::forever(self::PREFISSO_ULTIMO.$nome, [
                    'partito' => is_array($prima) && is_numeric($prima['partito'] ?? null) ? (int) $prima['partito'] : now()->getTimestamp(),
                    'esito' => $esito,
                ]);

                return;
            }
            $id = self::$righeAperte[$nome] ?? null;
            unset(self::$righeAperte[$nome]);
            if ($id === null) {
                return;
            }
            DB::table('pianificatore_esiti')->where('id', $id)->update([
                'finito_il' => now()->utc()->format('Y-m-d H:i:s'),
                'esito' => $esito,
                'messaggio' => $messaggio,
            ]);
        }, null, false);
    }

    /**
     * L'ultimo giro di un lavoro di ogni minuto, dalla cache: quando è partito e com'è finito (`null` finché gira o se non si sa).
     *
     * @return array{partito: Carbon, esito: ?string}|null
     */
    public static function ultimoDiOgniMinuto(string $nome): ?array
    {
        $valore = rescue(fn () => Cache::get(self::PREFISSO_ULTIMO.$nome), null, false);
        if (! is_array($valore) || ! is_numeric($valore['partito'] ?? null)) {
            return null;
        }
        $esito = $valore['esito'] ?? null;

        return ['partito' => Carbon::createFromTimestamp((int) $valore['partito']), 'esito' => is_string($esito) ? $esito : null];
    }

    /**
     * Quanto spesso gira un lavoro, dalla sua espressione cron: `minuti` (con ogni quanti), `giorno`, `settimana`; `altro` per tutto il resto.
     *
     * @return array{0: string, 1: ?int}
     */
    public static function frequenza(Event $evento): array
    {
        $parti = preg_split('/\s+/', trim((string) $evento->expression)) ?: [];
        if (count($parti) !== 5) {
            return ['altro', null];
        }
        [$minuto, $ora, $giornoDelMese, $mese, $giornoDellaSettimana] = $parti;
        if ($ora === '*' && $giornoDelMese === '*' && $mese === '*' && $giornoDellaSettimana === '*') {
            if ($minuto === '*') {
                return ['minuti', 1];
            }
            if (preg_match('#^\*/(\d+)$#', $minuto, $m) === 1) {
                return ['minuti', (int) $m[1]];
            }
        }
        if (ctype_digit($minuto) && ctype_digit($ora) && $giornoDelMese === '*' && $mese === '*') {
            if ($giornoDellaSettimana === '*') {
                return ['giorno', null];
            }
            if (ctype_digit($giornoDellaSettimana)) {
                return ['settimana', null];
            }
        }

        return ['altro', null];
    }

    /** I lavori di ogni giorno e di ogni settimana: quelli che hanno un orario, e una riga per ogni volta che partono. */
    public static function aOrario(Event $evento): bool
    {
        return in_array(self::frequenza($evento)[0], ['giorno', 'settimana'], true);
    }

    /**
     * Com'è finito il lavoro: «non_riuscito» se ha sollevato un'eccezione (con il suo messaggio), se il suo codice d'uscita non è zero o se il comando
     * che lancia è finito con un codice diverso da zero; altrimenti «fatto». L'eccezione e il risultato di un lavoro `Schedule::call` sono protetti
     * nell'evento di Laravel: si leggono da dentro, e se un giorno non ci fossero più resta il codice d'uscita.
     *
     * @return array{0: string, 1: ?string}
     */
    private static function esitoDi(Event $evento): array
    {
        $eccezione = rescue(fn () => (fn () => $this->exception ?? null)->call($evento), null, false);
        if ($eccezione instanceof \Throwable) {
            return ['non_riuscito', self::breve($eccezione->getMessage())];
        }
        if ((int) $evento->exitCode !== 0) {
            return ['non_riuscito', null];
        }
        $risultato = rescue(fn () => (fn () => $this->result ?? null)->call($evento), null, false);
        if (is_int($risultato) && $risultato !== 0) {
            return ['non_riuscito', "Il comando è finito con il codice {$risultato}."];
        }

        return ['fatto', null];
    }

    private static function breve(string $messaggio): ?string
    {
        $riga = trim((string) strtok($messaggio, "\n"));

        return $riga === '' ? null : mb_strimwidth($riga, 0, 300, '…');
    }
}
