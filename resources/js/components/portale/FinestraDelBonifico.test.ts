// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La finestra «Ho fatto il bonifico» (`components/portale/FinestraDelBonifico.vue`, 1.13.0-beta.6, Coda 1054).
 *
 * Il caso di Mario Rossi (int. 8 e box 12, 20/01/2027): la rata 1 dell'ordinaria (€ 120,00) e la R3 del riscaldamento (€ 80,00) entro il 31/01 sono
 * spuntate di serie, la F2 dei lavori (€ 250,00, 15/02) si può aggiungere. «Hai versato» e la causale cambiano con la scelta; l'invio manda alla rotta
 * nuova le chiavi scelte e l'importo mostrato; il rifiuto del server si legge sopra i pulsanti; con 25 rate il corpo scorre e il titolo e i pulsanti
 * restano a video.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { RATA_1, RATA_F2, RATA_R3, bonificoConMolteRate, bonificoDeiLavoriAParte, bonificoDiRossi, rataDelBonifico } from '@/lib/portale/bonificoDiProva';
import type { Bonifico } from '@/types/portale';

const post = vi.hoisted(() => vi.fn());
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { post },
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };
const appunti = vi.fn(async () => undefined);
Object.defineProperty(navigator, 'clipboard', { value: { writeText: appunti }, configurable: true });

const Finestra = (await import('./FinestraDelBonifico.vue')).default;

let w: VueWrapper | null = null;
const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};
const q = (s: string) => document.body.querySelector(s) as HTMLElement | null;
const qq = (s: string) => [...document.body.querySelectorAll(s)] as HTMLElement[];
const pulito = (t: string | null | undefined) => (t ?? '').split(String.fromCharCode(160)).join(' ').replace(/\s+/g, ' ').trim();
const riga = (chiave: number) => q(`[data-rata-del-bonifico="${chiave}"]`)!;
const spuntata = (chiave: number) => (riga(chiave).querySelector('input') as HTMLInputElement).checked;
const clicca = async (chiave: number) => {
    (riga(chiave).querySelector('input') as HTMLInputElement).click();
    await aspetta();
};
const totale = () => pulito(q('[data-campo="totale"] b')!.textContent);
const invia = () => q('[data-azione="invia"]') as HTMLButtonElement;
const ultimaPost = () => post.mock.calls.at(-1) as [string, Record<string, unknown>, { onSuccess: () => void; onError: (e: Record<string, string>) => void }];

async function apri(bonifico: Bonifico | null, promemoria: number | null = null, condominio = 7) {
    w = mount(Finestra, { props: { open: true, bonifico, condominio, promemoria }, attachTo: document.body });
    await aspetta();
}

