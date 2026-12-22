// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * «La mia posizione» con le due scelte dello studio (1.13.0-beta.6, decisioni 1614 e 1615) e i rilievi U2 e U5 della tappa 5.
 *
 * - **U2:** aperta la finestra da `?bonifico=palazzo`, l'indirizzo perde `bonifico` e la pagina `apri_bonifico`: tornando sulla pagina (il tasto
 *   «indietro», F5) la finestra non si riapre da sola.
 * - **U5:** con le sole gestioni a parte da pagare, «Come pagare» prende la riga intera e dice che le rate si pagano sul conto della loro gestione.
 * - **Le segnalazioni spente** arrivano a «Da pagare adesso», alle schede a parte e alla finestra; **il credito spento** al piede di «Da pagare adesso»
 *   (il credito a parte) e alla riga sotto il credito («Come usarlo lo decide lo studio.»).
 */

import { afterEach, beforeEach, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { paginaDelCaso } from '@/lib/portale/casiDiProva';
import { bonificoDeiLavoriAParte, bonificoDiRossi, conIBonifici, daPagareAdessoDiRossi } from '@/lib/portale/bonificoDiProva';
import type { PaginaPosizione } from '@/types/portale';

const replace = vi.hoisted(() => vi.fn());
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', props: ['title'], template: '<div />' },
    Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, name: 'Anna', email: 'a@example.it', roles: ['utente'], permissions: [] } } }, url: '/user/posizione' }),
    router: { replace, get: vi.fn(), post: vi.fn(), reload: vi.fn() },
}));
vi.mock('@/layouts/PortaleLayout.vue', () => ({ default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div><slot /></div>' } }));
vi.mock('@/components/portale/GuidaDellaPosizione.vue', () => ({ default: { name: 'GuidaDellaPosizione', props: ['open', 'piuPalazzi'], template: '<div />' } }));
vi.mock('@/components/eventi/EventDetailsDialog.vue', () => ({ default: { name: 'EventDetailsDialog', props: ['isOpen', 'evento'], template: '<div />' } }));
vi.mock('@/components/portale/FinestraDelBonifico.vue', () => ({
    default: { name: 'FinestraDelBonifico', props: ['open', 'bonifico', 'condominio', 'promemoria', 'segnalazioni'], emits: ['update:open'], template: '<div />' },
}));
vi.mock('vue-chartjs', async () => {
    const { defineComponent, h } = await import('vue');
    const finto = defineComponent({ props: ['data', 'options'], setup: () => () => h('canvas') });
    return { Bar: finto, Line: finto };
});
const rotta = (nome?: string) => (nome === undefined ? { has: () => true, current: () => false } : `/${nome}`);
(globalThis as Record<string, unknown>).route = rotta;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Posizione = (await import('./Posizione.vue')).default;
let w: VueWrapper | null = null;
const monta = (props: PaginaPosizione) => {
    w = mount(Posizione, { props: props as never, global: { mocks: { route: rotta } } });

    return w;
};
const aperte = (pagina: VueWrapper) => pagina.findAllComponents({ name: 'FinestraDelBonifico' }).filter((f) => f.props('open') === true);
const pulito = (t: string) => t.replace(/\s+/g, ' ').trim();

beforeEach(() => {
    replace.mockReset();
    window.history.replaceState(null, '', '/user/posizione?condominio=6');
});
afterEach(() => {
    w?.unmount();
    w = null;
});

const conIlPalazzo = (campi: Record<string, unknown> = {}) => conIBonifici(paginaDelCaso('con_assemblea'), [bonificoDiRossi()], campi as never);

test('U2: aperta da `?bonifico=palazzo`, la finestra si apre una volta e l\'indirizzo perde `bonifico`, con `apri_bonifico` a null nelle props', () => {
    window.history.replaceState(null, '', '/user/posizione?condominio=6&bonifico=palazzo#rate');

    const pagina = monta(conIlPalazzo({ apri_bonifico: { chiave: 'palazzo', promemoria: null } }));

    expect(aperte(pagina)).toHaveLength(1);
    expect(replace).toHaveBeenCalledTimes(1);
    const richiesta = replace.mock.calls[0][0] as { url: string; preserveState: boolean; props: (p: Record<string, unknown>) => Record<string, unknown> };
    expect(richiesta.url).toBe('/user/posizione?condominio=6#rate');
    expect(richiesta.preserveState).toBe(true);
    // Le props dopo: la stessa pagina, senza la richiesta di aprire la finestra.
    const dopo = richiesta.props({ scelto: 6, posizione: { apri_bonifico: { chiave: 'palazzo', promemoria: null }, bonifici: [] } });
    expect(dopo).toEqual({ scelto: 6, posizione: { apri_bonifico: null, bonifici: [] } });
});

test('U2: la pagina rimontata con l\'indirizzo pulito e `apri_bonifico` a null non riapre la finestra, e non tocca l\'indirizzo', () => {
    const pagina = monta(conIlPalazzo({ apri_bonifico: null }));

    expect(aperte(pagina)).toHaveLength(0);
    expect(replace).not.toHaveBeenCalled();
});

test('U2: un indirizzo con `bonifico` per un bonifico che non c\'è più non apre niente, e si pulisce lo stesso', () => {
    window.history.replaceState(null, '', '/user/posizione?condominio=6&bonifico=gestione-99');

    const pagina = monta(conIlPalazzo({ apri_bonifico: { chiave: 'gestione-99', promemoria: null } }));

    expect(aperte(pagina)).toHaveLength(0);
    expect((replace.mock.calls[0][0] as { url: string }).url).toBe('/user/posizione?condominio=6');
});

test('U5: con le sole gestioni a parte da pagare, «Da pagare adesso» dice che le rate si pagano sul conto della loro gestione, al posto di «Niente da pagare»', () => {
    const pagina = conIBonifici(paginaDelCaso('con_assemblea'), [bonificoDiRossi({ cifra: 0, numero_rate: 0, rate: [] }), bonificoDeiLavoriAParte()]);
    pagina.posizione!.da_pagare_adesso = daPagareAdessoDiRossi({ rate: [], totale: 0, cifra: 0, numero_rate: 0 });

    const p = monta(pagina);
    const daPagare = p.findComponent({ name: 'DaPagareAdesso' });

    expect(daPagare.props('soloAParte')).toBe(true);
    expect(p.find('[data-riquadro="da-pagare-adesso"] [data-modulo]').exists()).toBe(false);
    expect(p.find('[data-campo="solo-a-parte"]').text()).toBe('portale.come_pagare.solo_a_parte');
    expect(p.find('[data-riquadro="da-pagare-adesso"] [data-vuoto] [data-campo="titolo"]').exists()).toBe(false);
    expect(p.findAllComponents({ name: 'GestioneAParte' })).toHaveLength(1);
});

test('U5: con le rate del palazzo «Da pagare adesso» ha il suo bollettino, senza la frase', () => {
    const pagina = conIBonifici(paginaDelCaso('con_assemblea'), [bonificoDiRossi(), bonificoDeiLavoriAParte()]);
    pagina.posizione!.da_pagare_adesso = daPagareAdessoDiRossi();

    const p = monta(pagina);

    expect(p.findComponent({ name: 'DaPagareAdesso' }).props('soloAParte')).toBe(false);
    expect(p.find('[data-riquadro="da-pagare-adesso"] [data-modulo]').exists()).toBe(true);
    expect(p.find('[data-campo="solo-a-parte"]').exists()).toBe(false);
});

test('le segnalazioni spente arrivano a «Da pagare adesso», alle schede a parte e alla finestra; di serie accese', () => {
    // Il server, spente, non manda `apri_bonifico`: qui c'è per montare la finestra e vedere che, se si aprisse lo stesso, non avrebbe l'invio.
    const pagina = conIBonifici(paginaDelCaso('con_assemblea'), [bonificoDiRossi(), bonificoDeiLavoriAParte()],
        { segnalazioni: false, apri_bonifico: { chiave: 'palazzo', promemoria: null } } as never);
    pagina.posizione!.da_pagare_adesso = daPagareAdessoDiRossi();

    const p = monta(pagina);

    expect(p.findComponent({ name: 'DaPagareAdesso' }).props('segnalazioni')).toBe(false);
    expect(p.findComponent({ name: 'GestioneAParte' }).props('segnalazioni')).toBe(false);
    expect(p.findComponent({ name: 'FinestraDelBonifico' }).props('segnalazioni')).toBe(false);
    // Le righe di «Tutte le rate» perdono il pulsante dal server (`segnalabile` falso, la prova Pest `Beta6_113CifraUnicaGiro2Test`).
    expect(p.findComponent({ name: 'DaPagareAdesso' }).find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(false);
    expect(p.findComponent({ name: 'GestioneAParte' }).find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(false);
    p.unmount();
    w = null;

    const diSerie = conIBonifici(paginaDelCaso('con_assemblea'), [bonificoDiRossi()]);
    diSerie.posizione!.da_pagare_adesso = daPagareAdessoDiRossi();
    expect(monta(diSerie).findComponent({ name: 'DaPagareAdesso' }).props('segnalazioni')).toBe(true);
});

test('il credito spento: il credito a parte nel piede di «Da pagare adesso», e sotto il credito «Come usarlo lo decide lo studio.»', () => {
    const pagina = conIBonifici(paginaDelCaso('con_assemblea'), [bonificoDiRossi()], {
        usa_credito: false,
        crediti_a_parte: [{ gestione: 'Ordinaria 2027', importo: 15000 }],
    } as never);
    pagina.posizione!.da_pagare_adesso = daPagareAdessoDiRossi();
    pagina.posizione!.palazzo.riepilogo = { ...pagina.posizione!.palazzo.riepilogo, credito: 15000, scaduto: 0 };

    const p = monta(pagina);

    expect(p.findComponent({ name: 'DaPagareAdesso' }).props('creditiAParte')).toEqual([{ gestione: 'Ordinaria 2027', importo: 15000 }]);
    expect(p.findAll('[data-campo="credito-a-parte"]')).toHaveLength(1);
    expect(pulito(p.get('[data-riga-credito="da_usare"]').text())).toBe('portale.rate.credito_lo_usa_lo_studio');
});

test('il credito acceso (di serie): sotto il credito la frase di sempre', () => {
    const pagina = conIBonifici(paginaDelCaso('con_assemblea'), [bonificoDiRossi()]);
    pagina.posizione!.da_pagare_adesso = daPagareAdessoDiRossi();
    pagina.posizione!.palazzo.riepilogo = { ...pagina.posizione!.palazzo.riepilogo, credito: 15000, scaduto: 0 };

    const p = monta(pagina);

    expect(pulito(p.get('[data-riga-credito="da_usare"]').text())).toBe('portale.posizione.cifre.credito_da_usare');
    expect(p.findAll('[data-campo="credito-a-parte"]')).toHaveLength(0);
});
