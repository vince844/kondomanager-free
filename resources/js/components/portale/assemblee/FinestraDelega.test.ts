// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * «Dai la delega» (tappa 15, standard delle finestre): `components/portale/assemblee/FinestraDelega.vue`.
 *
 * - «A chi»: un altro condòmino (cercato dopo tre lettere, si vedono nome e scala) o un'altra persona (nome e cognome).
 * - «Per quali punti»: tutti, o solo alcuni con le caselle; «Come la firmi»: le firme che arrivano; a mano il modulo e il file.
 * - «Prima di mandarla»: «Mandiamo la delega per email a …» quando il delegato ha l'email (o la si scrive per un'altra persona), altrimenti «Avvisa tu …»
 *   (decisione 1541).
 * - In fondo l'azione e poi «Annulla»; il corpo mandato è quello del contratto; gli errori del server sotto i campi e `delega` in testa.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { assembleaDiProva } from '@/lib/portale/casiDiProva';
import type { AssembleaNelPortale } from '@/types/portale';

const richieste = vi.hoisted(() => ({ manda: vi.fn(), cerca: vi.fn() }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@/lib/portale/delega', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/portale/delega')>()),
    mandaLaDelega: richieste.manda,
    cercaDelegabili: richieste.cerca,
}));
(globalThis as Record<string, unknown>).route = () => ({ has: () => true, current: () => false });
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Finestra = (await import('./FinestraDelega.vue')).default;

let w: VueWrapper | null = null;
const aspetta = async (ms = 30) => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, ms));
    await flushPromises();
};
const q = (s: string) => document.body.querySelector(s) as HTMLElement | null;
const qq = (s: string) => [...document.body.querySelectorAll(s)] as HTMLElement[];
const clic = async (s: string) => {
    q(s)!.click();
    await aspetta();
};
const scrivi = async (s: string, testo: string, ms = 30) => {
    const campo = q(s) as HTMLInputElement;
    campo.value = testo;
    campo.dispatchEvent(new Event('input'));
    await aspetta(ms);
};
const manda = () => q('[data-azione="manda"]') as HTMLButtonElement;
const BIANCHI = { id: 990861, nome: 'Lucia Bianchi', scala: 'scala A', email: false };

async function apri(assemblea: AssembleaNelPortale = assembleaDiProva(990801)) {
    w = mount(Finestra, { props: { open: true, assemblea, palazzo: 'Condominio Via Roma 12' } as never, attachTo: document.body });
    await aspetta();

    return q('[data-finestra="delega"]')!;
}
/** Sceglie Lucia Bianchi dalla ricerca. */
async function scegliBianchi() {
    richieste.cerca.mockResolvedValueOnce([BIANCHI]);
    await scrivi('[data-campo="cerca"]', 'Bian', 320);
    await clic('[data-condomino="990861"]');
}

beforeEach(() => {
    richieste.manda.mockReset();
    richieste.cerca.mockReset();
});
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('la finestra', () => {
    test('quattro gruppi nell\'ordine, il titolo e il sottotitolo con l\'assemblea e il palazzo; «Manda» spento finché manca chi', async () => {
        const f = await apri();
        expect(f.textContent).toContain('portale.delega.finestra.titolo');
        expect(f.textContent).toContain('portale.delega.finestra.sottotitolo');
        expect(f.textContent).toContain('Condominio Via Roma 12');
        expect(qq('[data-gruppo]').map((g) => g.getAttribute('data-gruppo'))).toEqual(['a-chi', 'punti', 'firma', 'prima']);
        expect(manda().disabled).toBe(true);
        expect(q('[data-riepilogo]')!.textContent).toContain('portale.delega.finestra.riepilogo_vuoto');
    });

    test('in fondo l\'azione e poi «Annulla», alti 30 px, come le altre finestre; «Annulla» chiude', async () => {
        await apri();
        const fila = q('[data-riepilogo]')!;
        const pulsanti = [...fila.querySelectorAll('button')].map((b) => b.getAttribute('data-azione'));
        expect(pulsanti).toEqual(['manda', 'annulla']);
        expect(manda().className).toContain('h-[30px]');
        expect(manda().className).toContain('bg-neutral-950');
        await clic('[data-azione="annulla"]');
        expect(w!.emitted('update:open')?.[0]).toEqual([false]);
    });

    test('mai un menu «select» (i menu sono MenuFiltroSelect, e qui ci sono bottoni)', async () => {
        await apri();
        expect(document.body.querySelector('select')).toBeNull();
    });
});

