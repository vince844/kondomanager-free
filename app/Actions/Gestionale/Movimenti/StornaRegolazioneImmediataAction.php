<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\Gestionale\Movimenti;

use App\Helpers\DateHelper;
use App\Enums\TipoMovimentoContabile;
use App\Exceptions\Gestionale\RegolazioneImmediataNonAmmessaException;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\ScritturaContabile;
use App\Services\Gestionale\DoubleEntryValidator;
use App\Services\Gestionale\VoceNelloStorno;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Storno di una registrazione a regolazione immediata.
 *
 * Il giornale è append-only: la scrittura originale non si cancella e non si
 * riscrive, si neutralizza con la sua inversa (DARE ↔ AVERE). È la regola cardine
 * del sigillo contabile — lo storno è SEMPRE ammesso, anche su una scrittura
 * sigillata, perché aggiunge un fatto nuovo invece di riscriverne uno passato.
 *
 * Cross-esercizio: se l'esercizio dell'originale è nel frattempo stato chiuso, lo
 * storno viene registrato nell'esercizio corrente aperto, con la provenienza
 * indicata in causale. Stesso paradigma della Variante B1 già adottata per lo
 * storno dei pagamenti fornitore. Una voce di una gestione che l'esercizio dello
 * storno non ha (o ha con il legame spento) non si ricopia: la riga va senza voce,
 * sullo stesso conto, con la voce di allora nella nota ({@see VoceNelloStorno}).
 */
class StornaRegolazioneImmediataAction
{
    public function execute(ScritturaContabile $scrittura, Condominio $condominio, string $motivo): ScritturaContabile
    {
        if ($scrittura->condominio_id !== $condominio->id) {
            throw new RegolazioneImmediataNonAmmessaException(
                'La scrittura non appartiene a questo condominio.'
            );
        }

        if ($scrittura->tipo_movimento !== TipoMovimentoContabile::REGOLAZIONE_IMMEDIATA) {
            throw new RegolazioneImmediataNonAmmessaException(
                'Questa operazione storna solo le registrazioni a regolazione immediata. '
                .'Per gli altri movimenti usa lo storno del documento che li ha generati.'
            );
        }

        // Anti storno-dello-storno e anti doppio click.
        $giaStornata = ScritturaContabile::where('scrittura_padre_id', $scrittura->id)
            ->where('tipo_movimento', TipoMovimentoContabile::STORNO_REGOLAZIONE_IMMEDIATA)
            ->exists();

        if ($giaStornata) {
            throw new RegolazioneImmediataNonAmmessaException(
                "La registrazione {$scrittura->numero_protocollo} è già stata stornata."
            );
        }

        return DB::transaction(function () use ($scrittura, $condominio, $motivo) {

            $esercizioOriginale = $scrittura->esercizio;
            $crossEsercizio = false;
            $esercizioTarget = $esercizioOriginale;

            if (! $esercizioOriginale || $esercizioOriginale->stato === 'chiuso') {
                // L'esercizio aperto: con due aperti il più recente (Coda 646, decisione 707 (4), `HasEsercizio`), non il primo che il database restituisce.
                $esercizioTarget = Esercizio::apertoPiuRecente((int) $condominio->id);

                if (! $esercizioTarget) {
                    throw new RegolazioneImmediataNonAmmessaException(
                        "L'esercizio della registrazione è chiuso e non esiste un esercizio "
                        .'aperto in cui appoggiare lo storno.'
                    );
                }

                $crossEsercizio = true;
            }

            $causale = $crossEsercizio
                ? sprintf(
                    'Storno %s: %s. Originale in esercizio «%s».',
                    $scrittura->numero_protocollo, $motivo, $esercizioOriginale?->nome ?? '—'
                )
                : sprintf('Storno %s: %s', $scrittura->numero_protocollo, $motivo);

            $storno = ScritturaContabile::create([
                'condominio_id' => $condominio->id,
                'esercizio_id' => $esercizioTarget->id,
                'gestione_id' => $scrittura->gestione_id,
                'scrittura_padre_id' => $scrittura->id,
                'data_registrazione' => DateHelper::oggiUtente(),
                // La regola dello storno di un incasso: un errore si annulla alla data dell'originale nello stesso esercizio; in un esercizio diverso
                // (l'originale è chiuso), oggi. Con la data di oggi nello stesso esercizio lo storno cadrebbe fuori dal suo periodo.
                'data_competenza' => $crossEsercizio
                    ? DateHelper::oggiUtente()
                    : ($scrittura->data_competenza?->format('Y-m-d') ?? DateHelper::oggiUtente()),
                'causale' => mb_substr($causale, 0, 255),
                'tipo_movimento' => TipoMovimentoContabile::STORNO_REGOLAZIONE_IMMEDIATA,
                // Lo storno ha il fornitore della registrazione che annulla.
                'fornitore_id' => $scrittura->fornitore_id,
                'stato' => 'registrata',
                'created_by' => Auth::id(),
                'note' => 'Annullamento prot. '.$scrittura->numero_protocollo,
            ]);

            // Righe speculari: il capitolo di spesa si scarica, la cassa rientra.
            // voce_spesa_id viene propagato così il budget del capitolo torna libero; nell'anno dopo,
            // solo se l'esercizio dello storno ha la gestione della voce.
            foreach ($scrittura->righe as $riga) {
                [$voce, $perche] = VoceNelloStorno::per($riga->voce_spesa_id, $esercizioOriginale, $esercizioTarget);
                $storno->righe()->create([
                    'conto_contabile_id' => $riga->conto_contabile_id,
                    'cassa_id' => $riga->cassa_id,
                    'voce_spesa_id' => $voce,
                    'anagrafica_id' => $riga->anagrafica_id,
                    'immobile_id' => $riga->immobile_id,
                    'tipo_riga' => $riga->tipo_riga === 'dare' ? 'avere' : 'dare',
                    'importo' => $riga->importo,
                    'note' => $perche === null ? 'Storno — '.$riga->note : rtrim('Storno — '.$riga->note).' '.$perche,
                ]);
            }

            DoubleEntryValidator::validateOrFail($storno->id);

            return $storno;
        });
    }
}
