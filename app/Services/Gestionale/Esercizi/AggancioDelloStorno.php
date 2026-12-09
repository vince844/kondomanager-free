<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Exceptions\Gestionale\RifiutoDellEsercizioDellaData;
use App\Models\Esercizio;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestione;
use Illuminate\Support\Facades\DB;

/**
 * Lo storno di una fattura di un anno bloccato (Coda 981, decisione 1190). La nota va nell'esercizio in corso, al suo primo giorno (1096); se la gestione
 * della fattura lì non c'è, la finestra dello storno lo dice prima di confermare («La gestione «Ascensore» non è del 2027: lo storno la aggancia al
 * 2027»), e alla conferma la gestione si aggancia come con «Aggancia al …» (`AggancioDellaGestione`, 1161) e la nota entra.
 *
 * Lo storno prende per forza la gestione della fattura: fermarlo darebbe all'amministratore un passo in più con lo stesso risultato. Le stesse letture
 * servono alla finestra e allo storno, così la frase e ciò che succede non si separano.
 */
final class AggancioDelloStorno
{
    /**
     * Dove va la nota (G19, decisione 1098): la data della scrittura della fattura, come ogni correzione senza natura. Nel terminato resta nel suo anno
     * alla sua data; in un anno approvato o bloccato va nell'in corso, al suo primo giorno.
     *
     * @throws RifiutoDellEsercizioDellaData
     */
    public static function dove(FatturaPassiva $fattura): EsitoDellaData
    {
        return EsercizioDellaData::perLoStorno((int) $fattura->condominio_id, null,
            $fattura->scritture()->where('tipo_movimento', 'fattura_acquisto')->orderBy('data_competenza')->value('data_competenza') ?? $fattura->data_documento);
    }

    /**
     * La gestione della nota (Coda 687, decisione 507): quella che la fattura ricorda. Per i dati di prima, che non la ricordano, la gestione
     * dell'esercizio della nota (prima l'ordinaria, poi la più vecchia): così la nota entra dove va, e lo storno non aggancia una gestione che la fattura
     * non ha mai avuto. Senza l'esercizio, la prima gestione attiva del condominio, come prima.
     */
    public static function gestione(FatturaPassiva $fattura, ?Esercizio $esercizio = null): ?int
    {
        $gestioneId = $fattura->gestioneDellaFattura();
        if ($gestioneId !== null) {
            return $gestioneId;
        }
        if ($esercizio !== null) {
            $dellEsercizio = DB::table('esercizio_gestione as eg')->join('gestioni as g', 'g.id', '=', 'eg.gestione_id')
                ->where('eg.esercizio_id', $esercizio->id)->where('g.condominio_id', $fattura->condominio_id)
                ->orderByRaw("CASE WHEN g.tipo = 'ordinaria' THEN 0 ELSE 1 END")->orderByDesc('eg.attiva')->orderBy('g.id')->value('g.id');
            if ($dellEsercizio !== null) {
                return (int) $dellEsercizio;
            }
        }
        $prima = DB::table('gestioni')->where('condominio_id', $fattura->condominio_id)->where('attiva', true)->orderBy('id')->value('id');

        return $prima === null ? null : (int) $prima;
    }

    /**
     * La gestione da agganciare all'esercizio della nota, o null: la nota va nell'esercizio in corso, la gestione che la fattura ricorda ha i suoi
     * esercizi e quello non c'è. Solo quella che la fattura ricorda: la gestione di ripiego dei dati di prima non si aggancia mai. Una gestione senza
     * esercizi resta com'è, come nel modulo della fattura; un esercizio che non è in corso non si aggancia (lì «Aggancia al …» non porta), e il servizio
     * rifiuta con la frase delle pagine.
     */
    public static function daAgganciare(FatturaPassiva $fattura, Esercizio $esercizio): ?Gestione
    {
        $gestioneId = $fattura->gestioneDellaFattura();
        if ($gestioneId === null || $esercizio->stato !== Esercizio::IN_CORSO) {
            return null;
        }
        $esercizi = DB::table('esercizio_gestione')->where('gestione_id', $gestioneId)->pluck('esercizio_id')->map(fn ($id) => (int) $id);
        if ($esercizi->isEmpty() || $esercizi->contains((int) $esercizio->id)) {
            return null;
        }

        return Gestione::query()->find($gestioneId);
    }

    /** La frase della finestra dello storno, prima di confermare; null se lo storno non aggancia niente, o se non si può fare (lo dice il suo rifiuto). */
    public static function frase(FatturaPassiva $fattura): ?string
    {
        try {
            $dove = self::dove($fattura);
        } catch (RifiutoDellEsercizioDellaData) {
            return null;
        }
        $gestione = self::daAgganciare($fattura, $dove->esercizio);
        if ($gestione === null) {
            return null;
        }
        $anni = AggancioDellaGestione::anni($dove->esercizio);

        return 'La gestione «' . $gestione->nome . '» non è del ' . $anni . ': lo storno la aggancia al ' . $anni . '.';
    }
}
