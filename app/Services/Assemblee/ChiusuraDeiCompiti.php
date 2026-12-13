<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Assemblee;

use App\Models\Evento;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\RispostaPromemoria;
use App\Services\Gestionale\Inbox\TipiDeiCompiti;
use App\Services\Gestionale\RispostePromemoria;

/**
 * I compiti che il programma chiude da solo per le assemblee (R10, R12 del progetto della tappa 2), con la frase nella risposta del compito («Chiuso: il
 * punto è nell'ordine del giorno del 15/12/2026», «Chiuso dalla delibera del 15/12/2026, punto 3»). Non sono righe del registro delle modifiche (decisione
 * 547 (2)). «Fatto» e «Non serve» restano a chi apre il compito (decisione 395 (1)(a)).
 */
final class ChiusuraDeiCompiti
{
    /** I compiti dello sforo di una fattura: l'unica chiave è `meta.context.fattura_id` (`SyncScadenziarioWithFattura`). */
    public const TIPI_DELLO_SFORO = ['convocazione_urgenza', 'ratifica_sforo'];

    /** La frase con cui lo storno chiude i compiti dello sforo della fattura stornata. */
    public const FRASE_STORNATA = 'Chiuso: la fattura è stata stornata.';

    /** Chiude un compito con la frase; uno già chiuso resta com'è. Rende se l'ha chiuso. */
    public static function chiudi(?Evento $compito, string $frase): bool
    {
        if ($compito === null || $compito->is_completed) {
            return false;
        }

        return app(RispostePromemoria::class)->chiudiDalProgramma($compito, $frase) !== null;
    }

    /**
     * Chiude i compiti aperti dello sforo della fattura («Assemblee da convocare» e «Ratifiche in assemblea»), con la frase; rende i nomi dei compiti chiusi,
     * per la riga della ratifica.
     *
     * @return list<string>
     */
    public static function delloSforo(FatturaPassiva $fattura, string $frase): array
    {
        $chiusi = [];
        foreach (self::TIPI_DELLO_SFORO as $tipo) {
            $compiti = Evento::query()->where('meta->type', $tipo)->where('meta->context->fattura_id', (int) $fattura->id)
                ->where('is_completed', false)->orderBy('id')->get();
            foreach ($compiti as $compito) {
                if (self::chiudi($compito, $frase)) {
                    $chiusi[$tipo] = TipiDeiCompiti::nome($tipo);
                }
            }
        }

        return array_values($chiusi);
    }

    /**
     * La nota di credito eliminata riporta in vita la fattura stornata: i compiti dello sforo che **il programma** aveva chiuso con la frase dello storno
     * ({@see FRASE_STORNATA}) si riaprono, se la fattura aspetta ancora la ratifica (correzione M4 della tappa 2b). Quelli chiusi da una persona («Fatto»,
     * «Non serve») restano com'erano: l'ultima riga del registro della risposta dice chi li ha chiusi. Rende i nomi dei compiti riaperti.
     *
     * @return list<string>
     */
    public static function riapriDelloSforo(FatturaPassiva $fattura, string $fraseDellaChiusura, string $fraseDellaRiapertura): array
    {
        $riaperti = [];
        foreach (self::TIPI_DELLO_SFORO as $tipo) {
            $compiti = Evento::query()->where('meta->type', $tipo)->where('meta->context->fattura_id', (int) $fattura->id)
                ->where('is_completed', true)->orderBy('id')->get();
            foreach ($compiti as $compito) {
                $risposta = RispostaPromemoria::where('argomento', RispostePromemoria::COMPITO)->where('evento_id', $compito->id)->first();
                $ultima = collect((array) ($risposta?->registro ?? []))->last();
                $delProgramma = is_array($ultima) && ($ultima['tipo'] ?? null) === RispostePromemoria::FATTO && ($ultima['dati']['dal_programma'] ?? false) === true
                    && ($ultima['nota'] ?? null) === $fraseDellaChiusura;
                if ($delProgramma && app(RispostePromemoria::class)->riapriDalProgramma($compito, $fraseDellaRiapertura) !== null) {
                    $riaperti[$tipo] = TipiDeiCompiti::nome($tipo);
                }
            }
        }

        return array_values($riaperti);
    }
}
