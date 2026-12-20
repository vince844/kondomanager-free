// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * «Da pagare adesso» di «La mia posizione» (tappa 14, scelta D10, decisione 1525 (2)): `resources/js/components/portale/DaPagareAdesso.vue`.
 *
 * Riceve `elenco` (`DaPagareAdesso`, tutto del server) e `credito` (il credito della persona nel palazzo). Una riga
 * `[data-da-pagare]` per rata, con `data-scaduta`: il nome della rata e l'unità, «scaduta il …, da N giorni» in rosso o «da
 * pagare entro il …», il piano, quanto resta, e «Ho fatto il bonifico» dove il server lo permette (altrimenti «Vedi il
 * dettaglio»); il bonifico in verifica ha il suo badge. Il badge in alto conta le scadute con lo scaduto; il piede ha la frase
 * del credito («lo copre» o «ne copre una parte») e «In tutto». Il clic emette `promemoria` con l'id: la finestra la apre la
 * pagina. Nessuna somma nel browser.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { posizioneDiProva } from '@/lib/portale/casiDiProva';
import type { DaPagareAdesso as Elenco } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));

const DaPagareAdesso = (await import('./DaPagareAdesso.vue')).default;

const elencoDi = (palazzo: number): Elenco => posizioneDiProva(palazzo)!.da_pagare_adesso!;
const monta = (elenco: Elenco, credito = 0) => mount(DaPagareAdesso, { props: { elenco, credito } });
const piano = (t: string) => t.split(String.fromCharCode(160)).join(' ').replace(/\s+/g, ' ').trim();

/** Cecilia, come la legge il server il 17/12/2026 (Via Roma 12, decisione 1525). */
const CECILIA: Elenco = {
    rate: [
        { id: 'rata-1', titolo: 'Rata A3', unita: 'Interno 1A', gestione: 'Addebiti individuali – Gestione ordinaria 2026-2027', scadenza: '2026-11-18', scaduta: true, giorni_ritardo: 30, residuo: 21, segnalazione: null, promemoria: null, segnalabile: false },
        { id: 'rata-2', titolo: 'Rata A4', unita: 'Scala A, interno 1C', gestione: 'Addebiti individuali – Gestione ordinaria 2026-2027', scadenza: '2026-11-18', scaduta: true, giorni_ritardo: 30, residuo: 53, segnalazione: null, promemoria: null, segnalabile: false },
        { id: 'rata-3', titolo: 'Rata A5', unita: 'Interno 1B', gestione: 'Addebiti individuali – Gestione ordinaria 2026-2027', scadenza: '2026-11-18', scaduta: true, giorni_ritardo: 30, residuo: 35, segnalazione: null, promemoria: null, segnalabile: false },
    ],
    scadute: 3,
    scaduto: 109,
    totale: 109,
    copre: 'tutto',
};

