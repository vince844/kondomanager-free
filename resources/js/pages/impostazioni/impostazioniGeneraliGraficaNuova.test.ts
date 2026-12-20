// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le impostazioni generali nella grafica nuova (decisione 1031): cambia l'aspetto, non ciò che la pagina manda.
 *
 * - Sfondo grigio, il titolo solo per chi legge con la voce; in alto «‹ Impostazioni», «Storia» e «Guida» per ultima.
 * - Cinque riquadri nell'ordine della guida; gli interruttori sono quelli piccoli.
 * - La ricerca lascia le righe che hanno la parola nel titolo, nella spiegazione o nel titolo del riquadro, nasconde i riquadri vuoti, conta le
 *   impostazioni e non cambia niente di ciò che si salva.
 * - «Per andare online» è un cassetto chiuso che dice quanti controlli sono da sistemare, e si apre verso il basso; dentro, un puntino
 *   per controllo, e per l'indirizzo i consigli su come si sistema.
 * - In basso «Salva impostazioni» e «Annulla», che torna all'elenco; dopo il salvataggio l'esito si legge lì, non in cima.
 *
 * Le traduzioni non sono caricate: `trans()` restituisce la chiave, quindi la ricerca trova le chiavi e le frasi scritte nella pagina.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import { router } from '@inertiajs/core';

const pagina = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => pagina,
}));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const ImpostazioniGenerali = (await import('./impostazioniGenerali.vue')).default;

const CONTROLLI = [
    {
        chiave: 'indirizzo',
        a_posto: false,
        frase: 'L\'indirizzo «kondomanager.test» vale solo su questo computer o nella rete dello studio: i condòmini non lo raggiungono.',
        consigli: ['Su un server con un dominio: scrivi l\'indirizzo vero in «APP_URL» nel file «.env».', 'Su questo computer: il portale si può spegnere.'],
        azione: null,
    },
    { chiave: 'posta', a_posto: false, frase: 'La posta non parte: manca il server di posta.', azione: { etichetta: 'Configura la posta', url: '/impostazioni/mail' } },
    { chiave: 'cron', a_posto: true, frase: 'Il pianificatore gira.', azione: null },
];

function monta(valori: Record<string, unknown> = {}) {
    pagina.props = {
        flash: {},
        can_register: true,
        language: 'it',
        app_name: 'Studio Bianchi',
        open_condominio_on_login: false,
        default_condominio_id: null,
        condomini: [],
        default_user_role: 'utente',
        default_per_page: 30,
        per_page_disponibili: [10, 30, 50],
        roles: [{ id: 1, name: 'utente' }],
        ruolo_registrazione_modificabile: true,
        portale_condomini: true,
        pianificatore_interno: false,
        pianificatore_interno_modo: 'interruttore',
        per_andare_online: CONTROLLI,
        ...valori,
    };

    return shallowMount(ImpostazioniGenerali, {
        global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } },
    });
}

type Pagina = ReturnType<typeof monta>;
const nascosto = (w: Pagina, selettore: string) => (w.get(selettore).attributes('style') ?? '').includes('display: none');
const riga = (nome: string) => `[data-impostazione="${nome}"]`;
const riquadro = (nome: string) => `[data-riquadro-impostazioni="${nome}"]`;
const conto = (w: Pagina) => w.get('[data-conteggio-impostazioni]').text();

async function cerca(w: Pagina, parola: string) {
    await w.get('[data-campo="filtra-impostazioni"]').setValue(parola);
}

type Flash = { message: string; type: string };

/** «Salva impostazioni», poi la risposta del server con il suo messaggio. */
async function salvaConRisposta(w: Pagina, flash: Flash) {
    (w.vm as unknown as { $: { setupState: { submit: () => void } } }).$.setupState.submit();
    const opzioni = vi.mocked(router.post).mock.calls.at(-1)![2] as { onSuccess: (p: unknown) => unknown };
    await opzioni.onSuccess({ component: 'impostazioni/impostazioniGenerali', props: { flash: { message: flash } }, url: '/impostazioni/generali', version: null });
    await w.vm.$nextTick();
}

