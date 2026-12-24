// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le impostazioni generali: «Questa installazione», con i due interruttori «Portale dei condòmini» e «Pianificatore interno».
 *
 * - Le due card in alto dicono lo stato salvato: acceso o spento, e per il pianificatore l'ultimo giro.
 * - Ogni interruttore ha la «i» con l'esempio e la riga «Adesso: …», che cambia appena si muove; i due valori partono con «Salva impostazioni».
 * - Nel contenitore l'interruttore del pianificatore è fermo, con la frase; dove lo gestisce chi gestisce l'installazione non c'è.
 * - Col portale acceso, i controlli «Per andare online» con «A posto» o «Da sistemare» e l'azione che sistema; spento, non ci sono.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, shallowMount } from '@vue/test-utils';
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
    { chiave: 'indirizzo', a_posto: false, frase: 'L\'indirizzo «kondomanager.test» non si raggiunge da fuori: i link nelle email non si aprono.', azione: null },
    { chiave: 'posta', a_posto: false, frase: 'La posta non parte: manca il server di posta.', azione: { etichetta: 'Configura la posta', url: '/impostazioni/mail' } },
];

function monta(valori: Record<string, unknown> = {}) {
    pagina.props = {
        flash: {},
        can_register: false,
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
        ultimo_giro_del_pianificatore: null,
        per_andare_online: CONTROLLI,
        ...valori,
    };

    return shallowMount(ImpostazioniGenerali, {
        global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } },
    });
}

type Pagina = ReturnType<typeof monta>;
const riquadro = (w: Pagina, nome: string) => w.find(`[data-impostazione="${nome}"]`);
const interruttore = (w: Pagina, nome: string) => riquadro(w, nome).findComponent({ name: 'Switch' });
const card = (w: Pagina, nome: string) => w.find(`[data-card="${nome}"]`).findAll('p').map((p) => p.text().trim()).join(' ');

function mandato(w: Pagina): Record<string, unknown> {
    (w.vm as unknown as { $: { setupState: { submit: () => void } } }).$.setupState.submit();

    return vi.mocked(router.post).mock.calls.at(-1)![1] as Record<string, unknown>;
}

beforeEach(() => {
    vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
    vi.mocked(router.post).mockClear();
});

