// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/** Le parole del bollettino che servono a più componenti: le voci del conto nella matrice, e perché di una rata si versa meno del suo resto. */

import { trans } from 'laravel-vue-i18n';
import { restoDaVersare } from '@/lib/portale/bollettino';
import { giornoCorto } from '@/lib/portale/casa';

/** «€ 255,61 già segnalati: da versare € 52,79» ({@link restoDaVersare}), con le cifre scritte da `euro`; `null` se la rata si versa tutta. */
export function fraseDelResto(rata: Parameters<typeof restoDaVersare>[0], euro: (centesimi: number) => string): string | null {
    const resto = restoDaVersare(rata);

    return resto && trans(resto.chiave, Object.fromEntries(Object.entries(resto.cifre).map(([nome, cifra]) => [nome, euro(cifra)])));
}

/** «Le rate», «Dal tuo credito», «Già segnalati», «In verifica, del 10/03»: le voci di {@link vociDellaMatrice}. */
export function etichettaDellaVoce(chiave: 'le-rate' | 'dal-credito' | 'gia-segnalati' | 'in-verifica', giorno?: string | null): string {
    if (chiave === 'in-verifica') {
        return giorno
            ? trans('portale.bonifico.matrice_in_verifica_del', { giorno: giornoCorto(giorno) })
            : trans('portale.bonifico.in_verifica_badge');
    }

    return trans(`portale.bonifico.${{ 'le-rate': 'le_rate', 'dal-credito': 'conto_dal_credito', 'gia-segnalati': 'conto_gia_segnalati' }[chiave]}`);
}
