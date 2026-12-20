// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Nelle card che filtrano un elenco la X che toglie il filtro ha sempre la stessa forma: il quadratino nero delle segnalazioni (decisione 1468).
 * La card comune (Allegati, Commenti, Da fare, l'agenda, le tre pagine dell'importazione) e le card scritte nelle pagine dello studio.
 */
import { afterEach, describe, expect, test } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import fs from 'node:fs';
import path from 'node:path';
import CardNumeriElenco from './CardNumeriElenco.vue';

const QUADRATINO_NERO = 'inline-flex size-5 shrink-0 items-center justify-center rounded-md bg-neutral-950 text-white dark:bg-white dark:text-neutral-950';

let w: VueWrapper | null = null;
afterEach(() => {
    w?.unmount();
    w = null;
});

describe('la X delle card filtro', () => {
    test('la card comune accesa ha la X nel quadratino nero, con la X piccola; spenta, o accesa senza niente da togliere, non ha la X', () => {
        w = mount(CardNumeriElenco, {
            props: {
                nome: 'allegati',
                ariaLabel: 'Riepilogo degli allegati',
                card: [
                    { chiave: 'tutti', etichetta: 'Tutti', numero: 12, attiva: true, senzaCroce: true },
                    { chiave: 'segnalazioni', etichetta: 'Nelle segnalazioni', numero: 7, attiva: true },
                    { chiave: 'comunicazioni', etichetta: 'Nelle comunicazioni', numero: 5, attiva: false },
                ],
            },
        });
        const croce = w.get('[data-card-filtro="segnalazioni"] > span[aria-hidden="true"]');
        expect(croce.classes()).toEqual(expect.arrayContaining(QUADRATINO_NERO.split(' ')));
        expect(croce.classes()).toContain('bg-neutral-950');
        expect(croce.classes()).not.toContain('text-muted-foreground');
        expect(croce.get('svg').classes()).toContain('size-3');
        expect(w.find('[data-card-filtro="tutti"] > span[aria-hidden="true"]').exists()).toBe(false);
        expect(w.find('[data-card-filtro="comunicazioni"] > span[aria-hidden="true"]').exists()).toBe(false);
    });

    test('nelle pagine dello studio, fuori dal gestionale, nessuna card filtro ha più la X grigia: ognuna ha il quadratino nero', () => {
        const radice = path.resolve(__dirname, '../..');
        const conLaCroce = [
            'components/moderazione/CardNumeriElenco.vue',
            'pages/segnalazioni/SegnalazioniList.vue',
            'pages/anagrafiche/AnagraficheList.vue',
            'pages/buildings/BuildingsList.vue',
            'pages/comunicazioni/ComunicazioniList.vue',
            'pages/fornitori/FornitoriList.vue',
            'pages/documenti/DocumentiList.vue',
            'pages/utenti/ElencoUtenti.vue',
            'pages/inviti/ElencoInviti.vue',
        ];
        for (const file of conLaCroce) {
            const sorgente = fs.readFileSync(path.join(radice, file), 'utf8');
            expect(sorgente, file).toContain(QUADRATINO_NERO);
        }
        // La X grigia di prima, cercata ovunque fuori dal gestionale e dal portale: non torna.
        const GRIGIA = /inline-flex size-5 shrink-0 items-center justify-center rounded-md text-muted-foreground"/;
        const tutti = (cartella: string): string[] =>
            fs.readdirSync(cartella, { withFileTypes: true }).flatMap((voce) => {
                const pieno = path.join(cartella, voce.name);
                if (voce.isDirectory()) return /gestionale|[\\/]user$/.test(pieno) ? [] : tutti(pieno);
                return voce.name.endsWith('.vue') ? [pieno] : [];
            });
        const conLaGrigia = [...tutti(path.join(radice, 'pages')), ...tutti(path.join(radice, 'components'))]
            .filter((file) => GRIGIA.test(fs.readFileSync(file, 'utf8')))
            .map((file) => path.relative(radice, file));
        expect(conLaGrigia).toEqual([]);
    });
});
