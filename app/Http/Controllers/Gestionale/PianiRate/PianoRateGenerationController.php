<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\PianiRate;

use App\Actions\PianoRate\RigeneraRateTenendoILegami;
use App\Actions\PianoRate\GeneratePianoRateAction;
use App\Actions\PianoRate\SyncOrphanChaptersAction;
use App\Enums\StatoPianoRate;
use App\Events\Gestionale\PianoRateStatusUpdated;
use App\Exceptions\Gestionale\DestinatariCambiatiException;
use App\Exceptions\Gestionale\ScopertiNonAccettatiException;
use App\Exceptions\Gestionale\SpesaNegativaNelPianoException;
use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PianoRateGenerationController extends Controller
{
    use HandleFlashMessages;

    public function __invoke(
        Request $request, 
        Condominio $condominio, 
        Esercizio $esercizio, 
        PianoRate $pianoRate, 
        GeneratePianoRateAction $generateAction,
        SyncOrphanChaptersAction $syncAction
    ): RedirectResponse
    {
        if (($rifiuto = $pianoRate->rifiutoDegliAddebiti()) !== null) {
            return back()->with($this->flashError($rifiuto));
        }
        // Decisioni 1117 e 1122 (righe P02, P03, X09): il piano di un anno terminato, approvato o bloccato non si ricalcola né si rigenera.
        if (($rifiuto = $pianoRate->fraseDelleQuoteFerme()) !== null) {
            return back()->with($this->flashError($rifiuto));
        }

        // Validazione Input (Array di ID opzionale)
        $validated = $request->validate([
            'orphan_ids' => 'nullable|array',
            'orphan_ids.*' => 'integer|exists:conti,id',
            // `required_if_accepted` e non `required_if:…,true`: con «1» o «on» la regola di prima non chiedeva la nota, mentre
            // `boolean()` qui sotto la presa d'atto la accettava lo stesso (R10 della Fase 1-bis, 1.11.0-beta.35). E la regola
            // `boolean` sui due flag: `boolean()` legge anche «TRUE» e «On», che `accepted` non riconosce.
            'accetta_scoperti' => 'nullable|boolean',
            'accetta_destinatari' => 'nullable|boolean',
            'nota_scoperti' => 'required_if_accepted:accetta_scoperti|nullable|string|min:10',
            // B2, cancello (2) della decisione 14: stessa forma del cancello degli scoperti.
            'nota_destinatari' => 'required_if_accepted:accetta_destinatari|nullable|string|min:10',
        ], \App\Http\Requests\Gestionale\PianoRate\ParoleDelPiano::messaggi(), \App\Http\Requests\Gestionale\PianoRate\ParoleDelPiano::ATTRIBUTI);

        $accettaScoperti = (bool) $request->boolean('accetta_scoperti', false);
        $notaScoperti    = $request->string('nota_scoperti')->trim()->value();
        $accettaDestinatari = (bool) $request->boolean('accetta_destinatari', false);
        $notaDestinatari    = $request->string('nota_destinatari')->trim()->value() ?: null;

        // 1. Check Pagamenti (Blocco Totale). `haIncassiRegistrati()` legge `importo_pagato ≠ 0`: anche un
        // credito compensato o rimborsato è un movimento che il ricalcolo cancellerebbe (B2, S6).
        if ($pianoRate->haIncassiRegistrati()) {
            // Rilievo R1 della Fase 1-bis della .42: se il piano deve ancora seguire un passaggio, il rifiuto lo nomina, così il nesso
            // con il rifiuto dell'emissione si vede.
            $daSeguire = $pianoRate->passaggiDaSeguire();

            return back()->with($this->flashError(
                "Impossibile ricalcolare: ci sono rate con incassi registrati, o crediti già usati in compensazione o rimborsati. Annulla prima quei movimenti."
                // Beta.51 (§6.3): fra i passaggi da seguire ci sono anche quelli annullati dopo il ricalcolo, e per loro il ricalcolo non «terrà
                // conto» di niente: riporterà le quote alla titolarità di prima.
                . ($daSeguire !== [] ? ' Poi ' . PianoRate::dopoIlRicalcolo($daSeguire) . '.' : '')
            ));
        }

        // 2. Check Emissioni (Blocco Soft)
        $haEmissioni = $pianoRate->rate()
            ->whereHas('rateQuote', fn($q) => $q->whereNotNull('scrittura_contabile_id'))
            ->exists();

        if ($haEmissioni) {
            return back()->with($this->flashError(
                "Impossibile ricalcolare: ci sono rate già emesse in contabilità. Annulla prima le emissioni."
            ));
        }

        // Decisione 38 (1.11.0-beta.42, rilievo R2): un passaggio ha già conguagliato il piano. Ricalcolarlo darebbe a chi è
        // entrato i suoi giorni nel riparto e anche la coppia, e pagherebbe due volte.
        if (($fraseConguagliato = $pianoRate->fraseConguagliato('Ricalcolarlo', 'ricalcola il piano')) !== null) {
            return back()->with($this->flashError($fraseConguagliato));
        }

        // Coda 438, decisione 192.1: il piano senza l'esercizio salvato, o con la riga delle voci vuota mentre la gestione ha un piano in un altro esercizio,
        // non si ricalcola: si elimina e si crea di nuovo dalla pagina del suo esercizio. Prima di ogni scrittura, e prima delle voci da aggiungere
        // (`orphan_ids`): aggiungerle non cambia il fatto che la riga è vuota.
        if (($daRifare = $pianoRate->fraseDaRifare('Impossibile ricalcolare')) !== null) {
            return back()->with($this->flashError($daRifare));
        }

        try {
            DB::beginTransaction();
            // Le unità del condominio, bloccate come PRIMA istruzione: la generazione legge titolari e saldi senza lock, e un
            // passaggio o il suo annullamento che committasse nel frattempo lascerebbe quote calcolate su righe e saldi che
            // non esistono più (giro di verifica della 1.11.0-beta.37, C-R3; `Immobile::bloccaPerScrivere`).
            Immobile::bloccaDelCondominio((int) $condominio->id);
            // I controlli qui sopra leggono prima della transazione: un'emissione arrivata nel frattempo si vede adesso, con le quote bloccate (Coda 1228).
            RigeneraRateTenendoILegami::fermaSeIntantoSonoCambiate($pianoRate);
            // Il pregresso dell'unità com'è adesso nelle quote: l'esito dice se il ricalcolo lo dà ad altre persone (rilievi 2, 4 e 7 del secondo scettico
            // della tappa 1 della 1.12.0-beta.14, `GenerateSaldiAction::fraseDelPregressoCambiato`).
            $saldiAction = app(\App\Actions\PianoRate\GenerateSaldiAction::class);
            $pregressoDiPrima = $saldiAction->pregressoDelleUnita($pianoRate);
            // Il piano di soli saldi si riconosce dalle sue quote, che il ricalcolo cancella: si legge adesso.
            $diSoliSaldi = $pianoRate->tipo !== 'straordinario' && $pianoRate->eDiSoliSaldi();

            // 3. Sincronizzazione Granulare
            $orphanIds = $validated['orphan_ids'] ?? [];
            $nuoviCapitoli = 0;
            $appenaSincronizzate = [];
            
            // Se l'array è vuoto, significa che l'utente ha scelto "Ricalcola (Senza aggiunte)"
            if (!empty($orphanIds)) {
                $vociPrima = $this->vociDelPiano($pianoRate);
                $nuoviCapitoli = $syncAction->execute($pianoRate, $orphanIds);
                // Le voci scritte adesso non hanno una copia che il piano tenga da prima: se il fermo le trova negative lo dice come voci.
                $appenaSincronizzate = array_values(array_diff($this->vociDelPiano($pianoRate), $vociPrima));
            }

            // Le voci del preventivo rimaste in un piano straordinario: fino alla 1.13.0-beta.6 «Sincronizza» ce le metteva, risultavano coperte e nessuna
            // rata le chiedeva. Il ricalcolo le toglie, e tornano fra quelle da mettere a rate.
            $vociTolte = [];
            if ($pianoRate->tipo === 'straordinario' && $this->vociDelPiano($pianoRate) !== []) {
                $vociTolte = $pianoRate->capitoli()->orderBy('conti.nome')->pluck('conti.nome')->all();
                RegistroModifiche::legame($pianoRate, 'capitoli', 'Capitoli', fn () => $pianoRate->capitoli()->detach());
            }

            // 4. Reset e Rigenerazione Inbox
            $vecchioStato = $pianoRate->stato;
            
            // Svuotiamo l'inbox dai vecchi eventi orfani
            if ($vecchioStato === StatoPianoRate::APPROVATO) {
                PianoRateStatusUpdated::dispatch(
                    $condominio, $esercizio, $pianoRate, Auth::user(), 
                    $vecchioStato, StatoPianoRate::BOZZA
                );
            }

            // Le rate si cancellano e si rigenerano tenendo i legami degli incassi stornati con le quote (DC4, 1.11.0-beta.49).
            $stats = app(RigeneraRateTenendoILegami::class)->esegui($pianoRate, fn () => $generateAction->execute(
                pianoRate: $pianoRate,
                accettaScoperti: $accettaScoperti,
                notaScoperti: $notaScoperti,
                accettaDestinatari: $accettaDestinatari,
                notaDestinatari: $notaDestinatari,
                esercizio: $esercizio,
                appenaSincronizzate: $appenaSincronizzate,
                scriviLaRigaVuota: true,
                diSoliSaldi: $diSoliSaldi,
            ));

            // Ricreiamo l'inbox con i nuovi ID delle rate
            if ($vecchioStato === StatoPianoRate::APPROVATO) {
                PianoRateStatusUpdated::dispatch(
                    $condominio, $esercizio, $pianoRate, Auth::user(), 
                    StatoPianoRate::BOZZA, $vecchioStato
                );
            }

            DB::commit();

            $msg = "Piano rate ricalcolato con successo!";

            if ($nuoviCapitoli > 0) {
                $msg = "Sincronizzazione completata: inclusi {$nuoviCapitoli} nuovi capitoli di spesa.";
            } elseif (! empty($orphanIds)) {
                // L'utente ha chiesto di includere delle voci scoperte e non ne è entrata
                // nessuna: `SyncOrphanChaptersAction` prende solo le voci di primo livello che
                // nessun piano chiede già, quindi una sottovoce, o il resto di una voce chiesta in
                // parte, non passa mai e l'azione restituisce 0.
                //
                // Dichiarare comunque «ricalcolato con successo» è la forma peggiore di un
                // avviso sbagliato: non è un difetto che tace, è una conferma che mente. Chi
                // legge chiude la pagina convinto di aver risolto, e la voce resta scoperta.
                // Finché la sincronizzazione non sa raggiungere i sotto-conti, che è lavoro
                // sul percorso del denaro e sta fuori dalla beta.51, almeno lo diciamo.
                return back()->with($this->flashError(
                    "Ricalcolo eseguito, ma nessuna delle voci selezionate è stata inclusa nel piano: "
                    . "da qui entrano solo le voci di primo livello ancora da chiedere per intero. "
                    . "Per includere un sotto-conto, elimina il piano e ricrealo selezionando la voce. "
                    . "Per la parte che manca a una voce, crea un altro piano «Dalle voci del preventivo»."
                ));
            }

            if ($vociTolte !== []) {
                $msg .= count($vociTolte) === 1
                    ? " La voce «{$vociTolte[0]}» non è più nel piano: le sue rate non la chiedevano. Se nessun altro piano la chiede, mettila a rate con un piano «Dalle voci del preventivo»."
                    : ' Le voci «' . implode('», «', $vociTolte) . '» non sono più nel piano: le sue rate non le chiedevano. Se nessun altro piano le chiede, mettile a rate con un piano «Dalle voci del preventivo».';
            }

            $msg .= ($frase = $saldiAction->fraseDelPregressoCambiato($pianoRate, $pregressoDiPrima)) !== null ? ' ' . $frase : '';

            return back()->with($this->flashSuccess($msg));

        } catch (ScopertiNonAccettatiException $e) {
            DB::rollBack();
            return back()->with('scoperti_warning', $e->getScoperti());
        } catch (DestinatariCambiatiException $e) {
            DB::rollBack();
            return back()->with('destinatari_warning', $e->getCambiamenti());
        } catch (SpesaNegativaNelPianoException $e) {
            DB::rollBack();
            return back()->with($this->flashError($e->getMessage()));
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            // Il rifiuto di una regola che dice già la strada (la voce già a rate in un piano delle fatture, `SyncOrphanChaptersAction`) arriva alla pagina
            // con la sua frase sola, senza «Errore durante il ricalcolo» e senza una riga nel registro degli errori.
            if ($e instanceof \DomainException && \App\Support\Errori\MessaggioPerLaPagina::eUnaRegola($e)) {
                return back()->with($this->flashError(\App\Support\Errori\MessaggioPerLaPagina::di($e, 'PianoRateGenerationController@__invoke')));
            }
            if (($incrocio = RigeneraRateTenendoILegami::fraseDellIncrocio($e)) !== null) {
                return back()->with($this->flashError($incrocio));
            }
            Log::error("Errore rigenerazione piano rate", ['error' => $e->getMessage()]);
            return back()->with($this->flashError("Errore durante il ricalcolo: " . \App\Support\Errori\MessaggioPerLaPagina::di($e, 'PianoRateGenerationController@__invoke')));
        }
    }

    /** @return list<int> gli id delle voci che stanno nella pivot del piano */
    private function vociDelPiano(PianoRate $pianoRate): array
    {
        return DB::table('piano_rate_capitoli')->where('piano_rate_id', $pianoRate->id)->pluck('conto_id')->map(fn ($id) => (int) $id)->all();
    }

}
