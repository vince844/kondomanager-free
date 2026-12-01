<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Un rimborso del credito delle entrate dell'anno con la quota non ancora a giornale, scritto nel database come lo scriveva il programma
 * prima che il rimborso si fermasse a ciò che è già nei conti (`RataQuote::creditoRimborsabile`). Oggi il modulo non lo registra più, ma i
 * rimborsi già scritti così restano: le prove che ne seguono la contabilità (l'emissione che lo chiude, lo storno, la lettura dei debiti, il
 * promemoria del portale) partono da qui.
 *
 * Le righe sono quelle di `RimborsaCreditoAction`: prima il riporto ancora fra le «Passate gestioni», poi il resto fra i crediti verso
 * condomini, la cassa in AVERE, la quota consumata con la pivot e lo stato ricalcolato; poi il promemoria si riallinea come dopo il modulo.
 *
 * Anche il rimborso oltre il credito netto della persona nella gestione si fermava solo dopo (decisione 880 (2)): `t4e_rimborsoDiPrima()` lo
 * registra com'era possibile, dalla rotta e dall'azione vere, per le prove che ne seguono la contabilità.
 */

use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\ScritturaContabile;
use App\Services\Gestionale\CreditoService;
use App\Services\Gestionale\DoubleEntryValidator;
use App\Services\Gestionale\EventiRataCondomino;
use Illuminate\Support\Facades\DB;

if (! function_exists('t4e_rimborsoGiaScritto')) {
    /** Restituisce l'id della scrittura del rimborso. `$importo` in centesimi. */
    function t4e_rimborsoGiaScritto(RataQuote $quota, Cassa $cassa, string $il, int $importo, ?string $nota = null): int
    {
        $id = DB::transaction(function () use ($quota, $cassa, $il, $importo, $nota) {
            $quota = RataQuote::whereKey($quota->id)->with(['rata.pianoRate', 'anagrafica'])->firstOrFail();
            $piano = $quota->rata->pianoRate;
            $condominioId = (int) $piano->condominio_id;
            $esercizioId = (int) ($piano->esercizio_id ?? DB::table('esercizi')->where('condominio_id', $condominioId)->where('stato', 'aperto')->value('id'));
            $passate = ContoContabile::where('condominio_id', $condominioId)->where('ruolo', 'passate_gestioni')->whereNull('deleted_at')->first();
            $crediti = ContoContabile::where('condominio_id', $condominioId)->where('ruolo', 'crediti_condomini')->whereNull('deleted_at')->firstOrFail();
            $suPassate = min($importo, $quota->creditoSuPassate($passate?->id));

            $scrittura = ScritturaContabile::create([
                'condominio_id' => $condominioId, 'esercizio_id' => $esercizioId, 'gestione_id' => $piano->gestione_id,
                'data_registrazione' => $il, 'data_competenza' => $il, 'causale' => 'Rimborso credito a ' . $quota->anagrafica->nome,
                'descrizione' => $nota, 'tipo_movimento' => 'rimborso_condomino', 'stato' => 'registrata',
                'note' => 'Credito delle entrate dell\'anno, con la sua quota non ancora a giornale: contropartita Crediti verso condomini, dove la chiude la scrittura della quota quando va a giornale.',
            ]);
            foreach ([[$passate, $suPassate], [$crediti, $importo - $suPassate]] as [$conto, $parte]) {
                if ($parte > 0) {
                    $scrittura->righe()->create(['conto_contabile_id' => $conto->id, 'anagrafica_id' => $quota->anagrafica_id, 'rata_id' => $quota->rata_id,
                        'immobile_id' => $quota->immobile_id, 'tipo_riga' => 'dare', 'importo' => $parte, 'note' => 'Rimborso del credito']);
                }
            }
            $cassa->loadMissing('contoContabile');
            $scrittura->righe()->create(['conto_contabile_id' => $cassa->contoContabile->id, 'cassa_id' => $cassa->id, 'tipo_riga' => 'avere', 'importo' => $importo,
                'note' => 'Rimborso credito a ' . $quota->anagrafica->nome]);
            $quota->pagamenti()->attach($scrittura->id, ['importo_pagato' => -$importo, 'data_pagamento' => $il]);
            $quota->ricalcolaStato();
            DoubleEntryValidator::validateOrFail($scrittura->id);

            return (int) $scrittura->id;
        });

        $eventi = app(EventiRataCondomino::class);
        $eventi->allineaPagato($eventi->coppieToccate(ScritturaContabile::findOrFail($id)));

        return $id;
    }
}

if (! function_exists('t4e_rimborsoDiPrima')) {
    /**
     * Esegue `$richiesta` (una chiamata alla rotta del rimborso, o la pagina che lo offre) senza il tetto del credito netto, com'era prima della
     * decisione 880 (2): oggi quel rimborso si rifiuta, ma quelli già registrati restano.
     */
    function t4e_rimborsoDiPrima(Closure $richiesta): mixed
    {
        app()->instance(CreditoService::class, new class extends CreditoService
        {
            public function tettoDelRimborso(int $condominioId, int $anagraficaId): array
            {
                return DB::table('gestioni')->pluck('id')->push(0)->mapWithKeys(fn ($id) => [(int) $id => PHP_INT_MAX])->all();
            }
        });
        try {
            return $richiesta();
        } finally {
            app()->forgetInstance(CreditoService::class);
        }
    }
}
