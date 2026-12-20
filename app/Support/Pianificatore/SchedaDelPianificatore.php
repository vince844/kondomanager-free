<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Pianificatore;

use App\Enums\Permission;
use App\Models\User;
use Cron\CronExpression;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * I dati della scheda «Pianificatore» della dashboard (decisione 1053), letti dal registro dei giri (`RegistroDeiGiri`) e dallo stato
 * (`StatoDelPianificatore`). Le date vanno in ISO e in UTC: i giorni, le ore e le frasi li scrive la pagina, nel fuso di chi guarda.
 *
 * - **Le ore**: i segni degli ultimi 7 giorni (un'ora senza segno non ha girato) e da quando c'è il registro, perché le ore di prima non sono «ferme».
 * - **Gli esiti** dei lavori a orario negli ultimi 30 giorni (o da quando c'è il registro): ogni orario dovuto è fatto, recuperato, non riuscito o
 *   saltato. Un orario è coperto dalla prima riga il cui orario dovuto cade fra lui e l'orario dopo: il recupero scrive l'orario saltato, quindi un
 *   portatile chiuso tre giorni dà due orari saltati e uno recuperato. Un lavoro partito da più di sei ore e mai finito si conta non riuscito.
 * - **I lavori, uno per uno**: quanto spesso, l'ultima volta, la prossima e l'esito di adesso; per quelli di ogni minuto l'ultimo giro è nella cache,
 *   e a pianificatore fermo l'esito è «fermo».
 *
 * Il messaggio dell'ultimo non riuscito e i collegamenti alle impostazioni arrivano solo a chi gestisce le impostazioni generali: un messaggio d'errore
 * può portare un percorso o un pezzo di query.
 */
final class SchedaDelPianificatore
{
    /** Un lavoro partito da più di tante ore e mai finito: interrotto, si conta non riuscito. */
    private const ORE_PER_INTERROTTO = 6;

    /** Un orario dovuto da meno di tanti minuti non è ancora saltato: il giro che lo fa parte entro il minuto. */
    private const MINUTI_DI_TOLLERANZA = 2;

    /** @return array<string, mixed> */
    public static function per(?User $utente, ?Schedule $schedule = null): array
    {
        $schedule ??= self::laPianificazione();
        $puo = $utente !== null && (bool) rescue(fn () => $utente->can(Permission::MANAGE_GENERAL_SETTINGS->value), false, false);
        $adesso = now()->utc();

        $registroDal = self::registroDal();
        // Senza registro (appena aggiornato, dopo un ripristino, senza le tabelle) non si conta niente: un orario senza la sua riga non è
        // «saltato» se nessuno guardava. La mappa dice che il registro comincia con il primo giro; l'anello «Ancora nessun orario da contare».
        $inizioEsiti = match (true) {
            $registroDal === null => $adesso->copy(),
            $registroDal->greaterThan($adesso->copy()->subDays(RegistroDeiGiri::GIORNI)) => $registroDal,
            default => $adesso->copy()->subDays(RegistroDeiGiri::GIORNI),
        };

        $stato = StatoDelPianificatore::perLaPagina();
        $eventi = self::eventiDellaScheda($schedule);
        $righe = self::righeDegliEsiti($adesso->copy()->subDays(RegistroDeiGiri::GIORNI + 1));

        $conti = ['fatti' => 0, 'recuperati' => 0, 'saltati' => 0, 'non_riusciti' => 0];
        $lavori = [];
        foreach ($eventi as $nome => $evento) {
            [$frequenza, $ogniMinuti] = RegistroDeiGiri::frequenza($evento);
            $prossima = rescue(fn () => Carbon::instance($evento->nextRunDate($adesso))->utc(), null, false);

            if (RegistroDeiGiri::aOrario($evento)) {
                $mie = $righe->where('lavoro', $nome)->values();
                foreach (self::orariDovuti($evento, $inizioEsiti, $adesso->copy()->subMinutes(self::MINUTI_DI_TOLLERANZA)) as [$dovuto, $dopo]) {
                    $voce = self::esitoDellOrario($mie, $dovuto, $dopo, $adesso);
                    if ($voce !== null) {
                        $conti[$voce]++;
                    }
                }
                $ultima = $mie->sortByDesc('partito_il')->first();
                $lavori[] = [
                    'nome' => $nome,
                    'frequenza' => $frequenza,
                    'ogni_minuti' => $ogniMinuti,
                    'ultima' => $ultima ? self::iso($ultima->partito_il) : null,
                    'prossima' => $prossima?->toIso8601String(),
                    'esito' => self::esitoDiAdesso($evento, $mie, $registroDal, (bool) $stato['fermo'], $adesso),
                ];

                continue;
            }

            $ultimo = RegistroDeiGiri::ultimoDiOgniMinuto($nome);
            $lavori[] = [
                'nome' => $nome,
                'frequenza' => $frequenza,
                'ogni_minuti' => $ogniMinuti,
                'ultima' => $ultimo ? $ultimo['partito']->utc()->toIso8601String() : null,
                'prossima' => $stato['fermo'] ? null : $prossima?->toIso8601String(),
                'esito' => $stato['fermo'] ? 'fermo' : ($ultimo === null ? null : ($ultimo['esito'] ?? 'in_corso')),
            ];
        }

        $nonRiuscito = $righe
            ->filter(fn ($r) => Carbon::parse($r->partito_il, 'UTC')->greaterThanOrEqualTo($inizioEsiti) && self::nonRiuscita($r, $adesso))
            ->sortByDesc('partito_il')
            ->first();

        return [
            'stato' => [
                'vivo' => (bool) $stato['vivo'],
                'fermo' => (bool) $stato['fermo'],
                'sorgente' => $stato['sorgente'],
                'ultimo_battito' => $stato['ultimo_battito'],
                'ultima_sorgente' => StatoDelPianificatore::ultimaSorgente(),
                'pianificatore_interno' => (bool) $stato['pianificatore_interno'],
                'arretrato' => (bool) $stato['arretrato'],
                'lavori_in_attesa' => (int) $stato['lavori_in_attesa'],
                'lavoro_piu_vecchio' => $stato['lavoro_piu_vecchio'],
                'email_ferme' => (int) $stato['email_ferme'],
                'email_ferme_dal' => $stato['email_ferme_dal'],
            ],
            'adesso' => $adesso->toIso8601String(),
            'registro_dal' => $registroDal?->toIso8601String(),
            'esiti_dal' => $inizioEsiti->toIso8601String(),
            'ore' => self::oreDegliUltimiSetteGiorni($adesso),
            'esiti' => $conti,
            'ultimo_non_riuscito' => $nonRiuscito ? [
                'nome' => (string) $nonRiuscito->lavoro,
                'dovuto_il' => self::iso($nonRiuscito->dovuto_il),
                'messaggio' => $puo && is_string($nonRiuscito->messaggio) ? $nonRiuscito->messaggio : null,
            ] : null,
            'recuperi' => $righe
                ->filter(fn ($r) => (bool) $r->recuperato && Carbon::parse($r->partito_il, 'UTC')->greaterThan($adesso->copy()->subDays(7)))
                ->sortBy('partito_il')
                ->map(fn ($r) => ['nome' => (string) $r->lavoro, 'dovuto_il' => self::iso($r->dovuto_il), 'partito_il' => self::iso($r->partito_il)])
                ->values()
                ->all(),
            'lavori' => $lavori,
            'puo_cambiare' => $puo,
            'link_automazione' => $puo ? rescue(fn () => route('impostazioni.cron'), null, false) : null,
            'link_registri' => $puo ? rescue(fn () => route('logs.index'), null, false) : null,
        ];
    }

    /**
     * I lavori pianificati di questa installazione. Li registra `routes/console.php`, che Laravel carica solo quando parte la console: in una richiesta
     * web la pianificazione è vuota. Si avvia la console (una volta per processo, poi non ricarica niente), come fa il pianificatore alle richieste
     * con `Artisan::call('schedule:run')`; i lavori non si registrano due volte.
     */
    private static function laPianificazione(): Schedule
    {
        rescue(fn () => app(\Illuminate\Contracts\Console\Kernel::class)->bootstrap(), null, false);

        return app(Schedule::class);
    }

    /** Da quando c'è il registro: la prima ora segnata (dopo la potatura, una di trenta giorni fa). */
    private static function registroDal(): ?Carbon
    {
        $prima = rescue(fn () => DB::table('pianificatore_ore')->min('ora'), null, false);

        return $prima ? Carbon::parse($prima, 'UTC') : null;
    }

    /** @return list<array{ora: string, giri: int}> */
    private static function oreDegliUltimiSetteGiorni(Carbon $adesso): array
    {
        $dal = $adesso->copy()->subDays(7)->startOfHour()->format('Y-m-d H:i:s');

        return rescue(fn () => DB::table('pianificatore_ore')
            ->where('ora', '>=', $dal)
            ->orderBy('ora')
            ->get(['ora', 'giri'])
            ->map(fn ($r) => ['ora' => self::iso($r->ora), 'giri' => (int) $r->giri])
            ->values()
            ->all(), [], false);
    }

    /** @return Collection<int, object> */
    private static function righeDegliEsiti(Carbon $dal): Collection
    {
        return rescue(fn () => DB::table('pianificatore_esiti')
            ->where('partito_il', '>=', $dal->format('Y-m-d H:i:s'))
            ->orderBy('partito_il')
            ->get(), collect(), false);
    }

    /** @return array<string, Event> i lavori della scheda registrati in questa installazione, nell'ordine della scheda */
    private static function eventiDellaScheda(Schedule $schedule): array
    {
        $perNome = [];
        foreach ($schedule->events() as $evento) {
            $perNome[(string) $evento->description] ??= $evento;
        }
        $eventi = [];
        foreach (RegistroDeiGiri::LAVORI as $nome) {
            if (isset($perNome[$nome])) {
                $eventi[$nome] = $perNome[$nome];
            }
        }

        return $eventi;
    }

    /**
     * Gli orari in cui il lavoro era dovuto fra `$dal` e `$al`, ognuno con quello dopo (l'ultimo con `$al`): letti con il fuso del lavoro.
     *
     * @return list<array{0: Carbon, 1: Carbon}>
     */
    private static function orariDovuti(Event $evento, Carbon $dal, Carbon $al): array
    {
        if ($dal->greaterThanOrEqualTo($al)) {
            return [];
        }
        $fuso = self::fuso($evento);
        $cron = new CronExpression((string) $evento->expression);
        $orari = [];
        $prossimo = Carbon::instance($cron->getNextRunDate($dal->copy()->setTimezone($fuso), 0, true, $fuso))->utc();
        while ($prossimo->lessThanOrEqualTo($al) && count($orari) < 400) {
            $orari[] = $prossimo;
            $prossimo = Carbon::instance($cron->getNextRunDate($prossimo->copy()->setTimezone($fuso), 0, false, $fuso))->utc();
        }

        $coppie = [];
        foreach ($orari as $i => $orario) {
            $coppie[] = [$orario, $orari[$i + 1] ?? $al];
        }

        return $coppie;
    }

    /** La voce dell'anello per un orario dovuto, dalle righe che lo coprono; `null` se il lavoro che lo copre sta ancora girando. */
    private static function esitoDellOrario(Collection $righe, Carbon $dovuto, Carbon $dopo, Carbon $adesso): ?string
    {
        $coprono = $righe->filter(function ($r) use ($dovuto, $dopo) {
            $quando = Carbon::parse($r->dovuto_il, 'UTC');

            return $quando->greaterThanOrEqualTo($dovuto) && $quando->lessThan($dopo);
        });
        if ($coprono->isEmpty()) {
            return 'saltati';
        }
        if ($coprono->contains(fn ($r) => $r->esito === 'fatto' && ! $r->recuperato)) {
            return 'fatti';
        }
        if ($coprono->contains(fn ($r) => $r->esito === 'fatto')) {
            return 'recuperati';
        }
        if ($coprono->contains(fn ($r) => self::nonRiuscita($r, $adesso))) {
            return 'non_riusciti';
        }

        return null;
    }

    /** L'esito di adesso di un lavoro a orario: quello del suo ultimo orario dovuto. */
    private static function esitoDiAdesso(Event $evento, Collection $righe, ?Carbon $registroDal, bool $fermo, Carbon $adesso): ?string
    {
        $fuso = self::fuso($evento);
        $riferimento = $adesso->copy()->subMinutes(self::MINUTI_DI_TOLLERANZA);
        $dovuto = Carbon::instance((new CronExpression((string) $evento->expression))
            ->getPreviousRunDate($riferimento->copy()->setTimezone($fuso), 0, true, $fuso))->utc();

        $coprono = $righe->filter(fn ($r) => Carbon::parse($r->dovuto_il, 'UTC')->greaterThanOrEqualTo($dovuto))->sortByDesc('partito_il');
        $ultima = $coprono->first();
        if ($ultima === null) {
            if ($registroDal === null || $registroDal->greaterThan($dovuto)) {
                // L'orario è di prima del registro: dice l'ultima riga, se c'è.
                $prima = $righe->sortByDesc('partito_il')->first();

                return $prima ? self::esitoDellaRiga($prima, $adesso) : null;
            }

            return $fermo ? 'fermo' : 'saltato';
        }
        if ($coprono->contains(fn ($r) => $r->esito === 'fatto')) {
            return $coprono->contains(fn ($r) => $r->esito === 'fatto' && ! $r->recuperato) ? 'fatto' : 'recuperato';
        }

        return self::esitoDellaRiga($ultima, $adesso);
    }

    private static function esitoDellaRiga(object $riga, Carbon $adesso): string
    {
        if ($riga->esito === 'fatto') {
            return $riga->recuperato ? 'recuperato' : 'fatto';
        }

        return self::nonRiuscita($riga, $adesso) ? 'non_riuscito' : 'in_corso';
    }

    private static function nonRiuscita(object $riga, Carbon $adesso): bool
    {
        if ($riga->esito === 'non_riuscito') {
            return true;
        }

        return $riga->esito === null && Carbon::parse($riga->partito_il, 'UTC')->lessThan($adesso->copy()->subHours(self::ORE_PER_INTERROTTO));
    }

    private static function fuso(Event $evento): string
    {
        return $evento->timezone instanceof \DateTimeZone ? $evento->timezone->getName() : (string) ($evento->timezone ?: config('app.timezone'));
    }

    private static function iso(mixed $data): string
    {
        return Carbon::parse((string) $data, 'UTC')->utc()->toIso8601String();
    }
}