describe('a chi', () => {
    test('la ricerca parte dopo tre lettere e mostra solo il nome e la scala; si sceglie dall\'elenco', async () => {
        await apri();
        await scrivi('[data-campo="cerca"]', 'Bi', 320);
        expect(richieste.cerca).not.toHaveBeenCalled();
        richieste.cerca.mockResolvedValueOnce([BIANCHI, { id: 990862, nome: 'Paolo Bianco', scala: null, email: true }]);
        await scrivi('[data-campo="cerca"]', 'Bian', 320);
        expect(richieste.cerca).toHaveBeenCalledWith('/user/assemblee/990801/delegabili', 'Bian');
        const righe = qq('[data-elenco="trovati"] button');
        expect(righe.map((r) => r.textContent!.replace(/\s+/g, ' ').trim())).toEqual(['Lucia Bianchiscala A', 'Paolo Bianco']);
        expect(righe[0].querySelectorAll('span').length).toBe(2);
        await clic('[data-condomino="990861"]');
        expect(q('[data-campo="condomino-scelto"]')!.textContent).toContain('Lucia Bianchi');
        expect(q('[data-campo="cerca"]')).toBeNull();
        expect(manda().disabled).toBe(false);
        // «Cambia» toglie la scelta e rimette la ricerca.
        await clic('[data-azione="cambia-condomino"]');
        expect(q('[data-campo="cerca"]')).not.toBeNull();
        expect(manda().disabled).toBe(true);
    });

    test('nessun condòmino trovato: la frase porta a «Un\'altra persona» (un inquilino, un parente); la ricerca breve non la mostra', async () => {
        await apri();
        richieste.cerca.mockResolvedValueOnce([]);
        await scrivi('[data-campo="cerca"]', 'Zzzz', 320);
        expect(q('[data-campo="nessuno"]')!.textContent).toContain('portale.delega.finestra.nessuno');
        await scrivi('[data-campo="cerca"]', 'Zz', 320);
        expect(q('[data-campo="nessuno"]')).toBeNull();
        richieste.cerca.mockResolvedValueOnce([]);
        await scrivi('[data-campo="cerca"]', 'Allegretti', 320);
        expect(q('[data-azione="passa-ad-altra"]')!.textContent).toContain('portale.delega.finestra.nessuno_azione');
        await clic('[data-azione="passa-ad-altra"]');
        expect(q('[data-scelta="altra"]')).not.toBeNull();
        expect(q('[data-a-chi="altra"]')!.getAttribute('aria-pressed')).toBe('true');
        expect(q('[data-campo="email"]')).not.toBeNull();
    });

    test('il testo d\'aiuto e «scegli …» nominano il pulsante con le sue parole: al telefono «Altra persona», al computer «Un\'altra persona» (tappa 16)', async () => {
        await apri();
        richieste.cerca.mockResolvedValueOnce([]);
        await scrivi('[data-campo="cerca"]', 'Allegretti', 320);

        for (const [larghezza, classe] of [['computer', '.sm\\:inline'], ['telefono', '.sm\\:hidden']] as const) {
            const pulsante = q(`[data-a-chi="altra"] ${classe}`)?.textContent?.trim();
            expect(pulsante, larghezza).toBe(larghezza === 'computer' ? 'portale.delega.finestra.altra' : 'portale.delega.finestra.altra_breve');
            const conIlPulsante = JSON.stringify({ altra: pulsante });
            expect(q(`[data-campo="aiuto-a-chi"] ${classe}`)?.textContent?.trim(), larghezza).toBe(`portale.delega.finestra.aiuto_a_chi ${conIlPulsante}`);
            expect(q(`[data-azione="passa-ad-altra"] ${classe}`)?.textContent?.trim(), larghezza).toBe(`portale.delega.finestra.nessuno_azione ${conIlPulsante}`);
        }
    });

    test('un\'altra persona: nome e cognome, serve tutti e due; l\'email è facoltativa', async () => {
        await apri();
        expect(q('[data-campo="email"]')).toBeNull();
        await clic('[data-a-chi="altra"]');
        expect(q('[data-campo="cerca"]')).toBeNull();
        expect((q('[data-campo="email"]') as HTMLInputElement).type).toBe('email');
        await scrivi('[data-campo="nome"]', 'Marta');
        expect(manda().disabled).toBe(true);
        await scrivi('[data-campo="cognome"]', 'Rossi');
        expect(manda().disabled).toBe(false);
        expect(q('[data-riepilogo]')!.textContent).toContain('Marta Rossi');
    });
});