beforeEach(() => {
    post.mockReset();
    appunti.mockReset();
    appunti.mockResolvedValue(undefined);
});
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('Rossi: le rate di serie spuntate, la F2 da aggiungere', () => {
    test('le rate per giorno di scadenza, poi «Puoi aggiungere»; la 1 e la R3 spuntate, la F2 no', async () => {
        await apri(bonificoDiRossi());

        expect(qq('[data-gruppo]').map((g) => g.getAttribute('data-gruppo'))).toEqual(['giorno', 'puoi-aggiungere', 'dati']);
        expect(pulito(q('[data-gruppo="giorno"] h4')!.textContent)).toBe('portale.bonifico.entro {"giorno":"31/01/2027"}');
        expect(qq('[data-gruppo="giorno"] [data-rata-del-bonifico]').map((r) => r.getAttribute('data-rata-del-bonifico'))).toEqual(['1001', '1002']);
        expect(qq('[data-gruppo="puoi-aggiungere"] [data-rata-del-bonifico]').map((r) => r.getAttribute('data-rata-del-bonifico'))).toEqual(['1003']);
        expect([spuntata(1001), spuntata(1002), spuntata(1003)]).toEqual([true, true, false]);
        expect(pulito(riga(1001).textContent)).toContain('Rata 1 · Ordinaria 2027');
        expect(pulito(riga(1001).querySelector('[data-campo="dettaglio"]')!.textContent)).toBe('Int. 8 € 100,00 · Box 12 € 20,00');
        expect(pulito(riga(1003).querySelector('[data-campo="dettaglio"]')!.textContent)).toBe('portale.bonifico.entro_il_minuscolo {"giorno":"15/02/2027"} · Int. 8');
    });

    test('«Hai versato» € 200,00, la causale di serie, il conto con «Copia», il pulsante con la cifra', async () => {
        await apri(bonificoDiRossi());

        expect(totale()).toBe('€ 200,00');
        expect(pulito(q('[data-campo="causale"]')!.textContent)).toBe('Mario Rossi, int. 8 e 12, rate 1 e R3');
        expect(pulito(q('[data-campo="iban"]')!.textContent)).toBe('IT60 X054 2811 1010 0000 0123 456');
        expect(pulito(q('[data-campo="intestatario"]')!.textContent)).toBe('Condominio Via Roma 12');
        expect(pulito(invia().textContent)).toBe('portale.bonifico.invia {"importo":"€ 200,00"}');
        expect(invia().disabled).toBe(false);
    });

    test('con la F2 aggiunta la somma è € 450,00 e la causale «rate 1, R3 e F2»', async () => {
        await apri(bonificoDiRossi());
        await clicca(1003);

        expect(spuntata(1003)).toBe(true);
        expect(totale()).toBe('€ 450,00');
        expect(pulito(q('[data-campo="causale"]')!.textContent)).toBe('Mario Rossi, int. 8 e 12, rate 1, R3 e F2');
        expect(pulito(invia().textContent)).toContain('€ 450,00');
    });

    test('tolta la rata 1 resta la R3: € 80,00, e il box 12 esce dalla causale', async () => {
        await apri(bonificoDiRossi());
        await clicca(1001);

        expect(totale()).toBe('€ 80,00');
        expect(pulito(q('[data-campo="causale"]')!.textContent)).toBe('Mario Rossi, int. 8, rata R3');
    });

    test('senza rate scelte il pulsante è spento e dice di segnarne una; nessuna causale da copiare', async () => {
        await apri(bonificoDiRossi());
        await clicca(1001);
        await clicca(1002);

        expect(invia().disabled).toBe(true);
        expect(totale()).toBe('€ 0,00');
        expect(q('[data-campo="nessuna-scelta"]')).not.toBeNull();
        expect((q('[data-azione="copia-causale"]') as HTMLButtonElement).disabled).toBe(true);
        invia().click();
        expect(post).not.toHaveBeenCalled();
    });

    test('aperta da una rata (la F2 dalla Casa o da «Tutte le rate»): quella sola spuntata, € 250,00', async () => {
        await apri(bonificoDiRossi(), 1003);

        expect([spuntata(1001), spuntata(1002), spuntata(1003)]).toEqual([false, false, true]);
        expect(totale()).toBe('€ 250,00');
        expect(pulito(q('[data-campo="causale"]')!.textContent)).toBe('Mario Rossi, int. 8, rata F2');
    });

    test('riaperta, riparte dalla scelta di apertura', async () => {
        await apri(bonificoDiRossi());
        await clicca(1003);
        await w!.setProps({ open: false });
        await aspetta();
        await w!.setProps({ open: true });
        await aspetta();

        expect([spuntata(1001), spuntata(1002), spuntata(1003)]).toEqual([true, true, false]);
    });
});

