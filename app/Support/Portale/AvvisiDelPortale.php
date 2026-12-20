<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Portale;

use App\Enums\NotificationType as T;
use App\Enums\Role;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Services\NotificationPreferenceService;
use App\Support\Notifiche\PreferenzeDegliAvvisi;

/**
 * «Avvisi per email» del profilo del portale (1.13.0-beta.5, tappa 11): le dieci voci della pagina, in parole del condòmino, e i tipi del gestionale
 * dietro ciascuna (decisione 1478: i tipi che la pagina non nomina seguono la voce vicina).
 *
 * - Una voce si vede se la persona può ricevere almeno uno dei suoi tipi (il permesso del tipo; mai un tipo `solo_amministratori` a chi non lo è).
 * - Una voce accende o spegne tutti i suoi tipi che la persona può ricevere, e nessun altro; è accesa se lo sono tutti.
 * - La scelta veloce la calcola il server dalle voci: `tutti`, `nessuno`, `essenziale` (accese esattamente le voci dell'essenziale che la persona
 *   vede), altrimenti `su_misura`. Senza una scelta salvata vale il predefinito del tipo ({@see PreferenzeDegliAvvisi}, decisione 1479): per chi
 *   non ha mai scelto è `essenziale`.
 * - «Lo studio risponde» e «Il commento di un vicino» dividono il commento nuovo di una segnalazione secondo chi lo scrive
 *   ({@see \App\Services\CommentoNotificationService::tipoPerChiRiceve()}).
 */
final class AvvisiDelPortale
{
    /** I gruppi della pagina e le loro voci, nell'ordine della bozza. */
    public const GRUPPI = [
        'bacheca' => ['comunicazione_nuova', 'comunicazione_da_confermare', 'commento_comunicazione'],
        'segnalazioni' => ['studio_risponde', 'a_che_punto', 'commento_vicino'],
        'assemblee' => ['assemblea_nel_portale', 'delega', 'verbale'],
        'rate' => ['bonifico'],
    ];

    /** Le voci dell'essenziale (decisione 700 (4)). */
    public const ESSENZIALE = ['comunicazione_da_confermare', 'studio_risponde', 'delega', 'bonifico'];

    /** La voce => i tipi del gestionale (1478). @var array<string, list<T>> */
    public const VOCI = [
        'comunicazione_nuova' => [T::NEW_COMMUNICATION, T::APPROVED_COMMUNICATION, T::UPDATED_COMMUNICATION,
            T::NEW_ARCHIVE_DOCUMENT, T::APPROVED_ARCHIVE_DOCUMENT, T::UPDATED_ARCHIVE_DOCUMENT],
        'comunicazione_da_confermare' => [T::COMMUNICATION_TO_CONFIRM],
        'commento_comunicazione' => [T::NEW_COMMUNICATION_COMMENT, T::COMMUNICATION_COMMENT_APPROVED, T::COMMUNICATION_COMMENT_HIDDEN,
            T::COMMUNICATION_COMMENT_REMOVED],
        'studio_risponde' => [T::NEW_COMMENT_FROM_STUDIO],
        'a_che_punto' => [T::UPDATED_TICKET, T::NEW_TICKET, T::APPROVED_TICKET, T::NEW_ATTACHMENT, T::ATTACHMENT_APPROVED, T::ATTACHMENT_DELETED],
        'commento_vicino' => [T::NEW_COMMENT, T::COMMENT_APPROVED, T::COMMENT_HIDDEN, T::COMMENT_REMOVED],
        'assemblea_nel_portale' => [T::MEETING_IN_PORTAL],
        'delega' => [T::MEETING_PROXY],
        'verbale' => [T::MEETING_MINUTES],
        'bonifico' => [T::TRANSFER_REVIEWED],
    ];

    /**
     * Gli avvisi della persona per la pagina: `{scelta, gruppi, email, cambia_url}`.
     *
     * @return array{scelta: string, gruppi: list<array{gruppo: string, voci: list<array{voce: string, acceso: bool}>}>, email: string, cambia_url: string}
     */
    public static function perLaPagina(User $utente): array
    {
        $accese = self::vociAccese($utente);
        $gruppi = [];
        foreach (self::GRUPPI as $gruppo => $voci) {
            $righe = [];
            foreach ($voci as $voce) {
                if (array_key_exists($voce, $accese)) {
                    $righe[] = ['voce' => $voce, 'acceso' => $accese[$voce]];
                }
            }
            if ($righe !== []) {
                $gruppi[] = ['gruppo' => $gruppo, 'voci' => $righe];
            }
        }

        return [
            'scelta' => self::scelta($accese),
            'gruppi' => $gruppi,
            'email' => (string) $utente->email,
            'cambia_url' => route('user.profilo.avvisi.update'),
        ];
    }

