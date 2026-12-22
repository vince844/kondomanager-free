// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * «Attiva i due passaggi» (compito 8, fase 3; bozza dei due passaggi, scene 1–3 e 6): `components/portale/profilo/FinestraDuePassaggi.vue`.
 * Props `open`, `duePassaggi`, `modo` (`attiva` o `codici`); emette `update:open`. Una finestra nello standard della decisione 608.
 * - modo `attiva`: tre passi (`password` solo se la password non è recente, `inquadra`, `codice`), poi `fatto` con i codici di
 *   recupero; modo `codici`: la password se serve, poi subito i codici nuovi.
 * - Le richieste le fa `lib/portale/duePassaggi.ts` (qui finte); un esito `password` (423) riporta al passo della password con
 *   la frase «È passato un po' di tempo».
 * - Le sei cifre sono `CifreDelCodice`: con l'ultima il codice parte da solo.
 * - «Chiudi» si accende solo con «Li ho messi al sicuro», e chiede indietro i due passaggi.
 * - Giro di correzioni 1 del compito 8: con i codici sullo schermo la finestra non si chiude in nessun altro modo finché manca
 *   «Li ho messi al sicuro» (né Esc, né un clic fuori, e la X non c'è), nei due modi; dopo la spunta si chiude anche con Esc.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { accessoDelCaso } from '@/lib/portale/casiDiProva';
import type { DuePassaggi } from '@/types/portale';

const finti = vi.hoisted(() => ({
    password: vi.fn(),
    prepara: vi.fn(),
    codice: vi.fn(),
    codici: vi.fn(),
    aggiorna: vi.fn(),
    scarica: vi.fn(),
}));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
}));
vi.mock('@/lib/portale/duePassaggi', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/portale/duePassaggi')>()),
    confermaLaPassword: finti.password,
    preparaIDuePassaggi: finti.prepara,
    confermaIlCodice: finti.codice,
    nuoviCodiciDiRecupero: finti.codici,
    aggiornaIDuePassaggi: finti.aggiorna,
    scaricaICodici: finti.scarica,
}));
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };
const appunti = vi.fn(async () => undefined);
Object.defineProperty(navigator, 'clipboard', { value: { writeText: appunti }, configurable: true });

const Finestra = (await import('./FinestraDuePassaggi.vue')).default;

const PREPARAZIONE = { qr_immagine: 'data:image/svg+xml;base64,AAA', chiave: 'JBSWY3DPEHPK3PXPK7QM', collegamento: 'otpauth://totp/KondoManager:mario' };
const CODICI = ['k7p2-m9xq', 'r4tz-8vne', 'w2hc-6jyd', 'b9fa-3qkm', 'n5ux-7cwe', 't8gd-2rsp', 'h3ye-9mzb', 'q6vl-4dtx'];
const NON_ATTIVI = (recente = false): DuePassaggi => ({ ...accessoDelCaso('con_assemblea').due_passaggi, password_recente: recente });
const ATTIVI = (recente = false): DuePassaggi => ({ ...accessoDelCaso('in_regola').due_passaggi, password_recente: recente });

let w: VueWrapper | null = null;
const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};
const q = (s: string) => document.body.querySelector(s) as HTMLElement | null;
const qq = (s: string) => [...document.body.querySelectorAll(s)] as HTMLElement[];
const classi = (e: HTMLElement, attese: string) => attese.split(/\s+/).every((c) => e.classList.contains(c));
const scrivi = async (s: string, testo: string) => {
    const campo = q(s) as HTMLInputElement;
    campo.value = testo;
    campo.dispatchEvent(new Event('input'));
    await aspetta();
};
const clic = async (s: string) => {
    (q(s) as HTMLButtonElement).click();
    await aspetta();
};
const passoDi = () => q('[data-finestra="due-passaggi"]')!.getAttribute('data-passo-di-adesso');
async function apri(duePassaggi: DuePassaggi, modo: 'attiva' | 'codici' = 'attiva') {
    w = mount(Finestra, { props: { open: true, duePassaggi, modo } as never, attachTo: document.body });
    await aspetta();
}
async function scriviIlCodice(codice: string) {
    for (const [i, cifra] of [...codice].entries()) {
        await scrivi(`[data-cifra="${i}"]`, cifra);
    }
}

