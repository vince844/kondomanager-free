<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\Gestionale\Movimenti;

use App\Exceptions\Gestionale\AccontoAnnoDopoFuoriDallEsercizioException;
use App\Exceptions\Gestionale\AccontoAnnoDopoNonSullOrdinariaException;
use App\Exceptions\Gestionale\AccontoConRateException;
use App\Helpers\DateHelper;
use App\Helpers\MoneyHelper;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\Gestione;
use App\Services\Gestionale\AccontiDellePersone;
use App\Services\Gestionale\DoubleEntryValidator;
use App\Services\Gestionale\Esercizi\EsercizioDellaData;
use Illuminate\Support\Facades\DB;

/**
 * Il versamento di chi non ha ancora una rata nella gestione (decisione 1311, Coda 1042): si registra come acconto della persona.
 *
 * Sul giornale: DARE la cassa o la banca, AVERE «Anticipi da condomini» (2101) con la persona, la gestione sulla scrittura e, se la persona ha una sola
 * unità nel condominio, l'unità. È un incasso di rate come gli altri per l'elenco, il registro e la ricevuta, ma senza quote pagate: lo scalo sulla prima
 * rata lo scrive l'emissione, con la conferma dell'amministratore ({@see AccontiDellePersone}).
 *
 * Con una rata nella gestione, emessa o no, il denaro va sulle rate e l'acconto non nasce: l'azione lo rifiuta anche se la richiesta lo chiede.
 *
 * **L'eccezione, «in anticipo» (tappa 7, decisione 1352 (2)):** il versamento che l'amministratore dichiara per le rate dell'esercizio dopo (il 12/12/2026
 * Rossi versa € 120,00 per la rata di gennaio 2027) è un acconto sull'ordinaria anche se la persona ha ancora rate dell'esercizio in corso. Porta il segno
 * `acconto_anno_dopo` sulla registrazione, e solo questo salta la clausola delle rate: lo scalo lo propone alle emissioni di un esercizio seguente.
 *
 * **«Versato da»** (1.13.0-beta.7): l'acconto resta della persona scelta, e chi ha versato, se è un altro, si scrive dove lo scrive un incasso normale
 * ({@see StoreIncassoRateAction}): nelle note delle righe e nel `riferimento` della riga in AVERE, da cui lo leggono l'elenco, il registro, la ricevuta e
 * l'estratto conto di chi ha versato.
 */