    /** Le voci che la persona vede, nell'ordine della pagina. @return list<string> */
    public static function vociVisibili(User $utente): array
    {
        return array_keys(self::tipiVisibiliPerVoce($utente));
    }

    /**
     * Accende o spegne una voce: tutti i suoi tipi che la persona può ricevere, e solo quelli.
     *
     * Un tipo di un'altra voce che eredita da uno di questi (`eredita`, {@see PreferenzeDegliAvvisi}) e non ha ancora una riga sua prima riceve la
     * riga con il valore di adesso: così non cambia con la voce toccata. Il caso: Marta non ha mai scelto e «Lo studio risponde» è acceso di serie;
     * accende e poi spegne «Il commento di un vicino», e «Lo studio risponde» resta acceso. Chi aveva spento «nuovo commento» prima della pagina nuova
     * e accende «Il commento di un vicino» tiene «Lo studio risponde» spento.
     */
    public static function cambiaLaVoce(User $utente, string $voce, bool $acceso): void
    {
        $perVoce = self::tipiVisibiliPerVoce($utente);
        $tipi = $perVoce[$voce] ?? [];
        $eredi = array_values(array_filter(array_merge([], ...array_values($perVoce)),
            fn (string $t) => ! in_array($t, $tipi, true) && in_array(PreferenzeDegliAvvisi::eredita($t), $tipi, true)));
        if ($eredi !== []) {
            $conLaRiga = NotificationPreference::query()->where('user_id', $utente->getKey())->whereIn('type', $eredi)->pluck('type')->all();
            $senzaRiga = array_values(array_diff($eredi, $conLaRiga));
            foreach ($senzaRiga === [] ? [] : PreferenzeDegliAvvisi::scelte($utente, $senzaRiga) as $tipo => $adesso) {
                NotificationPreference::query()->updateOrCreate(['user_id' => $utente->getKey(), 'type' => $tipo], ['enabled' => $adesso]);
            }
        }

        foreach ($tipi as $tipo) {
            NotificationPreference::query()->updateOrCreate(['user_id' => $utente->getKey(), 'type' => $tipo], ['enabled' => $acceso]);
        }
    }

    /** La scelta veloce: `tutti`, `essenziale` o `nessuno`. */
    public static function scegli(User $utente, string $scelta): void
    {
        foreach (self::vociVisibili($utente) as $voce) {
            self::cambiaLaVoce($utente, $voce, match ($scelta) {
                'tutti' => true,
                'nessuno' => false,
                default => in_array($voce, self::ESSENZIALE, true),
            });
        }
    }

    /** La voce => accesa, per le voci che la persona vede. @return array<string, bool> */
    public static function vociAccese(User $utente): array
    {
        $perVoce = self::tipiVisibiliPerVoce($utente);
        $scelte = PreferenzeDegliAvvisi::scelte($utente, array_values(array_unique(array_merge([], ...array_values($perVoce)))));

        return array_map(fn (array $tipi) => collect($tipi)->every(fn (string $t) => $scelte[$t] ?? false), $perVoce);
    }

    /** @param array<string, bool> $accese */
    private static function scelta(array $accese): string
    {
        $on = array_keys(array_filter($accese));
        $tutte = array_keys($accese);
        sort($on);
        $essenziale = array_values(array_intersect($tutte, self::ESSENZIALE));
        sort($essenziale);

        return match (true) {
            $tutte !== [] && count($on) === count($tutte) => 'tutti',
            $on === [] => 'nessuno',
            $on === $essenziale => 'essenziale',
            default => 'su_misura',
        };
    }

    /**
     * Per ogni voce, i tipi che la persona può ricevere; le voci senza nessun tipo non ci sono.
     *
     * @return array<string, list<string>>
     */
    private static function tipiVisibiliPerVoce(User $utente): array
    {
        $tipi = PreferenzeDegliAvvisi::tipi();
        $amministratore = $utente->hasRole(Role::AMMINISTRATORE->value);
        $puo = function (string $tipo) use ($tipi, $utente, $amministratore): bool {
            $meta = $tipi[$tipo] ?? null;
            if ($meta === null || (($meta['solo_amministratori'] ?? false) && ! $amministratore)) {
                return false;
            }
            if (! isset($meta['permission'])) {
                return true;
            }

            return collect(NotificationPreferenceService::permessi($meta['permission']))
                ->contains(fn (string $permesso) => rescue(fn () => $utente->checkPermissionTo($permesso), false, false));
        };

        $perVoce = [];
        foreach (self::GRUPPI as $voci) {
            foreach ($voci as $voce) {
                $visibili = array_values(array_filter(array_map(fn (T $t) => $t->value, self::VOCI[$voce]), $puo));
                if ($visibili !== []) {
                    $perVoce[$voce] = $visibili;
                }
            }
        }

        return $perVoce;
    }
}
