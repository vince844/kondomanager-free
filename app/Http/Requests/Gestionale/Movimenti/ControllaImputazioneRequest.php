<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\Movimenti;

/**
 * La richiesta della rotta di sola lettura che dice al modulo dell'incasso, prima di salvare, se la distribuzione segue l'ordine delle
 * scadenze (decisioni 217 e 218). Riceve le righe come le riceve il salvataggio, con le stesse regole sulla persona, sulle quote e
 * sulla gestione; non le servono la cassa, la causale, l'attività da chiudere né la rata della parte in più, che non cambiano
 * l'ordine. La scelta sul credito della posizione (decisione 30.7) può mancare ancora: il modulo chiede l'esito mentre la si fa.
 *
 * La data del versamento (Coda 1092): facoltativa. Con la data le rate sono quelle di quel giorno e la risposta dice anche che cosa cambia nei versamenti
 * registrati dopo ({@see \App\Services\Gestionale\Incassi\OrdineDelleDate}); senza, l'esito di prima, sulle rate di oggi.
 */
class ControllaImputazioneRequest extends StoreIncassoRateRequest
{
    public function rules(): array
    {
        $regole = parent::rules();
        unset($regole['cassa_id'], $regole['descrizione'], $regole['related_task_id'], $regole['dal_compito_id'], $regole['quota_parte_in_piu_id'],
            $regole['imputazione_scelta'], $regole['imputazione_nota']);
        $regole['credito_prima'] = ['nullable', 'boolean'];
        $regole['data_pagamento'] = ['nullable', 'date', 'before_or_equal:' . \App\Helpers\DateHelper::oggiUtente()];

        return $regole;
    }
}
