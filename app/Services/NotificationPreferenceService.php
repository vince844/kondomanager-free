<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services;

use App\Enums\NotificationType;
use App\Enums\Role;
use App\Models\NotificationPreference;
use App\Models\User;

class NotificationPreferenceService
{
    public function getVisibleNotificationTypes(User $user): array
    {
        $config = config('notifications.types');
        $merged = array_merge($config['common'], $config['admin'] ?? []);

        return collect($merged)
            ->except($this->tipiRiservatiNegati($user))
            ->filter(function ($meta) use ($user) {
                if (!isset($meta['permission'])) {
                    return true; 
                }

                // Coda 683 (3): un tipo può valere per più permessi (gli allegati di segnalazioni e comunicazioni): basta averne uno. Un permesso
                // che a database non c'è vale «no», non un errore.
                return collect(self::permessi($meta['permission']))
                    ->contains(fn (string $permesso) => $user->checkPermissionTo($permesso));
            })
            ->toArray();
    }

    /**
     * I tipi riservati agli amministratori (`solo_amministratori` nella configurazione) che questo utente non è: la pagina «Notifiche» non li mostra e il
     * salvataggio non li accetta (decisione 884 (2): l'avviso va solo a loro, il permesso non basta).
     *
     * @return list<string>
     */
    public function tipiRiservatiNegati(User $user): array
    {
        if ($user->hasRole(Role::AMMINISTRATORE->value)) {
            return [];
        }

        $config = config('notifications.types');

        return array_keys(array_filter(array_merge($config['common'], $config['admin'] ?? []), fn (array $meta) => $meta['solo_amministratori'] ?? false));
    }

    /**
     * Chi diventa amministratore ha «Nuovo utente registrato» accesa (decisione 884 (1)). Una riga che c'è già non si tocca, quindi chi l'ha spenta resta
     * spento; chi non è amministratore non riceve righe. La chiama `User::assignRole`, da cui passa ogni assegnazione di un ruolo, `syncRoles()` compreso.
     */
    public static function accendiPerLAmministratore(User $user): void
    {
        if (! $user->roles()->where('name', Role::AMMINISTRATORE->value)->exists()) {
            return;
        }

        NotificationPreference::firstOrCreate(
            ['user_id' => $user->getKey(), 'type' => NotificationType::NEW_USER->value],
            ['enabled' => true],
        );
    }

    /**
     * I nomi dei permessi di un tipo di notifica: uno solo o un elenco, di cui basta averne uno.
     *
     * @return list<string>
     */
    public static function permessi(mixed $permesso): array
    {
        return array_values(array_map(fn ($p) => $p instanceof \BackedEnum ? (string) $p->value : (string) $p, is_array($permesso) ? $permesso : [$permesso]));
    }
}
