// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * «Da pagare adesso» di «La mia posizione» nella forma C, «Il bollettino» (1.13.0-beta.6, decisione 1630): `components/portale/DaPagareAdesso.vue`,
 * con `ModuloDelBonifico.vue` (la matrice e i dati da copiare) e `CheCosaPaghi.vue` (una riga per rata, per interno, e il cassetto).
 *
 * Una prova per scena delle bozze (`docs/design/posizione_da_pagare_bozze/c_tutti_i_casi.html`), con i loro dati: Tobia Cecchino, € 96,25 in 5 rate
 * scadute dei suoi interni 1B e 1C, il 21/12/2026. 1 scadute; 2 in tempo; 3 molte rate (15, sei nella tabella e il resto nel cassetto); 4 il credito
 * che ne paga una parte (€ 30,00); 5 il credito che le paga tutte (€ 120,00); 6 il bonifico di € 94,95 in verifica, e tutto in verifica; 8 niente
 * da pagare; 9 le segnalazioni e il credito spenti. La scena 7, la gestione a parte, è in `GestioneAParte.test.ts`. Poi le regole di prima, che la forma
 * nuova non cambia: le righe senza pulsanti, «Da rivedere», le rate coperte, il credito di prima, i dati senza la cifra.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { posizioneDiProva } from '@/lib/portale/casiDiProva';
import {
    CONTO_DI_VIA_ROMA,
    OGGI_DI_TOBIA,
    RATA_1,
    RATA_R3,
    RATE_DI_TOBIA,
    bonificoDiTobia,
    daPagareAdessoDiRossi,
    daPagareAdessoDiTobia,
    rataDaPagareAdesso,
    rataDelBonifico,
} from '@/lib/portale/bonificoDiProva';
import type { Bonifico, ComePagare, DaPagareAdesso as Elenco, RataDelBonifico } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const DaPagareAdesso = (await import('./DaPagareAdesso.vue')).default;

const COME_PAGARE: ComePagare = { ...CONTO_DI_VIA_ROMA, causale: bonificoDiTobia().causale.testo };
const VIOLA = /\b(?:[a-z0-9]+:)*(?:bg|text|border|ring)-(?:violet|indigo|purple|fuchsia)-\d/;

const scrivi = vi.fn<(testo: string) => Promise<undefined>>(async () => undefined);
let w: VueWrapper | null = null;

interface Opzioni {
    credito?: number;
    poi?: RataDelBonifico[];
    segnalazioni?: boolean;
    creditiAParte?: { gestione: string | null; importo: number }[];
    comePagare?: ComePagare | null;
    bonifico?: Bonifico | null;
    oggi?: string | null;
    conAParte?: boolean;
    soloAParte?: boolean;
    senzaGiorno?: number;
}

function monta(elenco: Elenco, opzioni: Opzioni = {}): VueWrapper {
    w = mount(DaPagareAdesso, {
        props: { elenco, credito: 0, comePagare: COME_PAGARE, bonifico: bonificoDiTobia(), oggi: OGGI_DI_TOBIA, ...opzioni },
        attachTo: document.body,
    });

    return w;
}

const piano = (t: string | null | undefined) => (t ?? '').split(String.fromCharCode(160)).join(' ').replace(/\s+/g, ' ').trim();
const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};
const nelCassetto = () => document.body.querySelector('[data-cassetto="rate-da-pagare"]') as HTMLElement | null;
const tabella = (x: VueWrapper) => x.find('[data-riquadro="che-cosa-paghi"]');

