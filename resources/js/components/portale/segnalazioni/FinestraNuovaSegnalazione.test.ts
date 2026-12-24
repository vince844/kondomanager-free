// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La finestra «Nuova segnalazione» (compito 5, fase 4; bozza, scena 2):
 * `resources/js/components/portale/segnalazioni/FinestraNuovaSegnalazione.vue`.
 *
 * Props: `open`, `nuova` (`NuovaSegnalazione`). Emette `update:open`. Un `Dialog` nello standard delle finestre (decisione
 * 608), come `FinestraDelega.vue`: `[data-finestra="nuova-segnalazione"]` sul `DialogContent`, ancorata in alto
 * (`top-[8vh] translate-y-0`), larga 600 px dal telefono grande in su (`sm:max-w-[600px]`), il contenuto che scorre dentro,
 * il riepilogo fisso in fondo; `@open-auto-focus.prevent`. Il titolo `finestra.titolo`, sotto `finestra.sottotitolo` con il
 * palazzo. Cinque gruppi, `[data-gruppo]`, in quest'ordine:
 * - `che-cosa`: `input[data-campo="titolo"]` (al massimo 120 caratteri) e `textarea[data-campo="descrizione"]`, con i loro
 *   segnaposto; sotto, `aiuto_che_cosa`;
 * - `dove`: le otto parti del palazzo, `button[data-dove="<valore>"]` con `aria-pressed`, nell'ordine dell'elenco fisso,
 *   nessuna scelta di serie; sotto, `aiuto_dove`;
 * - `foto`: «Scatta una foto» (`label[data-azione="scatta"]` con un campo file per la fotocamera, **solo sugli schermi a tocco**,
 *   `hidden pointer-coarse:inline-flex`: giro di correzioni 1, decisione 703) e «Aggiungi foto o documenti»
 *   (`label[data-azione="scegli"]`, con l'icona, immagini e PDF, più d'uno), larghi al telefono; `[data-campo="limite"]` con il massimo;
 *   le scelte `[data-foto-scelta="<n>"]`, su tre colonne e cinque dal telefono grande, ognuna con «Togli»
 *   (`button[data-azione="togli-foto"]`); oltre il massimo si tengono le prime e compare `[data-campo="troppe"]`;
 * - `urgente`: `button[data-urgente="no|si"]` con `aria-pressed`, di serie `no`; sotto, `aiuto_urgente`;
 * - `chi`: `button[data-chi="palazzo|studio"]` con `aria-pressed`, di serie `studio`; sotto, `aiuto_chi`.
 * In fondo `[data-riepilogo]`: con le foto `riepilogo_con` e, in grassetto, quante; senza, `riepilogo_senza`; poi
 * `riepilogo_vede` e, in grassetto, chi la vede, con `riepilogo_dopo` se è per tutto il palazzo e lo studio la deve
 * approvare. `button[data-azione="manda"]`, nero, spento finché mancano il titolo, la descrizione o il luogo, e mentre la richiesta
 * è in corso, e poi `button[data-azione="annulla"]`: prima l'azione, poi «Annulla», piccoli e in fondo a destra come nelle finestre
 * dello studio (`lib/finestre/pulsanti.ts`, decisione 1547). «Manda la segnalazione» chiama
 * `mandaLaSegnalazione(nuova.manda_url, <SegnalazioneDaMandare>, { onSuccess, onError, onFinish })`: al successo la finestra
 * si chiude; gli errori del server si leggono sotto il loro gruppo, `[data-errore="<campo>"]`. Riaperta, riparte vuota.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { nuovaDelPalazzo } from '@/lib/portale/casiDiProva';
import type { NuovaSegnalazione } from '@/types/portale';

