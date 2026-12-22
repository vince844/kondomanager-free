// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Il cassetto del punto della linea del tempo (decisione 1533 (5), seconda bozza): `components/portale/casa/CassettoDelGiorno.vue` e le sue
 * regole in `lib/portale/cassettoDelGiorno.ts`. I casi sono quelli veri di Cecilia in Via roma, letti il 18/12:
 * - il 05/01: la rata 1 dell'ordinaria pagata il 28/06 e la S1 della straordinaria non ancora richiesta, con € 6,62 versati; il punto è grigio;
 * - il 18/11: tre addebiti individuali, uno per unità, scaduti da 30 giorni, coperti dal credito.
 * - Il cassetto: «Rate in scadenza», le frecce al giorno prima e dopo (spente agli estremi), la chiusura; il giorno per esteso, quante rate; il
 *   totale, la barra del versato e la riga delle cifre; una riga per rata col segno della linea, il nome (con l'unità se è una sola), l'importo,
 *   il piano e lo stato nel suo colore; una nota; da Casa il pulsante verso «La mia posizione».
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import type { RataNelGrafico } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    getActiveLanguage: () => 'it',
    isLoaded: () => true,
}));
vi.mock('@inertiajs/vue3', () => ({
    Link: { name: 'Link', props: ['href'], template: '<a :href="href" data-link><slot /></a>' },
}));
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Cassetto = (await import('./CassettoDelGiorno.vue')).default;
const regole = await import('@/lib/portale/cassettoDelGiorno');
const { classiDelPuntoDellaRata } = await import('@/lib/portale/casa');
const { classiDelTono } = await import('@/lib/portale/posizione');

const GENNAIO: RataNelGrafico = {
    etichetta: '05/01', importo: 16203, stato: 'non_emessa', versato: 15999, pagata_il: null, passata: true, giorno: '2026-01-05',
    parti: [
        { id: 'rata-391', titolo: 'Rata 1', unita: null, piano: 'Gestione ordinaria 2026-2027', importo: 15337, versato: 15337, residuo: 0, stato: 'pagata', pagata_il: '2026-06-28', giorni_ritardo: null },
        { id: 'rata-875', titolo: 'Rata S1', unita: null, piano: 'Piano rate spesa urgente non preventivata · straordinaria', importo: 866, versato: 662, residuo: 204, stato: 'non_emessa', pagata_il: null, giorni_ritardo: null },
    ],
};
const SENZA_PARTI: RataNelGrafico = { etichetta: '05/02', importo: 22761, stato: 'non_emessa', versato: 13595, pagata_il: null, passata: true };
const NOVEMBRE: RataNelGrafico = {
    etichetta: '18/11', importo: 109, stato: 'scaduta', versato: 0, pagata_il: null, passata: true, giorno: '2026-11-18',
    parti: [
        { id: 'rata-1761', titolo: 'Rata A3', unita: 'Interno 1A', piano: 'Addebiti individuali – Gestione ordinaria 2026-2027', importo: 21, versato: 0, residuo: 21, stato: 'scaduta', pagata_il: null, giorni_ritardo: 30 },
        { id: 'rata-1762', titolo: 'Rata A4', unita: 'Scala A, interno 1C', piano: 'Addebiti individuali – Gestione ordinaria 2026-2027', importo: 53, versato: 0, residuo: 53, stato: 'scaduta', pagata_il: null, giorni_ritardo: 30 },
        { id: 'rata-1763', titolo: 'Rata A5', unita: 'Interno 1B', piano: 'Addebiti individuali – Gestione ordinaria 2026-2027', importo: 35, versato: 0, residuo: 35, stato: 'scaduta', pagata_il: null, giorni_ritardo: 30 },
    ],
};
const PUNTI = [GENNAIO, SENZA_PARTI, NOVEMBRE];

let w: VueWrapper | null = null;
const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};
const cassetto = () => document.body.querySelector('[data-cassetto="giorno"]') as HTMLElement | null;
const campo = (nome: string) => cassetto()!.querySelector(`[data-campo="${nome}"]`) as HTMLElement | null;
const apri = async (indice: number | null, altre: Record<string, unknown> = {}) => {
    w = mount(Cassetto, { props: { punti: PUNTI, indice, credito: 35928, scaduto: 109, ...altre } as never, attachTo: document.body });
    await aspetta();
};

afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('le regole del cassetto', () => {
    test('il giorno per esteso con la maiuscola, senza fuso', () => {
        expect(regole.giornoPerEsteso('2026-01-05', 'it')).toBe('Lunedì 5 gennaio 2026');
        expect(regole.giornoPerEsteso('2026-11-18', 'it')).toBe('Mercoledì 18 novembre 2026');
        expect(regole.giornoPerEsteso('nonundata', 'it')).toBe('nonundata');
    });

    test('il punto si apre solo con le sue rate; le frecce saltano i punti senza', () => {
        expect(regole.haLeParti(GENNAIO)).toBe(true);
        expect(regole.haLeParti(SENZA_PARTI)).toBe(false);
        expect(regole.puntoVicino(PUNTI, 0, 1)).toBe(2);
        expect(regole.puntoVicino(PUNTI, 2, -1)).toBe(0);
        expect(regole.puntoVicino(PUNTI, 0, -1)).toBeNull();
        expect(regole.puntoVicino(PUNTI, 2, 1)).toBeNull();
    });

    test('il versato in percentuale intera e il resto dalle rate del server', () => {
        expect(regole.percentoVersato(GENNAIO)).toBe(99);
        expect(regole.percentoVersato(NOVEMBRE)).toBe(0);
        expect(regole.residuoDelPunto(GENNAIO)).toBe(204);
        expect(regole.residuoDelPunto(NOVEMBRE)).toBe(109);
    });

    test('decisione 1611 (3), il 30/11 di Anna (prova a video del 21/12): la rata T1 del tetto, che si paga a parte, non è nel resto del giorno', async () => {
        const trenta: RataNelGrafico = {
            etichetta: '30/11', importo: 12000, stato: 'scaduta', versato: 0, pagata_il: null, passata: true, giorno: '2026-11-30', a_parte: false,
            parti: [
                { id: 'rata-1', titolo: 'Rata 1', unita: 'Interno 2', piano: 'Ordinaria 2026', importo: 12000, versato: 0, residuo: 12000, stato: 'scaduta', pagata_il: null, giorni_ritardo: 21, a_parte: false },
                { id: 'rata-2', titolo: 'Rata T1', unita: 'Interno 2', piano: 'Rate del tetto', importo: 8000, versato: 0, residuo: 8000, stato: 'scaduta', pagata_il: null, giorni_ritardo: 21, a_parte: true },
            ],
        };
        // Prima diceva «€ 0,00 versati · € 200,00 da pagare» sotto il totale di € 120,00.
        expect(regole.residuoDelPunto(trenta)).toBe(12000);
        // Il giorno con la sola rata del tetto ha il suo punto, e la conta.
        expect(regole.residuoDelPunto({ ...trenta, importo: 8000, a_parte: true, parti: [trenta.parti![1]] })).toBe(8000);

        w = mount(Cassetto, { props: { punti: [trenta], indice: 0, credito: 0, scaduto: 20000 } as never, attachTo: document.body });
        await aspetta();

        expect(campo('cifre')!.textContent).toMatch(/"residuo":"€\s120,00"/);
        const righe = [...cassetto()!.querySelectorAll('[data-elenco="parti"] li')] as HTMLElement[];
        expect(righe[0].querySelector('[data-campo="a-parte"]')).toBeNull();
        expect(righe[1].querySelector('[data-campo="a-parte"]')!.textContent).toContain('portale.casa.cassetto.a_parte');
    });

    test('una rata non ancora richiesta, in un giorno con qualcosa da pagare, è nel cassetto ma fuori dal totale (decisione 1672)', async () => {
        const cecilia: RataNelGrafico = {
            etichetta: '05/01', importo: 6000, stato: 'da_pagare', versato: 0, pagata_il: null, passata: false, giorno: '2027-01-05', a_parte: false,
            parti: [
                { id: 'rata-3', titolo: 'Rata 3', unita: null, piano: 'Ordinaria 2026', importo: 12000, versato: 0, residuo: 12000, stato: 'non_emessa', pagata_il: null, giorni_ritardo: null, a_parte: false },
                { id: 'rata-p2', titolo: 'Rata P2', unita: null, piano: 'Pulizie 2026', importo: 6000, versato: 0, residuo: 6000, stato: 'da_pagare', pagata_il: null, giorni_ritardo: null, a_parte: false },
            ],
        };
        expect(regole.residuoDelPunto(cecilia)).toBe(6000);
        expect(regole.fuoriDalTotale(cecilia, cecilia.parti![0])).toBe('non_richiesta');
        expect(regole.fuoriDalTotale(cecilia, cecilia.parti![1])).toBeNull();
        // Il giorno grigio conta tutto: niente è fuori dal totale.
        expect(regole.fuoriDalTotale(GENNAIO, GENNAIO.parti![1])).toBeNull();

        w = mount(Cassetto, { props: { punti: [cecilia], indice: 0 }, attachTo: document.body });
        await aspetta();
        const righe = [...document.querySelectorAll('[data-cassetto="giorno"] [data-parte]')] as HTMLElement[];
        expect(righe[0].querySelector('[data-campo="stato"]')!.textContent).toContain('portale.casa.linea.stati.non_emessa · portale.casa.cassetto.fuori_dal_totale');
        expect(righe[1].querySelector('[data-campo="fuori"]')).toBeNull();
    });

    test('la nota: il segno della rata più grave (1555 (2)), poi il credito che copre lo scaduto, poi le non richieste', () => {
        expect(regole.notaDelGiorno(GENNAIO, 35928, 109)).toEqual({ tipo: 'segno', rata: 'Rata S1' });
        expect(regole.notaDelGiorno(NOVEMBRE, 35928, 109)).toEqual({ tipo: 'credito' });
        expect(regole.notaDelGiorno(NOVEMBRE, 100, 109)).toBeNull();
        const soloS2 = { ...GENNAIO, parti: [GENNAIO.parti![1]] };
        expect(regole.notaDelGiorno(soloS2, 0, 0)).toEqual({ tipo: 'non_emesse' });
    });

    test('decisione 1555 (2): il 05/05 di Anna il punto è rosso per la rata 5 scaduta, non grigio per la S1, e la nota nomina la rata 5', () => {
        const maggio: RataNelGrafico = {
            etichetta: '05/05', importo: 20000, stato: 'scaduta', versato: 9000, pagata_il: null, passata: true, giorno: '2026-05-05',
            parti: [
                { id: 'rata-21', titolo: 'Rata S1', unita: null, piano: 'Lavori facciata', importo: 10000, versato: 0, residuo: 10000, stato: 'non_emessa', pagata_il: null, giorni_ritardo: null },
                { id: 'rata-5', titolo: 'Rata 5', unita: null, piano: 'Ordinaria 2026', importo: 10000, versato: 9000, residuo: 1000, stato: 'scaduta', pagata_il: null, giorni_ritardo: 226 },
            ],
        };

        expect(regole.notaDelGiorno(maggio, 0, 1000)).toEqual({ tipo: 'segno', rata: 'Rata 5' });
    });

    test('decisione 1554 (4): la nota del credito solo se ogni gestione copre il suo scaduto, come dice il credito netto del server', () => {
        // Cecilia: una gestione sola, € 359,28 di credito e € 1,09 scaduti; il netto è € 358,19, il credito meno lo scaduto.
        expect(regole.notaDelGiorno(NOVEMBRE, 35928, 109, 35819)).toEqual({ tipo: 'credito' });
        // Il credito è di un'altra gestione: il netto resta € 359,28, lo scaduto di € 1,09 non è coperto.
        expect(regole.notaDelGiorno(NOVEMBRE, 35928, 109, 35928)).toBeNull();
        expect(regole.copreLoScaduto(35928, 109, 35928)).toBe(false);
        expect(regole.copreLoScaduto(35928, 109, 35819)).toBe(true);
        // Senza il netto, il confronto di prima.
        expect(regole.copreLoScaduto(35928, 109)).toBe(true);
        expect(regole.copreLoScaduto(100, 109)).toBe(false);
    });

    test('la riga dello stato: pagata il giorno, scaduta da quanto, i versati di una non richiesta, versati e resto di una pagata in parte', () => {
        const [r1, s1] = GENNAIO.parti!;
        expect(regole.pezziDelloStato(r1)).toEqual([{ chiave: 'pagata_il', giorno: '2026-06-28' }]);
        expect(regole.pezziDelloStato(s1)).toEqual([{ chiave: 'stato', stato: 'non_emessa' }, { chiave: 'versati', importo: 662 }]);
        expect(regole.pezziDelloStato(NOVEMBRE.parti![0])).toEqual([{ chiave: 'scaduta_da', giorni: 30 }]);
        expect(regole.pezziDelloStato({ ...s1, stato: 'parziale', importo: 10000, versato: 4000, residuo: 6000 })).toEqual([
            { chiave: 'stato', stato: 'parziale' },
            { chiave: 'versati', importo: 4000 },
            { chiave: 'da_pagare', importo: 6000 },
        ]);
    });
});