describe('per quali punti e come la firmi', () => {
    test('«Solo alcuni» mostra le caselle dei punti e chiede di sceglierne almeno uno', async () => {
        await apri();
        await scegliBianchi();
        await clic('[data-punti="alcuni"]');
        expect(qq('[data-punto]').length).toBe(8);
        expect(manda().disabled).toBe(true);
        await clic('[data-punto="3"]');
        expect(q('[data-punto="3"]')!.getAttribute('aria-checked')).toBe('true');
        expect(manda().disabled).toBe(false);
        await clic('[data-punto="3"]');
        expect(manda().disabled).toBe(true);
    });

    test('le firme sono quelle che arrivano: con una sola non c\'è la scelta; a mano il modulo e il file, che serve', async () => {
        const solo = assembleaDiProva(990801);
        solo.delega!.firme = ['accesso'];
        await apri(solo);
        expect(qq('[data-firma]').length).toBe(0);
        expect(q('[data-gruppo="firma"]')!.textContent).toContain('portale.delega.finestra.solo_accesso');
        w!.unmount();
        document.body.innerHTML = '';

        await apri();
        expect(qq('[data-firma]').map((b) => b.getAttribute('data-firma'))).toEqual(['accesso', 'mano']);
        await scegliBianchi();
        await clic('[data-firma="mano"]');
        expect(q('[data-azione="scarica-modulo"]')!.getAttribute('href')).toBe('/user/assemblee/990801/delega/modulo');
        // Due passi: scaricala e firmala, poi caricala; al telefono «Scatta una foto» con la fotocamera di dietro, come nelle segnalazioni.
        expect(q('[data-passo="1"]')!.textContent).toContain('portale.delega.finestra.passo_1');
        expect(q('[data-passo="2"]')!.textContent).toContain('portale.delega.finestra.passo_2');
        const foto = q('[data-azione="scatta"] input') as HTMLInputElement;
        expect(foto.getAttribute('capture')).toBe('environment');
        expect(foto.getAttribute('accept')).toBe('image/*');
        expect(q('[data-azione="scatta"]')!.className).toContain('pointer-coarse:inline-flex');
        expect((q('[data-azione="scegli-file"] input') as HTMLInputElement).getAttribute('accept')).toContain('application/pdf');
        expect(manda().disabled).toBe(true);
        const input = q('input[type="file"]') as HTMLInputElement;
        Object.defineProperty(input, 'files', { value: [new File(['x'], 'delega.pdf', { type: 'application/pdf' })], configurable: true });
        input.dispatchEvent(new Event('change'));
        await aspetta();
        expect(q('[data-campo="file-scelto"]')!.textContent).toContain('delega.pdf');
        expect(manda().disabled).toBe(false);
    });

    test('«Solo firmate a mano» dello studio: niente scelta, la frase lo dice e la firma è a mano', async () => {
        const mano = assembleaDiProva(990801);
        mano.delega!.firme = ['mano'];
        await apri(mano);
        expect(qq('[data-firma]').length).toBe(0);
        expect(q('[data-gruppo="firma"]')!.textContent).toContain('portale.delega.finestra.solo_mano');
        expect(q('[data-campo="file"]')).not.toBeNull();
    });

    test('un file che non è pdf, jpg o png, o più grande di 10 MB, non si accetta', async () => {
        await apri();
        await scegliBianchi();
        await clic('[data-firma="mano"]');
        const input = q('input[type="file"]') as HTMLInputElement;
        const manda_ = async (file: File) => {
            Object.defineProperty(input, 'files', { value: [file], configurable: true });
            input.dispatchEvent(new Event('change'));
            await aspetta();
        };
        await manda_(new File(['x'], 'delega.doc'));
        expect(q('[data-errore="file"]')!.textContent).toContain('portale.delega.errori.file');
        expect(manda().disabled).toBe(true);
        const grande = new File(['x'], 'delega.pdf');
        Object.defineProperty(grande, 'size', { value: 10 * 1024 * 1024 + 1 });
        await manda_(grande);
        expect(q('[data-errore="file"]')).not.toBeNull();
        expect(manda().disabled).toBe(true);
    });
});

describe('prima di mandarla', () => {
    test('a chi va l\'email: il condòmino senza email «Avvisa tu …»; il riepilogo dice a chi, per quali punti e come', async () => {
        await apri();
        await scegliBianchi();
        const prima = q('[data-campo="prima"]')!.textContent!;
        expect(prima).toContain('portale.delega.finestra.prima_senza_email {"delegato":"Lucia Bianchi"}');
        expect(prima).toContain('portale.delega.finestra.prima_revoca');
        // Le due frasi con lo spazio in mezzo (a video era «della delega.Puoi revocare»).
        expect(prima).toContain('{"delegato":"Lucia Bianchi"} portale.delega.finestra.prima_revoca');
        expect(document.body.textContent).not.toContain('prima_condomino');
        const riepilogo = q('[data-riepilogo]')!.textContent!;
        expect(riepilogo).toContain('Lucia Bianchi');
        expect(riepilogo).toContain('portale.delega.finestra.riepilogo');
        expect(riepilogo).toContain('portale.delega.firme.accesso');
    });
});