beforeEach(() => {
    Object.values(finti).forEach((f) => f.mockReset());
    appunti.mockClear();
    finti.password.mockResolvedValue({ ok: true, dati: null });
    finti.prepara.mockResolvedValue({ ok: true, dati: PREPARAZIONE });
    finti.codice.mockResolvedValue({ ok: true, dati: CODICI });
    finti.codici.mockResolvedValue({ ok: true, dati: CODICI });
});
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('la finestra e la password', () => {
    test('ancorata in alto; il titolo, la riga sotto, i tre passi; senza la password recente comincia dalla password', async () => {
        await apri(NON_ATTIVI());
        const finestra = q('[data-finestra="due-passaggi"]')!;

        expect(classi(finestra, 'top-[8vh] translate-y-0 sm:max-w-[560px]')).toBe(true);
        expect(finestra.textContent).toContain('portale.due_passaggi.titolo');
        expect(finestra.textContent).toContain('portale.due_passaggi.sottotitolo');
        expect(qq('[data-passi] [data-passo]').map((p) => p.getAttribute('data-passo'))).toEqual(['password', 'inquadra', 'codice']);
        expect(qq('[data-passi] [data-passo]').map((p) => p.getAttribute('data-stato'))).toEqual(['ora', 'dopo', 'dopo']);
        expect(passoDi()).toBe('password');
        const campo = q('[data-campo="password"]') as HTMLInputElement;
        expect(campo.type).toBe('password');
        expect(campo.getAttribute('autocomplete')).toBe('current-password');
        expect(q('[data-gruppo="password"]')!.textContent).toContain('portale.due_passaggi.password');
        expect(q('[data-riepilogo]')!.textContent).toContain('portale.due_passaggi.passo_di {"numero":1}');
        expect(q('[data-riepilogo] b')!.textContent).toBe('portale.due_passaggi.passi.password.riepilogo');
        expect((q('[data-azione="avanti"]') as HTMLButtonElement).disabled).toBe(true);
        expect(q('[data-azione="annulla"]')).not.toBeNull();
        expect(finti.prepara).not.toHaveBeenCalled();
    });

    test('la password sbagliata resta sul passo con il messaggio; quella giusta prepara e passa a «Inquadra»', async () => {
        finti.password.mockResolvedValueOnce({ ok: false, motivo: 'non_valido', messaggio: 'La password non è giusta.' });
        await apri(NON_ATTIVI());
        await scrivi('[data-campo="password"]', 'sbagliata');
        await clic('[data-azione="avanti"]');
        expect(finti.password).toHaveBeenCalledWith('/user/profilo/due-passaggi/password', 'sbagliata');
        expect(q('[data-errore="password"]')!.textContent).toBe('La password non è giusta.');
        expect(q('[data-errore="password"]')!.classList.contains('text-destructive')).toBe(true);
        expect(passoDi()).toBe('password');

        await scrivi('[data-campo="password"]', 'giusta');
        await clic('[data-azione="avanti"]');
        expect(finti.prepara).toHaveBeenCalledWith('/user/profilo/due-passaggi/prepara');
        expect(passoDi()).toBe('inquadra');
        expect(qq('[data-passi] [data-passo]').map((p) => p.getAttribute('data-stato'))).toEqual(['fatto', 'ora', 'dopo']);
    });

    test('con la password recente comincia da «Inquadra»; un 423 riporta alla password con la frase del tempo passato', async () => {
        finti.prepara.mockResolvedValueOnce({ ok: false, motivo: 'password', messaggio: null });
        await apri(NON_ATTIVI(true));

        expect(finti.prepara).toHaveBeenCalledTimes(1);
        expect(passoDi()).toBe('password');
        expect(q('[data-errore="password"]')!.textContent).toBe('portale.due_passaggi.password_scaduta');
    });
});

