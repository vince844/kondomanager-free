// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra «Email ferme», aperta dal compito dell'Action inbox (la bozza `beta16_email_ferme_bozza.html`, scena 1).
 *
 * - Lo standard delle finestre: ancorata in alto, il contenuto scorre dentro, il riepilogo fisso in fondo accanto a «Chiudi», «Non mandare» e «Manda le
 *   spuntate» (il principale, scuro).
 * - Aperta chiede l'elenco del condominio; le righe nei gruppi, tutte spuntate; la lettera con «Si ricontrollano cifre e termine», la riga di un altro senza casella
 *   e con chi decide, quella che non c'è più senza casella.
 * - «Manda le spuntate» manda le spuntate e, come non mandate, le altre di chi guarda; poi dice l'esito e si chiude. «Non mandare» chiede conferma nel
 *   riepilogo, poi le toglie tutte.
 * - Chi non decide niente legge «avvisa l'amministratore dello studio» e ha solo «Chiudi». Un rifiuto del server resta scritto, la finestra aperta.
 *
 * Che cosa NON copre: le regole del server (`EmailFermeTest`), i gruppi e le frasi una per una (`lib/coda/emailFerme.test.ts`).
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const axiosGet = vi.fn();
const axiosPost = vi.fn();
vi.mock('axios', () => ({ default: { get: (...a: unknown[]) => axiosGet(...a), post: (...a: unknown[]) => axiosPost(...a) } }));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Finestra = (await import('./EmailFermeDialog.vue')).default;

const riga = (r: Record<string, unknown>) => ({
    famiglia: 'gestionale', destinatari: 1, a_chi_la_vede_oggi: false, condominio: { id: 5, nome: 'Via Roma 12' }, accodata_il: '2026-11-30T09:30:00+00:00',
    ferma_dal: '2026-12-07T08:15:00+00:00', righe_registro: [], esiste: true, puo_decidere: true, si_puo_mandare: true, chi_decide: null, nota: null, ...r,
});
const ELENCO = {
    totale: 8, puo_decidere: true,
    righe: [
        riga({ chiave: 'messaggio:14', ids: [14], argomento: 'Ricevuta n. 14 — Rossi Mario', importo: 32000 }),
        riga({ chiave: 'messaggio:15', ids: [15], argomento: 'Ricevuta n. 15 — Bianchi Anna' }),
        riga({ chiave: 'messaggio:16', ids: [16], argomento: 'Ricevuta n. 16 — Verdi Luca' }),
        riga({ chiave: 'messaggio:17', ids: [17], argomento: 'Lettera — Neri Paola', nota: 'Prima di partire si ricontrollano le cifre e il termine: se le cifre sono cambiate o il termine è passato, non parte e la riga lo dice.' }),
        riga({ chiave: 'argomento:c1', ids: [20], famiglia: 'comunicazioni', argomento: 'Comunicazione «Lavori al tetto»', destinatari: 24, a_chi_la_vede_oggi: true }),
        riga({ chiave: 'argomento:d2', ids: [21, 22], famiglia: 'documenti', argomento: 'Documento «Verbale del 28/11»', destinatari: 18, puo_decidere: false,
            si_puo_mandare: false, chi_decide: 'Decide chi può pubblicare i documenti' }),
        riga({ chiave: 'argomento:c3', ids: [23], famiglia: 'comunicazioni', argomento: 'Comunicazione «Chiusura cortile» — Non c\'è più: non parte', destinatari: 0,
            esiste: false, si_puo_mandare: false }),
    ],
};

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; axiosGet.mockReset(); axiosPost.mockReset(); document.body.innerHTML = ''; });
const testo = () => (document.body.textContent ?? '').replace(/\s+/g, ' ');
const el = (id: string) => document.body.querySelector(`[data-testid="${id}"]`) as HTMLElement | null;
const monta = async (elenco: unknown = ELENCO) => {
    axiosGet.mockResolvedValue({ data: elenco });
    w = mount(Finestra, { attachTo: document.body, props: { open: true, richiesta: { condominio: 5 } } });
    await flushPromises();
};