class RegistraAccontoAction
{
    /**
     * @param  array{pagante_id:int, cassa_id:int, gestione_id:int, data_pagamento:string, importo_totale:string|int|float, descrizione?:?string, acconto_anno_dopo?:?bool, versato_da_id?:?int}  $validated  importo in euro, come la richiesta
     *
     * @throws AccontoConRateException
     */
    public function execute(array $validated, Condominio $condominio): ScritturaContabile
    {
        // L'esercizio e il giorno del giornale li dice la data del versamento, come per ogni incasso (1.13.0-beta.2).
        $dove = EsercizioDellaData::per((int) $condominio->id, (string) $validated['data_pagamento']);
        $esercizio = $dove->esercizio;

        $personaId = (int) $validated['pagante_id'];
        $gestioneId = (int) $validated['gestione_id'];
        $centesimi = MoneyHelper::toCents($validated['importo_totale']);
        $persona = Anagrafica::findOrFail($personaId);
        $gestione = Gestione::where('condominio_id', $condominio->id)->findOrFail($gestioneId);
        $versatoDaId = (int) ($validated['versato_da_id'] ?? 0);
        $chiHaVersato = $versatoDaId !== 0 && $versatoDaId !== $personaId ? Anagrafica::findOrFail($versatoDaId) : null;

        $annoDopo = (bool) ($validated['acconto_anno_dopo'] ?? false);
        if ($annoDopo) {
            if ($gestione->tipo !== 'ordinaria') {
                throw new AccontoAnnoDopoNonSullOrdinariaException((string) $gestione->nome);
            }
            // L'anno «dopo» è quello dell'esercizio della data del versamento (non dell'esercizio in corso): la gestione dev'essere sua.
            if (! $esercizio->gestioni()->where('gestioni.id', $gestioneId)->exists()) {
                throw new AccontoAnnoDopoFuoriDallEsercizioException((string) $gestione->nome, (string) $esercizio->nome);
            }
        } elseif (app(AccontiDellePersone::class)->haRate((int) $condominio->id, $personaId, $gestioneId, (string) $validated['data_pagamento'])) {
            // L'anno dopo come lo scrive la pagina (`anniDelleFrasi`): il nome breve dell'esercizio dopo, se c'è già, o l'anno dopo la fine.
            $sulLOrdinaria = $gestione->tipo === 'ordinaria' && $esercizio->gestioni()->where('gestioni.id', $gestioneId)->exists();
            $dopo = $sulLOrdinaria ? \App\Models\Esercizio::where('condominio_id', $condominio->id)->where('data_inizio', '>', $esercizio->data_fine->toDateString())
                ->orderBy('data_inizio')->first() : null;
            throw new AccontoConRateException((string) $persona->nome, (string) $gestione->nome, ! $sulLOrdinaria ? null
                : ($dopo !== null ? \App\Services\Gestionale\ConguaglioDelRendiconto::annoBreve((string) $dopo->nome) : (string) ((int) $esercizio->data_fine->format('Y') + 1)));
        }

        return DB::transaction(function () use ($validated, $annoDopo, $condominio, $esercizio, $dove, $personaId, $gestioneId, $centesimi, $persona, $gestione, $chiHaVersato) {
            $cassa = Cassa::with('contoContabile')->findOrFail($validated['cassa_id']);
            $contoAnticipi = ContoContabile::where('condominio_id', $condominio->id)->where('ruolo', AccontiDellePersone::RUOLO)->whereNull('deleted_at')->firstOrFail();

            $scrittura = ScritturaContabile::create([
                'condominio_id'      => $condominio->id,
                'esercizio_id'       => $esercizio->id,
                'gestione_id'        => $gestioneId,
                'data_registrazione' => DateHelper::oggiUtente(),
                'data_competenza'    => $dove->dataNelGiornale,
                'causale'            => ($validated['descrizione'] ?? null) ?: 'Acconto di ' . $persona->nome,
                'tipo_movimento'     => 'incasso_rata',
                'stato'              => 'registrata',
                'created_by'         => auth()->id(),
                'acconto_anno_dopo'  => $annoDopo,
            ]);

            $scrittura->righe()->create([
                'conto_contabile_id' => $cassa->contoContabile->id,
                'cassa_id'           => $cassa->id,
                'tipo_riga'          => 'dare',
                'importo'            => $centesimi,
                'note'               => $chiHaVersato !== null
                    ? 'Acconto versato da ' . $chiHaVersato->nome . ' per conto di ' . $persona->nome
                    : 'Acconto di ' . $persona->nome,
            ]);
            $scrittura->righe()->create([
                'conto_contabile_id' => $contoAnticipi->id,
                'anagrafica_id'      => $personaId,
                'immobile_id'        => $this->unicaUnita((int) $condominio->id, $personaId),
                'tipo_riga'          => 'avere',
                'importo'            => $centesimi,
                // Senza quote nella gestione nessuna rata lo scalerà (Coda 1078): la nota non lo promette.
                'note'               => match (true) {
                    $annoDopo => 'Acconto per le rate dell\'esercizio dopo, della gestione «' . $gestione->nome . '»',
                    app(AccontiDellePersone::class)->senzaQuote((int) $condominio->id, $personaId, $gestioneId) => 'Acconto nella gestione «' . $gestione->nome . '», dove non ha quote',
                    default => 'Acconto da scalare dalle rate della gestione «' . $gestione->nome . '»',
                } . ($chiHaVersato !== null ? ', versato da ' . $chiHaVersato->nome : ''),
                'riferimento_type'   => $chiHaVersato !== null ? Anagrafica::class : null,
                'riferimento_id'     => $chiHaVersato?->id,
            ]);

            DoubleEntryValidator::validateOrFail($scrittura->id);

            return $scrittura;
        });
    }

    /** L'unità della persona, se in questo condominio ne ha una sola (titolarità in corso); altrimenti nessuna. */
    private function unicaUnita(int $condominioId, int $personaId): ?int
    {
        $unita = DB::table('anagrafica_immobile as ai')->join('immobili as i', 'i.id', '=', 'ai.immobile_id')
            ->where('i.condominio_id', $condominioId)->where('ai.anagrafica_id', $personaId)->where('ai.attivo', true)
            ->distinct()->pluck('i.id');

        return $unita->count() === 1 ? (int) $unita->first() : null;
    }
}