describe('«Inquadra»', () => {
    test('al computer il QR (un\'immagine) con le tre istruzioni; al telefono «Aggiungi all\'app» in testa e il QR piccolo in fondo', async () => {
        await apri(NON_ATTIVI(true));

        const computer = q('[data-blocco="computer"]')!;
        expect(classi(computer, 'hidden sm:grid')).toBe(true);
        const qr = computer.querySelector('img[data-campo="qr"]') as HTMLImageElement;
        expect(qr.getAttribute('src')).toBe(PREPARAZIONE.qr_immagine);
        expect(qr.getAttribute('alt')).toBe('portale.due_passaggi.inquadra.qr_alt');
        expect([...computer.querySelectorAll('[data-istruzione]')].map((e) => e.getAttribute('data-istruzione'))).toEqual(['app', 'scansiona', 'avanti']);

        const telefono = q('[data-blocco="telefono"]')!;
        expect(telefono.classList.contains('sm:hidden')).toBe(true);
        const aggiungi = telefono.querySelector('a[data-azione="aggiungi-all-app"]') as HTMLAnchorElement;
        expect(aggiungi.getAttribute('href')).toBe(PREPARAZIONE.collegamento);
        expect(aggiungi.textContent).toContain('portale.due_passaggi.inquadra.aggiungi');
        expect(classi(aggiungi, 'w-full')).toBe(true);
        const altro = q('[data-blocco="altro-telefono"]')!;
        expect(classi(altro, 'sm:hidden text-center')).toBe(true);
        expect((altro.querySelector('img[data-campo="qr-piccolo"]') as HTMLImageElement).getAttribute('src')).toBe(PREPARAZIONE.qr_immagine);
        expect(document.body.innerHTML).not.toContain('<svg viewBox="0 0 21 21"');
    });

    test('la chiave intera in un riquadro solo, non a pezzi, che si seleziona con un clic; «Copia la chiave» copia la stessa (19/12)', async () => {
        await apri(NON_ATTIVI(true));
        const chiave = q('[data-chiave]')!;

        expect(chiave.textContent).toBe('JBSWY3DPEHPK3PXPK7QM');
        expect(chiave.children).toHaveLength(0);
        expect(classi(chiave, 'select-all break-all tabular-nums')).toBe(true);
        await clic('[data-azione="copia-chiave"]');
        expect(appunti).toHaveBeenCalledWith('JBSWY3DPEHPK3PXPK7QM');
        expect(q('[data-azione="copia-chiave"]')!.textContent).toContain('portale.due_passaggi.inquadra.copiata');
    });

    test('«Avanti» porta al codice, «Indietro» torna a «Inquadra»', async () => {
        await apri(NON_ATTIVI(true));
        await clic('[data-azione="avanti"]');
        expect(passoDi()).toBe('codice');
        await clic('[data-azione="indietro"]');
        expect(passoDi()).toBe('inquadra');
    });
});

