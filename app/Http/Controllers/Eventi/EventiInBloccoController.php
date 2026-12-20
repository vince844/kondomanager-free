<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Eventi;

use App\Http\Controllers\Controller;
use App\Http\Requests\InBloccoRequest;
use App\Models\Assemblee\Assemblea;
use App\Models\Evento;
use App\Models\Gestionale\RispostaPromemoria;
use App\Models\User;
use App\Services\Gestionale\RispostePromemoria;
use App\Services\RecurrenceService;
use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Support\InBlocco\ApplicaInBlocco;
use App\Traits\HandleFlashMessages;
use App\Traits\RispondeInBlocco;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Le azioni in blocco dell'agenda dello studio (decisione 946). A ogni evento la regola della card, con i suoi limiti:
 *
 * - si lavora solo fra le righe che l'agenda mostra a chi guarda (`RecurrenceService::visibiliAllAmministratore()`): un compito dell'Inbox, o una
 *   seduta per chi non vede le assemblee, è «rifiutato» come un evento che non c'è;
 * - le sedute delle assemblee si cambiano dall'assemblea, e le scadenze delle rate sono raggruppate per piano: la card non
 *   ha le loro voci, e qui restano fuori («escluse»);
 * - «Approva» come `ApprovalController` per uno da approvare; quelli già approvati non si toccano, perché lì il pulsante
 *   della card toglierebbe l'approvazione;
 * - «Elimina» solo gli eventi singoli: per una serie la scelta fra «solo questa» e «tutta la serie» resta nella card. La
 *   cancellazione è una riga del registro, come da `EventoController::destroy`. Un compito rimandato con «Ricordamelo» perde solo il rinvio
 *   e torna nell'Action inbox (Coda 1027): la regola è `RispostePromemoria::togliIlRinvio()`, la stessa di `destroy`.
 */
class EventiInBloccoController extends Controller
{
    use HandleFlashMessages;
    use RispondeInBlocco;

    public function approva(InBloccoRequest $request): RedirectResponse
    {
        $esito = ApplicaInBlocco::aOgnuno($request->user(), Evento::class, $request->ids(), 'approve', function (Evento $e) {
            if ($this->fuori($e)) {
                return ApplicaInBlocco::ESCLUSO;
            }
            if ($e->is_approved) {
                return ApplicaInBlocco::GIA;
            }

            $e->is_approved = true;
            $e->save();

            return ApplicaInBlocco::FATTO;
        }, $this->nellAgenda($request->user()));

        $frasi = [];
        if ($esito['fatti'] > 0) {
            $frasi[] = trans_choice('eventi.in_blocco.approvati', $esito['fatti'], ['count' => $esito['fatti']]);
        }
        if ($esito['gia'] > 0) {
            $frasi[] = trans_choice('eventi.in_blocco.gia_approvati', $esito['gia'], ['count' => $esito['gia']]);
        }

        return $this->rispostaInBlocco($esito, $frasi, 'eventi.in_blocco');
    }

    public function elimina(InBloccoRequest $request): RedirectResponse
    {
        $utente = $request->user();
        // Prima del giro: un compito di cui il giro toglie il rinvio esce anche lui dall'agenda, e non va contato qui.
        $giaTolti = $this->rinviiGiaTolti($request->ids(), $utente);
        $rinvii = 0;
        $esito = ApplicaInBlocco::aOgnuno($utente, Evento::class, $request->ids(), 'delete', function (Evento $e) use ($utente, &$rinvii) {
            if (app(RispostePromemoria::class)->togliIlRinvio($e, $utente) !== null) {
                $rinvii++;

                return ApplicaInBlocco::FATTO;
            }
            if ($this->fuori($e) || $e->recurrence_id) {
                return ApplicaInBlocco::ESCLUSO;
            }

            RegistroModifiche::durante(GestiDelRegistro::agenda($e, 'Cancellato'), fn () => $e->delete());

            return ApplicaInBlocco::FATTO;
        }, $this->nellAgenda($utente));

        $eliminati = $esito['fatti'] - $rinvii;
        $frasi = [];
        if ($eliminati > 0) {
            $frasi[] = trans_choice('eventi.in_blocco.eliminati', $eliminati, ['count' => $eliminati]);
        }
        if ($rinvii > 0) {
            $frasi[] = trans_choice('eventi.in_blocco.rinvii_tolti', $rinvii, ['count' => $rinvii]);
        }
        // Il giro li ha contati fra i rifiutati («non hai il permesso»): qui si dice il perché vero, con le parole della card.
        $giaTolti = min($giaTolti, $esito['rifiutati']);
        $esito['rifiutati'] -= $giaTolti;
        $altre = $giaTolti > 0 ? [trans_choice('eventi.in_blocco.rinvii_gia_tolti', $giaTolti, ['count' => $giaTolti])] : [];

        return $this->rispostaInBlocco($esito, $frasi, 'eventi.in_blocco', $altre);
    }

    /**
     * Gli scelti il cui rinvio «Ricordamelo» è già stato tolto da un'altra pagina (D6 dello scettico della tappa 6): il compito non è più nell'agenda, e il
     * giro li rifiuterebbe con «non hai il permesso». Sono i compiti fuori dal perimetro con la risposta ancora «Ricordamelo» e senza il promemoria
     * (`RispostePromemoria::togliIlRinvio()`), che chi guarda potrebbe eliminare: per loro la card dice `MESSAGGIO_RINVIO_NON_C_E_PIU`. Non si toccano.
     *
     * @param  list<int>  $ids
     */
    private function rinviiGiaTolti(array $ids, User $utente): int
    {
        $ids = array_values(array_unique(array_filter($ids, fn (int $id) => $id > 0)));
        $nellAgenda = Evento::query()->whereKey($ids)->where(fn (Builder $q) => app(RecurrenceService::class)->visibiliAllAmministratore($q, $utente))
            ->pluck('id')->all();
        $fuori = array_values(array_diff($ids, $nellAgenda));
        if ($fuori === []) {
            return 0;
        }
        $conIlRinvioTolto = RispostaPromemoria::query()->where('argomento', RispostePromemoria::COMPITO)->where('stato', RispostePromemoria::RICORDAMELO)
            ->whereIn('evento_id', $fuori)->whereNull('promemoria_evento_id')->pluck('evento_id')->unique()->all();

        return Evento::query()->whereKey($conIlRinvioTolto)->get()
            ->filter(fn (Evento $e) => Gate::forUser($utente)->allows('delete', $e))->count();
    }

    /** Il perimetro: le righe che l'agenda mostra a chi guarda. */
    private function nellAgenda(User $utente): callable
    {
        return fn (Builder $q) => $q->where(fn (Builder $b) => app(RecurrenceService::class)->visibiliAllAmministratore($b, $utente));
    }

    /** Una seduta d'assemblea o una scadenza delle rate: la card dell'agenda non ha le loro voci. */
    private function fuori(Evento $e): bool
    {
        return $e->eventable_type === (new Assemblea)->getMorphClass()
            || (($e->meta['type'] ?? null) === 'scadenza_rata_condomino');
    }
}
