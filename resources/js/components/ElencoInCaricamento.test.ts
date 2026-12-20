// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * L'elenco mentre il server risponde (12/12/2026): resta dov'è e non si clicca; solo se l'attesa si allunga le righe spariscono e al loro
 * posto c'è l'icona (decisione 1345).
 * E le card e le linguette condivise dicono alla pagina quando il mouse ci passa sopra, per preparare la risposta del clic.
 */
import { mount } from '@vue/test-utils';
import { describe, expect, test } from 'vitest';
import ElencoInCaricamento from './ElencoInCaricamento.vue';
import CardNumeriElenco from './moderazione/CardNumeriElenco.vue';
import LinguetteStatoElenco from './LinguetteStatoElenco.vue';

const monta = (inCorso: boolean, visibile: boolean) =>
    mount(ElencoInCaricamento, { props: { inCorso, visibile }, slots: { default: '<ul data-righe><li>Rossi</li></ul>' } });

describe('ElencoInCaricamento', () => {
    const righe = (w: ReturnType<typeof monta>) => w.find('[data-righe]').element.parentElement!.className;

    test('a riposo: le righe e nient\'altro', () => {
        const w = monta(false, false);

        expect(w.find('[data-righe]').exists()).toBe(true);
        expect(w.find('[data-icona-caricamento]').exists()).toBe(false);
        expect(w.attributes('aria-busy')).toBe('false');
        expect(righe(w)).not.toMatch(/pointer-events-none|invisible/);
    });

    test('appena parte la richiesta le righe restano ma non si cliccano; l\'icona ancora no', () => {
        const w = monta(true, false);

        expect(w.attributes('aria-busy')).toBe('true');
        expect(righe(w)).toContain('pointer-events-none');
        expect(righe(w)).not.toContain('invisible');
        expect(w.find('[data-icona-caricamento]').exists()).toBe(false);
    });

    test('se l\'attesa si allunga le righe spariscono, il loro spazio resta e al loro posto c\'è «Carico l\'elenco…» (decisione 1345)', () => {
        const w = monta(true, true);

        expect(w.find('[data-righe]').exists()).toBe(true);
        expect(righe(w)).toContain('invisible');
        expect(righe(w)).toContain('opacity-0');
        expect(w.get('[data-icona-caricamento]').attributes('role')).toBe('status');
        expect(w.get('[data-icona-caricamento]').text()).toBe('Carico l\'elenco…');
    });

    test('risposta arrivata ma icona ancora accesa per il minimo: le righe nuove restano nascoste e non si cliccano', () => {
        const w = monta(false, true);

        expect(w.attributes('aria-busy')).toBe('true');
        expect(righe(w)).toContain('pointer-events-none');
        expect(righe(w)).toContain('invisible');
    });
});

describe('Le card e le linguette condivise: «prepara» al passaggio del mouse', () => {
    const card = [
        { chiave: 'segnalazioni', etichetta: 'Nelle segnalazioni', numero: 3, attiva: false },
        { chiave: 'questo_mese', etichetta: 'Questo mese', numero: 1, attiva: true },
    ];

    test('le card lo dicono al mouse, al tocco e al tasto Tab', async () => {
        const w = mount(CardNumeriElenco, { props: { card, nome: 'prova', ariaLabel: 'Prova' } });

        await w.get('[data-card-filtro="segnalazioni"]').trigger('pointerenter');
        await w.get('[data-card-filtro="questo_mese"]').trigger('focus');

        expect(w.emitted('prepara')).toEqual([['segnalazioni'], ['questo_mese']]);
    });

    test('le card che portano a un punto della pagina non preparano niente', async () => {
        const w = mount(CardNumeriElenco, { props: { card, nome: 'prova', ariaLabel: 'Prova', porta: true } });

        await w.get('[data-card-filtro="segnalazioni"]').trigger('pointerenter');

        expect(w.emitted('prepara')).toBeUndefined();
    });

    test('le linguette lo dicono solo per quelle che cambierebbero qualcosa', async () => {
        const linguette = [
            { chiave: 'tutti', etichetta: 'Tutti', numero: 5 },
            { chiave: 'in_attesa', etichetta: 'In attesa', numero: 2 },
        ];
        const w = mount(LinguetteStatoElenco, { props: { linguette, attiva: 'tutti', ariaLabel: 'Stato' } });

        await w.get('[data-stato="tutti"]').trigger('pointerenter');
        await w.get('[data-stato="in_attesa"]').trigger('pointerenter');

        expect(w.emitted('prepara')).toEqual([['in_attesa']]);
    });
});