describe('il codice e i codici di recupero', () => {
    test('sei caselle al centro; con l\'ultima cifra il codice parte da solo e arrivano i codici di recupero', async () => {
        await apri(NON_ATTIVI(true));
        await clic('[data-azione="avanti"]');

        const cifre = q('[data-cifre]')!;
        expect(classi(cifre, 'flex justify-center')).toBe(true);
        expect(qq('[data-cifra]')).toHaveLength(6);
        expect((q('[data-cifra="0"]') as HTMLInputElement).getAttribute('inputmode')).toBe('numeric');
        expect(q('[data-gruppo="codice"]')!.classList.contains('text-center')).toBe(true);
        expect((q('[data-azione="conferma"]') as HTMLButtonElement).disabled).toBe(true);

        await scriviIlCodice('481207');
        expect(finti.codice).toHaveBeenCalledTimes(1);
        expect(finti.codice).toHaveBeenCalledWith('/user/profilo/due-passaggi/conferma', '481207');
        expect(passoDi()).toBe('fatto');
    });

    test('un codice incollato riempie tutte le caselle; un codice sbagliato resta lì con l\'errore', async () => {
        finti.codice.mockResolvedValueOnce({ ok: false, motivo: 'non_valido', messaggio: 'Il codice non è giusto, o è scaduto.' });
        await apri(NON_ATTIVI(true));
        await clic('[data-azione="avanti"]');

        const prima = q('[data-cifra="0"]') as HTMLInputElement;
        const incolla = new Event('paste', { bubbles: true, cancelable: true }) as Event & { clipboardData: unknown };
        incolla.clipboardData = { getData: () => '000 000' };
        prima.dispatchEvent(incolla);
        await aspetta();

        expect(qq('[data-cifra]').map((c) => (c as HTMLInputElement).value).join('')).toBe('000000');
        expect(finti.codice).toHaveBeenCalledWith('/user/profilo/due-passaggi/conferma', '000000');
        expect(passoDi()).toBe('codice');
        expect(q('[data-errore="codice"]')!.textContent).toBe('Il codice non è giusto, o è scaduto.');
    });

    test('fatto: l\'avviso verde, gli otto codici in due colonne, «Scarica» e «Copia»; «Chiudi» solo con «Li ho messi al sicuro»', async () => {
        await apri(NON_ATTIVI(true));
        await clic('[data-azione="avanti"]');
        await scriviIlCodice('481207');

        expect(q('[data-passi]')).toBeNull();
        expect(q('[data-finestra="due-passaggi"]')!.textContent).toContain('portale.due_passaggi.fatto.titolo');
        expect(q('[data-campo="fatto"]')).not.toBeNull();
        expect(classi(q('[data-codici]')!, 'grid grid-cols-2')).toBe(true);
        expect(qq('[data-codice]').map((c) => c.textContent)).toEqual(CODICI);
        await clic('[data-azione="scarica-codici"]');
        expect(finti.scarica).toHaveBeenCalledWith(CODICI);
        await clic('[data-azione="copia-codici"]');
        expect(appunti).toHaveBeenCalledWith(CODICI.join('\n'));
        expect(q('[data-riepilogo]')!.textContent).toContain('portale.due_passaggi.fatto.riepilogo');

        const chiudi = () => q('[data-azione="chiudi"]') as HTMLButtonElement;
        expect(chiudi().disabled).toBe(true);
        (q('[data-campo="al-sicuro"]') as HTMLInputElement).click();
        await aspetta();
        expect(chiudi().disabled).toBe(false);
        await clic('[data-azione="chiudi"]');
        expect(w!.emitted('update:open')?.at(-1)).toEqual([false]);
        expect(finti.aggiorna).toHaveBeenCalledTimes(1);
    });

    test('con i codici sullo schermo, senza «Li ho messi al sicuro» la finestra non si chiude: né Esc, né un clic fuori, e la X non c\'è', async () => {
        await apri(NON_ATTIVI(true));
        await clic('[data-azione="avanti"]');
        await scriviIlCodice('481207');
        expect(passoDi()).toBe('fatto');

        const laX = () => q('[data-finestra="due-passaggi"] [data-slot="dialog-close"]');
        expect(laX()).toBeNull();
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await aspetta();
        w!.findComponent({ name: 'DialogRoot' }).vm.$emit('update:open', false);
        await aspetta();
        expect(w!.emitted('update:open')).toBeUndefined();
        expect(finti.aggiorna).not.toHaveBeenCalled();
        expect(passoDi()).toBe('fatto');

        (q('[data-campo="al-sicuro"]') as HTMLInputElement).click();
        await aspetta();
        expect(laX()).not.toBeNull();
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await aspetta();
        expect(w!.emitted('update:open')?.at(-1)).toEqual([false]);
        expect(finti.aggiorna).toHaveBeenCalledTimes(1);
    });

    test('riaperta, riparte dal principio e vuota', async () => {
        await apri(NON_ATTIVI());
        await scrivi('[data-campo="password"]', 'giusta');
        await clic('[data-azione="avanti"]');
        await w!.setProps({ open: false });
        await aspetta();
        await w!.setProps({ open: true });
        await aspetta();

        expect(passoDi()).toBe('password');
        expect((q('[data-campo="password"]') as HTMLInputElement).value).toBe('');
    });
});