const richieste = vi.hoisted(() => ({ manda: vi.fn(), prepara: vi.fn() }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@/lib/portale/segnalazioni', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/portale/segnalazioni')>()),
    mandaLaSegnalazione: richieste.manda,
}));
// jsdom non apre le immagini: `preparaImmagine()` è finta; che cosa fa davvero lo prova `resources/js/lib/allegati/preparaImmagine.test.ts`.
vi.mock('@/lib/allegati/preparaImmagine', () => ({ preparaImmagine: richieste.prepara }));
(globalThis as Record<string, unknown>).route = () => ({ has: () => true, current: () => false });
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };
// jsdom non disegna le immagini: l'indirizzo dell'immagine scelta è finto.
URL.createObjectURL = vi.fn((f: Blob) => `blob:finto/${(f as File).name}`);
URL.revokeObjectURL = vi.fn();

const Finestra = (await import('./FinestraNuovaSegnalazione.vue')).default;

const DOVE = ['ingresso', 'scale', 'ascensore', 'cortile', 'tetto_facciata', 'box_cantine', 'casa_mia', 'altro'];
let w: VueWrapper | null = null;
const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};
const q = (s: string) => document.body.querySelector(s) as HTMLElement | null;
const qq = (s: string) => [...document.body.querySelectorAll(s)] as HTMLElement[];
const clic = async (s: string) => {
    q(s)!.click();
    await aspetta();
};
const scrivi = async (s: string, testo: string) => {
    const campo = q(s) as HTMLInputElement;
    campo.value = testo;
    campo.dispatchEvent(new Event('input'));
    await aspetta();
};
const scegli = async (s: string, file: File[]) => {
    const input = q(s) as HTMLInputElement;
    Object.defineProperty(input, 'files', { value: file, configurable: true });
    input.dispatchEvent(new Event('change'));
    await aspetta();
};
const foto = (nome: string, tipo = 'image/jpeg') => new File(['x'], nome, { type: tipo });
const manda = () => q('[data-azione="manda"]') as HTMLButtonElement;
const riepilogo = () => q('[data-riepilogo]')!;
const classi = (e: HTMLElement, attese: string) => attese.split(/\s+/).every((c) => e.classList.contains(c));
const VIA_ROMA = nuovaDelPalazzo(6) as NuovaSegnalazione;

async function apri(nuova: NuovaSegnalazione = VIA_ROMA) {
    w = mount(Finestra, { props: { open: true, nuova } as never, attachTo: document.body });
    await aspetta();

    return q('[data-finestra="nuova-segnalazione"]')!;
}
async function compila() {
    await scrivi('[data-campo="titolo"]', '  La luce delle scale non si accende ');
    await scrivi('[data-campo="descrizione"]', ' Al secondo piano il pulsante non accende la luce. ');
    await clic('[data-dove="scale"]');
}

