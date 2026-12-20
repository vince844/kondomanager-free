<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Users;

use App\Helpers\DateHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\InBloccoRequest;
use App\Models\User;
use App\Notifications\NewUserEmailNotification;
use App\Services\RegistroModifiche\AttiSulleUtenze;
use App\Support\InBlocco\ApplicaInBlocco;
use App\Support\InBlocco\FileCsv;
use App\Support\Allegati\RegoleAllegati;
use App\Support\PortaleCondomini;
use App\Traits\HandleFlashMessages;
use App\Traits\RispondeInBlocco;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Le azioni in blocco dell'elenco degli utenti (decisione 952), con la regola della card per ognuno (`UserPolicy`), uno
 * per volta, così le guardie si rileggono dopo ogni passo:
 *
 * - «Sospendi» e «Riattiva», con «Sospendi utenti»: mai il proprio account né l'ultimo amministratore attivo, e chi non è
 *   amministratore solo gli account nella sua portata (Coda 399, Coda 258). Due amministratori scelti insieme: il secondo
 *   resta, perché dopo il primo è l'ultimo attivo;
 * - «Invia l'accesso», con «Modifica utenti» e le stesse guardie: solo a chi non è mai entrato. A chi è già entrato
 *   azzererebbe la password, quindi resta fuori e si rimanda dalla sua card, una persona alla volta. Con il portale dei
 *   condòmini spento, come la card (`UserReinviteController`): chi non ha il pannello resta fuori, contato a parte con la
 *   sua frase; lo studio lo riceve;
 * - «Esporta CSV» degli utenti scelti, con «Visualizza utenti».
 *
 * «Elimina» in blocco non c'è (decisione 952 (2)): eliminare un utente cancella anche le comunicazioni e le segnalazioni
 * che ha scritto.
 *
 * Prima della regola di ognuno, il controllo dell'elenco: chi non vede gli utenti non arriva alle azioni in blocco
 * (`Gate::authorize('view', User::class)`, come `UserController::index()`; la guardia `RotteSoloLoginTest` lo cerca).
 */
class UtentiInBloccoController extends Controller
{
    use HandleFlashMessages;
    use RispondeInBlocco;

    public function sospendi(InBloccoRequest $request): RedirectResponse
    {
        Gate::authorize('view', User::class);

        $esito = ApplicaInBlocco::aOgnuno($request->user(), User::class, $request->ids(), 'suspend', function (User $utente) {
            if ($utente->suspended_at !== null) {
                return ApplicaInBlocco::GIA;
            }

            DB::transaction(function () use ($utente) {
                $utente->update(['suspended_at' => now()]);
                AttiSulleUtenze::sospeso($utente);
            });

            return ApplicaInBlocco::FATTO;
        });

        $quanti = $esito['fatti'] + $esito['gia'];

        return $this->rispostaInBlocco($esito, [trans_choice('users.in_blocco.sospesi', $quanti, ['count' => $quanti])], 'users.in_blocco');
    }

    public function riattiva(InBloccoRequest $request): RedirectResponse
    {
        Gate::authorize('view', User::class);

        $esito = ApplicaInBlocco::aOgnuno($request->user(), User::class, $request->ids(), 'unsuspend', function (User $utente) {
            if ($utente->suspended_at === null) {
                return ApplicaInBlocco::GIA;
            }

            DB::transaction(function () use ($utente) {
                $utente->update(['suspended_at' => null]);
                AttiSulleUtenze::riattivato($utente);
            });

            return ApplicaInBlocco::FATTO;
        });

        $quanti = $esito['fatti'] + $esito['gia'];

        return $this->rispostaInBlocco($esito, [trans_choice('users.in_blocco.riattivati', $quanti, ['count' => $quanti])], 'users.in_blocco');
    }

    /**
     * Il lavoro è quello di «Invia di nuovo l'accesso» della card (`UserReinviteController`): un `remember_token` nuovo, la
     * password vuota, `touch()` che rende morti i link di prima, l'email del primo accesso e l'atto nella storia.
     */
    public function accesso(InBloccoRequest $request): RedirectResponse
    {
        Gate::authorize('view', User::class);

        // La regola della card (`UserReinviteController`, decisione 1108 (2)): con il portale spento l'email non parte a chi non
        // ha il pannello. Si legge una volta; chi resta fuori per questo si conta a parte, perché la frase è un'altra.
        $portaleSpento = PortaleCondomini::spento();
        $spenti = 0;

        $esito = ApplicaInBlocco::aOgnuno($request->user(), User::class, $request->ids(), 'reinvite', function (User $utente) use ($portaleSpento, &$spenti) {
            if ($portaleSpento && ! RegoleAllegati::haPannello($utente)) {
                $spenti++;

                return ApplicaInBlocco::ESCLUSO;
            }

            if ($utente->last_login_at !== null) {
                return ApplicaInBlocco::ESCLUSO;
            }

            $utente->setRememberToken(Str::random(60));
            $utente->update(['password' => null]);
            $utente->touch();

            $utente->notify(new NewUserEmailNotification($utente));
            AttiSulleUtenze::invitoRimandato($utente);

            return ApplicaInBlocco::FATTO;
        });

        $quanti = $esito['fatti'] + $esito['gia'];
        $risposta = $this->rispostaInBlocco(
            array_merge($esito, ['esclusi' => $esito['esclusi'] - $spenti]),
            [trans_choice('users.in_blocco.accesso', $quanti, ['count' => $quanti])],
            'users.in_blocco',
        );

        if ($spenti > 0) {
            // Gialla se qualcosa è partito, rossa se niente: la riga del portale è una che resta fuori, come le altre.
            $testo = trim((string) ($risposta->getSession()->get('message')['message'] ?? '').' '
                .trans_choice('users.in_blocco.portale_spento', $spenti, ['count' => $spenti]));
            $risposta->with($quanti === 0 ? $this->flashError($testo) : $this->flashWarning($testo));
        }

        return $risposta;
    }

    public function esporta(InBloccoRequest $request): StreamedResponse
    {
        Gate::authorize('view', User::class);

        $chi = $request->user();
        $utenti = User::query()->with(['roles', 'anagrafica'])->whereIn('id', $request->ids())->orderBy('name')->get()
            ->filter(fn (User $u) => Gate::forUser($chi)->allows('view', $u));

        $righe = [[
            __('users.in_blocco.csv.nome'),
            __('users.in_blocco.csv.email'),
            __('users.in_blocco.csv.ruolo'),
            __('users.in_blocco.csv.stato'),
            __('users.in_blocco.csv.verificata'),
            __('users.in_blocco.csv.ultimo_accesso'),
            __('users.in_blocco.csv.registrazione'),
            __('users.in_blocco.csv.anagrafica'),
        ]];

        foreach ($utenti as $u) {
            $righe[] = [
                $u->name,
                $u->email,
                $u->roles->pluck('name')->map(fn (string $nome) => Str::ucfirst($nome))->implode(', '),
                $u->suspended_at !== null ? __('users.in_blocco.csv.sospeso') : __('users.in_blocco.csv.attivo'),
                $u->email_verified_at !== null ? __('users.in_blocco.csv.si') : __('users.in_blocco.csv.no'),
                $u->last_login_at?->copy()->setTimezone((string) config('app.user_timezone', 'Europe/Rome'))->format('d/m/Y H:i') ?? __('users.in_blocco.csv.mai'),
                DateHelper::istanteUtente($u->created_at, 'd/m/Y'),
                $u->anagrafica?->nome,
            ];
        }

        return FileCsv::risposta(__('users.in_blocco.csv.file'), $righe);
    }
}
