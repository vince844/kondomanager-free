// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La pagina «Allegati» dello studio a card (decisione 940). Le regole delle card e dei filtri sono nel server
 * (`tests/Feature/Allegati/AllegatiPaginaNuovaTest.php`); qui si prova che la pagina chieda le cose giuste: la card, la
 * visita parziale, l'etichetta dell'elemento, lo ZIP con i filtri, le azioni in blocco.
 */
import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { router } from '@inertiajs/core';
import BarraFiltriModerazione from '@/components/moderazione/BarraFiltriModerazione.vue';

const pagina = vi.hoisted(() => ({
    url: '/admin/allegati',
    props: { auth: { user: { id: 1, name: 'Amministratore', roles: ['amministratore'], permissions: [] } }, flash: {} } as Record<string, unknown>,
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => pagina,
}));

const routeMock = (nome: string, parametri?: unknown) => {
    const base = `/${nome.replace(/\./g, '/')}`;
    if (parametri && typeof parametri === 'object') {
        const qs = new URLSearchParams();
        for (const [k, v] of Object.entries(parametri as Record<string, unknown>)) {
            if (v === undefined || v === null || v === '') continue;
            if (Array.isArray(v)) v.forEach((x) => qs.append(`${k}[]`, String(x)));
            else qs.append(k, String(v));
        }
        const testo = qs.toString();
        return testo ? `${base}?${testo}` : base;
    }
    return parametri !== undefined && parametri !== null ? `${base}/${parametri}` : base;
};
(globalThis as unknown as { route: unknown }).route = routeMock;

const AllegatiList = (await import('./AllegatiList.vue')).default;

function riga(id: number, sovrascrivi: Record<string, unknown> = {}) {
    return {
        id,
        nome: `preventivo-${id}.pdf`,
        tipo: 'segnalazioni' as const,
        elemento: 'Perdita in cantina',
        url_elemento: '/admin/segnalazioni/5',
        condomini: ['Condominio Aurora'],
        autore: 'Mario Rossi',
        caricato_il: '2026-11-08T10:00:00.000Z',
        stato: 'in_attesa' as const,
        dimensione: 2048,
        url_apri: `/admin/allegati/${id}/apri`,
        url_scarica: `/admin/allegati/${id}/scarica`,
        puo_approvare: true,
        puo_eliminare: true,
        ...sovrascrivi,
    };
}

function montaPagina(filtri: Record<string, unknown> = {}, righe = [riga(10)]) {
    return mount(AllegatiList, {
        props: {
            allegati: { data: righe, current_page: 1, last_page: 1, per_page: 15, total: righe.length },
            filtri: { cerca: '', card: '', filtri: [], tipo: '', condominio_id: null, elemento: null, elemento_nome: null, dal: '', al: '', ...filtri },
            condomini: [{ id: 1, nome: 'Condominio Aurora' }],
            conteggi_card: { tutti: 22, pubblicati: 19, da_approvare: 3, questo_mese: 5 },
            conteggi_filtri: { segnalazioni: 14, comunicazioni: 8 },
            spazio: { byte: 3 * 1024 * 1024, allegati: 22 },
            allegati_per_condominio: { 1: 22 },
        },
        global: { stubs: { AppLayout: { template: '<div><slot /></div>' } } },
        attachTo: document.body,
    });
}

function ultimaVisita(): { url: string; dati: Record<string, unknown>; opzioni: Record<string, unknown> } {
    const [url, dati, opzioni] = vi.mocked(router.get).mock.lastCall as [string, Record<string, unknown>, Record<string, unknown>];
    return { url, dati, opzioni };
}

beforeEach(() => {
    vi.restoreAllMocks();
    vi.spyOn(router, 'get').mockImplementation(() => undefined as never);
    vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
    vi.spyOn(router, 'delete').mockImplementation(() => undefined as never);
    document.body.innerHTML = '';
});

