// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Una cosa da fare come riga del biglietto (decisione 1658; prima era una card, compiti 1 e 9): `resources/js/components/portale/casa/RigaDaFare.vue`.
 *
 * Riceve `cosa` (una `CosaDaFare`) e `accantoAlBonifico`; emette `promemoria` con l'id del promemoria quando si preme un'azione che apre la finestra
 * della rata (la finestra è una sola, nella pagina).
 * - Radice `[data-da-fare="<id>"]` con `data-tipo`; sul telefono i pulsanti sotto il testo, da `sm:` accanto, e a capo se non ci stanno.
 * - L'icona in un quadrato di 34 px con le classi di `classiDelTonoDelDaFare(tonoDellaCosa(cosa))`.
 * - `[data-campo="titolo"]`, `[data-campo="importo"]` (con `ImportoEuro`, solo se `importo` non è nullo), accanto al titolo `[data-campo="stato"]` (il
 *   `Badge` di `statoDellaCosa`, solo se c'è), sotto `[data-campo="palazzo"]` (solo se c'è) e `[data-campo="testo"]`.
 * - Con `spaccato` (Coda 1232) il titolo è «Da versare» e sopra il testo c'è `[data-campo="spaccato"]`.
 * - Le azioni sono di `AzioniDaFare.vue`: tutte `[data-azione-da-fare]` con `trans(etichetta)`, la principale per ultima; una con `href` è un
 *   collegamento, una con `promemoria` è un `button`. La principale è nera; accanto alla parte scura sono tutte bianche.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { router } from '@inertiajs/core';
import { casaDelCaso } from '@/lib/portale/casiDiProva';
import type { CosaDaFare } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { name: 'Link', props: ['href', 'prefetch'], template: '<a :href="href"><slot /></a>' },
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const RigaDaFare = (await import('./RigaDaFare.vue')).default;
const { classiDelBadge, classiDelTonoDelDaFare, statoDellaCosa, tonoDelDaFare, tonoDellaCosa } = await import('@/lib/portale/casa');

const cosaDi = (caso: string, id: string): CosaDaFare => casaDelCaso(caso).da_fare.find((c) => c.id === id)!;
const monta = (cosa: CosaDaFare) => mount(RigaDaFare, { props: { cosa } as never });
const testo = (w: { text: () => string }) => w.text().split(String.fromCharCode(160)).join(' ');
const NERO = /^bg-(primary|slate-900|black|foreground)$/;

describe('RigaDaFare — la riga', () => {
    test('la rata di Mario: titolo, importo e testo, senza il palazzo', () => {
        const w = monta(cosaDi('con_assemblea', 'rata-990604'));
        const radice = w.find('[data-da-fare="rata-990604"]');

        expect(radice.attributes('data-tipo')).toBe('rata');
        expect(w.find('[data-campo="titolo"]').text()).toContain('Rata di dicembre');
        expect(testo(w.find('[data-campo="importo"]'))).toContain('€ 312,00');
        // Dal compito 9 la scadenza sta nel badge in cima, e il testo non la ripete (decisione 724).
        expect(w.find('[data-campo="testo"]').text()).toBe('Paghi con un bonifico, poi lo segnali qui.');
        expect(w.find('[data-campo="palazzo"]').exists()).toBe(false);
    });

    test('una cosa che non è una rata non ha l\'importo', () => {
        const w = monta(cosaDi('con_assemblea', 'delega-990801'));

        expect(w.find('[data-da-fare="delega-990801"]').attributes('data-tipo')).toBe('delega');
        expect(w.find('[data-campo="importo"]').exists()).toBe(false);
        expect(w.text()).not.toContain('€');
    });

    test('con più palazzi la riga dice di quale palazzo si parla', () => {
        const w = monta(cosaDi('due_palazzi', 'rata-990204'));

        expect(w.find('[data-campo="palazzo"]').text()).toBe('Condominio delle Magnolie');
    });

    test.each([
        ['con_assemblea', 'rata-990604', 'rata'],
        ['con_assemblea', 'delega-990801', 'delega'],
        ['con_assemblea', 'conferma-991001', 'conferma'],
        ['scaduto', 'verbale-990803', 'verbale'],
    ] as const)('l\'icona quadrata di 34 pixel ha il colore del tipo (%s, %s)', (caso, id, tipo) => {
        const w = monta(cosaDi(caso, id));
        const classi = classiDelTonoDelDaFare(tonoDelDaFare(tipo)).split(/\s+/).filter(Boolean);
        // Dal compito 9 il badge in cima ha gli stessi colori: l'icona è l'elemento con il disegno.
        const icona = w.findAll('*').find((e) => classi.every((c) => e.classes().includes(c)) && e.find('svg').exists());

        expect(icona, `nessun elemento con le classi del tono di ${tipo}`).toBeTruthy();
        expect((icona!.classes().includes('h-[34px]') && icona!.classes().includes('w-[34px]')) || icona!.classes().includes('size-[34px]')).toBe(true);
        expect(icona!.find('svg').exists()).toBe(true);
    });
});

