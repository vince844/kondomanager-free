<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Segnalazioni;

use App\Http\Controllers\Controller;
use App\Http\Requests\Segnalazione\SegnalazioniInBloccoRequest;
use App\Models\User;
use App\Services\Segnalazioni\SegnalazioniInBlocco;
use App\Support\PortaleCondomini;
use App\Support\Segnalazioni\AssegnazioneSegnalazioni;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * Le azioni in blocco dell'elenco «Segnalazioni» (decisioni 941 e 943). Il lavoro è in `SegnalazioniInBlocco`; qui il
 * messaggio: verde se tutte, giallo se alcune, rosso se nessuna.
 */
class SegnalazioniInBloccoController extends Controller
{
    use HandleFlashMessages;

    public function __construct(private readonly SegnalazioniInBlocco $servizio) {}

    public function stato(SegnalazioniInBloccoRequest $request): RedirectResponse
    {
        return $this->parametro($request, 'stato', 'segnalazioni.in_blocco.stato');
    }

    public function priorita(SegnalazioniInBloccoRequest $request): RedirectResponse
    {
        return $this->parametro($request, 'priority', 'segnalazioni.in_blocco.priorita');
    }

    public function assegna(SegnalazioniInBloccoRequest $request): RedirectResponse
    {
        $aChiId = $request->validated('assigned_to');
        $aChi = $aChiId !== null ? User::findOrFail((int) $aChiId) : null;

        // Chi la riceve vale per tutte: si guarda una volta, prima, con la regola della scheda.
        if ($aChi !== null && ! AssegnazioneSegnalazioni::puoRicevere($aChi)) {
            throw ValidationException::withMessages(['assigned_to' => __('segnalazioni.assignment.not_assignable')]);
        }

        $esito = $this->servizio->assegna($request->user(), $this->ids($request), $aChi);
        $fatto = $aChi !== null
            ? trans_choice('segnalazioni.in_blocco.assegnate', $esito['fatti'], ['count' => $esito['fatti'], 'nome' => $aChi->name])
            : trans_choice('segnalazioni.in_blocco.senza_assegnazione', $esito['fatti'], ['count' => $esito['fatti']]);

        return $this->messaggio($esito['fatti'], $esito['rifiutati'], [$fatto]);
    }

    public function approva(SegnalazioniInBloccoRequest $request): RedirectResponse
    {
        // Decisione 1555 (1): con il portale dei condòmini spento l'approvazione vale, ma non pubblica e non avvisa nessuno.
        $portaleSpento = PortaleCondomini::spento();
        $esito = $this->servizio->approva($request->user(), $this->ids($request), $portaleSpento);

        $approvate = $portaleSpento ? 'segnalazioni.in_blocco.approvate_portale_spento' : 'segnalazioni.in_blocco.approvate';
        $frasi = [$esito['fatti'] > 0
            ? trans_choice($approvate, $esito['fatti'], ['count' => $esito['fatti']])
            : __('segnalazioni.in_blocco.nessuna')];
        if ($esito['gia'] > 0) {
            $frasi[] = trans_choice('segnalazioni.in_blocco.gia_approvate', $esito['gia'], ['count' => $esito['gia']]);
        }

        // Quelle già approvate non sono un errore: lo sono già. Approvate ma non pubblicate è giallo, come dalla card.
        return $this->messaggio($esito['fatti'] + $esito['gia'], $esito['rifiutati'], $frasi, giallo: $portaleSpento && $esito['fatti'] > 0);
    }

    public function evidenza(SegnalazioniInBloccoRequest $request): RedirectResponse
    {
        $inEvidenza = (bool) $request->validated('in_evidenza');
        $esito = $this->servizio->evidenza($request->user(), $this->ids($request), $inEvidenza);
        $chiave = $inEvidenza ? 'segnalazioni.in_blocco.in_evidenza' : 'segnalazioni.in_blocco.tolte_evidenza';

        return $this->messaggio($esito['fatti'], $esito['rifiutati'], [trans_choice($chiave, $esito['fatti'], ['count' => $esito['fatti']])]);
    }

    public function elimina(SegnalazioniInBloccoRequest $request): RedirectResponse
    {
        $esito = $this->servizio->elimina($request->user(), $this->ids($request));

        return $this->messaggio($esito['fatti'], $esito['rifiutati'], [trans_choice('segnalazioni.in_blocco.eliminate', $esito['fatti'], ['count' => $esito['fatti']])]);
    }

    /**
     * @param  'stato'|'priority'  $campo
     */
    private function parametro(SegnalazioniInBloccoRequest $request, string $campo, string $chiave): RedirectResponse
    {
        $valore = (string) $request->validated('valore');
        $esito = $this->servizio->parametro($request->user(), $this->ids($request), $campo, $valore);
        $etichetta = __("segnalazioni.in_blocco.valori.{$valore}");

        return $this->messaggio($esito['fatti'], $esito['rifiutati'], [
            trans_choice($chiave, $esito['fatti'], ['count' => $esito['fatti'], 'valore' => $etichetta]),
            __('segnalazioni.in_blocco.nessuna_email'),
        ]);
    }

    /**
     * @param  list<string>  $frasi  ciò che si è fatto, detto quando qualcosa si è fatto
     * @param  bool  $giallo  tutte fatte, ma con qualcosa da sapere (approvate a portale spento): giallo invece di verde
     */
    private function messaggio(int $fatti, int $rifiutati, array $frasi, bool $giallo = false): RedirectResponse
    {
        if ($fatti === 0) {
            $frasi = [__('segnalazioni.in_blocco.nessuna')];
        }
        if ($rifiutati > 0) {
            $frasi[] = trans_choice('segnalazioni.in_blocco.rifiutate', $rifiutati, ['count' => $rifiutati]);
        }
        $testo = implode(' ', $frasi);

        return back()->with(match (true) {
            $fatti === 0 => $this->flashError($testo),
            $rifiutati > 0, $giallo => $this->flashWarning($testo),
            default => $this->flashSuccess($testo),
        });
    }

    /**
     * @return list<int>
     */
    private function ids(SegnalazioniInBloccoRequest $request): array
    {
        return array_map('intval', (array) $request->validated('ids'));
    }
}
