// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * `AvvisoDelPortale` nel tempo, con la pagina che resta montata (le richieste parziali del portale chiedono indietro `flash`):
 * - il verde si chiude da solo dopo sei secondi, e in cima non resta uno spazio vuoto;
 * - lo stesso testo una seconda volta («Commento pubblicato.» per due commenti di fila) riaccende l'avviso;
 * - una ricarica che non chiede `flash` (filtri, ricerca) lascia lo stesso messaggio, e l'avviso chiuso resta chiuso.
 *
 * Che l'avviso ci sia in ogni pagina del portale lo prova `pages/portale/AvvisoInOgniPagina.test.ts`.
 */
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick, reactive } from 'vue';

const pagina = vi.hoisted(() => ({ valore: null as unknown }));

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => pagina.valore,
}));

import AvvisoDelPortale from './AvvisoDelPortale.vue';

type Messaggio = { type: string; message: string } | null;

function paginaCon(message: Messaggio) {
    return reactive({ props: { flash: { message } as { message: Messaggio } } });
}

describe('AvvisoDelPortale nel tempo', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    test('il verde si chiude da solo dopo sei secondi, senza lasciare uno spazio vuoto in cima', async () => {
        const p = paginaCon({ type: 'success', message: 'Commento pubblicato.' });
        pagina.valore = p;
        const w = mount(AvvisoDelPortale);
        await nextTick();

        const avviso = w.find('[data-avviso-portale] [role="alert"]');
        expect(avviso.text()).toContain('Commento pubblicato.');
        expect(avviso.classes()).toContain('mb-4');
        expect(w.find('[data-avviso-portale]').classes()).not.toContain('mb-4');

        vi.advanceTimersByTime(6100);
        await nextTick();
        expect(w.find('[role="alert"]').exists()).toBe(false);
        w.unmount();
    });

    test('lo stesso testo una seconda volta riaccende l\'avviso che si era chiuso', async () => {
        const p = paginaCon({ type: 'success', message: 'Commento pubblicato.' });
        pagina.valore = p;
        const w = mount(AvvisoDelPortale);
        await nextTick();

        vi.advanceTimersByTime(6100);
        await nextTick();
        expect(w.find('[role="alert"]').exists()).toBe(false);

        // La risposta al secondo commento: un oggetto nuovo, con lo stesso testo.
        p.props.flash = { message: { type: 'success', message: 'Commento pubblicato.' } };
        await nextTick();
        expect(w.find('[role="alert"]').text()).toContain('Commento pubblicato.');
        w.unmount();
    });

    test('una ricarica che non chiede flash lascia lo stesso messaggio: l\'avviso chiuso con la X resta chiuso', async () => {
        const p = paginaCon({ type: 'error', message: 'Il file è troppo grande.' });
        pagina.valore = p;
        const w = mount(AvvisoDelPortale);
        await nextTick();

        await w.find('button[aria-label="Chiudi avviso"]').trigger('click');
        expect(w.find('[role="alert"]').exists()).toBe(false);

        // Inertia unisce le proprietà: `flash` non chiesto resta lo stesso oggetto.
        p.props = { ...p.props };
        await nextTick();
        expect(w.find('[role="alert"]').exists()).toBe(false);
        w.unmount();
    });

    test('la risposta senza messaggio toglie l\'avviso', async () => {
        const p = paginaCon({ type: 'success', message: 'Salvato.' });
        pagina.valore = p;
        const w = mount(AvvisoDelPortale);
        await nextTick();
        expect(w.find('[data-avviso-portale]').exists()).toBe(true);

        p.props.flash = { message: null };
        await nextTick();
        expect(w.find('[data-avviso-portale]').exists()).toBe(false);
        w.unmount();
    });
});