describe('il credito, le scadute e le rate da rivedere', () => {
    test('con € 50,00 di credito sulla rata 1 la riga lo dice e la cifra è € 150,00 (€ 70,00 + € 80,00)', async () => {
        const conCredito = bonificoDiRossi({ rate: [{ ...RATA_1, dal_credito_ora: 5000, da_versare: 7000 }, RATA_R3, RATA_F2] });
        await apri(conCredito);

        expect(pulito(riga(1001).querySelector('[data-campo="dal-credito"]')!.textContent)).toBe('portale.bonifico.dal_credito_da_versare {"credito":"€ 50,00","importo":"€ 70,00"}');
        expect(pulito(riga(1001).querySelector('[data-campo="da-versare"]')!.textContent)).toBe('€ 70,00');
        expect(totale()).toBe('€ 150,00');
    });

    test('Coda 1219: con € 50,00 della rata 1 già segnalati la riga lo dice e la cifra è € 150,00', async () => {
        await apri(bonificoDiRossi({ rate: [{ ...RATA_1, gia_segnalato: 5000, da_versare: 7000 }, RATA_R3, RATA_F2] }));

        expect(pulito(riga(1001).querySelector('[data-campo="gia-segnalato"]')!.textContent)).toBe('portale.bonifico.gia_segnalati_da_versare {"segnalato":"€ 50,00","importo":"€ 70,00"}');
        expect(riga(1001).querySelector('[data-campo="dal-credito"]')).toBeNull();
        expect(totale()).toBe('€ 150,00');
    });

    test('una rata scaduta sta in un gruppo prima, con la sua data in rosso', async () => {
        const scaduta = rataDelBonifico({ chiave: 7, rata_id: 7, titolo: 'Rata 0 · Ordinaria 2026', scadenza: '2026-12-05', scaduta: true, giorni_ritardo: 46, sigla: '0' });
        await apri(bonificoDiRossi({ rate: [scaduta, RATA_1, RATA_R3, RATA_F2] }));

        expect(qq('[data-gruppo]').map((g) => g.getAttribute('data-gruppo'))).toEqual(['scadute', 'giorno', 'puoi-aggiungere', 'dati']);
        const quando = riga(7).querySelector('[data-campo="quando"]')!;
        expect(pulito(quando.textContent)).toBe('portale.posizione.da_pagare_adesso.scaduta_il#46 {"giorno":"05/12/2026"}');
        expect(quando.classList.contains('text-rose-700')).toBe(true);
    });

    test('una segnalazione rifiutata: il badge «Da rivedere» ambra e il motivo dello studio', async () => {
        const rifiutata = { ...RATA_R3, segnalazione: 'rifiutata' as const, motivo: 'Il bonifico non risulta sul conto.' };
        await apri(bonificoDiRossi({ rate: [RATA_1, rifiutata, RATA_F2] }));

        const da = riga(1002).querySelector('[data-campo="da-rivedere"]')!;
        expect(pulito(da.textContent)).toBe('portale.bonifico.da_rivedere Il bonifico non risulta sul conto.');
        expect(da.querySelector('span')!.className).toContain('rounded-md');
    });

    test('una gestione a parte: il badge «A parte», il suo conto e la sua causale', async () => {
        await apri(bonificoDeiLavoriAParte());

        expect(pulito(q('[data-campo="a-parte"]')!.textContent)).toContain('portale.bonifico.a_parte');
        expect(pulito(q('[data-campo="a-parte"]')!.textContent)).toContain('Lavori facciata 2026');
        expect(pulito(q('[data-campo="iban"]')!.textContent)).toBe('IT12 A030 6909 6061 0000 0012 345');
        expect(pulito(q('[data-campo="causale"]')!.textContent)).toBe('Mario Rossi, int. 8, rata F2');
        expect(totale()).toBe('€ 250,00');
    });

    test('senza conto la finestra lo dice, e si può segnalare lo stesso', async () => {
        await apri(bonificoDiRossi({ conto: null }));

        expect(q('[data-campo="conto-mancante"]')).not.toBeNull();
        expect(q('[data-azione="copia-iban"]')).toBeNull();
        expect(invia().disabled).toBe(false);
    });

    test('la ricevuta (Coda 1185) non si vede nella beta.6', async () => {
        await apri(bonificoDiRossi());

        expect(q('[data-gruppo="ricevuta"]')).toBeNull();
        expect(q('input[type="file"]')).toBeNull();
    });
});

