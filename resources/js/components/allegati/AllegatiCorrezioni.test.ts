// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Allegati, il giro di correzioni: ciò che il riquadro e il campo di caricamento mandano al server (Coda 460).
 *
 * I test Pest chiamano le rotte da soli, con i campi giusti: non vedono che cosa manda la pagina. Qui si monta il
 * componente vero e si guarda la richiesta.
 *
 * - «Rinomina» manda il campo `nome` (quello che la richiesta valida), alla rotta dell'allegato.
 * - Un errore del server sul nome si vede nel riquadro, e il campo resta aperto.
 * - Il suggerimento del campo di caricamento è una stringa sola con il plurale (`transChoice`), sul numero dei
 *   file che si possono ancora aggiungere.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { router } from '@inertiajs/core';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));

(globalThis as unknown as { route: unknown }).route = (nome: string, parametri?: unknown) =>
    `/${nome}/${JSON.stringify(parametri ?? null)}`;

const AllegatiRiquadro = (await import('./AllegatiRiquadro.vue')).default;
const AllegatiCampoModuli = (await import('./AllegatiCampoModuli.vue')).default;

function montaRiquadro() {
    return mount(AllegatiRiquadro, {
        props: {
            tipo: 'segnalazioni',
            elementoId: 5,
            porta: 'user',
            allegati: [
                {
                    id: 10,
                    nome: 'foto-cancello.jpg',
                    mime_type: 'image/jpeg',
                    dimensione: 2048,
                    stato: 'pubblicato',
                    autore: 'Mario Rossi',
                    caricato_il: '2026-11-08T10:00:00.000Z',
                    url_apri: '/user/allegati/10/apri',
                    url_scarica: '/user/allegati/10/scarica',
                    puo_modificare: true,
                    puo_eliminare: false,
                    puo_approvare: false,
                },
            ],
            config: {
                accesso: 'aperti',
                moderati: true,
                puo_caricare: false,
                puo_impostare: false,
                massimo: 5,
                rimasti: 4,
                limite_file: '10 MB',
                formati: ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
            },
        },
        global: {
            mocks: { route: (globalThis as unknown as { route: unknown }).route },
        },
        attachTo: document.body,
    });
}

async function rinomina(wrapper: ReturnType<typeof montaRiquadro>, nuovo: string) {
    const pulsante = wrapper.findAll('button').find((b) => b.text().includes('allegati.actions.rename'));
    expect(pulsante, 'Il pulsante «Rinomina» non c\'è').toBeDefined();
    await pulsante!.trigger('click');
    await wrapper.find('input[type="text"]').setValue(nuovo);
    const salva = wrapper.findAll('button').find((b) => b.text().includes('allegati.actions.save_name'));
    expect(salva, 'Il pulsante «Salva» non c\'è').toBeDefined();
    await salva!.trigger('click');
    await flushPromises();
}

beforeEach(() => {
    vi.restoreAllMocks();
    document.body.innerHTML = '';
});

describe('Allegati, il giro di correzioni (Coda 460)', () => {
    test('«Rinomina» manda il campo «nome» alla rotta dell\'allegato', async () => {
        const patch = vi.spyOn(router, 'patch').mockImplementation(() => undefined as never);
        const wrapper = montaRiquadro();

        await rinomina(wrapper, 'cancello rotto.jpg');

        expect(patch).toHaveBeenCalledTimes(1);
        const [indirizzo, dati] = patch.mock.calls[0] as [string, Record<string, unknown>];
        expect(dati).toEqual({ nome: 'cancello rotto.jpg' });
        expect(String(indirizzo)).toContain('10');
    });

    test('un errore del server sul nome si vede nel riquadro, e il campo resta aperto', async () => {
        vi.spyOn(router, 'patch').mockImplementation(((_url: unknown, _dati: unknown, opzioni?: { onError?: (e: Record<string, string>) => void; onFinish?: () => void }) => {
            opzioni?.onError?.({ nome: 'Il nome non può superare i 255 caratteri.' });
            opzioni?.onFinish?.();
        }) as never);
        const wrapper = montaRiquadro();

        await rinomina(wrapper, 'x'.repeat(300) + '.jpg');

        expect(wrapper.text()).toContain('Il nome non può superare i 255 caratteri.');
        expect(wrapper.find('input[type="text"]').exists()).toBe(true);
    });

    test('il suggerimento del campo di caricamento ha il plurale sul numero dei file che si possono ancora aggiungere', () => {
        const wrapper = mount(AllegatiCampoModuli, {
            props: { modelValue: [], massimo: 5, rimasti: 1, limiteFile: '10 MB', formati: ['jpg', 'pdf'] },
        });

        expect(wrapper.text()).toContain('allegati.upload.hint#1');
    });
});

