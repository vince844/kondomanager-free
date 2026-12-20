<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Comunicazioni;

use App\Events\Comunicazioni\NotifyUserOfApprovedComunicazione;
use App\Http\Controllers\Controller;
use App\Http\Requests\InBloccoRequest;
use App\Models\Comunicazione;
use App\Services\ComunicazioneService;
use App\Support\InBlocco\ApplicaInBlocco;
use App\Support\PortaleCondomini;
use App\Traits\HandleFlashMessages;
use App\Traits\RispondeInBlocco;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;

/**
 * Le azioni in blocco dell'elenco «Comunicazioni» dello studio (decisione 946). A ogni comunicazione la regola della card:
 *
 * - «Approva» come `ComunicazioneApprovalController` per una da approvare: approvata e pubblicata, esce subito, con l'evento
 *   che manda gli avvisi; quelle già approvate (pubblicate, bozze, programmate) non si toccano, perché lì il pulsante della
 *   card toglierebbe l'approvazione. Con il portale dei condòmini spento, come la card: approvata ma bozza, nessun evento e il
 *   messaggio giallo con `PortaleCondomini::COMUNICAZIONE_APPROVATA_IN_BOZZA`;
 * - l'evidenza come «Modifica», che oggi è l'unico posto dove si cambia;
 * - la cancellazione come `destroy`: il modello porta via gli allegati.
 *
 * Il permesso è quello della card, elemento per elemento (`ApplicaInBlocco`), e gli elementi sono solo quelli dell'elenco
 * dello studio (`ComunicazioneService::baseDellElencoStudio`): oggi tutte, ma una restrizione dell'elenco vale anche qui.
 */
class ComunicazioniInBloccoController extends Controller
{
    use HandleFlashMessages;
    use RispondeInBlocco;

    public function __construct(private ComunicazioneService $comunicazioni) {}

    /** Il perimetro dell'elenco dello studio, per `ApplicaInBlocco`: un id che l'elenco non mostra è rifiutato. */
    private function nellElenco(): \Closure
    {
        return fn ($q) => $q->whereIn('comunicazioni.id', $this->comunicazioni->baseDellElencoStudio()->select('comunicazioni.id'));
    }

    public function approva(InBloccoRequest $request): RedirectResponse
    {
        $user = $request->user();
        // La regola della card (`ComunicazioneApprovalController`): con il portale spento l'approvazione vale, ma la
        // comunicazione resta bozza e non avvisa nessuno.
        $portaleSpento = PortaleCondomini::spento();
        $esito = ApplicaInBlocco::aOgnuno($user, Comunicazione::class, $request->ids(), 'approve', query: $this->nellElenco(), lavoro: function (Comunicazione $c) use ($user, $portaleSpento) {
            if ($c->is_approved) {
                return ApplicaInBlocco::GIA;
            }

            $c->is_approved = true;
            $c->is_published = ! $portaleSpento;
            $c->save();

            if ($portaleSpento) {
                return ApplicaInBlocco::FATTO;
            }

            try {
                NotifyUserOfApprovedComunicazione::dispatch($c, $user);
            } catch (\Throwable $e) {
                Log::error('Error sending email for approved comunicazione ID: ' . $c->id . ' - ' . $e->getMessage());
            }

            return ApplicaInBlocco::FATTO;
        });

        $frasi = [];
        if ($esito['fatti'] > 0) {
            $frasi[] = $portaleSpento
                ? PortaleCondomini::COMUNICAZIONE_APPROVATA_IN_BOZZA
                : trans_choice('comunicazioni.in_blocco.approvate', $esito['fatti'], ['count' => $esito['fatti']]);
        }
        if ($esito['gia'] > 0) {
            $frasi[] = trans_choice('comunicazioni.in_blocco.gia_approvate', $esito['gia'], ['count' => $esito['gia']]);
        }

        $risposta = $this->rispostaInBlocco($esito, $frasi, 'comunicazioni.in_blocco');

        // Come la card: approvate ma rimaste bozze è un messaggio giallo, anche quando tutte sono andate.
        if ($portaleSpento && $esito['fatti'] > 0) {
            $risposta->with($this->flashWarning((string) ($risposta->getSession()->get('message')['message'] ?? '')));
        }

        return $risposta;
    }

    public function evidenza(InBloccoRequest $request): RedirectResponse
    {
        $user = $request->user();
        $inEvidenza = (bool) $request->validated('in_evidenza');
        $esito = ApplicaInBlocco::aOgnuno($user, Comunicazione::class, $request->ids(), 'update', query: $this->nellElenco(), lavoro: function (Comunicazione $c) use ($user, $inEvidenza) {
            if ((bool) $c->is_featured !== $inEvidenza) {
                $c->forceFill(['is_featured' => $inEvidenza, 'updated_by' => $user->id])->save();
            }

            return ApplicaInBlocco::FATTO;
        });
        $chiave = $inEvidenza ? 'comunicazioni.in_blocco.in_evidenza' : 'comunicazioni.in_blocco.tolte_evidenza';

        return $this->rispostaInBlocco($esito, [trans_choice($chiave, $esito['fatti'], ['count' => $esito['fatti']])], 'comunicazioni.in_blocco');
    }

    public function elimina(InBloccoRequest $request): RedirectResponse
    {
        $esito = ApplicaInBlocco::aOgnuno($request->user(), Comunicazione::class, $request->ids(), 'delete', query: $this->nellElenco(), lavoro: function (Comunicazione $c) {
            $c->delete();

            return ApplicaInBlocco::FATTO;
        });

        return $this->rispostaInBlocco($esito, [trans_choice('comunicazioni.in_blocco.eliminate', $esito['fatti'], ['count' => $esito['fatti']])], 'comunicazioni.in_blocco');
    }
}