describe('AllegatiList — le linguette, le card e i filtri (decisioni 940 e 971)', () => {
    test('le linguette dello stato portano i numeri del server, «Da approvare» in giallo; un clic chiede solo l’elenco, «Tutti» toglie lo stato (decisione 971)', async () => {
        const w = montaPagina();
        const linguette = w.findAll('[data-nav-stati] [data-stato]');
        expect(linguette.map((l) => l.findAll('span').map((x) => x.text()).join(' '))).toEqual(['Tutti 22', 'Pubblicati 19', 'Da approvare 3']);
        expect(w.find('[data-stato="tutti"]').attributes('aria-pressed')).toBe('true');
        expect(w.find('[data-stato="in_attesa"] span:last-child').classes()).toContain('bg-amber-50');
        expect(w.find('[data-separatore-stati]').exists()).toBe(false);

        await w.find('[data-stato="in_attesa"]').trigger('click');
        const prima = ultimaVisita();
        expect(prima.url).toBe('/admin/allegati/index');
        expect(prima.dati).toMatchObject({ stato: 'in_attesa', page: 1, per_page: 15 });
        expect(prima.opzioni).toMatchObject({ preserveState: true, preserveScroll: true, only: ['allegati', 'filtri', 'flash'] });

        const attiva = montaPagina({ stato: 'in_attesa' });
        expect(attiva.find('[data-stato="in_attesa"]').attributes('aria-pressed')).toBe('true');
        await attiva.find('[data-stato="tutti"]').trigger('click');
        expect(ultimaVisita().dati).not.toHaveProperty('stato');
    });

    test('«Nella segnalazione …» o «Nella comunicazione …» al posto del badge del tipo; più condomìni, il primo e «+N» che apre il cassetto (decisioni 1002 e 1003)', () => {
        const w = montaPagina({}, [riga(10), riga(11, { tipo: 'comunicazioni', elemento: 'Avviso acqua', condomini: ['Condominio Aurora', 'Condominio Borea'] })]);
        const card = w.findAll('[data-allegato-card], article');
        const testo = (i: number) => card[i].get('[data-dove]').text().replace(/\s+/g, ' ');
        expect(testo(0)).toBe('Nella segnalazione Perdita in cantina');
        expect(testo(1)).toBe('Nella comunicazione Avviso acqua');
        expect(w.find('[data-badge-tipo]').exists()).toBe(false);
        expect(card[1].get('[data-striscia-desktop] [data-apri-condomini]').text().replace(/\s+/g, '')).toBe('CondominioAurora+1');
    });

    test('sul telefono la striscia sta in un cassetto che si apre con «Dettagli», come nelle comunicazioni', async () => {
        const w = montaPagina({}, [riga(11, { condomini: ['Condominio Aurora', 'Condominio Borea'] })]);
        const card = w.get('[data-allegato-card]');
        const dettagli = card.get('[data-cassetto-mobile-toggle]');

        expect(card.find('[data-striscia-mobile]').exists()).toBe(false);
        expect(dettagli.text()).toContain('Dettagli');

        await dettagli.trigger('click');
        const cassetto = card.get('[data-striscia-mobile]');
        expect(dettagli.attributes('aria-expanded')).toBe('true');
        expect(cassetto.get('[data-cassetto-voce="condomini"] [data-apri-condomini]').text().replace(/\s+/g, '')).toBe('CondominioAurora+1');
        expect(cassetto.find('[data-cassetto-voce="caricato"]').exists()).toBe(true);
    });

    test('«Pubblicati» è una linguetta e non è più nel menu «Filtri» (decisione 971)', () => {
        const gruppi = montaPagina().findComponent(BarraFiltriModerazione).props('gruppi') as Array<{ chiave: string; voci: Array<{ valore: string }> }>;
        expect(gruppi.map((g) => g.chiave)).not.toContain('stato');
        expect(gruppi.flatMap((g) => g.voci.map((v) => v.valore))).not.toContain('pubblicati');
    });

    test('le card: dove sono e «Questo mese», con i numeri del server; valgono con la linguetta e si spengono con un secondo clic', async () => {
        const w = montaPagina({ stato: 'pubblicato', filtri: ['pdf'] });
        expect(w.findAll('[data-card-filtro]').map((c) => c.attributes('data-card-filtro'))).toEqual(['segnalazioni', 'comunicazioni', 'questo_mese']);
        expect(w.find('[data-card-filtro="segnalazioni"]').text()).toContain('14');
        expect(w.find('[data-card-filtro="comunicazioni"]').text()).toContain('8');
        expect(w.find('[data-card-filtro="questo_mese"]').text()).toContain('5');

        await w.find('[data-card-filtro="segnalazioni"]').trigger('click');
        expect(ultimaVisita().dati).toMatchObject({ stato: 'pubblicato', filtri: ['pdf', 'segnalazioni'] });
        await w.find('[data-card-filtro="questo_mese"]').trigger('click');
        expect(ultimaVisita().dati).toMatchObject({ stato: 'pubblicato', card: 'questo_mese' });

        const accesa = montaPagina({ card: 'questo_mese', filtri: ['segnalazioni'] });
        expect(accesa.find('[data-card-filtro="segnalazioni"]').attributes('aria-pressed')).toBe('true');
        await accesa.find('[data-card-filtro="segnalazioni"]').trigger('click');
        expect(ultimaVisita().dati).not.toHaveProperty('filtri');
        await accesa.find('[data-card-filtro="questo_mese"]').trigger('click');
        expect(ultimaVisita().dati).not.toHaveProperty('card');
    });

    test('l’elemento di «Modera» resta con il suo tipo e l’etichetta lo toglie insieme al tipo', async () => {
        const w = montaPagina({ stato: 'in_attesa', tipo: 'comunicazioni', elemento: 7, elemento_nome: 'Avviso di giugno' });
        const etichetta = w.find('[data-testid="filtro-elemento"]');
        expect(etichetta.text()).toContain('Avviso di giugno');

        (w.vm as unknown as { vai: (c: Record<string, unknown>) => void }).vai({ cerca: 'preventivo' });
        expect(ultimaVisita().dati).toMatchObject({ stato: 'in_attesa', tipo: 'comunicazioni', elemento: 7, cerca: 'preventivo' });

        await etichetta.find('button').trigger('click');
        const dopo = ultimaVisita().dati;
        expect(dopo).toMatchObject({ stato: 'in_attesa' });
        expect(dopo).not.toHaveProperty('elemento');
        expect(dopo).not.toHaveProperty('tipo');
    });

    test('«Scarica in ZIP» porta la ricerca, la card e le voci accese, e dice quanti sono quando c’è un filtro', () => {
        const w = montaPagina({ cerca: 'preventivo', card: 'questo_mese', filtri: ['segnalazioni', 'pesanti'], condominio_id: 1 });
        const zip = w.find('[data-azione="scarica-zip"]');
        const href = decodeURIComponent(zip.attributes('href') ?? '');
        expect(href).toContain('/admin/allegati/zip');
        expect(href).toContain('cerca=preventivo');
        expect(href).toContain('card=questo_mese');
        expect(href).toContain('filtri[]=segnalazioni');
        expect(href).toContain('filtri[]=pesanti');
        expect(href).toContain('condominio_id=1');
        expect(zip.text()).toContain('Scarica in ZIP (1)');

        expect(montaPagina().find('[data-azione="scarica-zip"]').text().trim()).toBe('Scarica in ZIP');
    });

    test('sotto l’elenco, lo spazio che occupano gli allegati', () => {
        const testo = montaPagina().find('[data-spazio-allegati]').text();
        expect(testo).toContain('3');
        expect(testo).toMatch(/MB/);
    });

    test('lo spazio come nei documenti (11/12): un decimale; sul telefono centrato, un dato per riga, senza icona né «·»', () => {
        const piede = montaPagina().get('[data-spazio-allegati]');
        expect(piede.get('[data-spazio-voce="totale"]').text().replace(/\s+/g, ' ')).toBe('Spazio degli allegati 3,1 MB');
        expect(piede.get('[data-spazio-voce="media"]').text().replace(/\s+/g, ' ')).toBe('dimensione media 143,0 KB');
        expect(piede.classes()).toEqual(expect.arrayContaining(['justify-center', 'text-center', 'sm:justify-start', 'sm:text-left']));
        expect(piede.get('svg').classes()).toEqual(expect.arrayContaining(['hidden', 'sm:block']));
        expect(piede.get('p').classes()).toEqual(expect.arrayContaining(['flex-col', 'items-center', 'sm:flex-row']));
        const puntino = piede.findAll('span').find((s) => s.text() === '·')!;
        expect(puntino.classes()).toEqual(expect.arrayContaining(['hidden', 'sm:inline']));
    });
});

