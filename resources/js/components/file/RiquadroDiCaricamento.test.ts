// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il riquadro comune dove si sceglie o si trascina un file, e i file scelti in riquadri (decisioni 1461 (4) e 1462 (2)).
 *
 * Che cosa non copre: la finestra vera della scelta dei file (jsdom non la apre: si guarda che il clic arrivi al campo) e il contorno al focus
 * disegnato (si guardano le classi; a video nel giro).
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { h } from 'vue';
import RiquadroDiCaricamento from './RiquadroDiCaricamento.vue';
import FileScelto from './FileScelto.vue';
import FileScelti from './FileScelti.vue';

let w: VueWrapper | null = null;
afterEach(() => {
    w?.unmount();
    w = null;
    vi.restoreAllMocks();
});

const pdf = (nome = 'Preventivo_tetto.pdf', byte = 245 * 1024) => new File([new Uint8Array(byte)], nome, { type: 'application/pdf' });

describe('il riquadro di caricamento', () => {
    test('l\'etichetta è tutto il riquadro; il campo file è raggiungibile con la tastiera, con il titolo per nome e la frase e i formati per descrizione', () => {
        w = mount(RiquadroDiCaricamento, {
            attachTo: document.body,
            props: { id: 'file-upload', titolo: 'Seleziona un documento', frase: 'Trascina qui il file oppure clicca per selezionarlo.', riga: 'Solo PDF (max 20 MB)', accept: 'application/pdf' },
        });
        const etichetta = w.get('label[for="file-upload"]');
        const campo = w.get<HTMLInputElement>('#file-upload');
        expect(etichetta.element.contains(campo.element)).toBe(true);
        expect(campo.classes()).toContain('sr-only');
        expect(campo.attributes('tabindex')).toBeUndefined();
        expect(campo.attributes('accept')).toBe('application/pdf');
        expect(campo.attributes('multiple')).toBeUndefined();
        expect(document.getElementById(campo.attributes('aria-labelledby')!)?.textContent).toBe('Seleziona un documento');
        expect(campo.attributes('aria-describedby')!.split(' ').map((id) => document.getElementById(id)?.textContent)).toEqual([
            'Trascina qui il file oppure clicca per selezionarlo.',
            'Solo PDF (max 20 MB)',
        ]);
        // Al focus della tastiera il contorno è sul riquadro intero.
        expect(w.get('[data-riquadro-caricamento]').classes()).toEqual(expect.arrayContaining(['has-[input:focus-visible]:ring-[3px]', 'has-[input:focus-visible]:border-ring']));
        // Il riquadro ha la forma della bozza: bordo pieno, angoli di 10 px, l'icona della nuvola.
        expect(w.get('[data-riquadro-caricamento]').classes()).toEqual(expect.arrayContaining(['rounded-[10px]', 'border', 'border-border', 'bg-muted/35']));
        expect(w.get('[data-riquadro-caricamento] label > span[aria-hidden="true"] svg').exists()).toBe(true);
    });

    test('un file scelto e uno trascinato arrivano alla pagina; con un file solo, del trascinamento si prende il primo', async () => {
        w = mount(RiquadroDiCaricamento, { props: { id: 'file-upload', titolo: 'Seleziona un documento' } });
        const campo = w.get<HTMLInputElement>('#file-upload');
        const uno = pdf();
        Object.defineProperty(campo.element, 'files', { value: [uno], configurable: true, writable: true });
        await campo.trigger('change');
        expect(w.emitted('scegli')?.[0]).toEqual([[uno], 'campo']);

        const due = [pdf('a.pdf'), pdf('b.pdf')];
        await w.get('[data-riquadro-caricamento]').trigger('dragover');
        expect(w.get('[data-riquadro-caricamento]').attributes('data-trascinando')).toBe('');
        expect(w.get('[data-riquadro-caricamento]').classes()).toContain('border-foreground');
        await w.get('[data-riquadro-caricamento]').trigger('drop', { dataTransfer: { files: due } });
        // Un file solo: si prende il primo.
        expect(w.emitted('scegli')?.[1]).toEqual([[due[0]], 'trascinamento']);
        expect(w.get('[data-riquadro-caricamento]').attributes('data-trascinando')).toBeUndefined();
    });

    test('con più file il campo si svuota dopo la scelta, così un file tolto si può riscegliere; spento, niente entra', async () => {
        w = mount(RiquadroDiCaricamento, { props: { id: 'allegati', titolo: 'Seleziona i file', multiplo: true } });
        const campo = w.get<HTMLInputElement>('#allegati');
        const svuotato = vi.fn();
        Object.defineProperty(campo.element, 'files', { value: [pdf()], configurable: true });
        Object.defineProperty(campo.element, 'value', { configurable: true, get: () => 'C:\\fakepath\\x.pdf', set: svuotato });
        await campo.trigger('change');
        expect(svuotato).toHaveBeenCalledWith('');

        await w.setProps({ disabilitato: true });
        expect(campo.attributes('disabled')).toBeDefined();
        expect(w.get('[data-riquadro-caricamento]').attributes('aria-disabled')).toBe('true');
        await w.get('[data-riquadro-caricamento]').trigger('drop', { dataTransfer: { files: [pdf()] } });
        expect(w.emitted('scegli')).toHaveLength(1);
    });

    test('un errore colora il bordo di rosso; lo slot sta dentro il riquadro e fuori dall\'etichetta', () => {
        w = mount(RiquadroDiCaricamento, {
            props: { id: 'f', titolo: 'Seleziona i file', errore: true },
            slots: { default: () => h('button', { type: 'button', 'data-foto': '' }, 'Scatta una foto') },
        });
        const riquadro = w.get('[data-riquadro-caricamento]');
        expect(riquadro.classes()).toContain('border-red-500');
        const foto = w.get('[data-foto]');
        expect(riquadro.element.contains(foto.element)).toBe(true);
        expect(w.get('label').element.contains(foto.element)).toBe(false);
    });

    test('al tocco la frase è quella del tocco', () => {
        Object.defineProperty(window, 'matchMedia', { configurable: true, writable: true, value: (domanda: string) => ({ matches: domanda.includes('coarse') }) });
        w = mount(RiquadroDiCaricamento, { props: { id: 'f', titolo: 'Seleziona i file', frase: 'Trascina qui i file.', fraseAlTocco: 'Tocca per scegliere i file.' } });
        expect(w.get('[data-frase]').text()).toBe('Tocca per scegliere i file.');
        Object.defineProperty(window, 'matchMedia', { configurable: true, writable: true, value: (domanda: string) => ({ matches: !domanda.includes('coarse') }) });
        w.unmount();
        w = mount(RiquadroDiCaricamento, { props: { id: 'f', titolo: 'Seleziona i file', frase: 'Trascina qui i file.', fraseAlTocco: 'Tocca per scegliere i file.' } });
        expect(w.get('[data-frase]').text()).toBe('Trascina qui i file.');
    });
});

