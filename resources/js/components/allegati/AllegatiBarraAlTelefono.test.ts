// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * 1.12.0-beta.12 (H4): nel riquadro «Allegati» della scheda, a 375 px, la barra «Aggiungi allegati» accanto al tasto «Foto» si tagliava in «Aggiungi all…».
 * Dalla Fase 1-bis della beta.12 (P2): dove lo schermo si tocca, i formati, i posti rimasti e la frase della foto si leggono senza aprire niente.
 *
 * Dalla 1.13.0-beta.5 (decisioni 1461 (4) e 1462 (2)) la barra è il riquadro comune «Seleziona i file»: al telefono la frase è «Tocca per scegliere i
 * file.», i formati, i posti e la frase della foto sono scritti dentro il riquadro, e «Scatta una foto» sta dentro il riquadro, sotto l'etichetta e
 * fuori da lei (toccarlo non apre la scelta dei file). Il titolo non si taglia più: sta su una riga sua, al centro.
 *
 * Che cosa non copre: la misura vera dei caratteri (jsdom non impagina): si guarda a video a 390 px.
 */
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));

const preparazione = vi.hoisted(() => ({ fn: vi.fn() }));
vi.mock('@/lib/allegati/preparaImmagine', async (importOriginal) => ({
    ...(await importOriginal<Record<string, unknown>>()),
    preparaImmagine: preparazione.fn,
}));

const AllegatiCampoModuli = (await import('./AllegatiCampoModuli.vue')).default;

/** Il telefono (puntatore grossolano) o il computer. */
function dispositivo(conIlDito: boolean) {
    Object.defineProperty(window, 'matchMedia', {
        configurable: true,
        writable: true,
        value: (domanda: string) => ({
            matches: conIlDito && domanda.includes('pointer: coarse'),
            media: domanda,
            addEventListener: () => undefined,
            removeEventListener: () => undefined,
            addListener: () => undefined,
            removeListener: () => undefined,
        }),
    });
}

describe('il riquadro «Seleziona i file» al telefono e al computer', () => {
    test('dove lo schermo si tocca, «Scatta una foto» sta dentro il riquadro, fuori dall\'etichetta che apre la scelta dei file, alto 40 px', () => {
        dispositivo(true);
        const w = mount(AllegatiCampoModuli, { props: { modelValue: [], massimo: 6, rimasti: 6, limiteFile: '20 MB', aspetto: 'zona', formati: ['jpg', 'pdf'] }, attachTo: document.body });
        const riquadro = w.get('[data-zona-allegati]');
        const foto = w.get('button[data-azione="foto-zona"]');
        expect(riquadro.element.contains(foto.element)).toBe(true);
        expect(riquadro.get('label').element.contains(foto.element)).toBe(false);
        expect(foto.text()).toBe('allegati.upload.take_photo');
        // Il pulsante chiaro da 30 px, che dove il puntatore è un dito diventa di 40 (decisione 296, F2).
        expect(foto.classes()).toEqual(expect.arrayContaining(['h-[30px]', 'pointer-coarse:h-10', 'border-neutral-300', 'bg-card']));
        w.unmount();
    });

    // P2 della lente P (Fase 1-bis della beta.12): al tocco niente si apre al passaggio del dito, quindi la frase della foto, i formati e i posti rimasti
    // si leggono scritti. Prima stavano in una riga sotto la barra; ora nel riquadro, sotto il titolo.
    test('dove lo schermo si tocca, la frase dice di toccare, e la frase della foto, i formati e i posti rimasti si leggono nel riquadro', () => {
        dispositivo(true);
        const w = mount(AllegatiCampoModuli, { props: { modelValue: [], massimo: 6, rimasti: 6, limiteFile: '20 MB', aspetto: 'zona' }, attachTo: document.body });
        const riquadro = w.get('[data-zona-allegati]');
        expect(riquadro.get('[data-frase]').text()).toBe('allegati.upload.zona_frase_tocco');
        expect(riquadro.get('[data-riga-formati]').text()).toBe('allegati.upload.hint_zona#6');
        expect(riquadro.get('[data-nota]').text()).toBe('allegati.upload.photo_hint');
        w.unmount();
    });

    test('senza immagini fra i formati: niente «Scatta una foto» e niente frase della foto; i formati e i posti restano', () => {
        dispositivo(true);
        const w = mount(AllegatiCampoModuli, { props: { modelValue: [], massimo: 6, rimasti: 6, limiteFile: '20 MB', aspetto: 'zona', formati: ['pdf'] }, attachTo: document.body });
        expect(w.find('button[data-azione="foto-zona"]').exists()).toBe(false);
        expect(w.find('[data-nota]').exists()).toBe(false);
        expect(w.get('[data-riga-formati]').text()).toBe('allegati.upload.hint_zona#6');
        w.unmount();
    });

    test('al computer: la frase del trascinamento, niente «Scatta una foto»', () => {
        dispositivo(false);
        const w = mount(AllegatiCampoModuli, { props: { modelValue: [], massimo: 6, rimasti: 6, limiteFile: '20 MB', aspetto: 'zona', formati: ['jpg', 'pdf'] }, attachTo: document.body });
        expect(w.find('button[data-azione="foto-zona"]').exists()).toBe(false);
        expect(w.get('[data-frase]').text()).toBe('allegati.upload.zona_frase');
        expect(w.find('[data-sotto-al-riquadro]').exists()).toBe(false);
        w.unmount();
    });
});
