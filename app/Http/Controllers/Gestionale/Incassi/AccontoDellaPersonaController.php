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
    public function finestra(\Illuminate\Http\Request $request, Condominio $condominio, Anagrafica $anagrafica, string|int $gestione, AccontiDellePersone $acconti, DestinazioniDellAcconto $destinazioni, SaldoCassaService $saldoCassa): JsonResponse
    {
        $this->assicuraAnagraficaDelCondominio($condominio, $anagrafica);
        $gestioneId = $this->gestioneDelCondominio($condominio, $gestione);

        $lettura = $acconti->saldi((int) $condominio->id, [(int) $anagrafica->id], $gestioneId)[(int) $anagrafica->id][$gestioneId] ?? null;
        abort_if($lettura === null, 404, 'Questa persona non ha un acconto in questa gestione.');
        $riga = $acconti->conLeParole((int) $condominio->id, [$gestioneId => $lettura])[0];

        // Coda 1092 (decisione 1381): con la data dello spostamento (`?data=`, prima di oggi) le rate sono quelle di quel giorno; senza, quelle di oggi.
        $alla = self::alla($request->query('data'));
        $dove = $destinazioni->per((int) $condominio->id, (int) $anagrafica->id, (string) $anagrafica->nome, $gestioneId, $alla);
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
            'alla'         => $alla,
            'rifiuto_sposta' => $rifiutoSposta,
        ]);
    }

    /**
     * «Sposta l'acconto» con una data prima di versamenti già registrati (decisione 1381): che cosa cambia se lo spostamento paga le rate di quel giorno, con
     * la cifra degli interessi. Null se niente cambia (le rate di quel giorno sono quelle di oggi). Sola lettura: la prova scrive in una transazione che si annulla.
     */
    public function ordine(SpostaAccontoRequest $request, Condominio $condominio, Anagrafica $anagrafica, string|int $gestione, SpostaAccontoAction $action, DestinazioniDellAcconto $destinazioni): JsonResponse
    {
        $this->assicuraAnagraficaDelCondominio($condominio, $anagrafica);
        $gestioneId = $this->gestioneDelCondominio($condominio, $gestione);
        $alla = self::alla($request->input('data'));
        if ($alla === null) {
            return response()->json(['ordine' => null]);
        }
        $nuovo = $this->spostamentoComeVersamento($condominio, $anagrafica, $gestioneId, $request->integer('gestione_id'), $request->importoCents(), $alla, $destinazioni);
        if ($nuovo === null) {
            return response()->json(['ordine' => null]);
        }
        $ordine = app(\App\Services\Gestionale\Incassi\OrdineDelleDate::class)->anteprimaDelloSpostamento($condominio, (int) $anagrafica->id, $nuovo,
            fn () => $action->execute($condominio, $anagrafica, $gestioneId, $request->integer('gestione_id'), $request->importoCents(), CarbonImmutable::parse($alla), null, Auth::id(), $alla));

        return response()->json(['ordine' => $ordine['spostati'] === [] ? null : $ordine]);
    }

    /** La data dello spostamento, se è un giorno prima di oggi; altrimenti null (le rate di oggi). */
    private static function alla(mixed $data): ?string
    {
        if (! is_string($data) || $data === '') {
            return null;
        }
        try {
            $giorno = \App\Services\Gestionale\Debiti\Scadenza::giorno($data);
        } catch (\Throwable) {
            return null;
        }

        return $giorno < DateHelper::oggiUtente() ? $giorno : null;
    }

    /**
     * Lo spostamento come versamento nuovo della proposta di «Rimetti in ordine»: la sua data e quanto paga su ogni rata della destinazione, con le rate di quel
     * giorno. Null se la destinazione non ha rate da pagare (l'acconto resta acconto: non tocca le rate).
     *
     * @return array{data:string, rate:array<int, int>, totale:int}|null
     */
    private function spostamentoComeVersamento(Condominio $condominio, Anagrafica $anagrafica, int $gestioneId, int $destinazioneId, int $importoCents, string $alla,
        DestinazioniDellAcconto $destinazioni): ?array
    {
        $dest = collect($destinazioni->per((int) $condominio->id, (int) $anagrafica->id, (string) $anagrafica->nome, $gestioneId, $alla))->firstWhere('gestione_id', $destinazioneId);
        if ($dest === null || $dest['rate'] === []) {
            return null;
        }

        return ['data' => $alla, 'rate' => DestinazioniDellAcconto::distribuzione($dest['rate'], $importoCents), 'totale' => $importoCents];
    }

    public function sposta(SpostaAccontoRequest $request, Condominio $condominio, Anagrafica $anagrafica, string|int $gestione, SpostaAccontoAction $action, \App\Services\Gestionale\EventiRataCondomino $eventiRata): RedirectResponse
    {
        $this->assicuraAnagraficaDelCondominio($condominio, $anagrafica);
        $gestioneId = $this->gestioneDelCondominio($condominio, $gestione);

        $scrivi = fn (?string $alla) => $action->execute(
            $condominio, $anagrafica, $gestioneId, $request->integer('gestione_id'), $request->importoCents(),
            CarbonImmutable::parse($request->input('data')),
            $request->input('nota') ? trim((string) $request->input('nota')) : null,
            Auth::id(),
            $alla,
        );

        // Coda 1092 (decisione 1381): con «Rimetti in ordine» lo spostamento paga le rate del suo giorno e i versamenti dopo che cambiano rata si annullano e
        // si registrano di nuovo, tutto insieme. Senza, le rate di oggi, come prima.
        $alla = self::alla($request->input('data'));
        $rimesso = null;
        $nuovo = $alla !== null && $request->boolean('rimetti_in_ordine')
            ? $this->spostamentoComeVersamento($condominio, $anagrafica, $gestioneId, $request->integer('gestione_id'), $request->importoCents(), $alla, app(DestinazioniDellAcconto::class))
            : null;
        if ($nuovo !== null) {
            try {
                $rimesso = app(\App\Services\Gestionale\Incassi\OrdineDelleDate::class)->eseguiConLoSpostamento($condominio, (int) $anagrafica->id, $nuovo,
                    fn () => $scrivi($alla), $request->input('impronta_ordine'));
            } catch (\DomainException|\App\Exceptions\Gestionale\IncassoNonRegistrabileException $e) {
                throw \Illuminate\Validation\ValidationException::withMessages(['acconto' => $e->getMessage()]);
            }
            $scrittura = $rimesso['incasso'];
        } else {
            // Senza «Rimetti in ordine» e senza «Sulle rate di oggi», con una data che farebbe cambiare rata a versamenti dopo: niente si scrive, la scelta
            // la fa l'amministratore (lente «decide l'amministratore» della chiusura della 1.13.0-beta.4, R1). È la stessa proposta che la finestra mostra.
            if ($alla !== null && ! $request->boolean('sulle_rate_di_oggi')) {
                $comeVersamento = $this->spostamentoComeVersamento($condominio, $anagrafica, $gestioneId, $request->integer('gestione_id'), $request->importoCents(), $alla, app(DestinazioniDellAcconto::class));
                $proposta = $comeVersamento === null ? null
                    : app(\App\Services\Gestionale\Incassi\OrdineDelleDate::class)->proposta((int) $condominio->id, (int) $anagrafica->id, $comeVersamento);
                if ($proposta !== null && $proposta['spostati'] !== []) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['acconto' => \App\Services\Gestionale\Incassi\OrdineDelleDate::fraseDellaSceltaDelloSpostamento($proposta)]);
                }
            }
            $scrittura = $scrivi(null);
        }
        $eventiRata->allineaPagato($eventiRata->coppieToccate($scrittura));
        $frase = $rimesso === null ? null : \App\Services\Gestionale\Incassi\OrdineDelleDate::fraseDelRimesso($rimesso);

        return back()->with($this->flashSuccess(sprintf(
            'Acconto spostato (%s): %s di %s.',
            $scrittura->numero_protocollo, MoneyHelper::format($request->importoCents()), $anagrafica->nome,
        ) . ($frase === null ? '' : ' ' . $frase)));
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