describe('RigaDaFare — il bonifico con una parte già scaduta (Coda 1232)', () => {
    const verdi: CosaDaFare = {
        id: 'bonifico-2-palazzo', tipo: 'rata', palazzo: 'Condominio delle Magnolie', titolo: 'Da versare entro il 15/12', testo: 'Rate 2 e 3, in un bonifico solo.',
        importo: 46000, spaccato: { scaduto: 23000, resto: 23000, entro: '2026-12-15' }, stato: 'scaduta', giorno: '2026-11-15', azioni: [], bonifico: 'palazzo',
    };

    test('«Da versare, € 460,00» e sotto quanto è scaduto e quanto no, come nella parte scura', () => {
        const w = monta(verdi);

        expect(w.find('[data-campo="titolo"]').text()).toBe('portale.casa.da_fare.da_versare');
        expect(testo(w.find('[data-campo="spaccato"]'))).toBe('portale.casa.da_fare.spaccato {"scaduto":"€ 230,00","resto":"€ 230,00","giorno":"15/12"}');
        expect(w.find('[data-campo="testo"]').text()).toBe('Rate 2 e 3, in un bonifico solo.');
    });

    test('senza lo spaccato resta il titolo del server, e nessuna riga in più', () => {
        const w = monta({ ...verdi, spaccato: null });

        expect(w.find('[data-campo="titolo"]').text()).toBe('Da versare entro il 15/12');
        expect(w.find('[data-campo="spaccato"]').exists()).toBe(false);
    });
});

describe('RigaDaFare — le azioni', () => {
    test('con il loro nome: «Come pagare» porta a «La mia posizione», «Ho fatto il bonifico» è un pulsante', () => {
        const w = monta(cosaDi('con_assemblea', 'rata-990604'));
        const azioni = w.findAll('[data-azione-da-fare]');

        expect(azioni.map((a) => a.text())).toEqual(['portale.casa.azioni.come_pagare', 'portale.rate.segnala']);
        expect(azioni[0].element.tagName).toBe('A');
        expect(azioni[0].attributes('href')).toBe('/user/posizione?condominio=6');
        expect(azioni[1].element.tagName).toBe('BUTTON');
        expect(azioni[1].attributes('type')).toBe('button');
    });

    test('la principale è nera, le altre no', () => {
        const w = monta(cosaDi('con_assemblea', 'delega-990801'));
        const [apri, delega] = w.findAll('[data-azione-da-fare]');

        expect(delega.text()).toBe('portale.casa.azioni.dai_la_delega');
        expect(delega.classes().some((c) => NERO.test(c))).toBe(true);
        expect(apri.classes().some((c) => NERO.test(c))).toBe(false);
        expect(apri.attributes('href')).toBe('/user/assemblee/990801');
        expect(delega.attributes('href')).toBe('/user/assemblee/990801?delega=1');
    });

    test('«Ho fatto il bonifico» chiede alla pagina di aprire la finestra della rata, con il suo promemoria, e non fa altro', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => undefined as never);
        const post = vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
        const w = monta(cosaDi('con_assemblea', 'rata-990604'));

        await w.findAll('[data-azione-da-fare]')[1].trigger('click');

        expect(w.emitted('promemoria')).toEqual([[990604]]);
        expect(get).not.toHaveBeenCalled();
        expect(post).not.toHaveBeenCalled();
        get.mockRestore();
        post.mockRestore();
    });

    test('un\'azione che porta a una pagina non apre la finestra', async () => {
        const w = monta(cosaDi('con_assemblea', 'conferma-991001'));
        const [leggi] = w.findAll('[data-azione-da-fare]');

        await leggi.trigger('click');

        expect(leggi.attributes('href')).toBe('/user/comunicazioni/991001');
        expect(leggi.text()).toBe('portale.casa.azioni.leggi_e_conferma');
        expect(w.emitted('promemoria')).toBeUndefined();
    });

    test('la principale va per ultima, a destra al computer, anche se nei dati viene prima; al telefono il contenitore la porta in cima (giro di correzioni 1, la bozza, scene 1 e 2)', () => {
        const w = monta(cosaDi('scaduto', 'rata-990203'));
        const azioni = w.findAll('[data-azione-da-fare]');

        // Dal compito 9 il bonifico da rivedere dice «Segnala di nuovo» (decisione 724).
        expect(azioni.map((a) => a.text())).toEqual(['portale.casa.azioni.come_pagare', 'portale.rate.segnala_di_nuovo']);
        expect(azioni[0].element.parentElement!.classList.contains('flex-col-reverse')).toBe(true);
        expect(azioni[0].element.parentElement!.classList.contains('sm:flex-row')).toBe(true);
    });
});