describe('il modo «codici»', () => {
    test('«Nuovi codici di recupero»: il titolo suo, niente passi; la password se serve, poi subito i codici nuovi', async () => {
        await apri(ATTIVI(), 'codici');

        expect(q('[data-finestra="due-passaggi"]')!.textContent).toContain('portale.due_passaggi.codici_titolo');
        expect(q('[data-passi]')).toBeNull();
        expect(passoDi()).toBe('password');
        await scrivi('[data-campo="password"]', 'giusta');
        await clic('[data-azione="avanti"]');

        expect(finti.codici).toHaveBeenCalledWith('/user/profilo/due-passaggi/codici');
        expect(finti.prepara).not.toHaveBeenCalled();
        expect(passoDi()).toBe('fatto');
        expect(q('[data-campo="fatto"]')).toBeNull();
        expect(qq('[data-codice]')).toHaveLength(8);
    });

    test('con la password recente i codici arrivano subito', async () => {
        await apri(ATTIVI(true), 'codici');

        expect(finti.codici).toHaveBeenCalledTimes(1);
        expect(passoDi()).toBe('fatto');
    });

    test('anche i codici nuovi: senza «Li ho messi al sicuro» la finestra resta aperta', async () => {
        await apri(ATTIVI(true), 'codici');
        expect(passoDi()).toBe('fatto');

        expect(q('[data-finestra="due-passaggi"] [data-slot="dialog-close"]')).toBeNull();
        w!.findComponent({ name: 'DialogRoot' }).vm.$emit('update:open', false);
        await aspetta();
        expect(w!.emitted('update:open')).toBeUndefined();
        expect(qq('[data-codice]')).toHaveLength(8);
    });
});

describe('lasciare la pagina (Coda 1196)', () => {
    const evento = (nome: string, persisted: boolean) => {
        const e = new Event(nome);
        Object.defineProperty(e, 'persisted', { value: persisted });
        return e;
    };

    test.each(['pagehide', 'pageshow'])('con i codici a video, chi lascia la pagina e torna (%s dalla memoria) non li ritrova', async (nome) => {
        await apri(NON_ATTIVI(true));
        await clic('[data-azione="avanti"]');
        await scriviIlCodice('481207');
        expect(qq('[data-codice]')).toHaveLength(8);

        // Una pagina nuova (`pageshow` senza `persisted`) non cancella niente, e nemmeno `pagehide` senza `persisted` (sotto).
        window.dispatchEvent(evento(nome, false));
        await aspetta();
        expect(qq('[data-codice]')).toHaveLength(8);

        window.dispatchEvent(evento(nome, true));
        await aspetta();

        expect(qq('[data-codice]')).toHaveLength(0);
        expect(document.body.textContent).not.toContain(CODICI[0]);
        expect(w!.emitted('update:open')?.at(-1)).toEqual([false]);
    });

    test('al telefono, copiata la chiave e passati all\'app dell\'autenticatore (`pagehide` senza `persisted`), la finestra resta com\'era', async () => {
        await apri(NON_ATTIVI(true));
        expect(q('[data-chiave]')).not.toBeNull();

        // Sul telefono `pagehide` arriva anche quando si passa a un'altra app e la pagina non entra nella memoria del browser: la chiave serve ancora.
        window.dispatchEvent(evento('pagehide', false));
        await aspetta();

        expect(q('[data-chiave]')).not.toBeNull();
        expect(w!.emitted('update:open')).toBeUndefined();
        await clic('[data-azione="avanti"]');
        await scriviIlCodice('481207');
        expect(qq('[data-codice]')).toHaveLength(8);
    });

    test('la chiave e il QR dell\'inquadra non restano a video', async () => {
        await apri(NON_ATTIVI(true));
        expect(q('[data-chiave]')).not.toBeNull();

        window.dispatchEvent(evento('pagehide', true));
        await aspetta();

        expect(q('[data-chiave]')).toBeNull();
        expect(q('img[data-campo="qr"]')).toBeNull();
    });

    test('smontata la finestra, gli ascoltatori non ci sono più', async () => {
        await apri(NON_ATTIVI(true));
        const finestra = w!;
        finestra.unmount();
        w = null;

        window.dispatchEvent(evento('pagehide', true));
        window.dispatchEvent(evento('pageshow', true));
        expect(finestra.emitted('update:open')).toBeUndefined();
    });
});