beforeEach(() => {
    scrivi.mockReset();
    scrivi.mockResolvedValue(undefined);
    Object.defineProperty(globalThis.navigator, 'clipboard', { value: { writeText: scrivi }, configurable: true });
});
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('scena 1 · scadute: € 96,25 in 5 rate di due interni, in un bonifico solo', () => {
    test('il titolo e la frase della cifra unica, senza il badge di prima', () => {
        const x = monta(daPagareAdessoDiTobia());

        expect(x.find('h3').text()).toBe('portale.posizione.da_pagare_adesso.titolo');
        expect(x.find('h3 + p').text()).toBe('portale.bonifico.descrizione');
        expect(x.find('[data-badge="scadute"]').exists()).toBe(false);
    });

    test('la matrice: «Da versare € 96,25», «5 rate, scadute dal 05/01/2026» con il rosso solo sulla data, e chi paga con i suoi interni', () => {
        const matrice = monta(daPagareAdessoDiTobia()).find('[data-parte="matrice"]');

        expect(matrice.classes()).toEqual(expect.arrayContaining(['bg-neutral-900', 'text-white', 'dark:bg-neutral-100', 'dark:text-neutral-950']));
        expect(matrice.find('[data-campo="etichetta"]').text()).toBe('portale.bonifico.etichetta_da_versare');
        expect(matrice.find('[data-campo="cifra-importo"]').text()).toMatch(/^€\s96,25$/);
        expect(matrice.find('[data-campo="cifra-importo"]').classes()).toContain('text-[34px]');
        expect(piano(matrice.find('[data-campo="cifra-sotto"]').text())).toBe(
            'portale.bonifico.matrice_rate#5, portale.bonifico.matrice_scadute#5 {"giorno":"05/01/2026"}',
        );
        expect(matrice.find('[data-campo="scadute-dal"]').classes()).toEqual(expect.arrayContaining(['text-rose-400', 'dark:text-rose-600']));
        expect(matrice.find('[data-campo="chi"] [data-campo="nome"]').text()).toBe('Tobia Cecchino');
        expect(matrice.find('[data-campo="chi"] [data-campo="interni"]').text()).toBe('portale.bonifico.interni#2 {"interni":"1B e 1C"}');
        // Niente conto sotto la cifra: niente credito né bonifici segnalati.
        expect(matrice.find('[data-campo="conto"]').exists()).toBe(false);
    });

    test('il corpo: beneficiario, IBAN, importo e causale nell\'ordine della banca, ognuno con la sua «Copia» piccola; l\'IBAN spaziato, mai monospazio', () => {
        const x = monta(daPagareAdessoDiTobia());
        const righe = x.findAll('[data-gruppo="dati"] > div');

        expect(x.find('[data-campo="titolo-del-modulo"]').text()).toBe('portale.bonifico.modulo');
        expect(righe.map((r) => r.attributes('data-campo'))).toEqual(['beneficiario', 'iban', 'importo', 'causale']);
        expect(x.find('[data-valore="beneficiario"]').text()).toBe('Condominio via roma');
        expect(x.find('[data-valore="iban"]').text()).toBe('IT60 X054 2811 1010 0000 0123 456');
        expect(x.find('[data-valore="iban"]').classes()).toContain('tracking-[.04em]');
        expect(x.find('[data-valore="importo"]').text()).toMatch(/^€\s96,25$/);
        expect(x.find('[data-valore="causale"]').text()).toBe('Tobia Cecchino, int. 1B e 1C, rate situazione a inizio gestione, 1, A1, A2 e A5');
        expect(x.html()).not.toMatch(/font-mono|monospace/);

        for (const campo of ['beneficiario', 'iban', 'importo', 'causale']) {
            const copia = x.find(`[data-azione="copia-${campo}"]`);
            expect(copia.text()).toBe('');
            expect(copia.classes()).toContain('size-[26px]');
            // Il nome dice che cosa si copia: quattro «Copia» uguali non si distinguono con un lettore di schermo.
            expect(copia.attributes('aria-label')).toMatch(/^portale\.bonifico\.copia_il_campo \{"campo":"portale\./);
        }
    });

    test('«Copia» mette negli appunti il valore com\'è (l\'importo senza «€») e dice che cosa ha copiato; se non riesce, lo dice', async () => {
        const x = monta(daPagareAdessoDiTobia());

        await x.find('[data-azione="copia-importo"]').trigger('click');
        await flushPromises();
        expect(scrivi).toHaveBeenLastCalledWith('96,25');
        expect(x.find('[data-esito="copiata"]').text()).toBe('portale.bonifico.importo_copiato');
        expect(x.find('[data-azione="copia-importo"]').classes().join(' ')).toContain('emerald');

        await x.find('[data-azione="copia-beneficiario"]').trigger('click');
        await flushPromises();
        expect(scrivi).toHaveBeenLastCalledWith('Condominio via roma');
        expect(x.find('[data-esito="copiata"]').text()).toBe('portale.bonifico.beneficiario_copiato');

        scrivi.mockRejectedValue(new Error('negato'));
        await x.find('[data-azione="copia-causale"]').trigger('click');
        await flushPromises();
        expect(x.find('[data-esito="copiata"]').exists()).toBe(false);
        expect(x.find('[data-esito="non-copiata"]').text()).toBe('portale.bonifico.causale_non_copiata');
    });

    test('il fondo: la banca e la causale da copiare com\'è; un solo «Ho fatto il bonifico», alto 30 px, che chiede alla pagina la finestra', async () => {
        const x = monta(daPagareAdessoDiTobia());

        expect(piano(x.find('[data-campo="fondo"]').text())).toBe('portale.bonifico.conto_presso {"banca":"Intesa Sanpaolo"} · portale.come_pagare.causale_aiuto');
        const pulsanti = x.findAll('[data-azione="ho-fatto-il-bonifico"]');
        expect(pulsanti).toHaveLength(1);
        expect(pulsanti[0].text()).toBe('portale.rate.segnala');
        expect(pulsanti[0].classes()).toEqual(expect.arrayContaining(['h-[30px]', 'bg-neutral-950', 'dark:bg-white']));
        // Il pulsante sta nel bollettino, che ha ancora `data-campo="cifra"` (le prove della pagina lo cercano lì).
        expect(x.find('[data-riquadro="da-pagare-adesso"] [data-campo="cifra"] [data-azione="ho-fatto-il-bonifico"]').exists()).toBe(true);

        await pulsanti[0].trigger('click');
        expect(x.emitted('bonifico')).toEqual([[]]);
    });

    test('«Che cosa paghi»: le righe divise per interno, con il totale dell\'interno; «da 350 giorni» in rosso, la data intera nell\'aiuto', () => {
        const t = tabella(monta(daPagareAdessoDiTobia()));

        expect(t.findAll('[data-gruppo]').map((g) => g.attributes('data-gruppo'))).toEqual(['Scala A, interno 1C', 'Interno 1B']);
        expect(t.findAll('[data-campo="totale-del-gruppo"]').map((g) => piano(g.text()))).toEqual(['€ 95,90', '€ 0,35']);
        expect(piano(t.find('[data-campo="totale-del-gruppo"]').attributes('aria-label'))).toBe(
            'portale.posizione.da_pagare_adesso.totale_del_gruppo {"unita":"Scala A, interno 1C","importo":"€ 95,90"}',
        );
        expect(t.findAll('[data-da-pagare]').map((r) => r.attributes('data-da-pagare'))).toEqual(['rata-51', 'rata-52', 'rata-53', 'rata-54', 'rata-55']);

        const prima = t.find('[data-da-pagare="rata-51"]');
        expect(prima.find('[data-campo="titolo"]').text()).toBe('Situazione a inizio gestione');
        expect(prima.find('[data-campo="titolo"]').classes()).toContain('font-semibold');
        expect(prima.find('[data-campo="gestione"]').text()).toBe('Gestione ordinaria 2026-2027');
        // La gestione non c'è sul telefono: la colonna compare da 640 px.
        // Sotto i 640 px la colonna resta, larga zero, e il nome della gestione si nasconde: le righe del gruppo e «In tutto» restano allineate.
        expect(prima.find('[data-campo="gestione"]').classes()).toEqual(expect.arrayContaining(['@max-[640px]:w-0', '@max-[640px]:p-0']));
        expect(prima.find('[data-campo="gestione"] span').classes()).toEqual(expect.arrayContaining(['hidden', '@min-[640px]:inline']));
        expect(prima.find('[data-campo="quando"]').text()).toBe('portale.posizione.da_pagare_adesso.da_giorni#350');
        expect(prima.find('[data-campo="quando"]').classes()).toContain('text-rose-700');
        expect(prima.find('[data-campo="quando"]').attributes('title')).toBe('portale.posizione.da_pagare_adesso.scaduta_il#350 {"giorno":"05/01/2026"}');
        expect(prima.find('[data-campo="residuo"]').text()).toMatch(/^€\s50,00$/);
        // Una rata di una sola unità non ripete l'unità: la dice il gruppo.
        expect(prima.find('[data-campo="spaccato"]').exists()).toBe(false);

        expect(piano(t.find('[data-campo="in-tutto"]').text())).toBe('portale.posizione.da_pagare_adesso.in_tutto€ 96,25');
        expect(t.find('[data-conto]').exists()).toBe(false);
        expect(t.find('[data-azione="vedi-tutte-le-rate"]').exists()).toBe(false);
    });

    test('le righe non hanno pulsanti, e nessun «Mostra le altre» (decisione 1630 (2))', () => {
        const x = monta(daPagareAdessoDiTobia());

        expect(x.findAll('[data-da-pagare] button')).toHaveLength(0);
        expect(x.find('[data-azione="mostra-altre-rate"]').exists()).toBe(false);
    });

    test('niente viola, indaco o porpora (decisione 1515)', () => {
        expect(monta(daPagareAdessoDiTobia()).html()).not.toMatch(VIOLA);
    });
});

describe('scena 2 · in tempo: niente di scaduto, la prossima scadenza fra 15 giorni', () => {
    const rata1 = rataDelBonifico({ chiave: 6001, rata_id: 61, titolo: 'Rata 1', gestione: 'Gestione ordinaria 2027-2028', scadenza: '2027-01-05', residuo: 4495, da_versare: 4495, unita: [{ nome: 'Scala A, interno 1C', residuo: 4495 }], interni: ['1C'], sigla: '1' });
    const s1 = rataDelBonifico({ chiave: 6002, rata_id: 62, titolo: 'Rata S1', gestione: 'Spesa urgente non preventivata', scadenza: '2027-01-05', residuo: 112, da_versare: 112, unita: [{ nome: 'Scala A, interno 1C', residuo: 112 }], interni: ['1C'], sigla: 'S1' });
    const dopo = [
        rataDelBonifico({ chiave: 6003, rata_id: 63, titolo: 'Rata 2', scadenza: '2027-02-05', residuo: 4495, da_versare: 4495, nella_finestra: false, di_serie: false }),
        rataDelBonifico({ chiave: 6004, rata_id: 64, titolo: 'Rata S2', scadenza: '2027-02-05', residuo: 112, da_versare: 112, nella_finestra: false, di_serie: false }),
    ];
    const elenco = () => daPagareAdessoDiTobia({ scadute: 0, scaduto: 0, totale: 4607, cifra: 4607, entro: '2027-01-05', numero_rate: 2 }, [rata1, s1]);
    const bonifico = () => bonificoDiTobia({ entro: '2027-01-05', cifra: 4607, numero_rate: 2, rate: [rata1, s1, ...dopo], causale: { nome: 'Tobia Cecchino', interni: ['1C'], sigle_di_serie: ['1', 'S1'], testo: 'Tobia Cecchino, int. 1C, rate 1 e S1' } });

    test('la matrice: «Da versare entro il 05/01/2027», «2 rate, fra 15 giorni», niente rosso, e l\'interno solo', () => {
        const matrice = monta(elenco(), { bonifico: bonifico() }).find('[data-parte="matrice"]');

        expect(matrice.find('[data-campo="etichetta"]').text()).toBe('portale.bonifico.etichetta_entro {"giorno":"05/01/2027"}');
        expect(matrice.find('[data-campo="cifra-importo"]').text()).toMatch(/^€\s46,07$/);
        expect(piano(matrice.find('[data-campo="cifra-sotto"]').text())).toBe('portale.bonifico.matrice_rate#2, portale.bonifico.matrice_fra#15');
        expect(matrice.find('[data-campo="scadute-dal"]').exists()).toBe(false);
        expect(matrice.find('[data-campo="chi"] [data-campo="interni"]').text()).toBe('portale.bonifico.interni#1 {"interni":"1C"}');
    });

    test('senza il giorno del server la matrice dice solo quante rate', () => {
        const matrice = monta(elenco(), { bonifico: bonifico(), oggi: null }).find('[data-parte="matrice"]');

        expect(piano(matrice.find('[data-campo="cifra-sotto"]').text())).toBe('portale.bonifico.matrice_rate#2');
    });

    test('una sola unità: nessuna riga di gruppo; «entro il 05/01/2027» in grigio', () => {
        const t = tabella(monta(elenco(), { bonifico: bonifico() }));

        expect(t.find('[data-gruppo]').exists()).toBe(false);
        expect(t.find('[data-da-pagare="rata-61"] [data-campo="quando"]').text()).toBe('portale.bonifico.entro_il_minuscolo {"giorno":"05/01/2027"}');
        expect(t.find('[data-da-pagare="rata-61"] [data-campo="quando"]').classes()).toContain('text-muted-foreground');
        expect(t.find('[data-da-pagare="rata-61"]').attributes('data-scaduta')).toBe('no');
    });

    test('sotto la tabella la scadenza dopo, e «Aggiungile» apre la finestra del bonifico', async () => {
        const x = monta(elenco(), { bonifico: bonifico(), poi: dopo });

        expect(piano(x.find('[data-campo="poi"]').text())).toBe('portale.bonifico.poi_entro_piu#2 {"giorno":"05/02","importo":"€ 46,07"} portale.bonifico.poi_la_puoi_aggiungere#2');
        const aggiungi = x.find('[data-azione="aggiungi-rate"]');
        expect(aggiungi.text()).toBe('portale.bonifico.aggiungile#2');
        expect(aggiungi.classes()).toContain('h-[30px]');

        await aggiungi.trigger('click');
        expect(x.emitted('bonifico')).toEqual([[]]);
    });

    test('una rata sola dopo: la frase la nomina; con le segnalazioni spente niente «Aggiungile»', () => {
        const x = monta(elenco(), { bonifico: bonifico(), poi: [dopo[0]], segnalazioni: false });

        expect(piano(x.find('[data-campo="poi"]').text())).toBe('portale.bonifico.poi_entro {"giorno":"05/02","rata":"Rata 2","importo":"€ 44,95"}');
        expect(x.find('[data-azione="aggiungi-rate"]').exists()).toBe(false);
    });
});

describe('scena 3 · molte rate: 15 rate di tre unità, sei nella tabella e il resto nel cassetto', () => {
    const UNITA = { '1C': 'Scala A, interno 1C', '1B': 'Interno 1B', box: 'Box 3' } as const;
    const MOLTE: [string, keyof typeof UNITA, number][] = [
        ['Situazione a inizio gestione', '1C', 5000], ['Rata 1', '1C', 4495], ['Rata A1', '1C', 95], ['Rata R1', '1C', 6210], ['Rata R2', '1C', 6210],
        ['Rata A2', '1B', 1], ['Rata A5', '1B', 34], ['Situazione a inizio gestione', '1B', 2500], ['Rata 1', '1B', 3120], ['Rata R1', '1B', 4380],
        ['Rata R2', '1B', 4380], ['Rata 1', 'box', 820], ['Rata 2', 'box', 820], ['Rata 3', 'box', 820], ['Rata 4', 'box', 820],
    ];
    const rate = MOLTE.map(([titolo, unita, residuo], i) =>
        rataDelBonifico({ chiave: 7000 + i, rata_id: 70 + i, titolo, scadenza: '2026-01-05', scaduta: true, giorni_ritardo: 350, residuo, da_versare: residuo, unita: [{ nome: UNITA[unita], residuo }], interni: [unita === 'box' ? 'box 3' : unita], sigla: String(i + 1) }),
    );
    const elenco = () => daPagareAdessoDiTobia({ scadute: 15, scaduto: 39705, totale: 39705, cifra: 39705, numero_rate: 15 }, rate);
    const bonifico = () => bonificoDiTobia({ cifra: 39705, numero_rate: 15, rate, causale: { nome: 'Tobia Cecchino', interni: ['1B', '1C', 'box 3'], sigle_di_serie: [], testo: 'Tobia Cecchino, int. 1B, 1C e box 3, 15 rate scadute fino al 18/11/2026' } });

    test('la tabella ne mostra sei, divise per interno; il totale dell\'interno conta anche le rate nel cassetto', () => {
        const t = tabella(monta(elenco(), { bonifico: bonifico() }));

        expect(t.findAll('[data-da-pagare]')).toHaveLength(6);
        expect(t.findAll('[data-gruppo]').map((g) => g.attributes('data-gruppo'))).toEqual(['Scala A, interno 1C', 'Interno 1B']);
        // L'interno 1B: una rata nella tabella (€ 0,01), cinque nel cassetto; in tutto € 144,15.
        expect(t.findAll('[data-campo="totale-del-gruppo"]').map((g) => piano(g.text()))).toEqual(['€ 220,10', '€ 144,15']);
        expect(t.find('[data-azione="vedi-tutte-le-rate"]').text()).toBe('portale.posizione.da_pagare_adesso.vedi_tutte#15');
        expect(piano(t.find('[data-campo="ne-mancano"]').text())).toBe('· portale.posizione.da_pagare_adesso.ne_mancano#9 {"importo":"€ 176,94"}');
        expect(piano(t.find('[data-campo="in-tutto"]').text())).toContain('€ 397,05');
    });

    test('«Vedi tutte le 15 rate» apre il cassetto: tutte le rate per interno, i totali, «In tutto» e il pulsante del bollettino', async () => {
        const x = monta(elenco(), { bonifico: bonifico() });
        expect(nelCassetto()).toBeNull();

        await x.find('[data-azione="vedi-tutte-le-rate"]').trigger('click');
        await aspetta();

        const cassetto = nelCassetto()!;
        expect(cassetto).not.toBeNull();
        expect(cassetto.textContent).toContain('portale.posizione.da_pagare_adesso.cassetto_titolo#15');
        expect(cassetto.textContent).toContain('portale.posizione.da_pagare_adesso.cassetto_descrizione');
        expect([...cassetto.querySelectorAll('[data-gruppo-del-cassetto]')].map((g) => g.getAttribute('data-gruppo-del-cassetto'))).toEqual([
            'Scala A, interno 1C',
            'Interno 1B',
            'Box 3',
        ]);
        expect(cassetto.querySelectorAll('[data-rata-del-cassetto]')).toHaveLength(15);
        expect(piano(cassetto.querySelector('[data-gruppo-del-cassetto="Box 3"] h4')?.textContent)).toBe('Box 3€ 32,80');
        expect(piano(cassetto.querySelector('[data-campo="in-tutto-del-cassetto"]')?.textContent)).toBe('portale.posizione.da_pagare_adesso.in_tutto € 397,05');
        // La data intera, nel cassetto: c'è posto.
        expect(cassetto.textContent).toContain('portale.posizione.da_pagare_adesso.scaduta_il#350 {"giorno":"05/01/2026"}');

        const pulsante = cassetto.querySelector('[data-azione="ho-fatto-il-bonifico"]') as HTMLButtonElement;
        expect(pulsante.className).toContain('h-[30px]');
        pulsante.click();
        await aspetta();
        // Il cassetto si chiude, poi la pagina apre la finestra: mai due finestre una sopra l'altra.
        expect(nelCassetto()).toBeNull();
        expect(x.emitted('bonifico')).toEqual([[]]);
    });

    test('«Chiudi» chiude il cassetto senza aprire niente', async () => {
        const x = monta(elenco(), { bonifico: bonifico() });
        await x.find('[data-azione="vedi-tutte-le-rate"]').trigger('click');
        await aspetta();

        (nelCassetto()!.querySelector('[data-azione="chiudi-il-cassetto"]') as HTMLButtonElement).click();
        await aspetta();

        expect(nelCassetto()).toBeNull();
        expect(x.emitted('bonifico')).toBeUndefined();
    });

    test('con le segnalazioni spente il cassetto non ha il pulsante', async () => {
        const x = monta(elenco(), { bonifico: bonifico(), segnalazioni: false });
        await x.find('[data-azione="vedi-tutte-le-rate"]').trigger('click');
        await aspetta();

        expect(nelCassetto()!.querySelector('[data-azione="ho-fatto-il-bonifico"]')).toBeNull();
    });
});

describe('scena 4 · il credito ne paga una parte: € 30,00 sull\'ordinaria, si versano € 66,25', () => {
    const conIlCredito = () => {
        const rate = RATE_DI_TOBIA.map((r) => (r.rata_id === 51 ? rataDelBonifico({ ...r, dal_credito_ora: 3000, da_versare: 2000 }) : r));

        return daPagareAdessoDiTobia({ cifra: 6625, dal_credito_ora: 3000, copre: 'parte', credito: 3000 }, rate);
    };

    test('la matrice fa il conto in chiaro: le rate € 96,25, meno il credito € 30,00; l\'importo da copiare è € 66,25', () => {
        const x = monta(conIlCredito(), { bonifico: bonificoDiTobia({ cifra: 6625 }) });

        expect(x.find('[data-campo="cifra-importo"]').text()).toMatch(/^€\s66,25$/);
        expect(x.findAll('[data-parte="matrice"] [data-conto]').map((d) => d.text())).toEqual(['portale.bonifico.le_rate', 'portale.bonifico.conto_dal_credito']);
        expect(x.findAll('[data-parte="matrice"] [data-conto-importo]').map((d) => piano(d.text()))).toEqual(['€ 96,25', '− € 30,00']);
        expect(x.find('[data-valore="importo"]').text()).toMatch(/^€\s66,25$/);
    });

    test('la riga che il credito tocca lo dice in verde; sotto «In tutto» il credito e «Da versare», e la frase del credito nel piede', () => {
        const t = tabella(monta(conIlCredito()));

        expect(piano(t.find('[data-da-pagare="rata-51"] [data-campo="dal-credito-ora"]').text())).toBe(
            'portale.bonifico.dal_credito_da_versare {"credito":"€ 30,00","importo":"€ 20,00"}',
        );
        expect(t.find('[data-da-pagare="rata-51"] [data-campo="dal-credito-ora"]').classes()).toContain('text-emerald-700');
        // Quanto resta della rata, non quanto si versa: le righe sommano «In tutto», e il conto sotto toglie il credito.
        expect(t.find('[data-da-pagare="rata-51"] [data-campo="residuo"]').text()).toMatch(/^€\s50,00$/);
        expect(t.findAll('[data-conto]').map((r) => [r.attributes('data-conto'), piano(r.text())])).toEqual([
            ['dal-credito', 'portale.bonifico.conto_dal_credito− € 30,00'],
            ['da-versare', 'portale.bonifico.etichetta_da_versare€ 66,25'],
        ]);
        expect(piano(t.find('[data-campo="credito"]').text())).toBe('portale.posizione.da_pagare_adesso.credito_in_parte {"importo":"€ 30,00"}');
    });
});

describe('Coda 1219 · una parte della rata è in un bonifico segnalato che lo studio non ha ancora registrato', () => {
    const SEGNALATO = { importo: 3000, giorno: '2026-12-10', numero_rate: 1, credito: false, dal_credito: 0, rate: [] };
    const conIlSegnalato = () => {
        const rate = RATE_DI_TOBIA.map((r) => (r.rata_id === 51 ? rataDelBonifico({ ...r, gia_segnalato: 3000, da_versare: 2000 }) : r));

        return daPagareAdessoDiTobia({ cifra: 6625, in_verifica: [SEGNALATO] }, rate);
    };

    test('la matrice toglie il bonifico in verifica dalle rate: € 96,25 meno € 30,00 fa € 66,25', () => {
        const x = monta(conIlSegnalato(), { bonifico: bonificoDiTobia({ cifra: 6625 }) });

        expect(x.find('[data-campo="cifra-importo"]').text()).toMatch(/^€\s66,25$/);
        expect(x.findAll('[data-parte="matrice"] [data-conto]').map((d) => piano(d.text()))).toEqual([
            'portale.bonifico.le_rate',
            'portale.bonifico.matrice_in_verifica_del {"giorno":"10/12"}',
        ]);
        expect(x.findAll('[data-parte="matrice"] [data-conto-importo]').map((d) => piano(d.text()))).toEqual(['€ 96,25', '− € 30,00']);
    });

    test('la riga dice quanto è già segnalato e quanto resta; sotto «In tutto» la stessa cifra in verifica, e nel piede il bonifico', () => {
        const t = tabella(monta(conIlSegnalato()));

        expect(piano(t.find('[data-da-pagare="rata-51"] [data-campo="gia-segnalato"]').text())).toBe(
            'portale.bonifico.gia_segnalati_da_versare {"segnalato":"€ 30,00","importo":"€ 20,00"}',
        );
        expect(t.findAll('[data-conto]').map((r) => [r.attributes('data-conto'), piano(r.text())])).toEqual([
            ['in-verifica', 'portale.bonifico.in_verifica_badge− € 30,00'],
            ['da-versare', 'portale.bonifico.etichetta_da_versare€ 66,25'],
        ]);
    });

    test('senza rate da pagare il riquadro vuoto dice lo stesso il bonifico in verifica', () => {
        const x = monta(daPagareAdessoDiTobia({ cifra: 0, numero_rate: 0, totale: 0, in_verifica: [SEGNALATO] }, []));

        expect(piano(x.find('[data-vuoto] [data-campo="bonifico-in-verifica"]').text())).toBe('portale.bonifico.in_verifica {"importo":"€ 30,00","giorno":"10/12"}');
    });
});

describe('scena 5 · il credito le paga tutte: € 120,00 per € 96,25, nessun bonifico', () => {
    const SIGLE = RATE_DI_TOBIA.map((r) => r.sigla);
    const pagateDalCredito = () =>
        daPagareAdessoDiTobia(
            { cifra: 0, dal_credito_ora: 9625, copre: 'tutto', credito: 12000, paga_il_credito: SIGLE },
            RATE_DI_TOBIA.map((r) => rataDelBonifico({ ...r, dal_credito_ora: r.residuo, da_versare: 0 })),
        );

    test('il bollettino: «Niente bonifico», nessun dato della banca, la frase verde e «Chiedi allo studio di usare il credito»', async () => {
        const x = monta(pagateDalCredito(), { credito: 12000 });

        expect(x.find('[data-campo="titolo-del-modulo"]').text()).toBe('portale.bonifico.niente_bonifico');
        expect(x.find('[data-gruppo="dati"]').exists()).toBe(false);
        expect(x.find('[data-azione="copia-iban"]').exists()).toBe(false);
        expect(piano(x.find('[data-campo="paga-il-credito"]').text())).toBe('portale.bonifico.credito_paga#5 {"rate":"situazione a inizio gestione, 1, A1, A2 e A5"}');
        expect(x.find('[data-messaggio="positivo"]').classes().join(' ')).toContain('emerald');
        expect(piano(x.find('[data-campo="fondo"]').text())).toBe('portale.bonifico.dopo_la_richiesta {"stato":"portale.segnalazione.credito_in_verifica"}');
        expect(x.find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(false);

        const chiedi = x.find('[data-azione="chiedi-il-credito"]');
        expect(chiedi.text()).toBe('portale.bonifico.chiedi_il_credito');
        await chiedi.trigger('click');
        expect(x.emitted('bonifico')).toEqual([[]]);
    });

    test('la matrice: € 0,00, «il tuo credito paga le 5 rate», le rate meno il credito', () => {
        const matrice = monta(pagateDalCredito()).find('[data-parte="matrice"]');

        expect(matrice.find('[data-campo="cifra-importo"]').text()).toMatch(/^€\s0,00$/);
        expect(matrice.find('[data-campo="cifra-sotto"]').text()).toBe('portale.bonifico.matrice_credito_paga#5');
        expect(matrice.findAll('[data-conto-importo]').map((d) => piano(d.text()))).toEqual(['€ 96,25', '− € 96,25']);
    });

    test('ogni riga «Coperta dal tuo credito»; sotto «In tutto» il credito e «Da versare € 0,00»; la frase «ne copre una parte» non c\'è', () => {
        const t = tabella(monta(pagateDalCredito(), { credito: 12000 }));

        expect(t.findAll('[data-segnalazione="coperta"]')).toHaveLength(5);
        expect(t.find('[data-segnalazione="coperta"]').text()).toBe('portale.bonifico.coperta');
        expect(t.find('[data-campo="dal-credito-ora"]').exists()).toBe(false);
        expect(t.findAll('[data-conto]').map((r) => piano(r.text()))).toEqual(['portale.bonifico.conto_dal_credito− € 96,25', 'portale.bonifico.etichetta_da_versare€ 0,00']);
        expect(t.find('[data-campo="credito"]').exists()).toBe(false);
    });

    test('con le segnalazioni spente: la frase senza richiesta, nessun pulsante, nessun fondo', () => {
        const x = monta(pagateDalCredito(), { segnalazioni: false });

        expect(piano(x.find('[data-campo="paga-il-credito"]').text())).toBe('portale.bonifico.credito_paga_senza_richiesta#5 {"rate":"situazione a inizio gestione, 1, A1, A2 e A5"}');
        expect(x.find('[data-modulo] button').exists()).toBe(false);
        expect(x.find('[data-parte="fondo"]').exists()).toBe(false);
    });
});

describe('scena 6 · in verifica: il bonifico di € 94,95 del 20/12 per le due rate del 05/01', () => {
    const inVerifica = (r: RataDelBonifico) => rataDelBonifico({ ...r, segnalazione: 'in_verifica', segnalabile: false, di_serie: false });

    test('restano € 1,30 in 3 rate, scadute dal 18/11/2026; la matrice conta a parte il bonifico in verifica', () => {
        const rate = RATE_DI_TOBIA.map((r) => (r.rata_id <= 52 ? inVerifica(r) : r));
        const x = monta(daPagareAdessoDiTobia({ cifra: 130, numero_rate: 3, in_verifica: [{ importo: 9495, giorno: '2026-12-20', numero_rate: 2 }] }, rate));
        const matrice = x.find('[data-parte="matrice"]');

        expect(matrice.find('[data-campo="cifra-importo"]').text()).toMatch(/^€\s1,30$/);
        expect(piano(matrice.find('[data-campo="cifra-sotto"]').text())).toBe('portale.bonifico.matrice_rate#3, portale.bonifico.matrice_scadute#3 {"giorno":"18/11/2026"}');
        expect(matrice.find('[data-conto="in-verifica"]').text()).toBe('portale.bonifico.matrice_in_verifica_del {"giorno":"20/12"}');
        expect(piano(matrice.find('[data-conto-importo="in-verifica"]').text())).toBe('€ 94,95');
        expect(x.find('[data-campo="stato"]').exists()).toBe(false);
        expect(x.find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(true);

        const t = tabella(x);
        expect(t.findAll('[data-segnalazione="in_verifica"]').map((b) => b.text())).toEqual(['portale.segnalazione.in_verifica', 'portale.segnalazione.in_verifica']);
        expect(t.find('[data-segnalazione="in_verifica"]').classes().join(' ')).toContain('sky');
        // Già segnalate: niente rosso, non c'è niente da fare.
        expect(t.find('[data-da-pagare="rata-51"] [data-campo="quando"]').classes()).not.toContain('text-rose-700');
        expect(t.findAll('[data-conto]').map((r) => piano(r.text()))).toEqual(['portale.bonifico.in_verifica_badge− € 94,95', 'portale.bonifico.etichetta_da_versare€ 1,30']);
        expect(piano(t.find('[data-campo="bonifico-in-verifica"]').text())).toBe('portale.bonifico.in_verifica {"importo":"€ 94,95","giorno":"20/12"}');
    });

    test('tutto segnalato: € 0,00, il badge «In verifica», la frase nel bollettino, niente pulsante', () => {
        const x = monta(daPagareAdessoDiTobia({ cifra: 0, numero_rate: 0, in_verifica: [{ importo: 9625, giorno: '2026-12-20', numero_rate: 5 }] }, RATE_DI_TOBIA.map(inVerifica)));

        expect(x.find('[data-campo="cifra-importo"]').text()).toMatch(/^€\s0,00$/);
        expect(x.find('[data-campo="cifra-sotto"]').text()).toBe('portale.bonifico.matrice_segnalate');
        // Il badge di sempre, dritto e accanto al titolo, non un timbro storto sopra il riquadro.
        expect(x.find('[data-campo="stato"]').text()).toBe('portale.bonifico.in_verifica_badge');
        expect(x.find('[data-campo="stato"]').classes().join(' ')).not.toMatch(/rotate|absolute|emerald/);
        expect(x.find('[data-campo="titolo-del-modulo"]').text()).toBe('portale.bonifico.modulo');
        expect(x.find('[data-gruppo="dati"]').exists()).toBe(false);
        expect(x.find('[data-parte="matrice"] [data-campo="conto"]').exists()).toBe(false);
        // La frase una volta sola: nel bollettino, non anche sotto la tabella.
        const frasi = x.findAll('[data-campo="bonifico-in-verifica"]');
        expect(frasi).toHaveLength(1);
        expect(x.find('[data-modulo]').element.contains(frasi[0].element)).toBe(true);
        expect(piano(frasi[0].text())).toBe('portale.bonifico.in_verifica {"importo":"€ 96,25","giorno":"20/12"}');
        expect(x.find('[data-campo="fondo"]').text()).toBe('portale.bonifico.dopo_la_registrazione');
        expect(x.find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(false);
        expect(x.find('[data-azione="chiedi-il-credito"]').exists()).toBe(false);
    });

    test('la richiesta del credito in verifica non è un bonifico: la sua frase, e nessuna riga nel conto della matrice (rilievo V1)', () => {
        const rate = RATE_DI_TOBIA.map((r) => (r.rata_id === 51 ? rataDelBonifico({ ...inVerifica(r), richiesta_del_credito: true }) : r));
        const x = monta(daPagareAdessoDiTobia({ cifra: 4625, numero_rate: 4, in_verifica: [{ importo: 0, giorno: '2026-12-20', numero_rate: 1, credito: true, rate: ['situazione a inizio gestione'] }] }, rate));

        expect(x.find('[data-parte="matrice"] [data-conto="in-verifica"]').exists()).toBe(false);
        expect(piano(x.find('[data-campo="bonifico-in-verifica"]').text())).toBe('portale.bonifico.credito_in_verifica#1 {"rate":"situazione a inizio gestione"}');
    });
});

describe('scena 7 · con una gestione a parte', () => {
    test('il bollettino del palazzo lo dice nel titolo', () => {
        expect(monta(daPagareAdessoDiTobia(), { conAParte: true }).find('[data-campo="titolo-del-modulo"]').text()).toBe('portale.bonifico.modulo_palazzo');
    });
});

describe('scena 8 · niente da pagare: un riquadro basso con la spunta verde, e l\'IBAN in una riga', () => {
    const niente = () => daPagareAdessoDiTobia({ scadute: 0, scaduto: 0, totale: 0, cifra: 0, numero_rate: 0 }, []);

    test('niente bollettino né tabella; il titolo, la frase e la spunta verde', () => {
        const x = monta(niente());

        expect(x.find('[data-modulo]').exists()).toBe(false);
        expect(x.find('[data-riquadro="che-cosa-paghi"]').exists()).toBe(false);
        expect(x.find('[data-vuoto] [data-campo="titolo"]').text()).toBe('portale.posizione.da_pagare_adesso.vuoto_titolo');
        expect(x.find('[data-vuoto] [data-campo="testo"]').text()).toBe('portale.posizione.da_pagare_adesso.vuoto_testo');
        expect(x.find('[data-vuoto] [aria-hidden="true"]').classes().join(' ')).toContain('emerald');
        expect(x.find('[data-campo="in-tutto"]').exists()).toBe(false);
    });

    test('l\'IBAN del condominio, per un acconto, con la sua «Copia»', async () => {
        const x = monta(niente());
        const riga = x.find('[data-campo="riga-dell-iban"]');

        expect(riga.text()).toContain('portale.posizione.da_pagare_adesso.iban_se_serve');
        expect(riga.find('[data-campo="iban"]').text()).toBe('IT60 X054 2811 1010 0000 0123 456');
        expect(riga.find('[data-campo="iban"]').classes()).toContain('tracking-[.03em]');
        const copia = riga.find('[data-azione="copia-iban"]');
        expect(copia.classes()).toContain('size-[26px]');
        expect(copia.attributes('aria-label')).toBe('portale.come_pagare.copia');

        await copia.trigger('click');
        await flushPromises();
        expect(scrivi).toHaveBeenLastCalledWith('IT60 X054 2811 1010 0000 0123 456');
        expect(x.find('[data-esito="copiata"]').text()).toBe('portale.come_pagare.copiato');
    });

    test('senza il conto del palazzo niente riga dell\'IBAN', () => {
        expect(monta(niente(), { comePagare: null }).find('[data-campo="riga-dell-iban"]').exists()).toBe(false);
    });

    test('con le rate di adesso tutte a parte, la frase lo dice al posto di «Niente da pagare adesso» (rilievo U5)', () => {
        const x = monta(niente(), { soloAParte: true });

        expect(x.find('[data-campo="solo-a-parte"]').text()).toBe('portale.come_pagare.solo_a_parte');
        expect(x.find('[data-vuoto] [data-campo="titolo"]').exists()).toBe(false);
    });

    test('il credito spento: il credito si dice lo stesso', () => {
        const x = monta(niente(), { creditiAParte: [{ gestione: 'Gestione ordinaria 2026-2027', importo: 3000 }] });

        expect(x.findAll('[data-campo="credito-a-parte"]')).toHaveLength(1);
    });
});

describe('scena 9 · gli interruttori spenti: niente segnalazioni, credito a parte', () => {
    test('il bollettino resta, con tutti i dati e senza pulsante: il fondo dice che lo studio registra dall\'estratto conto', () => {
        const x = monta(daPagareAdessoDiTobia(), { segnalazioni: false, creditiAParte: [{ gestione: 'Gestione ordinaria 2026-2027', importo: 3000 }] });

        expect(x.find('[data-campo="cifra-importo"]').text()).toMatch(/^€\s96,25$/);
        expect(x.findAll('[data-gruppo="dati"] > div')).toHaveLength(4);
        expect(x.find('[data-campo="fondo"]').text()).toBe('portale.bonifico.segnalazioni_spente');
        expect(x.find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(false);
        expect(x.find('[data-azione="chiedi-il-credito"]').exists()).toBe(false);
        // Il credito non si toglie dalla cifra: si legge sotto la tabella.
        expect(x.find('[data-parte="matrice"] [data-campo="conto"]').exists()).toBe(false);
        expect(piano(tabella(x).find('[data-campo="credito-a-parte"]').text())).toBe(
            'portale.bonifico.credito_a_parte {"importo":"€ 30,00","gestione":"Gestione ordinaria 2026-2027"}',
        );
        expect(tabella(x).find('[data-campo="credito-a-parte"]').classes()).toContain('text-emerald-700');
    });

    test('una frase per gestione, e quella senza nome', () => {
        const x = monta(daPagareAdessoDiTobia(), { creditiAParte: [{ gestione: 'Gestione ordinaria 2026-2027', importo: 3000 }, { gestione: null, importo: 500 }] });

        expect(x.findAll('[data-campo="credito-a-parte"]').map((s) => piano(s.text()))).toEqual([
            'portale.bonifico.credito_a_parte {"importo":"€ 30,00","gestione":"Gestione ordinaria 2026-2027"}',
            'portale.bonifico.credito_a_parte_semplice {"importo":"€ 5,00"}',
        ]);
    });
});

describe('le regole di prima, nella forma nuova', () => {
    test('qualche rata scaduta e qualcuna no: «Da versare» senza giorno, e quante sono scadute', () => {
        const scaduta = rataDelBonifico({ ...RATA_R3, scadenza: '2026-12-05', scaduta: true, giorni_ritardo: 46 });
        const x = monta(daPagareAdessoDiRossi({ rate: [rataDaPagareAdesso(RATA_1), rataDaPagareAdesso(scaduta)], scadute: 1 }), { bonifico: null });

        expect(x.find('[data-campo="etichetta"]').text()).toBe('portale.bonifico.etichetta_da_versare');
        expect(piano(x.find('[data-campo="cifra-sotto"]').text())).toBe('portale.bonifico.matrice_rate#2, portale.bonifico.matrice_alcune_scadute#1 {"giorno":"05/12/2026"}');
        // Senza il bonifico del palazzo la matrice non sa chi paga: la riga non c'è.
        expect(x.find('[data-campo="chi"]').exists()).toBe(false);
    });

    test('una rata di più unità resta una riga sola, nel gruppo con tutte le sue unità, con lo spaccato; l\'importo non si divide', () => {
        const t = tabella(monta(daPagareAdessoDiRossi(), { bonifico: null }));

        expect(t.findAll('[data-gruppo]').map((g) => g.attributes('data-gruppo'))).toEqual(['Int. 8 e Box 12', 'Int. 8']);
        expect(piano(t.find('[data-da-pagare="rata-1"] [data-campo="spaccato"]').text())).toBe('Int. 8 € 100,00 · Box 12 € 20,00');
        expect(t.find('[data-da-pagare="rata-1"] [data-campo="residuo"]').text()).toMatch(/^€\s120,00$/);
        expect(t.find('[data-da-pagare="rata-2"] [data-campo="spaccato"]').exists()).toBe(false);
    });

    test('una rata senza unità ha il suo gruppo', () => {
        const senza = rataDaPagareAdesso(RATA_R3, { unita: null });
        const t = tabella(monta(daPagareAdessoDiRossi({ rate: [rataDaPagareAdesso(RATA_1), senza] }), { bonifico: null }));

        expect(t.findAll('[data-gruppo]').map((g) => g.attributes('data-gruppo'))).toEqual(['Int. 8 e Box 12', 'portale.posizione.da_pagare_adesso.senza_unita']);
    });

    test('una segnalazione rifiutata: il badge ambra «Da rivedere» e il motivo dello studio, senza pulsante nella riga', () => {
        const rifiutata = rataDelBonifico({ ...RATA_R3, segnalazione: 'rifiutata', motivo: 'Il bonifico non risulta sul conto.' });
        const riga = monta(daPagareAdessoDiRossi({ rate: [rataDaPagareAdesso(RATA_1), rataDaPagareAdesso(rifiutata)] })).find('[data-da-pagare="rata-2"]');

        expect(riga.find('[data-segnalazione="rifiutata"]').text()).toBe('portale.bonifico.da_rivedere');
        expect(riga.find('[data-segnalazione="rifiutata"]').classes().join(' ')).toContain('amber');
        expect(riga.find('[data-segnalazione="rifiutata"]').classes()).toContain('rounded-md');
        expect(riga.find('[data-campo="motivo"]').text()).toBe('Il bonifico non risulta sul conto.');
        expect(riga.find('button').exists()).toBe(false);
    });

    test('una rata coperta dal credito (decisione 1536): il badge verde, e fuori dalla cifra', () => {
        const coperta = rataDaPagareAdesso(rataDelBonifico({ ...RATA_R3, coperta: true, di_serie: false, segnalabile: false }), { coperta: true });
        const x = monta(daPagareAdessoDiRossi({ rate: [rataDaPagareAdesso(RATA_1), coperta], cifra: 12000, numero_rate: 1 }), { bonifico: null });

        expect(x.find('[data-da-pagare="rata-2"] [data-segnalazione="coperta"]').classes().join(' ')).toContain('emerald');
        expect(x.find('[data-campo="cifra-importo"]').text()).toMatch(/^€\s120,00$/);
        expect(tabella(x).findAll('[data-conto]').map((r) => piano(r.text()))).toEqual(['portale.bonifico.conto_dal_credito− € 80,00', 'portale.bonifico.etichetta_da_versare€ 120,00']);
    });

    test('tutte le rate coperte, che lo studio compensa da sé: «Niente bonifico», la frase del credito nel bollettino, niente pulsante', () => {
        const coperta = (r: RataDelBonifico) => rataDaPagareAdesso(rataDelBonifico({ ...r, coperta: true, di_serie: false, segnalabile: false }), { coperta: true });
        const x = monta(daPagareAdessoDiRossi({ rate: [coperta(RATA_1), coperta(RATA_R3)], cifra: 0, numero_rate: 0, copre: 'tutto' }), { credito: 30000, bonifico: null });

        expect(x.find('[data-campo="titolo-del-modulo"]').text()).toBe('portale.bonifico.niente_bonifico');
        expect(x.find('[data-gruppo="dati"]').exists()).toBe(false);
        expect(piano(x.find('[data-modulo] [data-campo="credito"]').text())).toBe('portale.posizione.da_pagare_adesso.credito_copre {"importo":"€ 300,00"}');
        expect(tabella(x).find('[data-campo="credito"]').exists()).toBe(false);
        expect(x.find('[data-modulo] button').exists()).toBe(false);
    });

    test('il credito di prima (1537 (2)) e quello tolto adesso, ognuno con la sua riga', () => {
        const rata = rataDelBonifico({ chiave: 31, rata_id: 31, residuo: 6600, dal_credito: 1700, dal_credito_ora: 1000, da_versare: 5600 });
        const riga = monta(daPagareAdessoDiRossi({ rate: [rataDaPagareAdesso(rata)], cifra: 5600, numero_rate: 1, dal_credito_ora: 1000, totale: 6600 })).find('[data-da-pagare="rata-31"]');

        expect(piano(riga.find('[data-campo="dal-credito"]').text())).toBe('portale.rate.dal_credito {"importo":"€ 17,00"}');
        expect(riga.find('[data-campo="dal-credito-ora"]').exists()).toBe(true);
    });

    test('decisione 1554 (4): la frase usa il credito delle gestioni dell\'elenco, e nomina la gestione quando è una fra più', () => {
        const anna = daPagareAdessoDiRossi({ copre: 'parte', credito: 20000, gestione: 'Ordinaria 2026' });

        expect(piano(monta(anna, { credito: 70000 }).find('[data-campo="credito"]').text())).toBe(
            'portale.posizione.da_pagare_adesso.credito_in_parte_gestione {"importo":"€ 200,00","gestione":"Ordinaria 2026"}',
        );
        w?.unmount();
        expect(monta({ ...anna, copre: null, credito: 0, gestione: null }, { credito: 50000 }).find('[data-campo="credito"]').exists()).toBe(false);
    });

    test('i dati di prima, senza la cifra: niente bollettino, la tabella con «In tutto» del server, e l\'IBAN in una riga', () => {
        // Cecilia, come la leggeva il server il 17/12/2026: tre rate scadute di tre unità, il credito che le copre.
        const riga = (id: string, titolo: string, unita: string, residuo: number) => ({
            id, titolo, unita, gestione: 'Addebiti individuali – Gestione ordinaria 2026-2027', scadenza: '2026-11-18', scaduta: true, giorni_ritardo: 30, residuo,
            segnalazione: null, promemoria: null, segnalabile: false,
        });
        const cecilia: Elenco = {
            rate: [riga('rata-1', 'Rata A3', 'Interno 1A', 21), riga('rata-2', 'Rata A4', 'Scala A, interno 1C', 53), riga('rata-3', 'Rata A5', 'Interno 1B', 35)],
            scadute: 3,
            scaduto: 109,
            // Le somme sono quelle del server, non dei residui delle righe.
            totale: 777,
            copre: 'tutto',
        };
        const x = monta(cecilia, { credito: 35928, bonifico: null });

        expect(x.find('[data-modulo]').exists()).toBe(false);
        expect(x.find('h3 + p').text()).toBe('portale.posizione.da_pagare_adesso.descrizione');
        expect(tabella(x).findAll('[data-gruppo]')).toHaveLength(3);
        expect(piano(tabella(x).find('[data-campo="in-tutto"]').text())).toBe('portale.posizione.da_pagare_adesso.in_tutto€ 7,77');
        expect(tabella(x).find('[data-conto]').exists()).toBe(false);
        expect(piano(x.find('[data-campo="credito"]').text())).toBe('portale.posizione.da_pagare_adesso.credito_copre {"importo":"€ 359,28"}');
        expect(x.find('[data-campo="riga-dell-iban"]').exists()).toBe(true);
        expect(x.findAll('[data-da-pagare] button')).toHaveLength(0);
        expect(x.find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(false);
    });

    test('niente viola, indaco o porpora, in nessuna scena (decisione 1515)', () => {
        const elenchi = [
            daPagareAdessoDiTobia(),
            daPagareAdessoDiTobia({ cifra: 0, numero_rate: 0, in_verifica: [{ importo: 9625, giorno: '2026-12-20', numero_rate: 5 }] }),
            daPagareAdessoDiTobia({ scadute: 0, scaduto: 0, totale: 0, cifra: 0, numero_rate: 0 }, []),
            posizioneDiProva(2)!.da_pagare_adesso!,
        ];
        for (const elenco of elenchi) {
            expect(monta(elenco).html()).not.toMatch(VIOLA);
            w?.unmount();
            w = null;
        }
    });
});

describe('le rate che dal portale non si segnalano', () => {
    const senzaPromemoria = (r: RataDelBonifico) => rataDelBonifico({ ...r, chiave: null, di_serie: false });

    test('una sola (la rata 1, € 44,95): fuori dalla cifra, e la pagina lo dice', () => {
        const x = monta(daPagareAdessoDiTobia({ cifra: 5130, numero_rate: 4 }, RATE_DI_TOBIA.map((r) => (r.rata_id === 52 ? senzaPromemoria(r) : r))));

        expect(piano(x.find('[data-campo="cifra-importo"]').text())).toBe('€ 51,30');
        expect(x.findAll('[data-riquadro="che-cosa-paghi"] [data-conto]').map((r) => piano(r.text()))).toEqual([
            'portale.bonifico.non_si_segnala− € 44,95',
            'portale.bonifico.etichetta_da_versare€ 51,30',
        ]);
        expect(piano(x.find('[data-campo="fuori-dalla-cifra"]').text())).toBe('portale.bonifico.fuori_dalla_cifra#1 {"rata":"Rata 1","importo":"€ 44,95"}');
        expect(x.find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(true);
    });

    test('tutte: la cifra è la loro, € 96,25, e il bollettino dice di chiedere allo studio; niente pulsante, mai € 0,00', () => {
        const x = monta(daPagareAdessoDiTobia({ cifra: 0, numero_rate: 0 }, RATE_DI_TOBIA.map(senzaPromemoria)));

        expect(piano(x.find('[data-campo="cifra-importo"]').text())).toBe('€ 96,25');
        expect(x.find('[data-campo="scadute-dal"]').exists()).toBe(true);
        expect(x.find('[data-campo="non-si-segnala"]').text()).toBe('portale.bonifico.solo_fuori#5');
        expect(x.find('[data-gruppo="dati"]').exists()).toBe(false);
        expect(x.find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(false);
        expect(x.find('[data-riquadro="che-cosa-paghi"] [data-conto]').exists()).toBe(false);
    });

    test('tutte, con € 60,00 di credito: la cifra è € 36,25, e la matrice e la tabella fanno il conto', () => {
        const rate = RATE_DI_TOBIA.map((r) => {
            const fuori = senzaPromemoria(r);

            return r.rata_id === 51 ? { ...fuori, dal_credito_ora: 5000, da_versare: 0 } : r.rata_id === 52 ? { ...fuori, dal_credito_ora: 1000, da_versare: 3495 } : fuori;
        });
        const x = monta(daPagareAdessoDiTobia({ cifra: 0, numero_rate: 0 }, rate));

        expect(piano(x.find('[data-campo="cifra-importo"]').text())).toBe('€ 36,25');
        expect(x.findAll('[data-parte="matrice"] [data-conto-importo]').map((d) => piano(d.text()))).toEqual(['€ 96,25', '− € 60,00']);
        expect(x.find('[data-campo="non-si-segnala"]').text()).toBe('portale.bonifico.solo_fuori#4');
        expect(x.findAll('[data-riquadro="che-cosa-paghi"] [data-conto]').map((r) => piano(r.text()))).toEqual([
            'portale.bonifico.conto_dal_credito− € 60,00',
            'portale.bonifico.etichetta_da_versare€ 36,25',
        ]);
        expect(x.findAll('[data-segnalazione="coperta"]')).toHaveLength(1);
    });

    test('il credito paga le altre: il bollettino non dice «Non devi versare niente», e la rata che resta è lì e non anche nel piede', () => {
        const rate = RATE_DI_TOBIA.map((r) => (r.rata_id === 52 ? senzaPromemoria(r) : rataDelBonifico({ ...r, dal_credito_ora: r.residuo, da_versare: 0 })));
        const x = monta(daPagareAdessoDiTobia({ cifra: 0, numero_rate: 4, dal_credito_ora: 5130, paga_il_credito: ['A1', 'A2'] }, rate));

        expect(piano(x.find('[data-campo="paga-il-credito"]').text())).toBe('portale.bonifico.credito_paga_e_fuori#2 {"rate":"A1 e A2"}');
        expect(piano(x.find('[data-campo="non-si-segnala"]').text())).toBe('portale.bonifico.fuori_dalla_cifra#1 {"rata":"Rata 1","importo":"€ 44,95"}');
        expect(x.find('[data-campo="fuori-dalla-cifra"]').exists()).toBe(false);
        expect(x.find('[data-azione="chiedi-il-credito"]').exists()).toBe(true);
    });
});

describe('l\'IBAN e ciò che resta, nel riquadro vuoto', () => {
    const vuoto = () => daPagareAdessoDiTobia({ cifra: 0, numero_rate: 0, totale: 0 }, []);

    test('con le sole rate a parte l\'IBAN del palazzo non c\'è: subito sotto «si pagano sul conto della loro gestione» sarebbe quello sbagliato', () => {
        const x = monta(vuoto(), { soloAParte: true, conAParte: true });

        expect(x.find('[data-campo="solo-a-parte"]').exists()).toBe(true);
        expect(x.find('[data-campo="riga-dell-iban"]').exists()).toBe(false);
        expect(x.text()).not.toContain('IT60');
    });

    test('niente da pagare adesso, ma restano € 424,86 senza un giorno di scadenza: il riquadro lo dice', () => {
        const x = monta(vuoto(), { senzaGiorno: 42486 });

        expect(piano(x.find('[data-campo="senza-giorno"]').text())).toBe('portale.posizione.da_pagare_adesso.vuoto_senza_giorno {"importo":"€ 424,86"}');
        expect(x.find('[data-campo="riga-dell-iban"]').exists()).toBe(true);
        expect(monta(vuoto()).find('[data-campo="senza-giorno"]').exists()).toBe(false);
    });
});

describe('«Poi, entro il …» senza il pulsante', () => {
    const f2 = rataDelBonifico({ chiave: 5099, rata_id: 99, titolo: 'Rata F2', scadenza: '2027-02-15', residuo: 25000, da_versare: 25000, di_serie: false });

    test('con le segnalazioni spente dice il giorno e la cifra, non «La puoi aggiungere»', () => {
        const x = monta(daPagareAdessoDiTobia(), { poi: [f2], segnalazioni: false });

        expect(piano(x.find('[data-campo="poi"]').text())).toBe('portale.bonifico.poi_entro {"giorno":"15/02","rata":"Rata F2","importo":"€ 250,00"}');
        expect(x.find('[data-azione="aggiungi-rate"]').exists()).toBe(false);
    });
});