beforeEach(() => {
    richieste.manda.mockReset();
    richieste.prepara.mockReset().mockImplementation(async (f: File) => f);
});
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('la finestra', () => {
    test('chiusa non c\'è; aperta è ancorata in alto, larga 600, con il titolo e il palazzo', async () => {
        w = mount(Finestra, { props: { open: false, nuova: VIA_ROMA } as never, attachTo: document.body });
        await aspetta();
        expect(q('[data-finestra="nuova-segnalazione"]')).toBeNull();
        w.unmount();

        const finestra = await apri();
        expect(classi(finestra, 'top-[8vh] translate-y-0 sm:max-w-[600px]')).toBe(true);
        expect(finestra.textContent).toContain('portale.segnalazioni.finestra.titolo');
        expect(finestra.textContent).toContain('portale.segnalazioni.finestra.sottotitolo {"palazzo":"Condominio Via Roma 12"}');
        expect(qq('[data-gruppo]').map((g) => g.dataset.gruppo)).toEqual(['che-cosa', 'dove', 'foto', 'urgente', 'chi']);
        expect(qq('[data-gruppo] button, [data-riepilogo] button').every((b) => b.getAttribute('type') === 'button' || b.dataset.azione === 'manda')).toBe(true);
    });

    test('i gruppi hanno il loro titolo piccolo e la loro riga d\'aiuto', async () => {
        await apri();
        const gruppo = (g: string) => q(`[data-gruppo="${g}"]`)!.textContent!;
        expect(gruppo('che-cosa')).toContain('portale.segnalazioni.finestra.gruppi.che_cosa');
        expect(gruppo('che-cosa')).toContain('portale.segnalazioni.finestra.aiuto_che_cosa');
        expect(gruppo('dove')).toContain('portale.segnalazioni.finestra.gruppi.dove');
        expect(gruppo('dove')).toContain('portale.segnalazioni.finestra.aiuto_dove');
        expect(gruppo('foto')).toContain('portale.segnalazioni.finestra.gruppi.foto');
        expect(gruppo('urgente')).toContain('portale.segnalazioni.finestra.gruppi.urgente');
        expect(gruppo('urgente')).toContain('portale.segnalazioni.finestra.aiuto_urgente');
        expect(gruppo('chi')).toContain('portale.segnalazioni.finestra.gruppi.chi');
        expect(gruppo('chi')).toContain('portale.segnalazioni.finestra.aiuto_chi');
        expect(q('[data-campo="titolo"]')!.getAttribute('placeholder')).toBe('portale.segnalazioni.finestra.titolo_segnaposto');
        expect(q('[data-campo="titolo"]')!.getAttribute('maxlength')).toBe('120');
        expect(q('[data-campo="descrizione"]')!.tagName).toBe('TEXTAREA');
        expect(q('[data-campo="descrizione"]')!.getAttribute('placeholder')).toBe('portale.segnalazioni.finestra.descrizione_segnaposto');
    });
});

describe('le scelte', () => {
    test('«Dove»: le otto parti del palazzo, nessuna di serie, una alla volta', async () => {
        await apri();
        const parti = qq('[data-dove]');
        expect(parti.map((b) => b.dataset.dove)).toEqual(DOVE);
        expect(parti.map((b) => b.textContent!.trim())).toEqual(DOVE.map((d) => `portale.segnalazioni.dove.${d}`));
        expect(parti.every((b) => b.getAttribute('aria-pressed') === 'false')).toBe(true);
        await clic('[data-dove="scale"]');
        await clic('[data-dove="cortile"]');
        expect(qq('[data-dove][aria-pressed="true"]').map((b) => b.dataset.dove)).toEqual(['cortile']);
    });

    test('«È urgente?» di serie no; «Chi la vede» di serie solo lo studio', async () => {
        await apri();
        expect(qq('[data-urgente]').map((b) => [b.dataset.urgente, b.getAttribute('aria-pressed'), b.textContent!.trim()])).toEqual([
            ['no', 'true', 'portale.segnalazioni.finestra.urgente_no'],
            ['si', 'false', 'portale.segnalazioni.finestra.urgente_si'],
        ]);
        expect(qq('[data-chi]').map((b) => [b.dataset.chi, b.getAttribute('aria-pressed'), b.textContent!.trim()])).toEqual([
            ['palazzo', 'false', 'portale.segnalazioni.finestra.chi_palazzo'],
            ['studio', 'true', 'portale.segnalazioni.finestra.chi_studio'],
        ]);
        await clic('[data-urgente="si"]');
        await clic('[data-chi="palazzo"]');
        expect(q('[data-urgente="si"]')!.getAttribute('aria-pressed')).toBe('true');
        expect(q('[data-chi="palazzo"]')!.getAttribute('aria-pressed')).toBe('true');
    });
});

