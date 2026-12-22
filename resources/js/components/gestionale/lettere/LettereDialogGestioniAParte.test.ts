// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra delle lettere con una gestione che si paga a parte (1.13.0-beta.6, decisione 1611 (4)): l'anteprima dice, sopra le persone, che la gestione
 * ha nella lettera un blocco suo con il suo IBAN (o sull'IBAN scelto, senza un conto suo), e sotto il totale di ogni persona la parte a parte. Senza
 * gestioni a parte non dice niente. Le cifre sono quelle di Ugo al 20/03/2026: € 240,00 nella lettera, di cui € 60,00 del riscaldamento a parte.
 */
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const axiosGet = vi.fn();
const axiosPost = vi.fn();
vi.mock('axios', () => ({ default: { get: (...a: unknown[]) => axiosGet(...a), post: (...a: unknown[]) => axiosPost(...a) } }));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (nome: string) => nome }) }));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;

const LettereDialog = (await import('./LettereDialog.vue')).default;

const opzioni = (extra: Record<string, unknown> = {}) => ({
    tipi: [
        { tipo: 'promemoria', nome: 'Promemoria', solo_carta: false, conservato: false },
        { tipo: 'sollecito', nome: 'Sollecito', solo_carta: false, conservato: true },
        { tipo: 'diffida', nome: 'Diffida', solo_carta: true, conservato: true },
        { tipo: 'messa_in_mora', nome: 'Messa in mora', solo_carta: true, conservato: true },
    ],
    testi: { promemoria: 'Testo del promemoria', sollecito: 'Testo del sollecito, [nome]', diffida: '', messa_in_mora: '' },
    conti: [{ id: 4, nome: 'Banca', iban: 'IT60X0542811101000000123456', intestatario: 'Condominio' }],
    scelta_ricordata: { termini: { sollecito: { forma: 'giorni', giorni: 15 } }, cassa_id: 4, indirizzi: null },
    studio_compilato: true, senza_server_posta: false, puo_salvare_il_testo: true,
    ...extra,
});
const persona = (id: number, nome: string, canale = 'email') => ({
    id, nome, totale: 8000, righe: 2, credito: 0, canale, canali: ['email', 'stampa', 'zip'], indirizzi: [{ tipo: 'email', indirizzo: `${nome.toLowerCase()}@x.it` }],
    senza_email: false, solo_pec: false, senza_indirizzo_postale: false,
});
const anteprima = (extra: Record<string, unknown> = {}) => ({
    tipo: 'sollecito', alla: '2026-03-20', gestione: null, conteggi: { email: 2, stampa: 0, zip: 0 }, messaggi: 2, credito: [], senza_niente: [],
    studio_compilato: true, senza_server_posta: false, tetto_messaggi: null, tetto: 200, oltre_tetto: false,
    persone: [persona(2, 'Bice'), persona(1, 'Ugo')],
    ...extra,
});

let finestra: VueWrapper | null = null;
async function apri(props: Record<string, unknown> = {}, risposta = opzioni()) {
    axiosGet.mockResolvedValue({ data: risposta });
    finestra = mount(LettereDialog, { attachTo: document.body, props: { open: false, condominioId: 3, oggi: '2026-03-20', selezione: { tutte: true, ids: [] }, filtri: { fascia: '31_90' }, ...props } });
    await finestra.setProps({ open: true });
    await flushPromises();
}
async function conAnteprima(dati = anteprima(), props: Record<string, unknown> = {}) {
    await apri(props);
    axiosPost.mockResolvedValueOnce({ data: dati });
    (pulsante('anteprima') as HTMLButtonElement).click();
    await flushPromises();
}
const testo = () => (document.body.textContent ?? '').replace(/\s+/g, ' ');
const pulsante = (id: string) => document.body.querySelector(`[data-testid="${id}"]`) as HTMLElement | null;

beforeEach(() => { axiosGet.mockReset(); axiosPost.mockReset(); });
afterEach(() => { finestra?.unmount(); finestra = null; document.body.innerHTML = ''; vi.restoreAllMocks(); });

describe('le gestioni a parte nell\'anteprima', () => {
    test('la frase della gestione con il suo conto, e sotto il totale di Ugo la parte a parte', async () => {
        await conAnteprima(anteprima({
            gestioni_a_parte: [{ nome: 'Riscaldamento 2026', iban: 'IT12A0306909606100000012345', banca: 'BCC' }],
            persone: [{ ...persona(1, 'Ugo'), totale: 24000, righe: 4, a_parte: [{ nome: 'Riscaldamento 2026', totale: 6000 }] }],
        }));
        expect(pulsante('gestioni-a-parte')?.textContent?.trim()).toBe('«Riscaldamento 2026» si paga a parte: nella lettera le sue rate hanno un blocco loro, '
            + 'con il loro totale e l\'IBAN della gestione (BCC, IT12A0306909606100000012345).');
        expect(pulsante('a-parte')?.textContent?.trim()).toBe('di cui € 60,00 a parte (Riscaldamento 2026)');
        expect(testo()).toContain('€ 240,00');
    });

    test('senza un conto suo la frase dice l\'IBAN scelto; senza gestioni a parte nessuna frase', async () => {
        await conAnteprima(anteprima({ gestioni_a_parte: [{ nome: 'Riscaldamento 2026', iban: null, banca: null }] }));
        expect(pulsante('gestioni-a-parte')?.textContent?.trim()).toBe('«Riscaldamento 2026» si paga a parte, senza un conto suo: nella lettera le sue rate hanno '
            + 'un blocco loro, con il loro totale, da versare con un bonifico a parte sull\'IBAN scelto qui.');
        expect(pulsante('a-parte')).toBeNull();
        finestra?.unmount();
        finestra = null;
        document.body.innerHTML = '';

        await conAnteprima(anteprima());
        expect(pulsante('gestioni-a-parte')).toBeNull();
        expect(pulsante('a-parte')).toBeNull();
        expect(testo()).not.toContain('si paga a parte');
    });
});
