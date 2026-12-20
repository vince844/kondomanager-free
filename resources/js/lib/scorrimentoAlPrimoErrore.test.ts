// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { scorriAlPrimoErrore } from './scorrimentoAlPrimoErrore';

describe('scorriAlPrimoErrore', () => {
    const scrollIntoViewMock = vi.fn();
    let originalScrollIntoView: unknown;

    beforeEach(() => {
        scrollIntoViewMock.mockClear();
        originalScrollIntoView = (Element.prototype as unknown as { scrollIntoView?: unknown }).scrollIntoView;
        (Element.prototype as unknown as { scrollIntoView: unknown }).scrollIntoView = scrollIntoViewMock;
        document.body.innerHTML = '';
    });

    afterEach(() => {
        if (originalScrollIntoView === undefined) {
            delete (Element.prototype as unknown as { scrollIntoView?: unknown }).scrollIntoView;
        } else {
            (Element.prototype as unknown as { scrollIntoView: unknown }).scrollIntoView = originalScrollIntoView;
        }
        document.body.innerHTML = '';
    });

    test('sceglie il primo campo in ordine di pagina anche se errors ha le chiavi invertite', async () => {
        document.body.innerHTML = `
            <form>
                <input id="nome" type="text" />
                <input id="cap" type="text" />
            </form>
        `;

        const trovato = await scorriAlPrimoErrore({
            cap: 'CAP non valido',
            nome: 'Il nome è obbligatorio',
        });

        const nome = document.getElementById('nome') as HTMLInputElement;
        expect(trovato).toBe(nome);
        expect(scrollIntoViewMock).toHaveBeenCalledTimes(1);
        expect(scrollIntoViewMock.mock.instances[0]).toBe(nome);
        expect(scrollIntoViewMock).toHaveBeenCalledWith({
            behavior: 'smooth',
            block: 'center',
            inline: 'nearest',
        });
        expect(document.activeElement).toBe(nome);
    });

    test('risolve le chiavi annidate come condomini.0 sul campo principale', async () => {
        document.body.innerHTML = `
            <form>
                <button id="condomini" type="button">Scegli condomini</button>
            </form>
        `;

        const trovato = await scorriAlPrimoErrore({ 'condomini.0': 'Condominio non valido' });
        const bottone = document.getElementById('condomini');

        expect(trovato).toBe(bottone);
        expect(document.activeElement).toBe(bottone);
        expect(scrollIntoViewMock.mock.instances[0]).toBe(bottone);
    });

    test('per un contenitore non focalizzabile porta il cursore sul primo controllo interno', async () => {
        document.body.innerHTML = `
            <form>
                <div id="visibility">
                    <button type="button" data-scelta="pubblicata">Pubblicata</button>
                    <button type="button" data-scelta="bozza">Bozza</button>
                </div>
            </form>
        `;

        const trovato = await scorriAlPrimoErrore(
            { is_published: 'Stato non valido' },
            { mappaCampi: { is_published: '#visibility' } },
        );

        const primoBottone = document.querySelector('[data-scelta="pubblicata"]');
        expect(trovato).toBe(primoBottone);
        expect(document.activeElement).toBe(primoBottone);
        expect(scrollIntoViewMock.mock.instances[0]).toBe(primoBottone);
    });

    test('per un input file sr-only scorre l’etichetta visibile ma mette il focus sul campo file', async () => {
        document.body.innerHTML = `
            <form>
                <label for="file-upload" data-area-file>
                    Seleziona PDF
                    <input id="file-upload" type="file" class="sr-only" />
                </label>
            </form>
        `;

        const trovato = await scorriAlPrimoErrore(
            { file: 'Allega un PDF' },
            { mappaCampi: { file: '#file-upload' } },
        );

        const label = document.querySelector('[data-area-file]');
        const input = document.getElementById('file-upload');
        expect(trovato).toBe(input);
        expect(scrollIntoViewMock.mock.instances[0]).toBe(label);
        expect(document.activeElement).toBe(input);
    });

    test('mette il focus su un editor contenteditable e usa auto se prefers-reduced-motion è attivo', async () => {
        const matchMediaOriginale = window.matchMedia;
        window.matchMedia = vi.fn().mockReturnValue({ matches: true }) as unknown as typeof window.matchMedia;

        document.body.innerHTML = `
            <form>
                <div id="description" contenteditable="true"></div>
            </form>
        `;

        const editor = document.getElementById('description') as HTMLElement;
        const focusSpy = vi.spyOn(editor, 'focus');

        try {
            await scorriAlPrimoErrore({ description: 'Il testo è obbligatorio' });

            expect(scrollIntoViewMock).toHaveBeenCalledWith({
                behavior: 'auto',
                block: 'center',
                inline: 'nearest',
            });
            expect(focusSpy).toHaveBeenCalledWith({ preventScroll: true });
        } finally {
            window.matchMedia = matchMediaOriginale;
        }
    });

    test('un menu vue-select si porta in vista senza dargli il cursore, che ne aprirebbe la lista', async () => {
        document.body.innerHTML = `
            <form>
                <div id="stato" class="v-select"><input type="search" class="vs__search" /></div>
                <p>Scegli lo stato</p>
            </form>
        `;

        const trovato = await scorriAlPrimoErrore({ stato: 'Scegli lo stato' });

        const menu = document.getElementById('stato');
        expect(trovato).toBe(menu);
        expect(scrollIntoViewMock.mock.instances[0]).toBe(menu);
        expect(document.activeElement).toBe(document.body);
    });

    test('un campo file con la classe hidden: si va alla sua etichetta, o al pulsante che lo apre', async () => {
        document.body.innerHTML = `
            <form>
                <label for="file-upload">Scegli il PDF</label>
                <input id="file-upload" type="file" class="hidden" />
                <div>
                    <input type="file" class="hidden" />
                    <button type="button">Aggiungi allegati</button>
                    <div data-errore="allegati"><p>File troppo grande</p></div>
                </div>
            </form>
        `;

        await scorriAlPrimoErrore({ file: 'Scegli un PDF' }, { mappaCampi: { file: '#file-upload' } });
        expect(scrollIntoViewMock.mock.instances[0]).toBe(document.querySelector('label'));

        const trovato = await scorriAlPrimoErrore({ allegati: 'File troppo grande' });
        expect(trovato).toBe(document.querySelector('button'));
    });
});