// Decisione 464: nel riquadro della scheda il caricamento chiude come «Scrivi un commento…» del riquadro accanto, una zona tratteggiata con
// «Aggiungi allegati» scritto una volta sola, e sotto i formati e i file che si possono ancora aggiungere. I moduli «Nuova …» restano come sono.
describe('Allegati — il fondo del riquadro come «Scrivi un commento…» (decisione 464)', () => {
    // Dalla 1.13.0-beta.5 (decisioni 1461 (4) e 1462 (2)) la zona è il riquadro comune «Seleziona i file»: tutto il riquadro apre la scelta dei file, il
    // titolo si legge una volta, e i formati e i posti rimasti sono scritti nel riquadro e sono la descrizione del campo per chi non vede.
    test('con aspetto «zona»: il riquadro «Seleziona i file» apre la scelta dei file, il titolo una volta, i formati e i posti scritti e nella descrizione', async () => {
        const wrapper = mount(AllegatiCampoModuli, {
            props: { modelValue: [], massimo: 5, rimasti: 5, limiteFile: '20 MB', formati: ['jpg', 'pdf'], aspetto: 'zona' },
            attachTo: document.body,
        });

        const zona = wrapper.get('[data-zona-allegati]');
        const campo = zona.get<HTMLInputElement>('input[type="file"]');
        // Tutto il riquadro è l'etichetta del campo file, che resta raggiungibile con la tastiera (nascosto alla vista, non `hidden`).
        expect(zona.get('label').attributes('for')).toBe(campo.attributes('id'));
        expect(campo.classes()).toContain('sr-only');
        expect(campo.attributes('multiple')).toBeDefined();
        expect(campo.attributes('accept')).toBe('.jpg,.pdf');
        expect(zona.classes()).not.toContain('border-dashed');
        expect(wrapper.text().split('allegati.upload.zona_titolo').length - 1).toBe(1);
        // Il nome è il titolo; la frase e la riga dei formati e dei posti sono la descrizione, scritta e visibile.
        expect(wrapper.get(`#${campo.attributes('aria-labelledby')}`).text()).toBe('allegati.upload.zona_titolo');
        const descrizione = (campo.attributes('aria-describedby') ?? '').split(' ').map((id) => wrapper.get(`#${id}`).text());
        expect(descrizione).toEqual(['allegati.upload.zona_frase', 'allegati.upload.hint_zona#5', 'allegati.upload.photo_hint']);
        expect(wrapper.get('[data-riga-formati]').classes()).not.toContain('sr-only');

        // Un clic sul riquadro arriva al campo file, cioè apre la scelta dei file.
        const clic = vi.fn();
        campo.element.addEventListener('click', clic);
        await zona.get('label').trigger('click');
        expect(clic).toHaveBeenCalledTimes(1);
        wrapper.unmount();
    });

    test('con aspetto «zona»: i file trascinati sopra il riquadro entrano come quelli scelti, e i file scelti si vedono in riquadri con la X che dice il nome', async () => {
        const wrapper = mount(AllegatiCampoModuli, {
            props: { modelValue: [], massimo: 5, rimasti: 2, limiteFile: '20 MB', formati: ['jpg', 'pdf'], aspetto: 'zona' },
        });
        const pdf = new File(['%PDF'], 'Preventivo_tetto.pdf', { type: 'application/pdf' });
        const altri = [new File(['%PDF'], 'b.pdf', { type: 'application/pdf' }), new File(['%PDF'], 'c.pdf', { type: 'application/pdf' })];
        await wrapper.get('[data-zona-allegati]').trigger('drop', { dataTransfer: { files: [pdf, ...altri] } });
        await flushPromises();
        // Due posti: entrano i primi due.
        const emessi = wrapper.emitted('update:modelValue') as File[][][];
        expect(emessi[0][0].map((f) => f.name)).toEqual(['Preventivo_tetto.pdf', 'b.pdf']);

        await wrapper.setProps({ modelValue: [pdf] });
        const scelto = wrapper.get('[data-file-scelti] [data-file-scelto]');
        expect(scelto.text()).toContain('Preventivo_tetto.pdf');
        expect(scelto.text()).toContain('PDF · 4 B');
        const togli = scelto.get('button');
        expect(togli.attributes('aria-label')).toBe('allegati.upload.remove_file Preventivo_tetto.pdf');
        await togli.trigger('click');
        expect((wrapper.emitted('update:modelValue') as File[][][]).at(-1)?.[0]).toEqual([]);
    });

    test('senza aspetto il campo dei moduli resta com\'è: l\'etichetta e il pulsante', () => {
        const wrapper = mount(AllegatiCampoModuli, { props: { modelValue: [], massimo: 5, rimasti: 5 } });

        expect(wrapper.find('[data-zona-allegati]').exists()).toBe(false);
        expect(wrapper.text().split('allegati.upload.label').length - 1).toBe(2);
    });

    test('il riquadro della scheda usa la zona', () => {
        const wrapper = mount(AllegatiRiquadro, {
            props: {
                tipo: 'segnalazioni', elementoId: 5, porta: 'admin', allegati: [],
                config: { accesso: 'aperti', moderati: false, puo_caricare: true, puo_impostare: false, massimo: 5, rimasti: 5, limite_file: '20 MB', formati: ['jpg'] },
            } as never,
        });

        expect(wrapper.findComponent(AllegatiCampoModuli).props('aspetto')).toBe('zona');
        // Senza la linea sopra, come il fondo del riquadro dei commenti.
        expect(wrapper.get('[data-caricamento]').classes()).not.toContain('border-t');
        // Decisione 469: una linea sottile sotto l'intestazione della card, come la card del testo, e 16 px sotto.
        expect(wrapper.get('[data-intestazione-allegati]').classes()).toEqual(expect.arrayContaining(['border-b', 'pb-4']));
    });
});

