<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Inviti;

use App\Http\Controllers\Controller;
use App\Http\Requests\InBloccoRequest;
use App\Models\Invito;
use App\Models\User;
use App\Services\RegistroModifiche\AttiSulleUtenze;
use App\Support\InBlocco\ApplicaInBlocco;
use App\Support\Inviti\RinnovoInvito;
use App\Support\PortaleCondomini;
use App\Traits\HandleFlashMessages;
use App\Traits\RispondeInBlocco;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Le azioni in blocco dell'elenco degli inviti (decisione 994), con la regola della card per ognuno (`InvitoPolicy`):
 *
 * - «Elimina», come «Elimina» della card (`InvitoController::destroy`): l'atto nella storia, poi l'invito si toglie e il
 *   link della sua mail non apre più niente;
 * - «Rinnova», come «Rinnova» della card (`RinnovoInvito`): solo gli inviti scaduti, mai accettati, a un indirizzo che non
 *   ha intanto un account. Gli altri restano fuori, e il messaggio dice quanti. Con il portale dei condòmini spento non ne
 *   parte nessuno, come dalla card e da «Invita» (`InvitoController::store`): la risposta dice perché.
 *
 * Prima della regola di ognuno, il permesso con cui si invita, «Crea utenti» (la guardia `RotteSoloLoginTest` lo cerca).
 */
class InvitiInBloccoController extends Controller
{
    use HandleFlashMessages;
    use RispondeInBlocco;

    public function elimina(InBloccoRequest $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $esito = ApplicaInBlocco::aOgnuno($request->user(), Invito::class, $request->ids(), 'delete', function (Invito $invito) {
            DB::transaction(function () use ($invito) {
                AttiSulleUtenze::invito($invito, 'Invito revocato');
                $invito->delete();
            });

            return ApplicaInBlocco::FATTO;
        });

        $quanti = $esito['fatti'];

        return $this->rispostaInBlocco($esito, [trans_choice('users.inviti_in_blocco.eliminati', $quanti, ['count' => $quanti])], 'users.inviti_in_blocco');
    }

    public function rinnova(InBloccoRequest $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        // Portale spento (decisione 1108 (2)): un invito rinnovato porterebbe un condòmino in un portale che non c'è. Dopo il
        // permesso, come `InvitoController::store`: chi non può invitare riceve il divieto di sempre.
        if (PortaleCondomini::spento()) {
            return back()->with($this->flashWarning(PortaleCondomini::INVITI_SPENTI));
        }

        $esito = ApplicaInBlocco::aOgnuno($request->user(), Invito::class, $request->ids(), 'rinnova', function (Invito $invito) {
            if (RinnovoInvito::perche($invito) !== null) {
                return ApplicaInBlocco::ESCLUSO;
            }

            RinnovoInvito::rinnova($invito);

            return ApplicaInBlocco::FATTO;
        });

        $quanti = $esito['fatti'];

        return $this->rispostaInBlocco($esito, [trans_choice('users.inviti_in_blocco.rinnovati', $quanti, ['count' => $quanti])], 'users.inviti_in_blocco');
    }
}
