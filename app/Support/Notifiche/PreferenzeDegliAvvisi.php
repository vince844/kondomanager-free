<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Notifiche;

use App\Models\User;
use App\Support\PortaleCondomini;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Se un avviso per email è acceso per una persona: la regola sola, letta da chi sceglie i destinatari, da chi rilegge la scelta quando la coda
 * manda, dalla pagina dello studio e dalla pagina del portale (1.13.0-beta.5, tappa 11, decisione 1479).
 *
 * Una riga salvata in `notification_preferences` vale com'è. Senza riga:
 * - se il tipo **eredita** da un altro (`eredita` in `config/notifications.php`), vale la riga salvata di quell'altro: chi aveva spento i commenti
 *   delle segnalazioni non riceve le risposte dello studio, che fino a ieri erano commenti come gli altri («chi ha già scelto resta com'è»);
 * - altrimenti vale il **predefinito** del tipo (`predefinito`), acceso per le quattro voci dell'essenziale del portale, spento per tutti gli altri:
 *   quello di prima, «senza riga = spento».
 *
 * **A portale spento il predefinito non vale per l'invio** ({@see accesa()}, {@see soloAccesi()}): parte solo ciò che la persona ha acceso lei, con la
 * sua riga o con quella del tipo da cui eredita. Il caso: il portale è spento, lo studio commenta la segnalazione di Marta, che non ha mai scelto; Marta
 * non riceve l'email, come prima della 1.13.0-beta.5. Le email di sistema delle richieste dal portale non passano di qui. La pagina «Avvisi per email»
 * legge {@see scelte()}, con il predefinito anche a portale spento: mostra la scelta della persona, che non cambia con l'interruttore dello studio.
 */
final class PreferenzeDegliAvvisi
{
    /** Tutti i tipi dichiarati, dei tre gruppi (lo studio, gli amministratori, il portale). @return array<string, array<string, mixed>> */
    public static function tipi(): array
    {
        $config = (array) config('notifications.types', []);

        return array_merge($config['common'] ?? [], $config['admin'] ?? [], $config['portale'] ?? []);
    }

    /** Il predefinito del tipo, senza una scelta salvata (1479). */
    public static function predefinito(string $tipo): bool
    {
        return (bool) (self::tipi()[$tipo]['predefinito'] ?? false);
    }

    /** Il tipo da cui questo eredita la scelta salvata, se ce n'è uno. */
    public static function eredita(string $tipo): ?string
    {
        $padre = self::tipi()[$tipo]['eredita'] ?? null;

        return is_string($padre) && $padre !== $tipo ? $padre : null;
    }

    /**
     * L'avviso parte per la persona? La riga, poi quella del tipo da cui eredita, poi il predefinito, che a portale spento non vale. Lo leggono chi
     * sceglie i destinatari e chi rilegge la scelta quando la coda manda.
     */
    public static function accesa(User|int $utente, string $tipo): bool
    {
        return self::leggi($utente, [$tipo], self::ilPredefinitoVale($tipo))[$tipo];
    }

    /**
     * Le scelte della persona per più tipi, come le mostra la pagina, con una domanda sola al database: la riga, poi quella del tipo da cui eredita,
     * poi il predefinito, anche a portale spento.
     *
     * @param  list<string>  $tipi
     * @return array<string, bool>
     */
    public static function scelte(User|int $utente, array $tipi): array
    {
        return self::leggi($utente, $tipi, true);
    }

    /**
     * @param  list<string>  $tipi
     * @return array<string, bool>
     */
    private static function leggi(User|int $utente, array $tipi, bool $conIlPredefinito): array
    {
        $id = $utente instanceof User ? (int) $utente->getKey() : $utente;
        $cercati = array_values(array_unique(array_merge($tipi, array_filter(array_map(fn ($t) => self::eredita($t), $tipi)))));
        $salvate = DB::table('notification_preferences')->where('user_id', $id)->whereIn('type', $cercati)
            ->pluck('enabled', 'type')->map(fn ($v) => (bool) $v)->all();

        $scelte = [];
        foreach ($tipi as $tipo) {
            $padre = self::eredita($tipo);
            $scelte[$tipo] = $salvate[$tipo] ?? ($padre !== null && array_key_exists($padre, $salvate) ? $salvate[$padre] : $conIlPredefinito && self::predefinito($tipo));
        }

        return $scelte;
    }

    /** Il predefinito del tipo vale per l'invio: c'è, e il portale è acceso. */
    private static function ilPredefinitoVale(string $tipo): bool
    {
        return self::predefinito($tipo) && (bool) rescue(fn () => PortaleCondomini::acceso(), true, false);
    }

    /**
     * Restringe una domanda sugli utenti a chi ha l'avviso acceso, con la stessa regola di {@see accesa()}: a portale spento il predefinito non vale.
     *
     * @param  Builder<\Illuminate\Database\Eloquent\Model>  $utenti  una domanda sulla tabella `users`
     */
    public static function soloAccesi(Builder $utenti, string $tipo): Builder
    {
        $riga = fn (string $t, ?bool $accesa = null) => fn ($q) => $q->where('type', $t)->when($accesa !== null, fn ($q) => $q->where('enabled', $accesa));
        $padre = self::eredita($tipo);
        $predefinito = self::ilPredefinitoVale($tipo);

        return $utenti->where(function ($q) use ($riga, $tipo, $padre, $predefinito) {
            $q->whereHas('notificationPreferences', $riga($tipo, true))
                ->orWhere(function ($q) use ($riga, $tipo, $padre, $predefinito) {
                    $q->whereDoesntHave('notificationPreferences', $riga($tipo));
                    if ($padre !== null) {
                        $q->where(function ($q) use ($riga, $padre, $predefinito) {
                            $q->whereHas('notificationPreferences', $riga($padre, true));
                            if ($predefinito) {
                                $q->orWhereDoesntHave('notificationPreferences', $riga($padre));
                            }
                        });
                    } elseif (! $predefinito) {
                        // Senza riga e spento di serie: nessuno.
                        $q->whereRaw('1 = 0');
                    }
                });
        });
    }
}