describe('RigaDaFare — il palazzo, il badge e i colori', () => {
    test('con più palazzi: il badge accanto al titolo, il palazzo sotto, davanti alla frase', () => {
        const cosa = cosaDi('due_palazzi', 'rata-990200');
        const w = monta(cosa);
        const badge = w.find('[data-campo="stato"]');

        expect(badge.text()).toBe(statoDellaCosa(cosa)!.testo);
        expect(classiDelBadge('critico').split(/\s+/).every((c) => badge.classes().includes(c))).toBe(true);
        expect(badge.classes()).toContain('rounded-md');
        expect(w.find('h3').element.nextElementSibling).toBe(badge.element);
        expect(w.find('p').text()).toBe(`Condominio delle Magnolie · ${cosa.testo}`);
    });

    test('accanto alla parte scura nessun pulsante è nero: il nero è del bonifico', () => {
        const w = mount(RigaDaFare, { props: { cosa: cosaDi('con_assemblea', 'delega-990801'), accantoAlBonifico: true } as never });
        const azioni = w.findAll('[data-azione-da-fare]');

        expect(azioni.map((a) => a.text())).toEqual(['portale.casa.azioni.apri_assemblea', 'portale.casa.azioni.dai_la_delega']);
        expect(azioni.some((a) => a.classes().some((c) => NERO.test(c)))).toBe(false);
    });

    test('il bonifico da rivedere: il badge arancio e «Segnala di nuovo» nero', () => {
        const w = monta(cosaDi('due_palazzi', 'rata-990203'));

        expect(w.find('[data-campo="stato"]').text()).toBe('portale.casa.stato.da_rivedere');
        expect(classiDelBadge('avviso').split(/\s+/).every((c) => w.find('[data-campo="stato"]').classes().includes(c))).toBe(true);
        const nera = w.findAll('[data-azione-da-fare]').find((a) => a.classes().some((c) => NERO.test(c)))!;
        expect(nera.text()).toBe('portale.rate.segnala_di_nuovo');
    });

    test('con un palazzo solo: niente palazzo; un verbale nuovo non ha nemmeno il badge', () => {
        const w = monta(cosaDi('con_assemblea', 'delega-990801'));
        expect(w.find('[data-campo="palazzo"]').exists()).toBe(false);
        expect(w.find('[data-campo="stato"]').text()).toBe('portale.casa.stato.entro {"giorno":"15/12"}');

        const verbale = monta({ ...cosaDi('scaduto', 'verbale-990803'), palazzo: null });
        expect(verbale.find('[data-campo="stato"]').exists()).toBe(false);
        expect(verbale.find('p').text()).toBe(cosaDi('scaduto', 'verbale-990803').testo);
    });

    test('l\'icona prende il colore dello stato: rosa per la rata scaduta, ambra per quella da pagare', () => {
        for (const [caso, id] of [['due_palazzi', 'rata-990200'], ['due_palazzi', 'rata-990104'], ['scaduto', 'verbale-990803']] as const) {
            const cosa = cosaDi(caso, id);
            const classi = classiDelTonoDelDaFare(tonoDellaCosa(cosa)).split(/\s+/).filter(Boolean);
            const quadrato = monta(cosa).findAll('*').find((e) => classi.every((c) => e.classes().includes(c)) && e.find('svg').exists());
            expect(quadrato, id).toBeTruthy();
        }
        expect(tonoDellaCosa(cosaDi('scaduto', 'verbale-990803'))).toBe(tonoDelDaFare('verbale'));
    });
});