const esiti = (w: Pagina) => w.findAll('[data-esito-salvataggio]');

function mandato(w: Pagina): Record<string, unknown> {
    (w.vm as unknown as { $: { setupState: { submit: () => void } } }).$.setupState.submit();

    return vi.mocked(router.post).mock.calls.at(-1)![1] as Record<string, unknown>;
}

beforeEach(() => {
    vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
    vi.mocked(router.post).mockClear();
});

describe('impostazioniGenerali — la cornice della grafica nuova', () => {
    test('sfondo grigio, il titolo solo per chi legge con la voce, in alto «‹ Impostazioni», «Storia» e «Guida» per ultima', () => {
        const w = monta();

        expect(w.findComponent({ name: 'AppLayout' }).props('sfondo')).toBe('grigio');
        expect(w.get('h1').classes()).toContain('sr-only');
        expect(w.get('[data-azione="impostazioni"]').attributes('href')).toBe('/impostazioni');
        expect(w.findComponent({ name: 'StoriaDellaScheda' }).props('tipo')).toBe('impostazioni_generali');
        const guida = w.get('[data-azione="guida"]');
        expect(guida.element.parentElement!.lastElementChild).toBe(guida.element);
        expect(guida.text()).toBe('Guida');
    });

    test('sei riquadri, nell\'ordine delle parti della guida', () => {
        const w = monta();

        expect(w.findAll('[data-riquadro-impostazioni]').map((r) => r.attributes('data-riquadro-impostazioni')))
            .toEqual(['installazione', 'programma', 'logo', 'registrazione', 'segnalazioni', 'sicurezza']);
        expect(w.findAll('[data-riquadro-impostazioni] h2').map((h) => h.text()))
            .toEqual(['Questa installazione', 'Il programma', 'Il logo online', 'Chi si registra', 'Segnalazioni, comunicazioni e allegati', 'Sicurezza ed errori']);
        // «Righe per pagina» sta con lingua e nome, non dopo il ruolo.
        expect(w.find(`${riquadro('programma')} ${riga('default_per_page')}`).exists()).toBe(true);
    });

    test('gli interruttori sono quelli piccoli', () => {
        const interruttori = monta().findAllComponents({ name: 'Switch' });

        expect(interruttori.length).toBe(12);
        expect(interruttori.map((i) => i.props('size'))).toEqual(Array(12).fill('sm'));
    });

    test('in basso «Salva impostazioni» manda il modulo, «Annulla» torna all\'elenco; con un errore la barra dice «Non salvato»', async () => {
        const w = monta();

        expect(w.get('[data-azione="salva-basso"]').attributes('type')).toBe('submit');
        expect(w.get('[data-azione="salva-basso"]').text()).toBe('impostazioni.actions.save_settings');
        expect(w.get('[data-azione="annulla-basso"]').attributes('href')).toBe('/impostazioni');
        expect(w.get('[data-azione="annulla-mobile"]').attributes('href')).toBe('/impostazioni');
        expect(w.findAllComponents({ name: 'AvvisoNonSalvato' }).map((a) => a.props('visibile'))).toEqual([false, false]);

        (w.vm as unknown as { $: { setupState: { form: { setError: (c: string, m: string) => void } } } }).$.setupState.form.setError('app_name', 'Troppo lungo.');
        await w.vm.$nextTick();
        expect(w.findAllComponents({ name: 'AvvisoNonSalvato' }).map((a) => a.props('visibile'))).toEqual([true, true]);
    });
});