describe('CassettoDelGiorno', () => {
    test('chiuso non c\'è, e nemmeno su un punto senza rate', async () => {
        await apri(null);
        expect(cassetto()).toBeNull();
        await w!.setProps({ indice: 1 } as never);
        await aspetta();
        expect(cassetto()).toBeNull();
    });

    test('il 05/01: il giorno per esteso, due rate, il totale con la barra al 99 % e le cifre', async () => {
        await apri(0);
        const c = cassetto()!;

        expect(c.textContent).toContain('portale.casa.cassetto.sopra');
        expect(campo('giorno')!.textContent!.trim()).toBe('Lunedì 5 gennaio 2026');
        expect(campo('quante')!.textContent!.trim()).toBe('portale.casa.cassetto.quante#2');
        expect(campo('totale')!.textContent!.replace(/\s/g, ' ')).toContain('162,03');
        expect(campo('percento')!.textContent!.trim()).toBe('portale.casa.cassetto.percento {"percento":"99"}');
        expect((c.querySelector('[data-barra]') as HTMLElement).style.width).toBe('99%');
        expect(campo('cifre')!.textContent).toContain('portale.casa.linea.saldo_parziale');
        expect(campo('cifre')!.textContent!.replace(/\s/g, ' ')).toContain('2,04');
    });

    test('una riga per rata, col segno della linea, il nome, l\'importo, il piano e lo stato nel suo colore', async () => {
        await apri(0);
        const righe = [...cassetto()!.querySelectorAll('[data-parte]')] as HTMLElement[];

        expect(righe.map((r) => r.dataset.parte)).toEqual(['rata-391', 'rata-875']);
        const [r1, s1] = righe;
        expect(r1.querySelector('[data-segno]')!.className).toContain(classiDelPuntoDellaRata('pagata').split(' ')[0]);
        expect(r1.querySelector('[data-segno] svg')).not.toBeNull();
        expect(r1.querySelector('[data-campo="titolo"]')!.textContent!.trim()).toBe('Rata 1');
        expect(r1.querySelector('[data-campo="importo"]')!.textContent!.replace(/\s/g, ' ')).toContain('153,37');
        expect(r1.querySelector('[data-campo="piano"]')!.textContent).toBe('Gestione ordinaria 2026-2027');
        expect(r1.querySelector('[data-campo="stato"]')!.textContent!.trim()).toBe('portale.casa.linea.pagata_il {"giorno":"28/06/2026"}');
        expect(r1.querySelector('[data-campo="stato"]')!.className).toContain(classiDelTono('positivo').split(' ')[0]);
        expect(s1.querySelector('[data-segno]')!.className).toContain('border-dashed');
        expect(s1.querySelector('[data-campo="stato"]')!.textContent!.trim()).toMatch(/^portale\.casa\.linea\.stati\.non_emessa · portale\.casa\.cassetto\.versati \{"importo":"€\s6,62"\}$/);
        expect(campo('nota')!.textContent!.trim()).toBe('portale.casa.cassetto.nota_segno {"rata":"Rata S1"}');
    });

    test('il 18/11: l\'unità accanto al nome, scaduta da 30 giorni in rosso, la nota del credito; senza barra piena e senza percento', async () => {
        await apri(2);
        const righe = [...cassetto()!.querySelectorAll('[data-parte]')] as HTMLElement[];

        expect(righe.map((r) => r.querySelector('[data-campo="titolo"]')!.textContent!.replace(/\s+/g, ' ').trim())).toEqual([
            'Rata A3 · Interno 1A', 'Rata A4 · Scala A, interno 1C', 'Rata A5 · Interno 1B',
        ]);
        expect(righe[0].querySelector('[data-campo="stato"]')!.textContent!.trim()).toBe('portale.casa.cassetto.scaduta_da#30');
        expect(righe[0].querySelector('[data-campo="stato"]')!.className).toContain(classiDelTono('critico').split(' ')[0]);
        expect(campo('percento')).toBeNull();
        expect((cassetto()!.querySelector('[data-barra]') as HTMLElement).style.width).toBe('0%');
        expect(campo('nota')!.textContent).toContain('portale.casa.cassetto.nota_credito');
    });

    test('il 18/11 con il credito su un\'altra gestione (1554 (4)): niente nota del credito', async () => {
        await apri(2, { creditoNetto: 35928 });

        expect(campo('nota')).toBeNull();
    });

    test('le frecce passano al giorno apribile prima o dopo, spente agli estremi; la chiusura lo dice alla linea', async () => {
        await apri(0);
        const prima = cassetto()!.querySelector('[data-azione="giorno-prima"]') as HTMLButtonElement;
        const dopo = cassetto()!.querySelector('[data-azione="giorno-dopo"]') as HTMLButtonElement;

        expect(prima.disabled).toBe(true);
        expect(dopo.disabled).toBe(false);
        dopo.click();
        await aspetta();
        expect(w!.emitted('update:indice')!.at(-1)).toEqual([2]);
        (cassetto()!.querySelector('[data-azione="chiudi"]') as HTMLElement).click();
        await aspetta();
        expect(w!.emitted('update:indice')!.at(-1)).toEqual([null]);
    });

    test('«Apri in La mia posizione» solo da Casa, con l\'indirizzo dato', async () => {
        await apri(0);
        expect(cassetto()!.querySelector('[data-azione="apri-posizione"]')).toBeNull();
        w!.unmount();
        document.body.innerHTML = '';

        await apri(0, { posizioneHref: '/user/posizione?condominio=16' });
        const link = cassetto()!.querySelector('[data-azione="apri-posizione"]') as HTMLAnchorElement;
        expect(link.getAttribute('href')).toBe('/user/posizione?condominio=16');
        expect(link.textContent).toContain('portale.casa.cassetto.apri_posizione');
    });
});
