<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Portale;

use App\Helpers\RouteHelper;
use App\Http\Controllers\Controller;
use App\Models\Portale\RichiestaDalPortale;
use App\Models\User;
use App\Services\Portale\RichiesteDalPortale;
use App\Support\Portale\TelaioDelPortale;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Le due richieste allo studio dal profilo del portale (1.13.0-beta.5, tappa 11; decisioni 709 e 1480): «Elimina l'account» e «Chiedi una correzione»,
 * con il loro «Annulla». Le finestre di F mandano con `only` e tornano al profilo: qui si risponde con il ritorno al profilo e i messaggi d'errore sotto i
 * campi (`password` per l'eliminazione, `campi`, `nota` e `richiesta` per la correzione). Il lavoro lo fa {@see RichiesteDalPortale}.
 *
 * Le richieste sono dei condòmini (decisione 1483): chi ha il pannello dello studio riceve 403 su tutte e quattro le rotte, e il suo account lo elimina
 * dal profilo dello studio (`profile.destroy`), come prima. La richiesta per chi ha il pannello è la Coda 1134.
 */
class RichiesteDalPortaleController extends Controller
{
    use HandleFlashMessages;

    /** «Manda la richiesta» di «Elimina l'account»: la password attuale (throttle `password-attuale` sulla rotta), una sola in attesa. */
    public function chiediDiEliminare(Request $request, RichiesteDalPortale $richieste): RedirectResponse
    {
        self::soloIlCondomino($request);
        $request->validate(['password' => ['required', 'current_password']]);
        $richieste->chiediDiEliminare($request->user());

        return to_route('user.profilo')->with($this->flashSuccess(__('richieste_portale.eliminazione.mandata')));
    }

    /** «Annulla la richiesta» dell'eliminazione: solo la propria e solo in attesa, altrimenti 404. */
    public function annullaLEliminazione(Request $request, RichiesteDalPortale $richieste): RedirectResponse
    {
        self::soloIlCondomino($request);
        $richieste->annulla($request->user(), RichiestaDalPortale::ELIMINAZIONE);

        return to_route('user.profilo')->with($this->flashSuccess(__('richieste_portale.eliminazione.annullata')));
    }

    /**
     * «Manda la richiesta» di «Chiedi una correzione», con le regole della finestra di F: almeno un campo fra i sei, il palazzo fra quelli della
     * persona o nessuno, almeno un dato nuovo o una nota di cinque caratteri, una sola aperta.
     */
    public function chiediUnaCorrezione(Request $request, RichiesteDalPortale $richieste): RedirectResponse
    {
        self::soloIlCondomino($request);
        $utente = $request->user();
        if (RichiesteDalPortale::inAttesa($utente, RichiestaDalPortale::CORREZIONE) !== null) {
            throw ValidationException::withMessages(['richiesta' => __('portale.persona.correzione.errore_duplicata')]);
        }

        $palazzi = array_column(TelaioDelPortale::palazzi($request), 'id');
        $valori = $request->validate([
            'campi' => ['required', 'array', 'min:1'],
            'campi.*' => ['required', 'string', Rule::in(RichiesteDalPortale::CAMPI)],
            'condominio_id' => ['nullable', 'integer', Rule::in($palazzi)],
            'nuova_pec' => ['nullable', 'string', 'max:255'],
            'nuova_email_rate' => ['nullable', 'string', 'email', 'max:255'],
            'nuovo_telefono' => ['nullable', 'string', 'max:40'],
            'nota' => ['nullable', 'string', 'max:1000'],
        ], [
            'campi.required' => __('portale.persona.correzione.errore_campi'),
            'campi.min' => __('portale.persona.correzione.errore_campi'),
        ]);

        $dati = [
            'campi' => array_values(array_unique($valori['campi'])),
            'nuova_pec' => trim((string) ($valori['nuova_pec'] ?? '')),
            'nuova_email_rate' => trim((string) ($valori['nuova_email_rate'] ?? '')),
            'nuovo_telefono' => trim((string) ($valori['nuovo_telefono'] ?? '')),
            'nota' => trim((string) ($valori['nota'] ?? '')),
        ];
        if ($dati['nuova_pec'] === '' && $dati['nuova_email_rate'] === '' && $dati['nuovo_telefono'] === '' && mb_strlen($dati['nota']) < 5) {
            throw ValidationException::withMessages(['nota' => __('portale.persona.correzione.errore_dettagli')]);
        }

        $richieste->chiediUnaCorrezione(
            $utente,
            array_map(fn ($v) => $v === '' ? null : $v, $dati),
            isset($valori['condominio_id']) ? (int) $valori['condominio_id'] : null,
        );

        return to_route('user.profilo')->with($this->flashSuccess(__('richieste_portale.correzione.mandata')));
    }

    /** «Annulla la richiesta» della correzione: solo la propria e solo aperta, altrimenti 404. */
    public function annullaLaCorrezione(Request $request, RichiesteDalPortale $richieste): RedirectResponse
    {
        self::soloIlCondomino($request);
        $richieste->annulla($request->user(), RichiestaDalPortale::CORREZIONE);

        return to_route('user.profilo')->with($this->flashSuccess(__('richieste_portale.correzione.annullata')));
    }

    /** Le richieste sono solo per chi non ha il pannello dello studio (1483). */
    public static function puoChiedere(User $utente): bool
    {
        return RouteHelper::getRoutePrefixForUser($utente) === 'user';
    }

    private static function soloIlCondomino(Request $request): void
    {
        abort_unless(self::puoChiedere($request->user()), 403);
    }
}
