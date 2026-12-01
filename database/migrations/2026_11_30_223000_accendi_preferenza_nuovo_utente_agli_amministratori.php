<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * 1.12.0 (decisioni 880 (1) e 885): l'email di un nuovo utente registrato ora segue la preferenza «Nuovo utente registrato», e senza la riga vale spenta.
 * Prima andava a tutti gli amministratori: perché quelli di oggi continuino a riceverla, la preferenza si accende a tutti, sia a chi non ha la riga sia a chi
 * ce l'ha spenta (la pagina «Notifiche» salvava ogni volta tutte le voci e la preferenza non era letta: quella riga spenta non era una scelta). Per la stessa
 * ragione si tolgono le righe spente di chi non è amministratore (il collaboratore che aveva salvato la pagina): non avevano effetto, e promosso più tardi la
 * troverebbe spenta senza averlo scelto. Le righe accese degli altri restano.
 *
 * **Una volta sola.** Dopo la prima esecuzione una riga spenta è una scelta, e la migrazione può rieseguirsi: le prove la rilanciano, e su MySQL succede se
 * l'aggiornamento si interrompe prima che `migrations` la registri. Il segno «già fatta» è la riga `una_tantum.preferenza_nuovo_utente_accesa` di
 * `settings`, scritta con il `migrator` del pacchetto in un gruppo che nessuna classe di impostazioni legge. Preferenze e segno stanno nella stessa
 * transazione (solo righe, nessun cambio di struttura): o ci sono tutti e due o nessuno dei due. Il segno si scrive per ultimo, così anche dove le tabelle
 * non hanno le transazioni un'interruzione porta a rifare, non a saltare. Lo scrive anche un'installazione nuova, che non ha ancora amministratori.
 *
 * Solo dati. Nel dataset di `UpgradeMigrationsRerunTest`. Tornando indietro le preferenze e il segno restano: le righe non si distinguono da quelle salvate
 * dalla pagina, e rifacendola dopo non deve riaccendere.
 */
return new class extends SettingsMigration
{
    private const TIPO = 'new_user';

    private const GIA_FATTA = 'una_tantum.preferenza_nuovo_utente_accesa';

    public function up(): void
    {
        foreach (['notification_preferences', 'users', 'roles', 'model_has_roles', 'settings'] as $tabella) {
            if (! Schema::hasTable($tabella)) {
                return;
            }
        }

        if ($this->migrator->exists(self::GIA_FATTA)) {
            return;
        }

        DB::transaction(function () {
            $adesso = now();

            // Le righe spente degli amministratori.
            DB::table('notification_preferences')
                ->where('type', self::TIPO)
                ->where('enabled', false)
                ->whereExists($this->eAmministratore('notification_preferences.user_id'))
                ->update(['enabled' => true, 'updated_at' => $adesso]);

            // Le righe spente di chi non è amministratore: senza effetto finché non lo diventa, e allora la preferenza si accende da sé.
            $amministratori = DB::table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_has_roles.model_type', (new \App\Models\User())->getMorphClass())
                ->where('roles.name', 'amministratore')
                ->pluck('model_has_roles.model_id');
            DB::table('notification_preferences')
                ->where('type', self::TIPO)
                ->where('enabled', false)
                ->whereNotIn('user_id', $amministratori)
                ->delete();

            // Una riga dove manca, in un'istruzione sola (INSERT … SELECT con NOT EXISTS). Niente `insertOrIgnore`: su MySQL diventa un INSERT IGNORE,
            // che tace anche gli altri errori. Un errore vero ferma la migrazione.
            DB::table('notification_preferences')->insertUsing(
                ['user_id', 'type', 'enabled', 'created_at', 'updated_at'],
                DB::table('users')
                    ->select('users.id')
                    ->selectRaw('?, ?, ?, ?', [self::TIPO, true, $adesso, $adesso])
                    ->whereExists($this->eAmministratore('users.id'))
                    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('notification_preferences')
                        ->whereColumn('notification_preferences.user_id', 'users.id')
                        ->where('notification_preferences.type', self::TIPO))
            );

            $this->migrator->add(self::GIA_FATTA, true);
        });
    }

    public function down(): void
    {
    }

    /** La condizione «l'utente indicato dalla colonna ha il ruolo di amministratore», da mettere in un `whereExists`. */
    private function eAmministratore(string $colonnaUtente): \Closure
    {
        return fn ($q) => $q->selectRaw('1')->from('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->whereColumn('model_has_roles.model_id', $colonnaUtente)
            ->where('model_has_roles.model_type', (new \App\Models\User())->getMorphClass())
            ->where('roles.name', 'amministratore');
    }
};
