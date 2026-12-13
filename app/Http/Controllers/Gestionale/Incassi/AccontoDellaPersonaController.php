<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Incassi;

use App\Actions\Gestionale\Movimenti\SpostaAccontoAction;
use App\Actions\Gestionale\Rimborsi\RimborsaAccontoAction;
use App\Helpers\DateHelper;
use App\Helpers\MoneyHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Gestionale\Incassi\RimborsaAccontoRequest;
use App\Http\Requests\Gestionale\Incassi\SpostaAccontoRequest;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Gestionale\Cassa;
use App\Services\Gestionale\AccontiDellePersone;
use App\Services\Gestionale\DestinazioniDellAcconto;
use App\Services\Gestionale\SaldoCassaService;
use App\Traits\HandleFlashMessages;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * «Sposta» e «Rimborsa» l'acconto di una persona in una gestione dove non ha quote (Coda 1078, decisioni 1354 e 1358). Il bersaglio è l'acconto della
 * persona in una gestione, non una quota: la rotta dice la persona e la gestione. La finestra legge i suoi dati dal GET (`finestra`), i due POST scrivono
 * con le azioni; un rifiuto del dominio torna alla pagina come errore del modulo sulla chiave `acconto`.
 */
class AccontoDellaPersonaController extends Controller
{
    use HandleFlashMessages;

    /**
     * I dati delle due finestre, in JSON: l'acconto (con le sue due parti, e l'anno di quella per l'anno dopo), le gestioni dove può andare (con le rate
     * che pagherebbe, nell'ordine di «Nuovo incasso»), le casse da cui può uscire il rimborso, e le frasi dei rifiuti. Sola lettura, centesimi.
     */
    public function finestra(Condominio $condominio, Anagrafica $anagrafica, string|int $gestione, AccontiDellePersone $acconti, DestinazioniDellAcconto $destinazioni, SaldoCassaService $saldoCassa): JsonResponse
    {
        $this->assicuraAnagraficaDelCondominio($condominio, $anagrafica);
        $gestioneId = $this->gestioneDelCondominio($condominio, $gestione);

        $lettura = $acconti->saldi((int) $condominio->id, [(int) $anagrafica->id], $gestioneId)[(int) $anagrafica->id][$gestioneId] ?? null;
        abort_if($lettura === null, 404, 'Questa persona non ha un acconto in questa gestione.');
        $riga = $acconti->conLeParole((int) $condominio->id, [$gestioneId => $lettura])[0];

        $dove = $destinazioni->per((int) $condominio->id, (int) $anagrafica->id, (string) $anagrafica->nome, $gestioneId);
        $rifiutoSposta = match (true) {
            $riga['utile'] <= 0 => 'È un versamento per le rate dell\'anno dopo: si può solo rimborsare.',
            $dove === [] => "{$anagrafica->nome} non ha quote in nessun'altra gestione aperta: puoi solo rimborsare.",
            default => null,
        };

        $casse = Cassa::where('condominio_id', $condominio->id)->whereIn('tipo', ['banca', 'contanti'])->where('attiva', true)->orderBy('nome')->get()
            ->map(fn (Cassa $c) => ['id' => (int) $c->id, 'nome' => (string) $c->nome, 'tipo' => (string) $c->tipo, 'saldo' => $saldoCassa->saldoDisponibile($c)])->values()->all();

        return response()->json([
            'persona'      => ['id' => (int) $anagrafica->id, 'nome' => (string) $anagrafica->nome],
            'acconto'      => [
                'gestione_id' => $riga['gestione_id'], 'gestione' => $riga['gestione'], 'saldo' => $riga['saldo'], 'anno_dopo' => $riga['anno_dopo'], 'utile' => $riga['utile'],
                'data' => $riga['data'], 'data_formattata' => $riga['data_formattata'], 'senza_quote' => $riga['senza_quote'],
                // L'anno della parte per l'anno dopo («2027»), per le frasi di «Rimborsa» (decisione 1365 (2)); null senza quella parte.
                'anno_seguente' => $riga['anno_dopo'] > 0 ? RimborsaAccontoAction::annoDellaParteDopo((int) $condominio->id, (int) $anagrafica->id, $gestioneId) : null,
            ],
            'destinazioni' => $dove,
            'casse'        => $casse,
            'oggi'         => DateHelper::oggiUtente(),
            'rifiuto_sposta' => $rifiutoSposta,
        ]);
    }

    public function sposta(SpostaAccontoRequest $request, Condominio $condominio, Anagrafica $anagrafica, string|int $gestione, SpostaAccontoAction $action, \App\Services\Gestionale\EventiRataCondomino $eventiRata): RedirectResponse
    {
        $this->assicuraAnagraficaDelCondominio($condominio, $anagrafica);
        $gestioneId = $this->gestioneDelCondominio($condominio, $gestione);

        $scrittura = $action->execute(
            $condominio, $anagrafica, $gestioneId, $request->integer('gestione_id'), $request->importoCents(),
            CarbonImmutable::parse($request->input('data')),
            $request->input('nota') ? trim((string) $request->input('nota')) : null,
            Auth::id(),
        );
        $eventiRata->allineaPagato($eventiRata->coppieToccate($scrittura));

        return back()->with($this->flashSuccess(sprintf(
            'Acconto spostato (%s): %s di %s.',
            $scrittura->numero_protocollo, MoneyHelper::format($request->importoCents()), $anagrafica->nome,
        )));
    }

    public function rimborsa(RimborsaAccontoRequest $request, Condominio $condominio, Anagrafica $anagrafica, string|int $gestione, RimborsaAccontoAction $action): RedirectResponse
    {
        $this->assicuraAnagraficaDelCondominio($condominio, $anagrafica);
        $gestioneId = $this->gestioneDelCondominio($condominio, $gestione);

        $cassa = Cassa::findOrFail($request->integer('cassa_id'));
        $scritture = $action->execute(
            $condominio, $anagrafica, $gestioneId, $cassa, CarbonImmutable::parse($request->input('data')), $request->importoCents(),
            $request->input('nota') ? trim((string) $request->input('nota')) : null,
            Auth::id(),
            $request->diCuiAnnoDopoCents(),
        );

        return back()->with($this->flashSuccess(sprintf(
            'Rimborso registrato (%s): %s a %s dalla cassa «%s». L\'acconto si è ridotto di quell\'importo.',
            collect($scritture)->pluck('numero_protocollo')->implode(', '), MoneyHelper::format($request->importoCents()), $anagrafica->nome, $cassa->nome,
        )));
    }

    /** La persona ha o ha avuto a che fare con questo condominio, altrimenti 404 (la stessa regola del rimborso del credito: `Anagrafica::delCondominio`). */
    private function assicuraAnagraficaDelCondominio(Condominio $condominio, Anagrafica $anagrafica): void
    {
        abort_unless(Anagrafica::delCondominio((int) $condominio->id)->whereKey($anagrafica->id)->exists(), 404);
    }

    /** La gestione della rotta, se è di questo condominio, altrimenti 404. */
    private function gestioneDelCondominio(Condominio $condominio, string|int $gestione): int
    {
        abort_unless(ctype_digit((string) $gestione) && DB::table('gestioni')->where('condominio_id', $condominio->id)->where('id', (int) $gestione)->exists(), 404);

        return (int) $gestione;
    }
}