describe('l\'invio', () => {
    test('manda alla rotta del bonifico il palazzo, le chiavi scelte e l\'importo mostrato, in centesimi', async () => {
        await apri(bonificoDiRossi(), null, 7);
        await clicca(1003);
        invia().click();
        await aspetta();

        expect(post).toHaveBeenCalledTimes(1);
        expect(ultimaPost()[0]).toBe('/user.posizione.bonifico');
        expect(ultimaPost()[1]).toEqual({ condominio: 7, promemoria: [1001, 1002, 1003], importo: 45000 });
    });

    test('le chiavi vanno nell\'ordine delle rate, non in quello dei clic', async () => {
        await apri(bonificoDiRossi(), 1003);
        await clicca(1001);
        invia().click();
        await aspetta();

        expect(ultimaPost()[1]).toEqual({ condominio: 7, promemoria: [1001, 1003], importo: 37000 });
    });

    test('riuscito: la finestra si chiude', async () => {
        await apri(bonificoDiRossi());
        invia().click();
        await aspetta();

        ultimaPost()[2].onSuccess();
        await aspetta();

        expect(w!.emitted('update:open')?.at(-1)).toEqual([false]);
    });

    // Con `preserveScroll: true` chi mandava da una riga in fondo, su un telefono, restava lì: la conferma è in cima alla pagina e non la vedeva.
    test('mandata, la pagina torna in cima dove c\'è la conferma; resta ferma solo se il server rifiuta', async () => {
        await apri(bonificoDiRossi());
        invia().click();
        await aspetta();

        expect(ultimaPost()[2]).toMatchObject({ preserveScroll: 'errors' });
    });

    test('mentre invia, i pulsanti e le caselle sono spenti e un secondo clic non manda un secondo bonifico', async () => {
        await apri(bonificoDiRossi());
        invia().click();
        await aspetta();

        expect(invia().disabled).toBe(true);
        expect((q('[data-azione="annulla"]') as HTMLButtonElement).disabled).toBe(true);
        expect((riga(1001).querySelector('input') as HTMLInputElement).disabled).toBe(true);
        invia().click();
        await aspetta();
        expect(post).toHaveBeenCalledTimes(1);
    });

    test('il rifiuto del server si legge sopra i pulsanti, fuori dal corpo che scorre; la finestra resta aperta', async () => {
        const rifiuto = 'Le cifre sono cambiate nel frattempo: ricarica la pagina.';
        await apri(bonificoDiRossi());
        invia().click();
        await aspetta();

        ultimaPost()[2].onError({ bonifico: rifiuto });
        await aspetta();

        const avviso = q('[data-errore="bonifico"]')!;
        expect(avviso.textContent).toBe(rifiuto);
        expect(avviso.getAttribute('role')).toBe('alert');
        expect(q('[data-corpo]')!.contains(avviso)).toBe(false);
        expect(q('[data-piede]')!.contains(avviso)).toBe(true);
        expect(w!.emitted('update:open')).toBeUndefined();
        expect(invia().disabled).toBe(false);
    });

    test('cambiando la scelta il rifiuto di prima sparisce', async () => {
        await apri(bonificoDiRossi());
        invia().click();
        await aspetta();
        ultimaPost()[2].onError({ bonifico: 'Una delle rate scelte è già segnalata o pagata: ricarica la pagina.' });
        await aspetta();
        expect(q('[data-errore="bonifico"]')).not.toBeNull();

        await clicca(1002);

        expect(q('[data-errore="bonifico"]')).toBeNull();
    });

    test('«Annulla» chiude senza mandare niente', async () => {
        await apri(bonificoDiRossi());
        (q('[data-azione="annulla"]') as HTMLButtonElement).click();
        await aspetta();

        expect(w!.emitted('update:open')?.at(-1)).toEqual([false]);
        expect(post).not.toHaveBeenCalled();
    });
});

