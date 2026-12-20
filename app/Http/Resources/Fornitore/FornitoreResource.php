<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Resources\Fornitore;

use App\Enums\Fiscale\TipoRitenuta;
use App\Helpers\DateHelper;
use App\Enums\RuoloRappresentanteFornitore;
use App\Helpers\MoneyHelper;
use App\Http\Resources\Anagrafica\AnagraficaResource;
use App\Http\Resources\Fornitore\Categorie\CategoriaFornitoreResource;
use App\Services\Gestionale\RitenutaService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FornitoreResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            // --- Informazioni Base e Identità ---
            'id'                    => $this->id,
            'ragione_sociale'       => $this->ragione_sociale,
            'stato'                 => $this->stato ?? 'attivo', // Fondamentale per i badge colorati
            'categoria'             => new CategoriaFornitoreResource($this->whenLoaded('categoria')),
            
            // --- Contatti ---
            'email'                 => $this->email,
            'pec'                   => $this->pec,
            'telefono'              => $this->telefono,
            'cellulare'             => $this->cellulare,
            'sito_web'              => $this->sito_web,
            
            // --- Sede ---
            'indirizzo'             => $this->indirizzo,
            'comune'                => $this->comune,
            'provincia'             => $this->provincia,
            'cap'                   => $this->cap,
            'nazione'               => $this->nazione,
            
            // --- Dati Fiscali e Societari ---
            'partita_iva'           => $this->partita_iva,
            'codice_fiscale'        => $this->codice_fiscale,
            'capitale_sociale'      => MoneyHelper::format($this->capitale_sociale ?? 0),
            'iscrizione_cciaa'      => $this->iscrizione_cciaa,
            'data_iscrizione_cciaa' => $this->data_iscrizione_cciaa?->format('d/m/Y'),
            'certificazione_iso'    => (bool) $this->certificazione_iso,
            'codice_ateco'          => $this->codice_ateco,
            'numero_iscrizione_ordine' => $this->numero_iscrizione_ordine, // Nome corretto del DB
            'note'                  => $this->note,

            // --- NUOVI CAMPI: Fatturazione e Tesoreria (V 1.9) ---
            'soggetto_ritenuta'          => (bool) $this->soggetto_ritenuta,
            'perc_ritenuta'              => $this->perc_ritenuta,
            'perc_imponibile_ritenuta'   => $this->perc_imponibile_ritenuta ?? '100',
            'codice_tributo'             => $this->codice_tributo,
            'giorni_scadenza'            => $this->giorni_scadenza ?? 0,
            'modalita_pagamento_default' => $this->modalita_pagamento_default ?? 'bonifico',

            // La ritenuta che le fatture applicano oggi, letta dal motore che la applica: la scheda in sola lettura la mostra al posto dei campi
            // grezzi, che con il regime nuovo restano vuoti (i campi grezzi restano per la modifica).
            'ritenuta_applicata'         => $this->ritenutaApplicata(),

            // --- NUOVI CAMPI: Regime Fiscale Ritenuta (V 1.10, Fase 1) ---
            'tipo_ritenuta'                 => $this->tipo_ritenuta?->value,
            'natura_percipiente'            => $this->natura_percipiente?->value,
            'residente_fiscale'             => (bool) ($this->residente_fiscale ?? true),
            'regime_forfetario'             => (bool) $this->regime_forfetario,
            'forfetario_dichiarato_il'      => $this->forfetario_dichiarato_il,
            'forfetario_riferimento'        => $this->forfetario_riferimento,
            'provvigioni_base_ridotta'      => (bool) $this->provvigioni_base_ridotta,
            'provvigioni_dichiarazione_il'  => $this->provvigioni_dichiarazione_il,

            // Logica IBAN: prende la colonna flat o cerca nel modulo conti correnti
            'iban_principale'            => $this->iban_principale ?? $this->contiCorrenti()->where('tipo', 'ordinario')->value('iban'),

            // --- Relazioni ---
            'referenti'             => AnagraficaResource::collection($this->whenLoaded('referenti')),

            // --- Elenco dei fornitori (decisione 926): ci sono solo dove il controllore li carica ---
            // Il ruolo del referente, con l'etichetta: `AnagraficaResource` non porta la pivot.
            'referenti_ruoli'       => $this->whenLoaded('referenti', fn () => $this->referenti
                ->map(fn ($r) => ['id' => $r->id, 'ruolo' => RuoloRappresentanteFornitore::tryFrom((string) ($r->pivot?->ruolo ?? ''))?->label()])
                ->values()
                ->all()),
            // Tutte le fatture (con una non si elimina) e quelle da pagare (la scritta sulla card).
            'fatture_count'         => $this->whenCounted('fatture'),
            'fatture_da_pagare'     => $this->whenCounted('fatture_da_pagare'),
        ];
    }

    /**
     * Regime, aliquota di oggi, base e codice tributo che `RitenutaService::calcola()` applica a una fattura di oggi; null per un fornitore non
     * soggetto. Senza un'aliquota da nessuna parte `mancante` lo dice; con il regime forfetario `esclusa` dice il motivo. Il codice dell'appalto senza
     * la natura del percipiente è da decidere (1019 o 1020): la scheda non ne inventa uno.
     *
     * @return array{regime: string, aliquota: ?float, base: ?float, codice_tributo: ?string, mancante: ?string, esclusa: ?string}|null
     */
    private function ritenutaApplicata(): ?array
    {
        if (! $this->soggetto_ritenuta) {
            return null;
        }
        $tipo = $this->tipo_ritenuta;
        $regime = $tipo?->label() ?? 'Percentuale scritta sulla scheda';
        try {
            $calcolo = app(RitenutaService::class)->calcola($this->resource, [], 10000, true, CarbonImmutable::parse(DateHelper::oggiUtente()));
        } catch (\DomainException) {
            return ['regime' => $regime, 'aliquota' => null, 'base' => null, 'codice_tributo' => null, 'mancante' => 'Aliquota mancante', 'esclusa' => null];
        }
        if ($calcolo->motivoEsclusione !== null) {
            return ['regime' => $regime, 'aliquota' => null, 'base' => null, 'codice_tributo' => null, 'mancante' => null, 'esclusa' => $calcolo->motivoEsclusione->label()];
        }
        $codice = $calcolo->codiceTributo;
        if ($codice === null && $tipo !== null) {
            $codice = $tipo === TipoRitenuta::APPALTO_4 ? 'Da decidere: serve la natura del percipiente' : $tipo->codiceTributo(null);
        }

        return ['regime' => $regime, 'aliquota' => $calcolo->aliquota, 'base' => $calcolo->percentualeBase, 'codice_tributo' => $codice, 'mancante' => null, 'esclusa' => null];
    }
}