describe('le foto', () => {
    test('«Scatta una foto» apre la fotocamera, solo sugli schermi a tocco; «Aggiungi foto o documenti» prende immagini e PDF; larghi al telefono', async () => {
        await apri();
        const scatta = q('[data-gruppo="foto"] label[data-azione="scatta"]')!;
        expect(scatta.textContent).toContain('portale.segnalazioni.finestra.scatta');
        expect(scatta.querySelector('svg')).not.toBeNull();
        const camera = scatta.querySelector('input[type="file"]')!;
        expect(camera.getAttribute('accept')).toBe('image/*');
        expect(camera.getAttribute('capture')).toBe('environment');
        const scegliDalTelefono = q('[data-gruppo="foto"] label[data-azione="scegli"]')!;
        expect(scegliDalTelefono.textContent).toContain('portale.segnalazioni.finestra.scegli');
        expect(scegliDalTelefono.querySelector('svg')).not.toBeNull();
        expect(classi(scatta, 'hidden pointer-coarse:inline-flex')).toBe(true);
        expect(scegliDalTelefono.classList.contains('hidden')).toBe(false);
        const galleria = scegliDalTelefono.querySelector('input[type="file"]')!;
        expect(galleria.getAttribute('accept')).toBe('image/*,application/pdf');
        expect(galleria.hasAttribute('multiple')).toBe(true);
        expect(galleria.hasAttribute('capture')).toBe(false);
        expect(classi(scatta, 'w-full sm:w-auto') && classi(scegliDalTelefono, 'w-full sm:w-auto')).toBe(true);
        expect(q('[data-campo="limite"]')!.textContent).toBe('portale.segnalazioni.finestra.limite {"massimo":5}');
    });

    test('le foto scelte, su tre colonne e cinque dal telefono grande; «Togli» ne toglie una', async () => {
        await apri();
        await scegli('[data-azione="scatta"] input', [foto('portone.jpg')]);
        await scegli('[data-azione="scegli"] input', [foto('serratura.jpg'), foto('preventivo.pdf', 'application/pdf')]);

        const scelte = qq('[data-foto-scelta]');
        expect(scelte.length).toBe(3);
        expect(classi(scelte[0].parentElement!, 'grid grid-cols-3 sm:grid-cols-5')).toBe(true);
        expect(scelte[0].querySelector('img')!.getAttribute('src')).toBe('blob:finto/portone.jpg');
        expect(scelte[2].querySelector('img')).toBeNull();
        expect(scelte[2].textContent).toContain('preventivo.pdf');
        const togli = scelte[1].querySelector('button[data-azione="togli-foto"]')!;
        expect(togli.getAttribute('aria-label')).toBe('portale.segnalazioni.finestra.togli {"nome":"serratura.jpg"}');
        (togli as HTMLElement).click();
        await aspetta();
        expect(qq('[data-foto-scelta]').map((f) => f.textContent!.includes('serratura.jpg'))).toEqual([false, false]);
    });

    test('oltre il massimo si tengono le prime, e la riga lo dice', async () => {
        await apri({ ...VIA_ROMA, massimo_foto: 2 });
        await scegli('[data-azione="scegli"] input', [foto('a.jpg'), foto('b.jpg'), foto('c.jpg')]);
        expect(qq('[data-foto-scelta]').length).toBe(2);
        expect(q('[data-campo="troppe"]')!.textContent).toBe('portale.segnalazioni.finestra.troppe {"massimo":2}');
    });
});