describe('i file scelti in riquadri', () => {
    test('il nome, «PDF · 245 KB», l\'icona del tipo e la X con il nome del file', async () => {
        w = mount(FileScelto, { props: { file: pdf(), togli: 'Togli' } });
        expect(w.get('p.truncate').text()).toBe('Preventivo_tetto.pdf');
        expect(w.get('p.truncate').attributes('title')).toBe('Preventivo_tetto.pdf');
        expect(w.text()).toContain('PDF · 245 KB');
        expect(w.find('[data-miniatura]').exists()).toBe(false);
        const x = w.get('button');
        expect(x.attributes('aria-label')).toBe('Togli Preventivo_tetto.pdf');
        expect(x.attributes('data-azione')).toBe('togli-file');
        expect(x.classes()).toContain('pointer-coarse:size-10');
        await x.trigger('click');
        expect(w.emitted('togli')).toHaveLength(1);
    });

    test('una foto ha la miniatura, e il suo URL si libera quando il file si toglie', async () => {
        const crea = vi.fn(() => 'blob:miniatura-1');
        const libera = vi.fn();
        Object.assign(URL, { createObjectURL: crea, revokeObjectURL: libera });
        const foto = new File(['x'], 'Foto_infiltrazione.png', { type: 'image/png' });
        w = mount(FileScelti, { props: { file: [pdf(), foto] } });
        expect(w.get('ul').classes()).toEqual(expect.arrayContaining(['grid-cols-1', 'sm:grid-cols-2']));
        expect(w.findAll('[data-file-scelto]')).toHaveLength(2);
        expect(w.get('[data-miniatura]').attributes('src')).toBe('blob:miniatura-1');
        expect(crea).toHaveBeenCalledTimes(1);

        await w.findAll('[data-file-scelto] button')[1].trigger('click');
        expect(w.emitted('togli')?.[0]).toEqual([1]);
        await w.setProps({ file: [pdf()] });
        await flushPromises();
        expect(libera).toHaveBeenCalledWith('blob:miniatura-1');
    });
});
