// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La pagina «Commenti» dello studio a card (decisione 940). Le regole delle card e dei filtri sono nel server
 * (`tests/Feature/CommentiPagina/CommentiPaginaNuovaTest.php`); qui si prova che la pagina chieda le cose giuste: le card
 * secondo chi modera, la risposta dentro la card, le azioni sulla riga e in blocco con le rotte della scheda.
 */
import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { router } from '@inertiajs/core';
import BarraFiltriModerazione from '@/components/moderazione/BarraFiltriModerazione.vue';
import type { CommentoRigaPagina } from '@/types/commentiPagina';

const pagina = vi.hoisted(() => ({
    url: '/admin/commenti',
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
    if (parametri && typeof parametri === 'object') return base;
    return parametri !== undefined && parametri !== null ? `${base}/${parametri}` : base;
};
(globalThis as unknown as { route: unknown }).route = routeMock;

const CommentiList = (await import('./CommentiList.vue')).default;

const DOPO_AZIONE = ['commenti', 'flash', 'conteggi_card', 'conteggi_filtri', 'commenti_per_condominio', 'commenti_in_attesa', 'inbox_count'];

function riga(id: number, sovrascrivi: Partial<CommentoRigaPagina> = {}): CommentoRigaPagina {
    return {
        id,
        testo: `Il tecnico passa giovedì mattina (${id}).`,
        tipo: 'segnalazioni',
        elemento: 'Perdita in cantina',
        url_elemento: '/admin/segnalazioni/5',
        url_commenti: '/admin/segnalazioni/5#commenti',
        condominio: 'Condominio Aurora',
        discussione_con: null,
        autore: 'Mario Rossi',
        creato_il: '2026-12-02 09:30',
        modificato: false,
        stato: 'in_attesa',
        puo_rispondere: true,
        rispondi: { url: '/admin/segnalazioni/5/commenti', dati: {} },
        puo_modificare: true,
        puo_approvare: true,
        puo_nascondere: false,
        puo_mostrare: false,
        puo_eliminare: true,
        ...sovrascrivi,
    };
}

function montaPagina(opzioni: { filtri?: Record<string, unknown>; righe?: CommentoRigaPagina[]; modera?: boolean } = {}) {
    const righe = opzioni.righe ?? [riga(10)];
    return mount(CommentiList, {
        props: {
            commenti: { data: righe, current_page: 1, last_page: 1, per_page: 15, total: righe.length },
            filtri: { cerca: '', card: '', filtri: [], tipo: '', condominio_id: null, elemento: null, elemento_nome: null, dal: '', al: '', ...(opzioni.filtri ?? {}) },
            condomini: [{ id: 1, nome: 'Condominio Aurora' }],
            conteggi_card: { tutti: 10, pubblicati: 5, in_attesa: 4, nascosti: 1, questo_mese: 9 },
            conteggi_filtri: { segnalazioni: 6, comunicazioni: 4 },
            puo_moderare: opzioni.modera ?? true,
            commenti_per_condominio: { 1: 10 },
        },
        global: { stubs: { AppLayout: { template: '<div><slot /></div>' } } },
        attachTo: document.body,
    });
}

beforeEach(() => {
    vi.restoreAllMocks();
    vi.spyOn(router, 'get').mockImplementation(() => undefined as never);
    vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
    vi.spyOn(router, 'delete').mockImplementation(() => undefined as never);
    vi.spyOn(router, 'patch').mockImplementation(() => undefined as never);
    document.body.innerHTML = '';
});

describe('CommentiList — le linguette e le card (decisioni 940 e 971)', () => {
    test('le linguette dello stato (decisione 971): «Nascosti» c’è solo per chi modera, «In attesa» in giallo; un clic chiede solo l’elenco', async () => {
        const chiModera = montaPagina();
        const testi = (w: ReturnType<typeof montaPagina>) => w.findAll('[data-nav-stati] [data-stato]').map((l) => l.findAll('span').map((x) => x.text()).join(' '));
        expect(testi(chiModera)).toEqual(['Tutti 10', 'Pubblicati 5', 'In attesa 4', 'Nascosti 1']);
        expect(chiModera.find('[data-stato="in_attesa"] span:last-child').classes()).toContain('bg-amber-50');

        await chiModera.find('[data-stato="in_attesa"]').trigger('click');
        const [url, dati, opzioni] = vi.mocked(router.get).mock.lastCall as [string, Record<string, unknown>, Record<string, unknown>];
        expect(url).toBe('/admin/commenti/index');
        expect(dati).toMatchObject({ stato: 'in_attesa', page: 1 });
        expect(opzioni).toMatchObject({ only: ['commenti', 'filtri', 'flash'] });

        expect(testi(montaPagina({ modera: false }))).toEqual(['Tutti 10', 'Pubblicati 5', 'In attesa 4']);
    });

    test('«Pubblicati» è una linguetta e non è più nel menu «Filtri» (decisione 971)', () => {
        const gruppi = montaPagina().findComponent(BarraFiltriModerazione).props('gruppi') as Array<{ chiave: string; voci: Array<{ valore: string }> }>;
        expect(gruppi.map((g) => g.chiave)).not.toContain('stato');
        expect(gruppi.flatMap((g) => g.voci.map((v) => v.valore))).not.toContain('pubblicati');
    });

    test('le card: dove sono e «Questo mese»; valgono con la linguetta', async () => {
        const w = montaPagina({ filtri: { stato: 'nascosto' } });
        expect(w.findAll('[data-card-filtro]').map((c) => c.attributes('data-card-filtro'))).toEqual(['segnalazioni', 'comunicazioni', 'questo_mese']);
        await w.find('[data-card-filtro="comunicazioni"]').trigger('click');
        expect((vi.mocked(router.get).mock.lastCall as [string, Record<string, unknown>])[1]).toMatchObject({ stato: 'nascosto', filtri: ['comunicazioni'] });
    });

    test('l’etichetta dell’elemento di «Modera» dice di quale si tratta', () => {
        const w = montaPagina({ filtri: { tipo: 'comunicazioni', elemento: 7, elemento_nome: 'Avviso di giugno' } });
        expect(w.find('[data-testid="filtro-elemento"]').text()).toContain('Comunicazione: Avviso di giugno');
    });
});

describe('CommentiList — la card del commento', () => {
    test('le iniziali dell’autore in un quadrato come nelle anagrafiche, non in un cerchio (decisione 1001)', () => {
        const w = montaPagina({ righe: [riga(10)] });
        const quadrato = w.get('[data-commento-card] [data-iniziali-autore]');
        expect(quadrato.classes()).toEqual(expect.arrayContaining(['rounded-lg', 'border', 'bg-background', 'font-bold', 'md:size-11']));
        expect(quadrato.classes()).not.toContain('rounded-full');
        expect(quadrato.text()).not.toBe('');
    });

    test('«nella comunicazione …» o «nella segnalazione …» al posto del badge del tipo (decisione 1002)', () => {
        const w = montaPagina({ righe: [riga(10), riga(11, { tipo: 'comunicazioni' })] });
        const card = w.findAll('[data-commento-card]');
        expect(card[0].get('[data-dove]').text()).toBe('nella segnalazione');
        expect(card[1].get('[data-dove]').text()).toBe('nella comunicazione');
        expect(w.find('[data-badge-tipo]').exists()).toBe(false);
    });

    test('in vista «Approva» per un commento in attesa, «Rispondi» per uno pubblicato', () => {
        const w = montaPagina({ righe: [riga(10), riga(11, { stato: 'pubblicato', puo_approvare: false })] });
        const card = w.findAll('[data-commento-card]');
        expect(card[0].find('[data-azione-riga]').attributes('data-azione-riga')).toBe('approva');
        expect(card[1].find('[data-azione-riga]').attributes('data-azione-riga')).toBe('rispondi');
    });

    test('sul telefono la striscia sta in un cassetto: lo stato, l’azione e «Dettagli» in fondo alla card', async () => {
        const w = montaPagina({ righe: [riga(10, { discussione_con: 'Anna Bianchi' })] });
        const card = w.get('[data-commento-card]');

        expect(card.get('[data-striscia]').classes()).toEqual(expect.arrayContaining(['hidden', 'md:flex']));
        expect(card.get('[data-azione-riga-telefono]').attributes('data-azione-riga-telefono')).toBe('approva');
        expect(card.find('[data-cassetto-mobile-contenuto]').exists()).toBe(false);

        await card.get('[data-cassetto-mobile-toggle]').trigger('click');
        const cassetto = card.get('[data-cassetto-mobile-contenuto]');
        expect(cassetto.get('[data-cassetto-voce="condominio"]').text()).toContain('Condominio Aurora');
        expect(cassetto.get('[data-cassetto-voce="discussione"]').text()).toContain('Anna Bianchi');
        expect(cassetto.find('[data-cassetto-voce="scritto"]').exists()).toBe(true);
    });

    test('«Approva» usa la rotta della scheda e chiede di nuovo anche i numeri', async () => {
        const w = montaPagina();
        await w.find('[data-azione-riga="approva"]').trigger('click');
        expect(vi.mocked(router.post)).toHaveBeenCalledWith('/admin/commenti/approva/10', {}, expect.objectContaining({ preserveScroll: true, only: DOPO_AZIONE }));
    });

    test('«Approva» cambia subito la riga: esce da «In attesa», le linguette e il numero del menu in alto scendono, niente barra', async () => {
        const w = montaPagina({ righe: [riga(10), riga(12)], filtri: { stato: 'in_attesa' } });
        await w.find('[data-azione-riga="approva"]').trigger('click');
        const opzioni = vi.mocked(router.post).mock.lastCall?.[2] as { showProgress: boolean; optimistic: (p: Record<string, unknown>) => Record<string, unknown> };
        expect(opzioni.showProgress).toBe(false);

        const pagina = {
            commenti: { data: [riga(10), riga(12)], current_page: 1, last_page: 1, per_page: 15, total: 2 },
            filtri: { stato: 'in_attesa' },
            conteggi_card: { tutti: 10, pubblicati: 5, in_attesa: 4, nascosti: 1, questo_mese: 9 },
            commenti_in_attesa: 4,
        };
        const dopo = opzioni.optimistic(pagina) as { commenti: { data: CommentoRigaPagina[]; total: number }; conteggi_card: Record<string, number>; commenti_in_attesa: number };
        expect(dopo.commenti.data.map((r) => r.id)).toEqual([12]);
        expect(dopo.commenti.total).toBe(1);
        expect(dopo.conteggi_card).toMatchObject({ pubblicati: 6, in_attesa: 3 });
        expect(dopo.commenti_in_attesa).toBe(3);

        // In «Tutti» la riga resta, approvata, e non si può più approvare.
        const inTutti = opzioni.optimistic({ ...pagina, filtri: { stato: '' } }) as { commenti: { data: CommentoRigaPagina[] } };
        expect(inTutti.commenti.data[0]).toMatchObject({ id: 10, stato: 'pubblicato', puo_approvare: false });
    });

    test('la risposta si scrive dentro la card, una alla volta, e va alla rotta della scheda con i dati della discussione', async () => {
        const righe = [
            riga(10, { stato: 'pubblicato', puo_approvare: false }),
            riga(11, {
                stato: 'pubblicato',
                puo_approvare: false,
                tipo: 'comunicazioni',
                discussione_con: 'Anna Bianchi',
                rispondi: { url: '/admin/comunicazioni/3/commenti', dati: { discussione_user_id: '42' } },
            }),
        ];
        const w = montaPagina({ righe });
        const card = () => w.findAll('[data-commento-card]');

        await card()[0].find('[data-azione-riga="rispondi"]').trigger('click');
        expect(w.find('[data-risposta="10"]').exists()).toBe(true);

        await card()[1].find('[data-azione-riga="rispondi"]').trigger('click');
        expect(w.find('[data-risposta="10"]').exists()).toBe(false);
        const modulo = w.find('[data-risposta="11"]');
        expect(modulo.text()).toContain('Anna Bianchi');
        expect(modulo.text()).toContain('la leggono solo questa persona e lo studio');

        await modulo.find('[data-testo-risposta]').setValue('Grazie, ricevuto.');
        await modulo.trigger('submit');
        const chiamata = vi.mocked(router.post).mock.lastCall as [string, Record<string, unknown>, Record<string, unknown>];
        expect(chiamata[0]).toBe('/admin/comunicazioni/3/commenti');
        expect(chiamata[1]).toMatchObject({ corpo: 'Grazie, ricevuto.', discussione_user_id: '42' });
        expect(chiamata[2]).toMatchObject({ only: DOPO_AZIONE });
    });

    test('«Modifica» salva il testo con la rotta della scheda', async () => {
        const w = montaPagina();
        const vm = w.vm as unknown as { $: { setupState: { apriModifica: (r: CommentoRigaPagina) => void; salvaModifica: () => void; formModifica: { corpo: string } } } };
        const stato = vm.$.setupState;
        stato.apriModifica(riga(10));
        stato.formModifica.corpo = 'Il tecnico passa venerdì.';
        stato.salvaModifica();
        const chiamata = vi.mocked(router.patch).mock.lastCall as [string, Record<string, unknown>, Record<string, unknown>];
        expect(chiamata[0]).toBe('/admin/commenti/update/10');
        expect(chiamata[1]).toMatchObject({ corpo: 'Il tecnico passa venerdì.' });
        expect(chiamata[2]).toMatchObject({ only: DOPO_AZIONE });
    });
});

describe('CommentiList — più commenti insieme', () => {
    test('un’azione in blocco c’è se vale per almeno uno dei scelti, come prima', async () => {
        const righe = [
            riga(10),
            riga(11, { stato: 'pubblicato', puo_approvare: false, puo_nascondere: true }),
            riga(12, { stato: 'nascosto', puo_approvare: false, puo_mostrare: true, puo_eliminare: false }),
        ];
        const w = montaPagina({ righe });
        const vm = w.vm as unknown as { scelti: number[] };

        vm.scelti = [12];
        await w.vm.$nextTick();
        expect(w.find('[data-azione-blocco="mostra"]').exists()).toBe(true);
        expect(w.find('[data-azione-blocco="approva"]').exists()).toBe(false);
        expect(w.find('[data-azione-blocco="elimina"]').exists()).toBe(false);

        vm.scelti = [10, 11, 12];
        await w.vm.$nextTick();
        for (const azione of ['approva', 'nascondi', 'mostra', 'elimina']) {
            expect(w.find(`[data-azione-blocco="${azione}"]`).exists()).toBe(true);
        }

        await w.find('[data-azione-blocco="approva"]').trigger('click');
        expect(vi.mocked(router.post)).toHaveBeenCalledWith(
            '/admin/commenti/approva-in-blocco',
            { ids: [10, 11, 12] },
            expect.objectContaining({ only: DOPO_AZIONE }),
        );
    });

    test('«Nascondi» ed «Elimina» in blocco partono dal pulsante della finestra, che prima si chiude e poi conferma', async () => {
        const righe = [riga(11, { stato: 'pubblicato', puo_approvare: false, puo_nascondere: true }), riga(13, { stato: 'pubblicato', puo_approvare: false, puo_nascondere: true })];
        const w = montaPagina({ righe });
        (w.vm as unknown as { scelti: number[] }).scelti = [11, 13];
        await w.vm.$nextTick();

        for (const [azione, rotta] of [['nascondi', '/admin/commenti/nascondi-in-blocco'], ['elimina', '/admin/commenti/elimina-in-blocco']]) {
            vi.mocked(router.post).mockClear();
            await w.find(`[data-azione-blocco="${azione}"]`).trigger('click');
            await new Promise((r) => setTimeout(r, 0));
            const conferma = document.body.querySelector<HTMLButtonElement>('[data-azione="conferma"]');
            expect(conferma).not.toBeNull();
            conferma!.click();
            await new Promise((r) => setTimeout(r, 0));
            expect(vi.mocked(router.post)).toHaveBeenCalledWith(rotta, { ids: [11, 13] }, expect.objectContaining({ only: DOPO_AZIONE }));
            const opzioni = vi.mocked(router.post).mock.lastCall?.[2] as { onFinish?: () => void };
            opzioni.onFinish?.();
            await new Promise((r) => setTimeout(r, 0));
        }
    });

    test('lo stato vuoto distingue «nessun commento» da «nessun commento con questi filtri»', () => {
        expect(montaPagina({ righe: [] }).find('[data-stato-vuoto]').text()).toContain('Nessun commento ancora');
        expect(montaPagina({ righe: [], filtri: { stato: 'nascosto' } }).find('[data-stato-vuoto]').text()).toContain('con questi filtri');
    });
});