// Standard 16, la potenza di Inertia: un'azione sugli allegati della scheda chiede indietro solo gli allegati, le loro impostazioni, il
// messaggio e i numeri del menu, e tiene lo stato della pagina (prima rimandava e ricostruiva la pagina intera).
describe('Allegati — le azioni con una visita parziale', () => {
    test('«Rinomina» chiede indietro solo ciò che cambia', async () => {
        const patch = vi.spyOn(router, 'patch').mockImplementation(() => undefined as never);
        const wrapper = montaRiquadro();

        await rinomina(wrapper, 'cancello rotto.jpg');

        expect(patch).toHaveBeenCalledWith(expect.any(String), { nome: 'cancello rotto.jpg' }, expect.objectContaining({
            preserveScroll: true,
            preserveState: true,
            only: ['allegati', 'allegati_config', 'flash', 'allegati_in_attesa', 'inbox_count'],
            showProgress: false,
        }));
    });
});

describe('Allegati — caricamento diretto nella scheda studio (senzaCard)', () => {
    test('non mostra il modulo sotto gli allegati, apre direttamente il selettore file e invia subito', async () => {
        const post = vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
        const scegli = vi.spyOn(HTMLInputElement.prototype, 'click').mockImplementation(() => {});

        const wrapper = mount(AllegatiRiquadro, {
            props: {
                tipo: 'comunicazioni',
                elementoId: 12,
                porta: 'admin',
                senzaCard: true,
                allegati: [],
                config: {
                    accesso: 'aperti',
                    moderati: false,
                    puo_caricare: true,
                    puo_impostare: true,
                    massimo: 5,
                    rimasti: 5,
                    limite_file: '10 MB',
                    formati: ['jpg', 'pdf'],
                },
            } as never,
        });

        // Nessun modulo di caricamento visibile sotto gli allegati.
        expect(wrapper.find('[data-caricamento]').exists()).toBe(false);

        (wrapper.vm as unknown as { apriSelettoreFile: () => void }).apriSelettoreFile();
        expect(scegli).toHaveBeenCalledTimes(1);
        expect(wrapper.find('[data-caricamento]').exists()).toBe(false);

        // Simulando la scelta di un PDF, il caricamento parte subito verso la rotta store.
        const input = wrapper.get('[data-input-caricamento-diretto]').element as HTMLInputElement;
        const pdf = new File(['%PDF-1.4'], 'preventivo.pdf', { type: 'application/pdf' });
        Object.defineProperty(input, 'files', { value: [pdf], configurable: true });
        await wrapper.get('[data-input-caricamento-diretto]').trigger('change');
        await flushPromises();

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/admin.comunicazioni.allegati.store/12');
        expect(wrapper.find('[data-caricamento]').exists()).toBe(false);

        scegli.mockRestore();
        post.mockRestore();
    });

    test('le immagini nella scheda studio aprono il lightbox con navigazione e hanno il pulsante matita per rinominare', async () => {
        const patch = vi.spyOn(router, 'patch').mockImplementation(() => undefined as never);
        const foto1 = {
            id: 21,
            nome: 'facciata.jpg',
            mime_type: 'image/jpeg',
            dimensione: 245000,
            stato: 'pubblicato',
            autore: 'Studio',
            caricato_il: null,
            url_apri: '/allegati/21/apri',
            url_scarica: '/allegati/21/scarica',
            puo_modificare: true,
            puo_eliminare: true,
            puo_approvare: false,
        };
        const foto2 = {
            ...foto1,
            id: 22,
            nome: 'cortile.jpg',
            url_apri: '/allegati/22/apri',
            url_scarica: '/allegati/22/scarica',
        };

        const wrapper = mount(AllegatiRiquadro, {
            props: {
                tipo: 'segnalazioni',
                elementoId: 5,
                porta: 'admin',
                senzaCard: true,
                allegati: [foto1, foto2],
                config: {
                    accesso: 'aperti',
                    moderati: false,
                    puo_caricare: true,
                    puo_impostare: true,
                    massimo: 5,
                    rimasti: 3,
                    limite_file: '10 MB',
                    formati: ['jpg', 'png'],
                },
            } as never,
            attachTo: document.body,
        });

        try {
            // Pulsante matita presente sulla card immagine e rinomina funzionante.
            await wrapper.findAll('button[data-azione="rinomina-immagine"]')[0].trigger('click');
            const campo = wrapper.get('[data-rinomina-immagine] input');
            await campo.setValue('facciata-nord.jpg');
            await wrapper.get('[data-azione="salva-rinomina"]').trigger('click');

            expect(patch).toHaveBeenCalledWith(
                '/admin.allegati.update/21',
                { nome: 'facciata-nord.jpg' },
                expect.objectContaining({ preserveState: true, preserveScroll: true }),
            );

            // Apertura lightbox dalla miniatura, passaggio alla foto successiva e chiusura.
            expect(document.body.querySelector('[data-lightbox-immagini]')).toBeNull();
            await wrapper.findAll('button[data-apri-lightbox]')[0].trigger('click');

            const lightbox = document.body.querySelector('[data-lightbox-immagini]') as HTMLElement;
            expect(lightbox).not.toBeNull();
            expect(lightbox.textContent).toContain('facciata.jpg');
            expect(lightbox.textContent).toContain('1 / 2');

            (lightbox.querySelector('button[data-azione="lightbox-successiva"]') as HTMLButtonElement).click();
            await flushPromises();
            expect(lightbox.textContent).toContain('cortile.jpg');
            expect(lightbox.textContent).toContain('2 / 2');

            (lightbox.querySelector('button[data-azione="chiudi-lightbox"]') as HTMLButtonElement).click();
            await flushPromises();
            expect(document.body.querySelector('[data-lightbox-immagini]')).toBeNull();
        } finally {
            wrapper.unmount();
            patch.mockRestore();
        }
    });
});