describe('impostazioniGenerali — la ricerca', () => {
    test('senza una parola si vedono tutte, e il conto le dice', () => {
        const w = monta();

        expect(conto(w)).toBe('19 impostazioni');
        expect(w.find('[data-stato-vuoto]').exists()).toBe(false);
        expect(w.find('[data-azione="azzera-ricerca"]').exists()).toBe(false);
    });

    test('lascia le righe che hanno la parola e nasconde i riquadri vuoti', async () => {
        const w = monta();
        await cerca(w, 'massimo');

        expect(nascosto(w, riga('allegati_massimo_per_elemento'))).toBe(false);
        expect(nascosto(w, riga('allegati_moderati_di_serie'))).toBe(true);
        expect(nascosto(w, riquadro('segnalazioni'))).toBe(false);
        expect(nascosto(w, riquadro('programma'))).toBe(true);
        expect(nascosto(w, riquadro('installazione'))).toBe(true);
        expect(conto(w)).toBe('1 impostazione');
    });

    test('maiuscole e accenti non contano', async () => {
        const w = monta();
        await cerca(w, 'CONDOMINI');

        expect(nascosto(w, riga('portale_condomini'))).toBe(false);
        expect(nascosto(w, riga('pianificatore_interno'))).toBe(true);
        expect(conto(w)).toBe('1 impostazione');
    });

    test('una parola che è anche nel titolo del riquadro lascia solo le righe che la hanno', async () => {
        const w = monta();
        await cerca(w, 'allegati');

        expect(nascosto(w, riga('allegati_moderati_di_serie'))).toBe(false);
        expect(nascosto(w, riga('allegati_massimo_per_elemento'))).toBe(false);
        expect(nascosto(w, riga('commenti_segnalazioni_moderati_di_serie'))).toBe(true);
        expect(conto(w)).toBe('2 impostazioni');
    });

    test('una parola che è solo nel titolo del riquadro lo lascia intero', async () => {
        const w = monta();
        await cerca(w, 'sicurezza');

        expect(nascosto(w, riga('errori_avviso_dalla_pagina'))).toBe(false);
        expect(nascosto(w, riga('due_fattori_obbligatoria_pannello'))).toBe(false);
        expect(conto(w)).toBe('2 impostazioni');
    });

    test('trova le frasi dei controlli per andare online', async () => {
        const w = monta();
        await cerca(w, 'server di posta');

        expect(nascosto(w, '[data-testid="per-andare-online"]')).toBe(false);
        expect(nascosto(w, riquadro('installazione'))).toBe(false);
        expect(conto(w)).toBe('0 impostazioni');
    });

    test('senza risultati lo dice, e la × la svuota', async () => {
        const w = monta();
        await cerca(w, 'zzz');

        expect(w.find('[data-stato-vuoto]').exists()).toBe(true);
        expect(conto(w)).toBe('0 impostazioni');

        await w.get('[data-azione="azzera-ricerca"]').trigger('click');
        expect(w.find('[data-stato-vuoto]').exists()).toBe(false);
        expect(conto(w)).toBe('19 impostazioni');
    });

    test('non cambia ciò che si salva', async () => {
        const prima = mandato(monta());
        const w = monta();
        await cerca(w, 'massimo');

        expect(mandato(w)).toEqual(prima);
    });
});