describe('le foto rimpicciolite prima di partire (Coda 1269)', () => {
    test('ogni file passa da `preparaImmagine()`, scattato o scelto, e parte quello ridotto', async () => {
        richieste.prepara.mockImplementation(async (f: File, { scattata }: { scattata: boolean }) =>
            f.type === 'application/pdf' ? f : new File(['r'], scattata ? 'foto-20261223-093005.jpg' : f.name, { type: f.type }));
        await apri();
        await compila();
        await scegli('[data-azione="scatta"] input', [foto('image.jpg')]);
        const pdf = foto('preventivo.pdf', 'application/pdf');
        await scegli('[data-azione="scegli"] input', [foto('ascensore.jpg'), pdf]);
        expect(richieste.prepara.mock.calls.map(([f, o]) => [(f as File).name, o])).toEqual([
            ['image.jpg', { scattata: true }], ['ascensore.jpg', { scattata: false }], ['preventivo.pdf', { scattata: false }]]);

        await clic('[data-azione="manda"]');
        const allegati = richieste.manda.mock.calls[0][1].allegati as File[];
        expect(allegati.map((f) => f.name)).toEqual(['foto-20261223-093005.jpg', 'ascensore.jpg', 'preventivo.pdf']);
        expect(await allegati[1].text()).toBe('r');
        expect(allegati[2]).toBe(pdf);
    });

    test('una alla volta; intanto «Manda» aspetta e non se ne scelgono altre', async () => {
        const pronte: Array<() => void> = [];
        richieste.prepara.mockImplementation((f: File) => new Promise<File>((fatto) => pronte.push(() => fatto(f))));
        await apri();
        await compila();
        expect(manda().disabled).toBe(false);
        await scegli('[data-azione="scegli"] input', [foto('a.jpg'), foto('b.jpg')]);
        expect(richieste.prepara).toHaveBeenCalledTimes(1);
        expect(manda().disabled).toBe(true);
        expect(q('[data-azione="scegli"]')!.classList.contains('pointer-events-none')).toBe(true);
        pronte[0]();
        await aspetta();
        expect(richieste.prepara).toHaveBeenCalledTimes(2);
        expect(qq('[data-foto-scelta]').length).toBe(1);
        pronte[1]();
        await aspetta();
        expect(qq('[data-foto-scelta]').length).toBe(2);
        expect(manda().disabled).toBe(false);
        expect(q('[data-azione="scegli"]')!.classList.contains('pointer-events-none')).toBe(false);
    });

    test('chiusa mentre una foto si prepara, la finestra riaperta è vuota e si può mandare', async () => {
        let pronta = () => {};
        richieste.prepara.mockImplementation((f: File) => new Promise<File>((fatto) => { pronta = () => fatto(f); }));
        await apri();
        await scegli('[data-azione="scegli"] input', [foto('a.jpg')]);
        await w!.setProps({ open: false } as never);
        await w!.setProps({ open: true } as never);
        pronta();
        await aspetta();
        expect(qq('[data-foto-scelta]').length).toBe(0);
        await compila();
        expect(manda().disabled).toBe(false);
    });
});

