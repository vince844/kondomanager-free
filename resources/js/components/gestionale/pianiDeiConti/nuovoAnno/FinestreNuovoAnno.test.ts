// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le due finestre del nuovo anno (1.13.0-beta.3, tappa 7, Coda 962): «Riprendi dalle spese» e «Prepara il piano della differenza».
 * Fonte dell'atteso: i conti a mano di `Beta3_113RiprendiDalleSpeseTest` (+2 %: Pulizie € 1.336,20, Luce resta € 1.200,00; totale € 4.330,00 → € 4.545,60 con le altre voci).
 * Cosa resta scoperto: la richiesta al server (la prova `Beta3_113…Test`), il tema scuro.
 */
import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';

const post = vi.fn();
vi.mock('@inertiajs/vue3', () => ({ router: { post: (...a: unknown[]) => post(...a) } }));

const Passa = { template: '<div><slot /></div>' };
const stubs = { Dialog: Passa, DialogContent: Passa, DialogHeader: Passa, DialogTitle: Passa, DialogDescription: Passa };

const FinestraRiprendi = (await import('./FinestraRiprendiDalleSpese.vue')).default;
const FinestraDifferenza = (await import('./FinestraPianoDellaDifferenza.vue')).default;

const voce = (o: Record<string, unknown>) => ({ capitolo: null, fissa: false, lucchetto: true, ...o });
const dati = {
    anno_prima: '2025', anno: '2026', non_emesse: 9, totale_attuale: 433000, href: '/riprendi',
    piani: [{ nome: 'Rate ordinarie 2026', emesse: 3, totale: 12 }],
    voci: [
        voce({ id: 1, nome: 'Pulizie', preventivo_prima: 123000, spese_prima: 131000, attuale: 123000, minimo: 123000 }),
        voce({ id: 2, nome: 'Luce', preventivo_prima: 120000, spese_prima: 115000, attuale: 120000, minimo: 120000 }),
        voce({ id: 3, nome: 'Assicurazione', preventivo_prima: 90000, spese_prima: 90000, attuale: 90000, minimo: 90000 }),
        voce({ id: 4, nome: 'Ascensorino', capitolo: 'Manutenzione', preventivo_prima: 60000, spese_prima: 62000, attuale: 60000, minimo: 60000 }),
        voce({ id: 5, nome: 'Cancello', capitolo: 'Manutenzione', preventivo_prima: 40000, spese_prima: 45000, attuale: 40000, minimo: 40000 }),
    ],
};

beforeEach(() => post.mockClear());

describe('Riprendi dalle spese', () => {
    test('+2 %: le cifre e il piede del conto; la voce sotto il minimo resta al minimo con la nota', async () => {
        const w = mount(FinestraRiprendi, { props: { open: true, dati }, global: { stubs } });
        await w.get('[data-testid="percentuale"]').setValue('2');
        await nextTick();

        expect((w.get('[data-testid="cifra-1"]').element as HTMLInputElement).value).toBe('1336,20');
        expect((w.get('[data-testid="cifra-2"]').element as HTMLInputElement).value).toBe('1200,00');
        expect(w.get('[data-testid="nota-al-minimo"]').text()).toBe('resta € 1.200,00, quanto chiedono le rate');
        expect(w.get('[data-testid="riepilogo-riprendi"]').text()).toBe('Preventivo 2026: € 4.330,00 → € 4.545,60');
        expect(w.get('[data-testid="voci-con-rate-emesse"]').text()).toContain('Le voci con le rate già emesse.');
    });

    test('«Salva il preventivo» manda le sole voci cambiate, in centesimi, con la nota', async () => {
        const w = mount(FinestraRiprendi, { props: { open: true, dati }, global: { stubs } });
        await w.get('[data-testid="percentuale"]').setValue('2');
        await w.get('[data-testid="nota"]').setValue('Aumento ISTAT');
        await w.get('[data-azione="salva-riprendi"]').trigger('click');

        const [href, corpo] = post.mock.calls[0] as [string, { importi: Record<number, number>; nota: string }];
        expect(href).toBe('/riprendi');
        expect(corpo.importi).toEqual({ 1: 133620, 3: 91800, 4: 63240, 5: 45900 });
        expect(corpo.nota).toBe('Aumento ISTAT');
    });

    test('controprova: con lo 0 % la proposta sono le spese (Pulizie € 1.310,00); una cifra sotto il minimo spegne il pulsante', async () => {
        const w = mount(FinestraRiprendi, { props: { open: true, dati }, global: { stubs } });
        expect((w.get('[data-testid="cifra-1"]').element as HTMLInputElement).value).toBe('1310,00');
        expect((w.get('[data-azione="salva-riprendi"]').element as HTMLButtonElement).disabled).toBe(false);

        await w.get('[data-testid="cifra-2"]').setValue('1000');
        await w.get('[data-testid="cifra-1"]').setValue('1300');
        expect((w.get('[data-azione="salva-riprendi"]').element as HTMLButtonElement).disabled).toBe(true);
    });
});