describe('impostazioniGenerali — «Per andare online» in un cassetto', () => {
    test('chiuso dice quanti controlli sono da sistemare; si apre verso il basso', async () => {
        const w = monta();
        const pulsante = w.get('[data-azione="apri-per-andare-online"]');

        expect(pulsante.attributes('type')).toBe('button');
        expect(pulsante.attributes('aria-expanded')).toBe('false');
        expect(w.get('[data-riassunto-online]').text()).toBe('2 da sistemare');
        expect(nascosto(w, '#controlli-per-andare-online')).toBe(true);

        await pulsante.trigger('click');

        expect(pulsante.attributes('aria-expanded')).toBe('true');
        expect(nascosto(w, '#controlli-per-andare-online')).toBe(false);
        expect(w.get('[data-controllo="posta"]').text()).toContain('Configura la posta');
    });

    test('dentro, un puntino per controllo al posto del badge; chi legge con la voce sente «A posto» o «Da sistemare»', async () => {
        const w = monta();
        await w.get('[data-azione="apri-per-andare-online"]').trigger('click');
        const elenco = w.get('#controlli-per-andare-online');

        expect(elenco.findAllComponents({ name: 'BadgeElenco' })).toHaveLength(0);
        expect(elenco.findAll('[data-pallino]').map((p) => p.attributes('data-pallino'))).toEqual(['da-sistemare', 'da-sistemare', 'a-posto']);
        expect(elenco.get('[data-pallino="a-posto"]').classes()).toContain('rounded-full');
        expect(w.get('[data-controllo="posta"] .sr-only').text()).toBe('Da sistemare:');
        expect(w.get('[data-controllo="cron"] .sr-only').text()).toBe('A posto:');
    });

    test('l\'indirizzo dice come si sistema; gli altri controlli no', async () => {
        const w = monta();

        // In un paragrafo solo: il secondo consiglio continua dopo il punto del primo, non va a capo.
        expect(w.get('[data-controllo="indirizzo"] [data-consigli]').text())
            .toBe('Su un server con un dominio: scrivi l\'indirizzo vero in «APP_URL» nel file «.env». Su questo computer: il portale si può spegnere.');
        expect(w.findAll('[data-controllo="indirizzo"] [data-consigli] li')).toHaveLength(0);
        expect(w.find('[data-controllo="posta"] [data-consigli]').exists()).toBe(false);
    });

    test('con tutto a posto lo dice', () => {
        const w = monta({ per_andare_online: [{ chiave: 'posta', a_posto: true, frase: 'La posta ha il suo server.', azione: null }] });

        expect(w.get('[data-riassunto-online]').text()).toBe('Tutto a posto');
    });
});

describe('impostazioniGenerali — l\'esito del salvataggio nella barra in basso', () => {
    test('riuscito: «Impostazioni salvate alle …» accanto al pulsante, e il messaggio in cima non si ripete', async () => {
        const salvate = { message: 'Le impostazioni generali sono state salvate con successo', type: 'success' };
        const w = monta({ flash: { message: salvate } });
        expect(esiti(w)).toHaveLength(0);

        await salvaConRisposta(w, salvate);

        expect(esiti(w).map((e) => e.text())).toEqual([expect.stringMatching(/^Impostazioni salvate alle \d\d:\d\d$/), expect.stringMatching(/^Impostazioni salvate alle /)]);
        expect(esiti(w)[0].attributes('role')).toBe('status');
        expect(w.findComponent({ name: 'Alert' }).exists()).toBe(false);
    });

    test('resta finché non si cambia di nuovo qualcosa', async () => {
        const salvate = { message: 'Salvate', type: 'success' };
        const w = monta({ flash: { message: salvate } });
        await salvaConRisposta(w, salvate);
        expect(esiti(w)).toHaveLength(2);

        (w.vm as unknown as { $: { setupState: { form: { app_name: string } } } }).$.setupState.form.app_name = 'Studio Rossi';
        await w.vm.$nextTick();

        expect(esiti(w)).toHaveLength(0);
        expect(w.findComponent({ name: 'Alert' }).exists()).toBe(false);
    });

    test('non riuscito: il messaggio del server in rosso, nella barra', async () => {
        const errore = { message: 'Errore durante il salvataggio delle impostazioni', type: 'error' };
        const w = monta({ flash: { message: errore } });
        await salvaConRisposta(w, errore);

        expect(esiti(w)[0].text()).toBe('Errore durante il salvataggio delle impostazioni');
        expect(esiti(w)[0].attributes('role')).toBe('alert');
        expect(esiti(w)[0].classes()).toContain('text-red-600');
    });

    test('un messaggio che non viene dal salvataggio resta in cima', () => {
        const w = monta({ flash: { message: { message: 'Aperture cancellate', type: 'success' } } });

        expect(w.findComponent({ name: 'Alert' }).props('message')).toBe('Aperture cancellate');
        expect(esiti(w)).toHaveLength(0);
    });
});