describe('il riepilogo e «Manda la segnalazione»', () => {
    test('il riepilogo segue le scelte, con le parti in grassetto', async () => {
        await apri();
        expect(riepilogo().textContent).toContain('portale.segnalazioni.finestra.riepilogo_senza');
        expect(riepilogo().querySelector('b')!.textContent).toBe('portale.segnalazioni.finestra.riepilogo_chi.studio');
        expect(riepilogo().textContent).toContain('portale.segnalazioni.finestra.riepilogo_vede');

        await scegli('[data-azione="scegli"] input', [foto('a.jpg'), foto('b.jpg')]);
        await clic('[data-chi="palazzo"]');
        const grassetti = [...riepilogo().querySelectorAll('b')].map((b) => b.textContent);
        expect(riepilogo().textContent).toContain('portale.segnalazioni.finestra.riepilogo_con');
        expect(grassetti).toEqual(['portale.segnalazioni.foto#2', 'portale.segnalazioni.finestra.riepilogo_chi.palazzo']);
        // In Via Roma 12 lo studio approva prima che gli altri la vedano.
        expect(riepilogo().textContent).toContain('portale.segnalazioni.finestra.riepilogo_dopo');
        w!.unmount();

        await apri(nuovaDelPalazzo(2)!);
        await clic('[data-chi="palazzo"]');
        expect(riepilogo().textContent).not.toContain('riepilogo_dopo');
    });

    test('in fondo a destra, come nelle finestre dello studio: prima «Manda la segnalazione», poi «Annulla», alti 30 px (decisione 1547)', async () => {
        await apri();
        const annulla = q('[data-azione="annulla"]')!;
        expect(annulla.parentElement).toBe(manda().parentElement);
        expect(classi(annulla.parentElement!, 'flex flex-wrap justify-end gap-2')).toBe(true);
        expect(manda().compareDocumentPosition(annulla) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
        expect(classi(annulla, 'h-[30px] shrink-0 whitespace-nowrap border-neutral-300')).toBe(true);
        expect(classi(manda(), 'h-[30px] shrink-0 whitespace-nowrap')).toBe(true);
    });

    test('«Manda» nero, spento finché mancano titolo, descrizione e dove', async () => {
        await apri();
        expect(manda().textContent!.trim()).toBe('portale.segnalazioni.finestra.manda');
        expect([...manda().classList].some((c) => /^bg-(primary|slate-900|foreground|neutral-950)$/.test(c))).toBe(true);
        expect(manda().disabled).toBe(true);
        await scrivi('[data-campo="titolo"]', 'La luce');
        await scrivi('[data-campo="descrizione"]', '   ');
        await clic('[data-dove="scale"]');
        expect(manda().disabled).toBe(true);
        await scrivi('[data-campo="descrizione"]', 'Non si accende.');
        expect(manda().disabled).toBe(false);
    });

    test('manda ciò che serve al server, spento mentre la richiesta è in corso; al successo si chiude', async () => {
        await apri();
        await compila();
        await scegli('[data-azione="scatta"] input', [foto('luce.jpg')]);
        await clic('[data-urgente="si"]');
        await clic('[data-chi="palazzo"]');
        await clic('[data-azione="manda"]');

        expect(richieste.manda).toHaveBeenCalledTimes(1);
        const [url, dati, opzioni] = richieste.manda.mock.calls[0];
        expect(url).toBe('/user/segnalazioni?condominio=6');
        expect({ ...dati, allegati: dati.allegati.map((f: File) => f.name) }).toEqual({
            titolo: 'La luce delle scale non si accende', descrizione: 'Al secondo piano il pulsante non accende la luce.', dove: 'scale',
            urgente: true, pubblica: true, allegati: ['luce.jpg'],
        });
        expect(manda().disabled).toBe(true);
        opzioni.onSuccess?.();
        opzioni.onFinish?.();
        await aspetta();
        expect(w!.emitted('update:open')?.at(-1)).toEqual([false]);
    });

    test('senza foto né scelte: solo lo studio, non urgente, nessun file', async () => {
        await apri();
        await compila();
        await clic('[data-azione="manda"]');
        expect(richieste.manda.mock.calls[0][1]).toEqual({
            titolo: 'La luce delle scale non si accende', descrizione: 'Al secondo piano il pulsante non accende la luce.', dove: 'scale',
            urgente: false, pubblica: false, allegati: [],
        });
    });

    test('gli errori del server sotto il loro gruppo; «Annulla» chiude senza mandare; riaperta riparte vuota', async () => {
        await apri();
        await compila();
        await clic('[data-azione="manda"]');
        const opzioni = richieste.manda.mock.calls[0][2];
        opzioni.onError?.({ titolo: 'Scrivi un titolo corto.', dove: 'Scegli dove.', allegati: 'Troppe foto per una segnalazione.' });
        opzioni.onFinish?.();
        await aspetta();
        expect(q('[data-gruppo="che-cosa"] [data-errore="titolo"]')!.textContent).toBe('Scrivi un titolo corto.');
        expect(q('[data-gruppo="dove"] [data-errore="dove"]')!.textContent).toBe('Scegli dove.');
        expect(q('[data-gruppo="foto"] [data-errore="allegati"]')!.textContent).toBe('Troppe foto per una segnalazione.');
        expect(manda().disabled).toBe(false);

        await clic('[data-azione="annulla"]');
        expect(richieste.manda).toHaveBeenCalledTimes(1);
        expect(w!.emitted('update:open')?.at(-1)).toEqual([false]);
        await w!.setProps({ open: false } as never);
        await aspetta();
        await w!.setProps({ open: true } as never);
        await aspetta();
        expect((q('[data-campo="titolo"]') as HTMLInputElement).value).toBe('');
        expect(qq('[data-dove][aria-pressed="true"]')).toEqual([]);
        expect(q('[data-errore="titolo"]')).toBeNull();
        expect(q('[data-chi="studio"]')!.getAttribute('aria-pressed')).toBe('true');
    });
});
