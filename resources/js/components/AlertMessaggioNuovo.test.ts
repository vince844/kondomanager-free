// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'avviso (`Alert.vue`) si accendeva solo quando la pagina lo montava: con la pagina che resta montata fra due salvataggi (Inertia riusa il
 * componente), il secondo messaggio non compariva, perché il primo si era già chiuso da solo dopo sei secondi, o con la X. Un messaggio nuovo lo
 * riaccende e riparte il tempo; l'errore e l'avvertenza restano finché non li chiudi, come prima.
 *
 * Che cosa non copre: lo stesso testo dello stesso tipo due volte di fila (per il componente non è un messaggio nuovo); se una pagina vera tenga il
 * componente montato fra due messaggi dipende dalla visita, e qui non si guarda.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import Alert from '@/components/Alert.vue';

afterEach(() => { vi.useRealTimers(); });

describe('l\'avviso con un messaggio nuovo', () => {
    test('il secondo messaggio compare dopo che il primo si è chiuso da solo, e anche lui si chiude dopo sei secondi', async () => {
        vi.useFakeTimers();
        const w = mount(Alert, { props: { message: 'Fornitore salvato.', type: 'success' } });
        await flushPromises();
        expect(w.text()).toContain('Fornitore salvato.');
        vi.advanceTimersByTime(7000);
        await flushPromises();
        expect(w.text()).not.toContain('Fornitore salvato.');

        await w.setProps({ message: 'Referente aggiunto.', type: 'success' });
        await flushPromises();
        expect(w.text()).toContain('Referente aggiunto.');
        vi.advanceTimersByTime(5000);
        await flushPromises();
        expect(w.text()).toContain('Referente aggiunto.');
        vi.advanceTimersByTime(2000);
        await flushPromises();
        expect(w.text()).not.toContain('Referente aggiunto.');
    });

    test('un errore dopo un errore chiuso con la X compare, e resta finché non lo chiudi', async () => {
        vi.useFakeTimers();
        const w = mount(Alert, { props: { message: 'La ragione sociale è già usata.', type: 'error' } });
        await flushPromises();
        await w.find('button[aria-label="Chiudi avviso"]').trigger('click');
        expect(w.text()).not.toContain('La ragione sociale è già usata.');

        await w.setProps({ message: 'Il fornitore ha fatture: non si può eliminare.', type: 'error' });
        await flushPromises();
        vi.advanceTimersByTime(60000);
        await flushPromises();
        expect(w.text()).toContain('Il fornitore ha fatture: non si può eliminare.');
    });

    test('un successo che arriva mentre il primo è aperto riparte da sei secondi', async () => {
        vi.useFakeTimers();
        const w = mount(Alert, { props: { message: 'Primo salvataggio.', type: 'success' } });
        await flushPromises();
        vi.advanceTimersByTime(4000);
        await w.setProps({ message: 'Secondo salvataggio.', type: 'success' });
        await flushPromises();
        vi.advanceTimersByTime(4000);
        await flushPromises();
        expect(w.text()).toContain('Secondo salvataggio.');
    });
});
