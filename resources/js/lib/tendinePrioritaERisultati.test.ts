// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le tendine dei moduli delle comunicazioni e delle segnalazioni: la priorità, lo stato e la pubblicazione si trovano scrivendoli in italiano («Media», «Chiusa», «Bozza»), perché la
 * ricerca di `v-select` guarda l'etichetta e non la chiave di traduzione; e quando la ricerca non trova niente la frase è in italiano,
 * non «Sorry, no matching options.».
 */

import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import vSelect from 'vue-select';

const dizionario: Record<string, string> = {
    'comunicazioni.priority.low': 'Bassa',
    'comunicazioni.priority.medium': 'Media',
    'comunicazioni.priority.high': 'Alta',
    'comunicazioni.priority.urgent': 'Urgente',
    'segnalazioni.priority.low': 'Bassa',
    'segnalazioni.priority.medium': 'Media',
    'segnalazioni.priority.high': 'Alta',
    'segnalazioni.priority.urgent': 'Urgente',
    'segnalazioni.status.open': 'Aperta',
    'segnalazioni.status.in_progress': 'In lavorazione',
    'segnalazioni.status.closed': 'Chiusa',
    'segnalazioni.publication.draft': 'Bozza',
    'segnalazioni.publication.published': 'Pubblicata',
    'comunicazioni.publication.draft': 'Bozza',
    'comunicazioni.publication.published': 'Pubblicata',
};
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => dizionario[chiave] ?? chiave }));

const { priorityConstants: delleComunicazioni, publishedConstants: pubblicazioneComunicazioni } = await import('@/lib/comunicazioni/constants');
const { priorityConstants: delleSegnalazioni, publishedConstants: pubblicazioneSegnalazioni, statoConstants } = await import('@/lib/segnalazioni/constants');

describe('lo stato e la pubblicazione si trovano scrivendoli', () => {
    for (const [nome, opzioni, cercate] of [
        ['stato delle segnalazioni', statoConstants, [['Chiusa', 'chiusa'], ['In lavorazione', 'in lavorazione'], ['aperta', 'aperta']]],
        ['pubblicazione delle segnalazioni', pubblicazioneSegnalazioni, [['Bozza', false], ['Pubblicata', true]]],
        ['pubblicazione delle comunicazioni', pubblicazioneComunicazioni, [['Bozza', false], ['Pubblicata', true]]],
    ] as const) {
        test(nome, async () => {
            for (const [cercata, valore] of cercate) {
                const w = mount(vSelect, { props: { options: [...opzioni], label: 'label' } });
                await w.get('input.vs__search').setValue(cercata);

                expect((w.vm as unknown as { filteredOptions: { value: unknown }[] }).filteredOptions.map((o) => o.value), cercata).toEqual([valore]);
                w.unmount();
            }
        });
    }
});

describe('la priorità si trova scrivendola', () => {
    for (const [nome, opzioni] of [['comunicazioni', delleComunicazioni], ['segnalazioni', delleSegnalazioni]] as const) {
        test(`nel modulo delle ${nome} «Media», «Alta», «Bassa» e «Urgente» danno la loro priorità`, async () => {
            for (const [cercata, valore] of [['Media', 'media'], ['alta', 'alta'], ['Bassa', 'bassa'], ['urgente', 'urgente']]) {
                const w = mount(vSelect, { props: { options: opzioni, label: 'label' } });
                await w.get('input.vs__search').setValue(cercata);

                expect((w.vm as unknown as { filteredOptions: { value: string }[] }).filteredOptions.map((o) => o.value)).toEqual([valore]);
                w.unmount();
            }
        });
    }
});

const moduli = [
    'comunicazioni/ComunicazioniNew', 'comunicazioni/ComunicazioniEdit', 'segnalazioni/SegnalazioniNew', 'segnalazioni/SegnalazioniEdit',
    'comunicazioni/user/ComunicazioniNew', 'comunicazioni/user/ComunicazioniEdit', 'segnalazioni/user/SegnalazioniEdit',
];

describe('nei moduli una ricerca senza risultati parla italiano', () => {
    for (const modulo of moduli) {
        test(`${modulo}: ogni tendina ha la sua frase`, () => {
            const sorgente = readFileSync(resolve(process.cwd(), `resources/js/pages/${modulo}.vue`), 'utf8');
            const tendine = sorgente.split('<v-select').slice(1);

            // I moduli dello studio nella grafica nuova non hanno più `v-select`: le tendine sono `MenuFiltroSelect` e `MenuFiltroMultiSelect`, e la
            // frase della ricerca senza risultati è `testo-vuoto`, in italiano. Una tendina senza ricerca (`:searchable="false"`) non ne ha bisogno.
            if (tendine.length === 0) {
                const menu = sorgente.split(/<MenuFiltro(?:Multi)?Select\b/).slice(1).map((m) => m.slice(0, m.indexOf('/>')));

                expect(menu.length, `${modulo} senza tendine`).toBeGreaterThan(0);
                for (const m of menu.filter((m) => !m.includes(':searchable="false"'))) {
                    expect(m, `una tendina di ${modulo} senza la frase`).toMatch(/testo-vuoto="[^"]+"/);
                }

                return;
            }

            expect(tendine.length).toBeGreaterThan(0);
            for (const tendina of tendine) {
                const fine = tendina.indexOf('</v-select>');
                expect(fine, `una tendina di ${modulo} senza contenuto`).toBeGreaterThan(-1);
                expect(tendina.slice(0, fine)).toMatch(/<template #no-options>\{\{ trans\('(comunicazioni|segnalazioni)\.table\.no_results'\) \}\}<\/template>/);
            }
        });
    }
});