describe('l\'email al delegato', () => {
    test('il condòmino con l\'email presso lo studio: «Mandiamo la delega per email a … e allo studio»', async () => {
        await apri();
        richieste.cerca.mockResolvedValueOnce([{ ...BIANCHI, email: true }]);
        await scrivi('[data-campo="cerca"]', 'Bian', 320);
        await clic('[data-condomino="990861"]');
        expect(q('[data-campo="prima"]')!.textContent).toContain('portale.delega.finestra.prima_email {"delegato":"Lucia Bianchi"}');
    });

    test('un\'altra persona: senza email «La mandiamo allo studio; avvisa tu …»; con l\'email scritta, per email anche a lei; l\'email va nel corpo', async () => {
        await apri();
        await clic('[data-a-chi="altra"]');
        await scrivi('[data-campo="nome"]', 'Marta');
        await scrivi('[data-campo="cognome"]', 'Rossi');
        expect(q('[data-campo="prima"]')!.textContent).toContain('portale.delega.finestra.prima_altra {"delegato":"Marta Rossi"}');
        await scrivi('[data-campo="email"]', 'marta@');
        expect(q('[data-campo="prima"]')!.textContent).toContain('portale.delega.finestra.prima_altra');
        await scrivi('[data-campo="email"]', ' marta.rossi@example.com ');
        expect(q('[data-campo="prima"]')!.textContent).toContain('portale.delega.finestra.prima_email {"delegato":"Marta Rossi"}');
        await clic('[data-azione="manda"]');
        expect(richieste.manda.mock.calls[0][1].email).toBe('marta.rossi@example.com');
    });
});

describe('l\'invio', () => {
    test('al condòmino con tutti i punti e l\'accesso: il corpo del contratto, senza file', async () => {
        await apri();
        await scegliBianchi();
        await clic('[data-azione="manda"]');
        expect(richieste.manda).toHaveBeenCalledTimes(1);
        const [url, corpo] = richieste.manda.mock.calls[0];
        expect(url).toBe('/user/assemblee/990801/delega');
        expect(corpo).toEqual({
            a_chi: 'condomino',
            condomino_id: 990861,
            nome: null,
            cognome: null,
            email: null,
            tutti_i_punti: true,
            punti: [],
            firma: 'accesso',
            file: null,
        });
    });

    test('a un\'altra persona, per alcuni punti in ordine, firmata a mano con il file', async () => {
        await apri();
        await clic('[data-a-chi="altra"]');
        await scrivi('[data-campo="nome"]', ' Marta ');
        await scrivi('[data-campo="cognome"]', 'Rossi');
        await clic('[data-punti="alcuni"]');
        await clic('[data-punto="5"]');
        await clic('[data-punto="2"]');
        await clic('[data-firma="mano"]');
        const file = new File(['x'], 'delega.jpg', { type: 'image/jpeg' });
        const input = q('input[type="file"]') as HTMLInputElement;
        Object.defineProperty(input, 'files', { value: [file], configurable: true });
        input.dispatchEvent(new Event('change'));
        await aspetta();
        await clic('[data-azione="manda"]');
        const [, corpo] = richieste.manda.mock.calls[0];
        expect(corpo).toEqual({
            a_chi: 'altra',
            condomino_id: null,
            nome: 'Marta',
            cognome: 'Rossi',
            email: null,
            tutti_i_punti: false,
            punti: [2, 5],
            firma: 'mano',
            file,
        });
    });

    test('al successo la finestra si chiude; gli errori del server stanno sotto i campi e «delega» in testa', async () => {
        await apri();
        await scegliBianchi();
        await clic('[data-azione="manda"]');
        const opzioni = richieste.manda.mock.calls[0][2];
        opzioni.onError({ delega: 'La delega non si può più dare né cambiare.', condomino_id: 'Scegli un condòmino dall\'elenco.', punti: 'Scegli almeno un punto.', file: 'Carica la delega firmata.' });
        await aspetta();
        expect(q('[data-errore="delega"]')!.textContent).toContain('La delega non si può più dare');
        expect(q('[data-gruppo="a-chi"] [data-errore="a-chi"]')!.textContent).toContain('Scegli un condòmino');
        expect(q('[data-gruppo="punti"] [data-errore="punti"]')!.textContent).toContain('Scegli almeno un punto');
        expect(w!.emitted('update:open')).toBeUndefined();
        await clic('[data-azione="manda"]');
        richieste.manda.mock.calls[1][2].onSuccess();
        await aspetta();
        expect(w!.emitted('update:open')?.[0]).toEqual([false]);
    });

    test('riaperta riparte vuota', async () => {
        await apri();
        await scegliBianchi();
        await w!.setProps({ open: false } as never);
        await w!.setProps({ open: true } as never);
        await aspetta();
        expect(q('[data-campo="condomino-scelto"]')).toBeNull();
        expect(manda().disabled).toBe(true);
    });
});
