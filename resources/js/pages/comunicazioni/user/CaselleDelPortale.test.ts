// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le caselle dei moduli del portale (Coda 584): ogni casella ha l'id che la sua etichetta nomina, e la casella di `is_private` porta l'etichetta e
 * la spiegazione di «Privata».
 *
 * Fino alla 1.12.0-beta.6 la modifica di una comunicazione dal portale mostrava «Consenti commenti» sulla casella di `is_private`, con gli id delle
 * due caselle scambiati: togliendo la spunta un condòmino rendeva pubblica a tutto il palazzo la sua comunicazione privata, perché il controller,
 * con `is_private` falso, stacca l'autore (`ComunicazioneController::update`). Nel modulo nuovo la casella «In evidenza» aveva l'id di «Privata», e
 * la sua etichetta non la accendeva. Le pagine si leggono come testo: il difetto è nel collegamento fra la casella e la sua etichetta.
 *
 * Dal 19/12/2026 (decisione 1547 (3)) i moduli hanno la forma di quelli dello studio: la casella è un interruttore (`Switch`) con l'etichetta
 * davanti, e l'etichetta porta il titolo e la spiegazione. Le regole restano le stesse, per l'una e per l'altra forma.
 */

import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, test } from 'vitest';

type Casella = { modello: string; id: string | null; per: string | null; chiavi: string[] };

/**
 * Le caselle di una pagina con la loro etichetta: il campo del modulo, l'id, il `for` dell'etichetta e le chiavi dei testi dentro l'etichetta.
 * Due forme: la casella seguita dalla sua etichetta (`<Checkbox/>` e `<label>`), o l'etichetta seguita dal suo interruttore (`<label>` e
 * `<Switch/>`, come nei moduli dello studio). Un'etichetta non ne attraversa un'altra.
 */
function caselle(pagina: string): Casella[] {
    const sorgente = readFileSync(fileURLToPath(new URL(`../../${pagina}`, import.meta.url)), 'utf8');
    const casella = (attributi: string, etichetta: string, dentro: string): Casella => ({
        modello: /v-model="form\.(\w+)"/.exec(attributi)?.[1] ?? '',
        id: /\bid="([^"]+)"/.exec(attributi)?.[1] ?? null,
        per: /\bfor="([^"]+)"/.exec(etichetta)?.[1] ?? null,
        chiavi: [...dentro.matchAll(/trans\('([^']+)'\)/g)].map((k) => k[1]),
    });

    return [
        ...[...sorgente.matchAll(/<Checkbox\b([\s\S]*?)\/>\s*<label\b([^>]*)>([\s\S]*?)<\/label>/g)].map(([, attributi, etichetta, dentro]) =>
            casella(attributi, etichetta, dentro),
        ),
        ...[...sorgente.matchAll(/<label\b([^>]*)>((?:(?!<label\b)[\s\S])*?)<\/label>\s*<Switch\b([\s\S]*?)\/>/g)].map(([, etichetta, dentro, attributi]) =>
            casella(attributi, etichetta, dentro),
        ),
    ];
}

const PAGINE = ['comunicazioni/user/ComunicazioniEdit.vue', 'comunicazioni/user/ComunicazioniNew.vue', 'segnalazioni/user/SegnalazioniEdit.vue'];

describe('le caselle dei moduli del portale', () => {
    test.each(PAGINE)('%s: ogni casella ha come id il suo campo, e la sua etichetta la nomina', (pagina) => {
        const trovate = caselle(pagina);

        expect(trovate.length).toBeGreaterThan(0);
        for (const c of trovate) {
            expect({ campo: c.modello, id: c.id, per: c.per }).toEqual({ campo: c.modello, id: c.modello, per: c.modello });
        }
    });

    test.each(['comunicazioni/user/ComunicazioniEdit.vue', 'comunicazioni/user/ComunicazioniNew.vue'])(
        '%s: la casella di «is_private» dice «Privata», con la sua spiegazione; nessuna casella dice «Consenti commenti»',
        (pagina) => {
            const trovate = caselle(pagina);
            const privata = trovate.find((c) => c.modello === 'is_private');

            // Dal 05/12/2026 (decisione 1034) la spiegazione è il suggerimento della «i», senza il titolo che ripeteva l'etichetta.
            expect(privata?.chiavi).toEqual(['comunicazioni.label.private', 'comunicazioni.tooltip.private']);
            expect(trovate.flatMap((c) => c.chiavi)).not.toContain('comunicazioni.label.comments');
        },
    );
});