describe('«Copia»', () => {
    test('l\'IBAN e la causale delle rate scelte, «Copiata» solo se la copia è riuscita', async () => {
        await apri(bonificoDiRossi());
        await clicca(1003);

        // I tre «Copia» con la sola icona, piccoli (decisione 1622); il nome nell'aiuto.
        for (const cosa of ['iban', 'importo', 'causale']) {
            const b = q(`[data-azione="copia-${cosa}"]`) as HTMLButtonElement;
            expect(b.textContent?.trim()).toBe('');
            expect(b.getAttribute('aria-label')).toBe('portale.bonifico.copia');
            expect(b.className).toContain('size-[26px]');
        }
        (q('[data-azione="copia-iban"]') as HTMLButtonElement).click();
        await aspetta();
        expect(appunti).toHaveBeenLastCalledWith('IT60 X054 2811 1010 0000 0123 456');
        expect(q('[data-esito="copiata"]')).not.toBeNull();

        (q('[data-azione="copia-causale"]') as HTMLButtonElement).click();
        await aspetta();
        expect(appunti).toHaveBeenLastCalledWith('Mario Rossi, int. 8 e 12, rate 1, R3 e F2');
    });

    test('se la copia non riesce lo dice, e non scrive «Copiata»', async () => {
        appunti.mockRejectedValue(new Error('negato'));
        await apri(bonificoDiRossi());

        (q('[data-azione="copia-iban"]') as HTMLButtonElement).click();
        await aspetta();

        expect(q('[data-esito="copiata"]')).toBeNull();
        // Il testo dice che cosa non è stato copiato (rilievo U7): l'IBAN, con la frase di «Come pagare».
        expect(q('[data-esito="non-copiata"]')!.textContent).toBe('portale.come_pagare.non_copiato');
    });
});

describe('molte rate: la finestra sta nello schermo', () => {
    test('con 25 rate il corpo scorre e il titolo e i pulsanti restano fuori dal corpo, sempre a video', async () => {
        await apri(bonificoConMolteRate(25));
        const finestra = q('[data-finestra="bonifico"]')!;
        const corpo = q('[data-corpo]')!;

        expect(qq('[data-rata-del-bonifico]')).toHaveLength(25);
        expect(qq('[data-corpo] [data-rata-del-bonifico]')).toHaveLength(25);
        // La finestra non cresce oltre lo schermo; il corpo è la sola parte che scorre. In `dvh`, come il corpo: sull'iPhone `vh` conta anche la barra
        // del browser che compare e scompare, e i pulsanti finivano sotto.
        for (const classe of ['max-h-[85dvh]', 'top-[8dvh]', 'overflow-hidden', 'flex', 'flex-col']) {
            expect(finestra.classList.contains(classe), classe).toBe(true);
        }
        for (const classe of ['overflow-y-auto', 'min-h-0', 'flex-1', 'max-h-[calc(100dvh-14rem)]']) {
            expect(corpo.classList.contains(classe), classe).toBe(true);
        }
        expect(corpo.contains(q('[data-azione="invia"]'))).toBe(false);
        expect(corpo.contains(q('[data-azione="annulla"]'))).toBe(false);
        expect(corpo.contains(finestra.querySelector('h2'))).toBe(false);
        expect(finestra.querySelector('h2')!.textContent).toBe('portale.bonifico.titolo');
    });

    test('spuntate tutte e 25: la somma è in centesimi interi e la causale resta di 140 lettere al massimo', async () => {
        const molte = bonificoConMolteRate(25);
        molte.rate.forEach((r, i) => (r.sigla = `ACC${i + 1}`));
        await apri(molte);
        for (const r of molte.rate.slice(1)) {
            await clicca(r.chiave as number);
        }

        expect(totale()).toBe('€ 2.500,00');
        expect(Array.from(pulito(q('[data-campo="causale"]')!.textContent)).length).toBeLessThanOrEqual(140);
        invia().click();
        await aspetta();
        expect(ultimaPost()[1].importo).toBe(250000);
        expect((ultimaPost()[1].promemoria as number[]).length).toBe(25);
    });
});

describe('senza il bonifico', () => {
    test('una finestra chiusa non scrive niente nel documento', async () => {
        w = mount(Finestra, { props: { open: false, bonifico: bonificoDiRossi(), condominio: 7 }, attachTo: document.body });
        await aspetta();

        expect(q('[data-finestra="bonifico"]')).toBeNull();
    });

    test('con un bonifico nullo si apre vuota, senza errori, e non si può inviare', async () => {
        await apri(null);

        expect(invia().disabled).toBe(true);
    });
});
