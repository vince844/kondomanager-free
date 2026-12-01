<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services;

use App\Services\RegistroModifiche\AttiSulleUtenze;
use App\Enums\NotificationType;
use App\Models\User;
use App\Notifications\Users\RegisteredUserNotification;
use App\Settings\GeneralSettings;
use App\Traits\FilterByNotificationPreference;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Enums\Role;
use Spatie\Permission\Models\Role as RoleModel;

class UserRegistrationService
{
    use FilterByNotificationPreference;

    /**
     * Crea l'account di chi si registra dal sito o accetta un invito, con il ruolo dei nuovi iscritti.
     *
     * Con `$daUnInvito` il ruolo dei nuovi iscritti vale solo se è `utente` o `fornitore` (Coda 258): gli inviti
     * portano i codici dei palazzi, cioè sono per i condòmini, e li spedisce chi ha «Crea utenti», collaboratore
     * compreso; la tabella `inviti` non registra chi l'ha spedito. Con un ruolo che dà poteri l'invitato riceve
     * `utente`, chiunque abbia spedito l'invito; un altro ruolo glielo dà l'amministratore dalla scheda. La
     * registrazione dal sito dà il ruolo scelto, qualunque sia (decisione 136.2).
     */
    public function register(array $data, bool $daUnInvito = false): User
    {
        return DB::transaction(function () use ($data, $daUnInvito) {

            $user = User::create([
                'name'           => $data['name'],
                'email'          => $data['email'],
                'password'       => Hash::make($data['password']),
                'remember_token' => Str::random(60),
            ]);

            // 1. Assegnazione del ruolo dinamico dalle Impostazioni Generali.
            //    Se il nome salvato non è più un ruolo (eliminato o rinominato prima di questa versione,
            //    quando la pagina dei ruoli non lo impediva e non aggiornava le impostazioni, Coda 258),
            //    il nuovo iscritto riceve «utente» invece di un errore che blocca ogni registrazione;
            //    l'amministratore ne sceglie uno nelle impostazioni generali.
            $settings = app(GeneralSettings::class);
            $ruolo = RoleModel::where('name', $settings->default_user_role)->where('guard_name', 'web')->first();

            if (! $ruolo) {
                Log::warning('Il ruolo dei nuovi iscritti salvato nelle impostazioni generali non esiste più: assegnato «utente».', [
                    'ruolo_salvato' => $settings->default_user_role,
                ]);
            }

            // Il nome del ruolo trovato, non quello salvato: con il MySQL di serie il confronto per nome non guarda
            // le maiuscole, e la regola degli inviti guarda il ruolo che si assegna davvero.
            $nome = $ruolo?->name ?? Role::UTENTE->value;

            if ($daUnInvito && ! in_array($nome, Role::concedibiliDaTutti(), true)) {
                $nome = Role::UTENTE->value;
            }

            $user->assignRole($nome);
            // Coda ㉗ nel registro delle modifiche: l'utenza nata dalla pagina di registrazione.
            AttiSulleUtenze::registrato($user);

            // 2. L'invito qui non si tocca: lo accetta solo il suo link, in
            //    `InvitoRegisteredUserController::store()`. Fino alla 1.11.0-beta.44 questo
            //    servizio accettava l'invito con la stessa email, e lo usa anche `POST /register`:
            //    con la registrazione pubblica accesa bastava l'email di un invito per consumarlo
            //    (resto del flusso di prima della 1.8.0, Coda 223).

            // 3. Notifica agli amministratori (escludendo l'utente appena registrato) che hanno acceso la preferenza «Nuovo utente registrato»:
            //    come per le altre notifiche, senza la riga della preferenza vale spenta (è ciò che mostra la pagina «Notifiche»).
            $admins = $this->filterByNotificationPreference(
                User::role([Role::AMMINISTRATORE->value])->where('id', '!=', $user->id),
                NotificationType::NEW_USER->value
            )->get();

            // 4. Invia la notifica solo se qualcuno la vuole
            if ($admins->isNotEmpty()) {
                Notification::send($admins, new RegisteredUserNotification());
            }

            return $user;
        });
    }
}