describe('impostazioniGenerali — «Questa installazione»', () => {
    test('col pianificatore fermo la terza card non dice «partono fra poco»', () => {
        expect(card(monta({ lavori_in_attesa: { quanti: 1, arretrato: false, gira: false } }), 'lavori')).toContain('aspettano il pianificatore')
        expect(card(monta({ lavori_in_attesa: { quanti: 1, arretrato: false, gira: true } }), 'lavori')).toContain('partono fra poco')
    })

    test('la terza card conta i lavori in attesa: lo zero è grigio, l\'arretrato lo dice', () => {
        expect(card(monta(), 'lavori')).toContain('niente è rimasto indietro')
        const w = monta({ lavori_in_attesa: { quanti: 12, arretrato: true } })
        expect(card(w, 'lavori')).toContain('12')
        expect(card(w, 'lavori')).toContain('non partono')
    })

    test('le card in alto dicono lo stato salvato', () => {
        const prima = new Date(Date.now() - 60_000 - 5_000).toISOString();
        const w = monta({ portale_condomini: false, pianificatore_interno: true, ultimo_giro_del_pianificatore: prima });

        expect(card(w, 'portale')).toContain('Portale dei condòmini Spento inviti e registrazione non si vedono');
        expect(card(w, 'pianificatore')).toContain('Pianificatore interno Acceso ultimo giro 1 minuto fa');
        expect(card(monta(), 'portale')).toContain('Acceso');
        expect(card(monta(), 'pianificatore')).toContain('Spento nessun cron fa partire i lavori');
    });

    test('ogni interruttore ha la «i» con l\'esempio e la riga «Adesso: …», che cambia appena si muove', async () => {
        const w = monta();

        expect(riquadro(w, 'portale_condomini').html()).toContain('info-portale');
        expect(riquadro(w, 'pianificatore_interno').html()).toContain('info-pianificatore');
        expect(w.find('[data-testid="adesso-portale"]').text()).toBe('Adesso: acceso. I condòmini entrano nel portale, si invitano e ricevono le comunicazioni pubblicate.');
        expect(w.find('[data-testid="adesso-pianificatore"]').text()).toContain('Adesso: spento.');

        interruttore(w, 'portale_condomini').vm.$emit('update:modelValue', false);
        interruttore(w, 'pianificatore_interno').vm.$emit('update:modelValue', true);
        await w.vm.$nextTick();

        expect(w.find('[data-testid="adesso-portale"]').text()).toBe('Adesso: spento. Una comunicazione si salva come bozza e non parte nessuna email. Chi ha già un account entra ancora nel portale.');
        expect(w.find('[data-testid="adesso-pianificatore"]').text()).toBe('Adesso: acceso. I lavori partono mentre usi il programma, senza un cron.');
        expect(mandato(w)).toMatchObject({ portale_condomini: false, pianificatore_interno: true, app_name: 'Studio Bianchi' });
    });

    test('senza i valori il portale parte acceso e il pianificatore spento', () => {
        expect(mandato(monta({ portale_condomini: undefined, pianificatore_interno: undefined }))).toMatchObject({ portale_condomini: true, pianificatore_interno: false });
    });

    test('nel contenitore l\'interruttore del pianificatore è fermo e lo dice', async () => {
        const w = monta({ pianificatore_interno_modo: 'contenitore' });

        expect(interruttore(w, 'pianificatore_interno').attributes('disabled')).toBeDefined();
        expect(w.find('[data-testid="adesso-pianificatore"]').text()).toBe('Qui il pianificatore lo fa girare il contenitore: non serve accenderlo.');
        expect(card(w, 'pianificatore')).toContain('Non serve lo fa girare il contenitore');

        interruttore(w, 'pianificatore_interno').vm.$emit('update:modelValue', true);
        await w.vm.$nextTick();
        expect(mandato(w)).toMatchObject({ pianificatore_interno: false });
    });

    test('dove lo gestisce chi gestisce l\'installazione l\'interruttore del pianificatore non c\'è', () => {
        const w = monta({ pianificatore_interno_modo: 'installazione' });

        expect(riquadro(w, 'pianificatore_interno').exists()).toBe(false);
        expect(riquadro(w, 'portale_condomini').exists()).toBe(true);
    });

    test('col portale acceso i controlli per andare online, con l\'azione; spento non ci sono', async () => {
        const w = monta();
        const online = w.find('[data-testid="per-andare-online"]');

        expect(online.exists()).toBe(true);
        expect(online.find('[data-controllo="indirizzo"]').text()).toContain('Da sistemare');
        expect(online.find('[data-controllo="indirizzo"]').text()).toContain('«kondomanager.test» non si raggiunge da fuori');
        expect(online.find('[data-azione="controllo-posta"]').attributes('href')).toBe('/impostazioni/mail');
        expect(online.find('[data-controllo="posta"]').text()).toContain('Configura la posta');

        interruttore(w, 'portale_condomini').vm.$emit('update:modelValue', false);
        await w.vm.$nextTick();
        expect(w.find('[data-testid="per-andare-online"]').exists()).toBe(false);

        const aPosto = monta({ per_andare_online: [{ chiave: 'posta', a_posto: true, frase: 'La posta ha il suo server.', azione: null }] });
        expect(aPosto.find('[data-controllo="posta"]').text()).toContain('A posto');
        expect(aPosto.find('[data-azione="controllo-posta"]').exists()).toBe(false);
    });
});

describe('impostazioniGenerali — la registrazione a portale spento e il contorno di chi arriva da un collegamento', () => {
    test('a portale spento la registrazione dice che resta chiusa; a portale acceso la riga non c\'è', async () => {
        const w = monta({ can_register: true });
        expect(w.find('[data-testid="adesso-registrazione"]').exists()).toBe(false);

        const casella = () => w.find('[data-testid="interruttore-registrazione"]');
        expect(casella().attributes('disabled')).toBe('false');

        interruttore(w, 'portale_condomini').vm.$emit('update:modelValue', false);
        await flushPromises();
        // L'interruttore è fermo, e la scelta resta com'era.
        expect(casella().attributes('disabled')).toBe('true');
        expect(mandato(w).user_frontend_registration).toBe(true);
        expect(w.find('[data-testid="adesso-registrazione"]').text())
            .toBe('Adesso: registrazione chiusa, perché il portale dei condòmini è spento. Quando il portale è acceso, torna a valere la tua scelta.');
    });

    test('arrivando da un collegamento la riga ha un contorno grigio, che sparisce dopo qualche secondo', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        window.location.hash = '#pianificatore-interno';
        try {
            const w = monta();
            await flushPromises();
            const riga = () => riquadro(w, 'pianificatore_interno').classes();
            expect(riga()).toContain('ring-slate-400');
            expect(riga()).not.toContain('ring-sky-400');
            expect(riquadro(w, 'portale_condomini').classes()).not.toContain('ring-2');

            vi.advanceTimersByTime(5000);
            await flushPromises();
            expect(riga()).not.toContain('ring-2');
        } finally {
            window.location.hash = '';
            vi.useRealTimers();
        }
    });
});