describe('AllegatiList — la selezione e le azioni', () => {
    test('un’azione in blocco c’è se vale per tutti i scelti, come prima; lo ZIP dei scelti porta i loro numeri', async () => {
        const w = montaPagina({}, [riga(10, { puo_approvare: false, stato: 'pubblicato' }), riga(11, { puo_eliminare: false }), riga(12)]);
        const vm = w.vm as unknown as { scelti: number[] };

        vm.scelti = [10];
        await w.vm.$nextTick();
        expect(w.find('[data-azione-blocco="approva"]').exists()).toBe(false);
        expect(w.find('[data-azione-blocco="elimina"]').exists()).toBe(true);

        vm.scelti = [10, 11];
        await w.vm.$nextTick();
        expect(w.find('[data-azione-blocco="approva"]').exists()).toBe(false);
        expect(w.find('[data-azione-blocco="elimina"]').exists()).toBe(false);
        const zip = decodeURIComponent(w.find('[data-azione-blocco="zip"]').attributes('href') ?? '');
        expect(zip).toContain('ids[]=10');
        expect(zip).toContain('ids[]=11');

        vm.scelti = [11, 12];
        await w.vm.$nextTick();
        await w.find('[data-azione-blocco="approva"]').trigger('click');
        expect(vi.mocked(router.post)).toHaveBeenCalledWith(
            '/admin/allegati/approva-in-blocco',
            { ids: [11, 12] },
            expect.objectContaining({ preserveScroll: true, only: expect.arrayContaining(['allegati', 'conteggi_card', 'spazio']) }),
        );
    });

    test('«Approva» sulla card usa la rotta della scheda e chiede di nuovo anche i numeri', () => {
        const w = montaPagina();
        (w.vm as unknown as { approva: (r: unknown) => void }).approva(riga(10));
        expect(vi.mocked(router.post)).toHaveBeenCalledWith(
            '/admin/allegati/approva/10',
            {},
            expect.objectContaining({ only: expect.arrayContaining(['allegati', 'conteggi_card', 'conteggi_filtri', 'allegati_per_condominio']) }),
        );
    });

    test('lo stato vuoto distingue «nessun allegato» da «nessun allegato con questi filtri»', () => {
        expect(montaPagina({}, []).find('[data-stato-vuoto]').text()).toContain('Nessun allegato');
        expect(montaPagina({ cerca: 'zzz' }, []).find('[data-stato-vuoto]').text()).toContain('con questi filtri');
    });
});