describe('Prepara il piano della differenza', () => {
    const differenza = {
        nome: 'Differenza del preventivo 2026', anno: '2026', piano: { id: 9, nome: 'Rate ordinarie 2026' }, totale: 21560, da_mese: 'aprile',
        voci: [{ id: 1, nome: 'Pulizie', capitolo: null, differenza: 10620, preventivo: 133620, chiesto: 123000 }],
        rate: { numero: 9, dal: '2026-04-01', al: '2026-12-01' }, ultima_diversa: false, errore: null, impronta: 'cifre-della-finestra',
        persone: [{ nome: 'Rossi', differenza: 8624, per_rata: 958, di_oggi: 10000, da: 10958 }],
    };

    test('il piede dice il totale e le rate; «Crea il piano» manda il nome e ciò che la finestra ha mostrato (decisione 1365)', async () => {
        const w = mount(FinestraDifferenza, { props: { open: true, dati: differenza, href: '/differenza' }, global: { stubs } });

        expect(w.get('[data-testid="riepilogo-differenza"]').text()).toBe('€ 215,60 in 9 rate. Il piano nasce da approvare, come gli altri.');
        expect((w.get('[data-testid="nome-del-piano"]').element as HTMLInputElement).value).toBe('Differenza del preventivo 2026');
        await w.get('[data-azione="crea-il-piano"]').trigger('click');

        expect(post.mock.calls[0][0]).toBe('/differenza');
        expect(post.mock.calls[0][1]).toEqual({ nome: 'Differenza del preventivo 2026', impronta: 'cifre-della-finestra', piano_id: 9 });
    });

    test('decisione 1365: dopo il rifiuto la pagina si ricarica senza la lettura, e la finestra tiene le cifre mostrate con la frase del server', async () => {
        const w = mount(FinestraDifferenza, { props: { open: true, dati: differenza, href: '/differenza' }, global: { stubs } });
        await w.get('[data-azione="crea-il-piano"]').trigger('click');
        const frase = 'La differenza ora riguarda il piano «Rate B 2026»: chiudi la finestra e riaprila per vedere le cifre di adesso.';
        const opzioni = post.mock.calls[0][2] as { onError: (e: Record<string, string>) => void; onFinish: () => void };
        opzioni.onError({ impronta: frase });
        opzioni.onFinish();
        // La lettura della finestra è una prop chiesta solo all'apertura: la pagina ricaricata non ce l'ha più.
        await w.setProps({ dati: null });

        expect(w.get('[data-testid="errore-differenza"]').text()).toBe(frase);
        expect(w.get('[data-testid="totale-differenza"]').text()).toBe('€ 215,60');
        expect(w.get('[data-testid="rate-della-differenza"]').text()).toContain('«Rate ordinarie 2026»');
        expect((w.get('[data-testid="nome-del-piano"]').element as HTMLInputElement).value).toBe('Differenza del preventivo 2026');
    });

    test('controprova: un errore del server spegne il pulsante', () => {
        const w = mount(FinestraDifferenza, { props: { open: true, dati: { ...differenza, errore: 'Il motore si è fermato.' }, href: '/differenza' }, global: { stubs } });

        expect((w.get('[data-azione="crea-il-piano"]').element as HTMLButtonElement).disabled).toBe(true);
    });
});
