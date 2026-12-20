// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La casella di tutti e la riga della selezione degli elenchi dello studio (decisione 944): la casella sta accanto alla
 * ricerca e sceglie o toglie tutte le righe della pagina; con qualcosa di scelto la riga dei filtri diventa quella delle
 * azioni, con la stessa casella a sinistra.
 */
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import BarraSceltaElenco from './BarraSceltaElenco.vue';
import CasellaTuttiElenco from './CasellaTuttiElenco.vue';

describe('CasellaTuttiElenco', () => {
    it('vuota sceglie tutte le righe della pagina', async () => {
        const w = mount(CasellaTuttiElenco, { props: { scelti: 0, righe: 12 } });
        const casella = w.get('[data-scegli-tutti]');

        expect(casella.attributes('aria-label')).toBe('Seleziona tutti in questa pagina');
        expect(casella.attributes('aria-pressed')).toBe('false');
        await casella.trigger('click');
        expect(w.emitted('tutti')).toHaveLength(1);
        expect(w.emitted('nessuno')).toBeUndefined();
    });

    it('con qualcosa di scelto toglie la selezione: il trattino se sono alcune, la spunta se sono tutte', async () => {
        const alcune = mount(CasellaTuttiElenco, { props: { scelti: 3, righe: 12 } });
        expect(alcune.get('[data-scegli-tutti]').attributes('aria-label')).toBe('Togli la selezione');
        expect(alcune.find('.lucide-minus-icon, .lucide-minus').exists()).toBe(true);
        await alcune.get('[data-scegli-tutti]').trigger('click');
        expect(alcune.emitted('nessuno')).toHaveLength(1);

        const tutte = mount(CasellaTuttiElenco, { props: { scelti: 12, righe: 12 } });
        expect(tutte.find('.lucide-check-icon, .lucide-check').exists()).toBe(true);
    });

    it('con l\'elenco vuoto resta al suo posto, spenta, così la ricerca non si sposta', () => {
        const w = mount(CasellaTuttiElenco, { props: { scelti: 0, righe: 0 } });
        expect(w.get('[data-scegli-tutti]').attributes('disabled')).toBeDefined();
    });
});

describe('BarraSceltaElenco', () => {
    it('la casella a sinistra, quante sono, le azioni della pagina e «Togli la selezione»', async () => {
        const w = mount(BarraSceltaElenco, {
            props: { scelti: 3, righe: 12 },
            slots: { default: '<button data-azione-blocco="approva">Approva</button>' },
        });
        const barra = w.get('[data-barra-blocco]');

        expect(barra.element.firstElementChild?.hasAttribute('data-scegli-tutti')).toBe(true);
        expect(w.get('[data-quanti-scelti]').text()).toBe('3 selezionati');
        expect(w.find('[data-azione-blocco="approva"]').exists()).toBe(true);

        await w.get('[data-annulla-scelta]').trigger('click');
        await w.get('[data-scegli-tutti]').trigger('click');
        expect(w.emitted('nessuno')).toHaveLength(2);
    });

    it('una sola: «1 selezionato»', () => {
        const w = mount(BarraSceltaElenco, { props: { scelti: 1, righe: 12 } });
        expect(w.get('[data-quanti-scelti]').text()).toBe('1 selezionato');
    });
});
