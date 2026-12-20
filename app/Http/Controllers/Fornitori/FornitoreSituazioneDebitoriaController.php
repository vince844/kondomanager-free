<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Fornitori;

use App\Http\Controllers\Controller;
use App\Helpers\MoneyHelper;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Fornitore;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Saldo;
use App\Support\Fornitori\TestaDelFornitore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class FornitoreSituazioneDebitoriaController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Fornitore $fornitore)
    {
        // La situazione debitoria si legge con la scheda del fornitore; un debito pregresso si registra e si toglie
        // modificandolo (Coda 402).
        Gate::authorize('view', $fornitore);

        // Recuperiamo tutti i "saldi" (passività) legati a questo fornitore
        $situazioneDebitoria = Saldo::where('fornitore_id', $fornitore->id)
            ->with(['condominio', 'esercizio'])
            ->orderBy('id')
            ->get()
            ->map(function ($saldo) {
                return [
                    'id'            => $saldo->id,
                    'condominio'    => $saldo->condominio->nome,
                    'esercizio'     => $saldo->esercizio->nome,
                    'descrizione'   => $saldo->descrizione,
                    'importo'       => abs($saldo->saldo_iniziale), // Mostriamo il debito come valore positivo in UI
                    'data_inserimento' => $saldo->created_at->format('d/m/Y'),
                ];
            });

        return Inertia::render('fornitori/FornitoreSituazioneDebitoria', [
            'fornitore' => $fornitore,
            'testa'     => TestaDelFornitore::per($fornitore),
            'debiti'    => $situazioneDebitoria,
            // I condomini della finestra «Aggiungi un debito pregresso» arrivano quando si apre (decisione 947), ognuno
            // con l'esercizio aperto in cui il debito entrerebbe: è quello che `store` cerca, e la finestra lo dice prima.
            'condomini' => Inertia::optional(fn () => Condominio::select('id', 'nome')
                ->addSelect(['esercizio_aperto' => Esercizio::select('nome')
                    ->whereColumn('esercizi.condominio_id', 'condomini.id')
                    ->where('stato', 'aperto')
                    ->orderByDesc('data_inizio')
                    ->limit(1)])
                ->orderBy('nome')
                ->get()),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, Fornitore $fornitore)
    {
        Gate::authorize('update', $fornitore);

        // ⚠️ **`importo` arriva MASCHERATO, e con `numeric` non passava mai.**
        // La modale usa `MoneyInput` con `masked: true`, quindi il campo vale «380,00» —
        // punto per le migliaia, virgola per i decimali. `is_numeric('380,00')` è **false**
        // in PHP: la validazione falliva a ogni tentativo, e la modale non ha un posto dove
        // mostrare l'errore (nessun `InputError`), quindi il modulo rifiutava **in silenzio**
        // qualunque importo. Il caricamento dei debiti pregressi era di fatto inutilizzabile,
        // e con lui il percorso delle fatture pregresse, che questa pagina dichiara di
        // autorizzare. Corretto nella beta.75, insieme agli avvisi lato modale.
        //
        // La conversione la fa `MoneyHelper::toCents()`, che è il **confine di ingresso**
        // del progetto e sa leggere sia la stringa mascherata sia un numero puro. Una volta
        // sola: da qui in poi si ragiona in centesimi.
        $validated = $request->validate([
            'condominio_id' => 'required|exists:condomini,id',
            'descrizione'   => 'required|string|max:255',
            'importo'       => 'required',
        ]);

        $importoCents = MoneyHelper::toCents($validated['importo']);

        if ($importoCents <= 0) {
            return back()->withErrors([
                'importo' => 'Inserisci un importo maggiore di zero.',
            ])->withInput();
        }

        // 2. Troviamo l'esercizio APERTO per quel condominio
        // Senza un esercizio, non possiamo legare il debito allo Stato Patrimoniale Iniziale
        $condominio = Condominio::findOrFail($validated['condominio_id']);
        $esercizio = $condominio->esercizi()->where('stato', 'aperto')->orderBy('data_inizio', 'desc')->first();

        if (!$esercizio) {
            return back()->with('message', [
                'type' => 'error',
                'message' => "Impossibile salvare: il condominio {$condominio->nome} non ha un esercizio contabile aperto."
            ]);
        }

        // 3. Troviamo la gestione 'ordinaria' di default per l'esercizio
        // Spesso i saldi iniziali vengono caricati sulla gestione principale
        $gestione = $esercizio->gestioni()->where('tipo', 'ordinaria')->first() 
                    ?? $esercizio->gestioni()->first();

        // 4. Trasformazione Contabile: il segno. L'importo è già in centesimi (vedi sopra):
        // qui si inverte soltanto, perché un debito verso fornitore è una passività.
        $saldoIniziale = $importoCents * -1;

        // 5. Salvataggio nella tabella Saldi
        Saldo::create([
            'condominio_id'  => $condominio->id,
            'esercizio_id'   => $esercizio->id,
            'gestione_id'    => $gestione?->id,
            'fornitore_id'   => $fornitore->id,
            'anagrafica_id'  => null, // Fondamentale: NULL identifica un debito vs terzi
            'immobile_id'    => null,
            'saldo_iniziale' => $saldoIniziale,
            'descrizione'    => $validated['descrizione'],
            'origine'        => 'manuale',
            'is_applicato'   => true,
        ]);

        return redirect()->route('admin.fornitori.situazione-debitoria.index', $fornitore->id)
            ->with('message', [
                'type' => 'success',
                'message' => 'Debito pregresso registrato con successo. Ora è disponibile per la copertura fatture.'
            ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Fornitore $fornitore, Saldo $saldo)
    {
        Gate::authorize('update', $fornitore);

        // Sicurezza: verifichiamo che il saldo appartenga effettivamente a questo fornitore
        if ($saldo->fornitore_id !== $fornitore->id) {
            return back()->with('message', [
                'type' => 'error',
                'message' => 'Operazione non autorizzata.'
            ]);
        }

        // Una pendenza che una fattura pregressa estingue resta finché la fattura c'è: la fattura la nomina
        // (`fatture_passive.saldo_patrimoniale_id`) e il database non lascia il riferimento vuoto (Coda 409). La pagina
        // dice quale fattura la usa, e la pendenza resta com'è.
        $fatture = FatturaPassiva::where('saldo_patrimoniale_id', $saldo->id)->pluck('numero_documento');

        if ($fatture->isNotEmpty()) {
            return back()->with('message', [
                'type' => 'error',
                'message' => trans_choice('fornitori.situazione_debitoria.debito_estinto', $fatture->count(), [
                    'fatture' => $fatture->map(fn ($numero) => $numero ?: 'S/N')->implode(', '),
                ]),
            ]);
        }

        // Una pendenza di un esercizio approvato o bloccato non si elimina più (tabella stato × azione, riga S03; decisione 1096): la frase lo dice,
        // invece del rifiuto della guardia degli esercizi.
        if ($saldo->esercizio?->chiusoAllaScrittura()) {
            return back()->with('message', ['type' => 'error',
                'message' => 'La pendenza è nell\'esercizio ' . $saldo->esercizio->nomeEStato() . ', che non cambia più: non si elimina.']);
        }

        // Eliminiamo il record
        $saldo->delete();

        return back()->with('message', [
            'type' => 'success',
            'message' => 'Pendenza rimossa correttamente dallo Stato Patrimoniale.'
        ]);
    }
}