describe('DaPagareAdesso — le righe', () => {
    test('Cecilia: tre rate scadute con l\'unità, «scaduta il 18/11/2026, da 30 giorni» in rosso, il piano e quanto resta', () => {
        const w = monta(CECILIA, 35928);
        const righe = w.findAll('[data-da-pagare]');

        expect(righe.map((r) => [r.attributes('data-da-pagare'), r.attributes('data-scaduta')])).toEqual([['rata-1', 'si'], ['rata-2', 'si'], ['rata-3', 'si']]);
        expect(piano(righe[1].find('p').text())).toBe('Rata A4 · Scala A, interno 1C');
        expect(righe[1].find('[data-campo="quando"]').text()).toBe('portale.posizione.da_pagare_adesso.scaduta_il#30 {"giorno":"18/11/2026"}');
        expect(righe[1].find('[data-campo="quando"]').classes()).toContain('text-rose-700');
        expect(righe[1].text()).toContain('Addebiti individuali – Gestione ordinaria 2026-2027');
        expect(piano(righe[1].find('[data-campo="residuo"]').text())).toBe('€ 0,53');
    });

    test('Cecilia: il badge «3 scadute · € 1,09», il credito che lo copre e «In tutto € 1,09», tutto dal server', () => {
        const w = monta(CECILIA, 35928);

        expect(piano(w.find('[data-badge="scadute"]').text())).toBe('portale.posizione.da_pagare_adesso.scadute#3 {"importo":"€ 1,09"}');
        expect(w.find('[data-badge="scadute"]').classes()).toContain('rounded-md');
        expect(piano(w.find('[data-campo="credito"]').text())).toBe('portale.posizione.da_pagare_adesso.credito_copre {"importo":"€ 359,28"}');
        expect(w.find('[data-campo="credito"]').classes()).toContain('text-emerald-700');
        expect(piano(w.find('[data-campo="in-tutto"]').text())).toBe('portale.posizione.da_pagare_adesso.in_tutto € 1,09');

        // Le somme sono quelle del server, non dei residui delle righe.
        expect(piano(monta({ ...CECILIA, totale: 777, scaduto: 888 }, 35928).find('[data-campo="in-tutto"]').text())).toContain('€ 7,77');
        expect(piano(monta({ ...CECILIA, totale: 777, scaduto: 888 }, 35928).find('[data-badge="scadute"]').text())).toContain('€ 8,88');
    });

    test('il credito che copre una parte lo dice; senza credito il piede ha solo «In tutto»', () => {
        expect(piano(monta({ ...CECILIA, copre: 'parte' }, 50).find('[data-campo="credito"]').text()))
            .toBe('portale.posizione.da_pagare_adesso.credito_in_parte {"importo":"€ 0,50"}');

        const senza = monta({ ...CECILIA, copre: null }, 0);
        expect(senza.find('[data-campo="credito"]').exists()).toBe(false);
        expect(senza.find('[data-campo="in-tutto"]').exists()).toBe(true);
    });

    test('decisione 1554 (4): la frase usa il credito delle gestioni dell\'elenco, e nomina la gestione quando è una fra più', () => {
        // Anna: € 200,00 di credito sull'ordinaria per quattro rate da € 100,00, e € 500,00 sui lavori senza rate da pagare. Il palazzo ha € 700,00.
        const anna: Elenco = { ...CECILIA, scaduto: 40000, totale: 40000, copre: 'parte', credito: 20000, gestione: 'Ordinaria 2026' };
        expect(piano(monta(anna, 70000).find('[data-campo="credito"]').text()))
            .toBe('portale.posizione.da_pagare_adesso.credito_in_parte_gestione {"importo":"€ 200,00","gestione":"Ordinaria 2026"}');
        expect(piano(monta({ ...anna, copre: 'tutto' }, 70000).find('[data-campo="credito"]').text()))
            .toBe('portale.posizione.da_pagare_adesso.credito_copre_gestione {"importo":"€ 200,00","gestione":"Ordinaria 2026"}');

        // € 500,00 sull'ordinaria e € 300,00 scaduti sui lavori: nessuna frase del credito, anche se il palazzo ha un credito.
        expect(monta({ ...anna, copre: null, credito: 0, gestione: null }, 50000).find('[data-campo="credito"]').exists()).toBe(false);

        // Una gestione sola: il credito del server, la frase di prima.
        expect(piano(monta({ ...CECILIA, credito: 35928, gestione: null }, 35928).find('[data-campo="credito"]').text()))
            .toBe('portale.posizione.da_pagare_adesso.credito_copre {"importo":"€ 359,28"}');
    });

    test('la prossima rata non scaduta: «da pagare entro il …», non in rosso, e il badge senza scadute è verde', () => {
        const w = monta(elencoDi(6));
        const riga = w.find('[data-da-pagare="rata-o4"]');

        expect(riga.attributes('data-scaduta')).toBe('no');
        expect(riga.find('[data-campo="quando"]').text()).toBe('portale.posizione.da_pagare_adesso.entro_il {"giorno":"31/12/2026"}');
        expect(riga.find('[data-campo="quando"]').classes()).not.toContain('text-rose-700');
        expect(w.find('[data-badge="scadute"]').text()).toBe('portale.posizione.da_pagare_adesso.nessuna_scaduta');
        expect(w.find('[data-badge="scadute"]').classes().join(' ')).toMatch(/emerald|green/);
    });

    test('una rata scaduta senza i giorni dice solo il giorno', () => {
        const elenco = { ...CECILIA, rate: [{ ...CECILIA.rate[0], giorni_ritardo: null }] };

        expect(monta(elenco).find('[data-campo="quando"]').text()).toBe('portale.posizione.da_pagare_adesso.scaduta_il_solo {"giorno":"18/11/2026"}');
    });

    test('il palazzo delle Magnolie: tre scadute e la prossima; il bonifico in verifica ha il suo badge e niente «Ho fatto il bonifico»', () => {
        const w = monta(elencoDi(2));
        const verifica = w.find('[data-da-pagare="rata-2"]');

        expect(w.findAll('[data-da-pagare]').map((r) => r.attributes('data-scaduta'))).toEqual(['si', 'si', 'si', 'no']);
        expect(verifica.find('[data-segnalazione="in_verifica"]').text()).toBe('portale.segnalazione.in_verifica');
        expect(verifica.find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(false);
        expect(verifica.find('[data-azione="dettaglio"]').exists()).toBe(true);
        expect(piano(w.find('[data-badge="scadute"]').text())).toBe('portale.posizione.da_pagare_adesso.scadute#3 {"importo":"€ 670,00"}');
    });

    test('senza rate lo dice, senza badge e senza piede', () => {
        const w = monta(elencoDi(7));

        // Lo stesso vuoto delle schede dello studio e della Casa (decisione 1532): titolo e frase nel riquadro tratteggiato.
        expect(w.find('[data-vuoto] [data-campo="titolo"]').text()).toBe('portale.posizione.da_pagare_adesso.vuoto_titolo');
        expect(w.find('[data-vuoto] [data-campo="testo"]').text()).toBe('portale.posizione.da_pagare_adesso.vuoto_testo');
        expect(w.find('[data-vuoto] .border-dashed').exists()).toBe(true);
        expect(w.find('[data-badge="scadute"]').exists()).toBe(false);
        expect(w.find('[data-campo="piede"]').exists()).toBe(false);
    });
});

describe('DaPagareAdesso — le azioni', () => {
    test('«Ho fatto il bonifico» dove il server lo permette: nero, alto 30 px; il clic chiede la finestra di quel promemoria', async () => {
        const w = monta(elencoDi(6));
        const pulsante = w.find('[data-da-pagare="rata-o4"] [data-azione="ho-fatto-il-bonifico"]');

        expect(pulsante.attributes('type')).toBe('button');
        expect(pulsante.text()).toBe('portale.rate.segnala');
        expect(pulsante.classes()).toEqual(expect.arrayContaining(['h-7', 'bg-primary']));

        await pulsante.trigger('click');
        expect(w.emitted('promemoria')).toEqual([[990604]]);
    });

    test('una segnalazione rifiutata: «Rivedi la segnalazione», bianco', () => {
        const pulsante = monta(elencoDi(2)).find('[data-da-pagare="rata-3"] [data-azione="ho-fatto-il-bonifico"]');

        expect(pulsante.text()).toBe('portale.rate.correggi_segnalazione');
        expect(pulsante.classes()).toContain('bg-card');
        expect(pulsante.classes()).not.toContain('bg-primary');
    });

    test('decisione 1533 (5): dodici rate (il massimo del cantiere) mostrano le prime 5 e «Mostra le altre 7»; il piede resta, e «Mostra meno» richiude', async () => {
        const dodici: Elenco = {
            rate: Array.from({ length: 12 }, (_, i) => ({ ...CECILIA.rate[0], id: `rata-${i + 1}`, titolo: `Rata ${i + 1}`, unita: 'Interno 10', residuo: 5000 })),
            scadute: 12,
            scaduto: 60000,
            totale: 60000,
            copre: null,
        };
        const w = monta(dodici);

        expect(w.findAll('[data-da-pagare]').map((r) => r.attributes('data-da-pagare'))).toEqual(['rata-1', 'rata-2', 'rata-3', 'rata-4', 'rata-5']);
        const altre = w.find('[data-azione="mostra-altre-rate"]');
        expect(altre.text()).toBe('portale.posizione.da_pagare_adesso.mostra_altre#7');
        expect(altre.attributes('aria-expanded')).toBe('false');
        expect(piano(w.find('[data-campo="in-tutto"]').text())).toContain('€ 600,00');
        expect(w.find('[data-badge="scadute"]').text()).toContain('#12');

        await altre.trigger('click');
        expect(w.findAll('[data-da-pagare]')).toHaveLength(12);
        expect(w.find('[data-azione="mostra-altre-rate"]').text()).toBe('portale.posizione.da_pagare_adesso.mostra_meno');
        expect(w.find('[data-azione="mostra-altre-rate"]').attributes('aria-expanded')).toBe('true');

        await w.find('[data-azione="mostra-altre-rate"]').trigger('click');
        expect(w.findAll('[data-da-pagare]')).toHaveLength(5);
    });

    test('con cinque rate o meno nessun «Mostra le altre»', () => {
        expect(monta(CECILIA, 35928).find('[data-azione="mostra-altre-rate"]').exists()).toBe(false);
    });

    test('senza promemoria nessun pulsante', () => {
        expect(monta(CECILIA, 35928).findAll('button')).toHaveLength(0);
    });

    test('niente viola, indaco o porpora (decisione 1515)', () => {
        for (const elenco of [CECILIA, elencoDi(1), elencoDi(2), elencoDi(6), elencoDi(7)]) {
            expect(monta(elenco, 6000).html()).not.toMatch(/\b(?:[a-z0-9]+:)*(?:bg|text|border|ring)-(?:violet|indigo|purple|fuchsia)-\d/);
        }
    });
});