describe('la finestra delle email ferme', () => {
    test('lo standard delle finestre: ancorata in alto, il corpo scorre, il riepilogo e i tre pulsanti fissi in fondo', async () => {
        await monta();
        expect(el('finestra-email-ferme')!.className).toContain('top-[5vh]');
        expect(el('finestra-email-ferme')!.className).toContain('overflow-hidden');
        expect(el('corpo-email-ferme')!.className).toContain('overflow-y-auto');
        const piede = el('piede-email-ferme')!;
        expect(piede.contains(el('riepilogo-email-ferme'))).toBe(true);
        expect([...piede.querySelectorAll('button')].map((b) => b.textContent?.trim())).toEqual(['Chiudi', 'Non mandare', 'Manda le spuntate']);
        expect(el('manda-le-spuntate')!.className).toContain('bg-slate-900');
    });

    test('aperta chiede l\'elenco del condominio e lo mostra a gruppi, tutte spuntate tranne quelle che non si possono mandare', async () => {
        await monta();
        expect(axiosGet).toHaveBeenCalledWith('/admin.email-ferme.index', { params: { condominio: 5 } });
        const t = testo();
        for (const parte of ['Email ferme dal 30/11', 'Non sono partite perché il programma era chiuso', 'Ricevute degli incassi · 3', 'Lettere · 1', 'Avvisi del portale · 3',
            'Ricevuta n. 14', 'Rossi Mario · dal 30/11', 'Si ricontrollano cifre e termine', 'A chi la vede oggi: 24 persone', 'Decide chi può pubblicare i documenti',
            'Non c\'è più: non parte']) expect(t, parte).toContain(parte);
        expect(document.body.querySelector('[data-testid="cifra-ferma"]')!.textContent!.trim()).toBe('€ 320,00');
        expect(document.body.querySelectorAll('[data-testid="casella-ferma"]')).toHaveLength(5);
        expect([...document.body.querySelectorAll('[data-testid="casella-ferma"]')].every((c) => c.getAttribute('aria-checked') === 'true')).toBe(true);
        expect(el('riepilogo-email-ferme')!.textContent).toContain('Partono 28 email a 28 persone. L\'altra non parte.');
    });

    test('«Manda le spuntate»: tolta la comunicazione, partono le altre; la comunicazione e quella che non c\'è più non si mandano; poi l\'esito e si chiude', async () => {
        await monta();
        const comunicazione = document.body.querySelectorAll('[data-testid="casella-ferma"]')[4] as HTMLElement;
        comunicazione.click();
        await flushPromises();
        expect(el('riepilogo-email-ferme')!.textContent).toContain('Partono 4 email a 4 persone. Le altre 25 non partono.');

        axiosPost.mockResolvedValue({ data: { mandate: 4, non_mandate: 2 } });
        el('manda-le-spuntate')!.click();
        await flushPromises();
        expect(axiosPost).toHaveBeenCalledWith('/admin.email-ferme.manda', { ids: [14, 15, 16, 17], non_mandare: [20, 23] });
        expect(w!.emitted('deciso')?.[0]).toEqual(['Email ferme: 4 email mandate, 2 non mandate.']);
        expect(w!.emitted('update:open')?.[0]).toEqual([false]);
    });

    test('«Non mandare» chiede conferma nel riepilogo, poi toglie tutte quelle di chi guarda', async () => {
        await monta();
        el('non-mandare')!.click();
        await flushPromises();
        expect(axiosPost).not.toHaveBeenCalled();
        expect(el('riepilogo-email-ferme')!.textContent).toContain('Nessuna delle 29 email partirà: premi di nuovo per confermare.');
        expect(el('non-mandare')!.textContent).toContain('Sì, non mandare');

        axiosPost.mockResolvedValue({ data: { mandate: 0, non_mandate: 6 } });
        el('non-mandare')!.click();
        await flushPromises();
        expect(axiosPost).toHaveBeenCalledWith('/admin.email-ferme.non-mandare', { ids: [14, 15, 16, 17, 20, 23] });
        expect(w!.emitted('deciso')?.[0]).toEqual(['Email ferme: 6 non mandate.']);
    });

    test('chi non decide niente: «avvisa l\'amministratore dello studio», niente caselle, solo «Chiudi»', async () => {
        await monta({ totale: 2, puo_decidere: false, righe: [ELENCO.righe[5]] });
        expect(testo()).toContain('Su queste email decide un altro: avvisa l\'amministratore dello studio.');
        expect(document.body.querySelectorAll('[data-testid="casella-ferma"]')).toHaveLength(0);
        expect(el('manda-le-spuntate')).toBeNull();
        expect(el('non-mandare')).toBeNull();
        expect(el('piede-email-ferme')!.textContent).toContain('Chiudi');
    });

    test('un rifiuto del server resta scritto e la finestra resta aperta', async () => {
        await monta();
        axiosPost.mockRejectedValue({ response: { status: 403, data: { message: 'Fra le email scelte ce ne sono che decide un altro: 1.' } } });
        el('manda-le-spuntate')!.click();
        await flushPromises();
        expect(el('errore-email-ferme')!.textContent).toContain('Fra le email scelte ce ne sono che decide un altro: 1.');
        expect(w!.emitted('update:open')).toBeUndefined();
    });

    test('senza email ferme lo dice, e «Manda le spuntate» è spento', async () => {
        await monta({ totale: 0, puo_decidere: false, righe: [] });
        expect(testo()).toContain('Nessuna email ferma.');
        expect(testo()).not.toContain('le ha già decise qualcuno');
        expect(el('manda-le-spuntate')).toBeNull();
    });

    test('a portale spento la riga dell\'avviso del portale non ha la casella e dice perché; «Manda le spuntate» la mette fra le non mandate', async () => {
        const spento = 'Il portale dei condòmini è spento: non parte.';
        await monta({ totale: 2, puo_decidere: true, righe: [ELENCO.righe[0], { ...ELENCO.righe[4], si_puo_mandare: false, non_parte: spento }] });
        expect(document.body.querySelectorAll('[data-testid="casella-ferma"]')).toHaveLength(1);
        expect(el('non-parte-ferma')!.textContent).toBe(spento);

        axiosPost.mockResolvedValue({ data: { mandate: 1, non_mandate: 1 } });
        el('manda-le-spuntate')!.click();
        await flushPromises();
        expect(axiosPost).toHaveBeenCalledWith('/admin.email-ferme.manda', { ids: [14], non_mandare: [20] });
    });

    test('«Guida» apre la guida a cassetto', async () => {
        await monta();
        el('guida-email-ferme')!.click();
        await flushPromises();
        expect(el('guida-email-ferme-cassetto')).not.toBeNull();
        expect(testo()).toContain('Come funziona');
    });
});
