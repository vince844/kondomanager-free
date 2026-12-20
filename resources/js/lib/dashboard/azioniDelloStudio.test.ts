// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le voci di «Azioni» nella dashboard dello studio (decisione 1469): due gruppi, «Scrivi» e «Aggiungi»; ogni voce solo per chi può creare quella cosa,
 * con lo stesso permesso del pulsante «Nuovo …» della sua pagina; un gruppo senza voci non c'è. Con un condominio scelto, gli indirizzi lo portano:
 * la comunicazione con `condomini[]` (decisione 946), la segnalazione, il documento e l'evento con `condominio`; la persona e il fornitore no.
 */

import { describe, expect, test } from 'vitest';
import { Permission } from '@/enums/Permission';
import { gruppiDelleAzioni, parametriDelCondominio } from './azioniDelloStudio';

/** L'indirizzo come lo scrive la prova: la rotta e i parametri, leggibili. */
const indirizzo = (rotta: string, parametri: Record<string, unknown>) => `${rotta}${Object.keys(parametri).length ? ` ${JSON.stringify(parametri)}` : ''}`;
const tutti = () => true;
const soltanto = (...permessi: Permission[]) => (p: Permission) => permessi.includes(p);

describe('Azioni della dashboard dello studio — le voci per permesso', () => {
    test('con tutti i permessi sei voci in due gruppi, nell\'ordine della bozza, con la loro riga', () => {
        const gruppi = gruppiDelleAzioni(tutti, null, indirizzo);
        expect(gruppi.map((g) => g.titolo)).toEqual(['Scrivi', 'Aggiungi']);
        expect(gruppi.flatMap((g) => g.voci.map((v) => [v.chiave, v.titolo, v.riga]))).toEqual([
            ['comunicazione', 'Una comunicazione', 'A tutti i condòmini o solo ad alcuni'],
            ['segnalazione', 'Una segnalazione', 'Un guasto o una richiesta, per un condominio'],
            ['documento', 'Un documento', 'Un verbale, un contratto, una polizza'],
            ['evento', 'Un evento in agenda', 'Una scadenza o un appuntamento'],
            ['persona', 'Una persona', 'Un condòmino, un inquilino o un collaboratore'],
            ['fornitore', 'Un fornitore', 'Una ditta o un professionista'],
        ]);
    });

    test('senza nessun permesso non c\'è nessun gruppo', () => {
        expect(gruppiDelleAzioni(() => false, null, indirizzo)).toEqual([]);
    });

    test('con solo «Crea comunicazioni» c\'è «Scrivi» con la comunicazione, e il gruppo «Aggiungi» non c\'è', () => {
        const gruppi = gruppiDelleAzioni(soltanto(Permission.CREATE_COMUNICAZIONI), null, indirizzo);
        expect(gruppi.map((g) => g.titolo)).toEqual(['Scrivi']);
        expect(gruppi[0].voci.map((v) => v.chiave)).toEqual(['comunicazione']);
    });

    test('ogni voce chiede il permesso del pulsante «Nuovo …» della sua pagina; la persona e il fornitore lo stesso, «Crea anagrafiche»', () => {
        const chiavi = (p: Permission) => gruppiDelleAzioni(soltanto(p), null, indirizzo).flatMap((g) => g.voci.map((v) => v.chiave));
        expect(chiavi(Permission.CREATE_SEGNALAZIONI)).toEqual(['segnalazione']);
        expect(chiavi(Permission.CREATE_ARCHIVE_DOCUMENTS)).toEqual(['documento']);
        expect(chiavi(Permission.CREATE_EVENTS)).toEqual(['evento']);
        expect(chiavi(Permission.CREATE_ANAGRAFICHE)).toEqual(['persona', 'fornitore']);
        // Vedere non basta per creare.
        expect(chiavi(Permission.VIEW_COMUNICAZIONI)).toEqual([]);
        expect(chiavi(Permission.VIEW_ANAGRAFICHE)).toEqual([]);
    });
});

describe('Azioni della dashboard dello studio — gli indirizzi', () => {
    test('senza un condominio scelto le pagine si aprono vuote', () => {
        const href = Object.fromEntries(gruppiDelleAzioni(tutti, null, indirizzo).flatMap((g) => g.voci.map((v) => [v.chiave, v.href])));
        expect(href).toEqual({
            comunicazione: 'comunicazioni.create',
            segnalazione: 'segnalazioni.create',
            documento: 'documenti.create',
            evento: 'eventi.create',
            persona: 'anagrafiche.create',
            fornitore: 'fornitori.create',
        });
    });

    test('con il condominio scelto lo portano la comunicazione (`condomini[]`), la segnalazione, il documento e l\'evento; la persona e il fornitore no', () => {
        const href = Object.fromEntries(gruppiDelleAzioni(tutti, 46, indirizzo).flatMap((g) => g.voci.map((v) => [v.chiave, v.href])));
        expect(href).toEqual({
            comunicazione: 'comunicazioni.create {"condomini":[46]}',
            segnalazione: 'segnalazioni.create {"condominio":46}',
            documento: 'documenti.create {"condominio":46}',
            evento: 'eventi.create {"condominio":46}',
            persona: 'anagrafiche.create',
            fornitore: 'fornitori.create',
        });
    });

    test('un condominio che non è un numero intero positivo non entra nell\'indirizzo', () => {
        for (const valore of [0, -3, 1.5, Number.NaN, null, undefined]) {
            expect(parametriDelCondominio('segnalazione', valore as number | null)).toEqual({});
            expect(parametriDelCondominio('comunicazione', valore as number | null)).toEqual({});
        }
        expect(parametriDelCondominio('persona', 46)).toEqual({});
        expect(parametriDelCondominio('fornitore', 46)).toEqual({});
    });
});
