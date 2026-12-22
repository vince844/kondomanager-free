// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'elenco degli utenti nella grafica nuova (decisione 950), montato con i dati che il server gli manda.
 *
 * Le tre card (Coda 398) mostrano i numeri del server e un clic **sostituisce** i filtri con il suo: «Email da
 * verificare» chiede i non verificati, «Sospesi» lo stato sospeso, «Tutti» toglie ogni filtro; le righe per pagina e
 * l'ordine restano, e si torna a pagina 1. La barra si riallinea a ciò che il server rimanda, senza richieste di
 * rimbalzo; aperta senza toccare niente, la pagina non manda niente. Sono i casi che prima fissavano
 * `ElencoUtenti.test.ts`, `UtentiStats.test.ts` e `DataTableToolbar.test.ts` della tabella.
 *
 * Le azioni in blocco (decisione 952): la casella su ogni card, la barra al posto dei filtri, la conferma con il numero
 * di chi la riceve prima di «Sospendi» e di «Invia l'accesso», «Riattiva» senza conferma. Col portale dei condòmini spento
 * la conferma di «Invia l'accesso» conta solo chi ha il pannello e dice prima perché gli altri restano fuori (D4 della tappa 16).
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { reactive } from 'vue';

const inertia = vi.hoisted(() => ({ get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn() }));
const pagina = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    router: inertia,
    usePage: () => pagina,
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const ElencoUtenti = (await import('./ElencoUtenti.vue')).default;
const MenuFiltriAGruppi = (await import('@/components/MenuFiltriAGruppi.vue')).default;
const FiltroDalAl = (await import('@/components/FiltroDalAl.vue')).default;
const MenuFiltroSelect = (await import('@/components/MenuFiltroSelect.vue')).default;

const meta = { current_page: 1, per_page: 40, last_page: 1, total: 7 };
const stats = { totale: 7, da_verificare: 3, sospesi: 2 };
const passa = { template: '<div><slot /></div>' };

const anna = {
    id: 1, name: 'Anna Bianchi', email: 'anna@example.com', suspended_at: null, email_verified_at: '2026-10-01',
    last_login_at: null, roles: ['collaboratore'], permissions: [], anagrafica: null, gestibile: true,
};

/** La pagina come la apre il server, con i filtri dati nell'indirizzo. */
function apri(filters: Record<string, unknown> = {}, altro: Record<string, unknown> = {}) {
    pagina.props = reactive({
        filters, meta, sort: 'last_login_at', direction: 'desc', stats,
        ruoliDisponibili: [{ value: 'collaboratore', label: 'Collaboratore' }, { value: 'utente', label: 'Utente' }],
        auth: { user: { roles: ['amministratore'], permissions: ['Crea utenti', 'Modifica utenti'] } },
        flash: {},
        ...altro,
    });

    return mount(ElencoUtenti, {
        props: { users: [anna], meta, stats, filters, ruoliDisponibili: pagina.props.ruoliDisponibili as never, sort: 'last_login_at', direction: 'desc', ...altro } as never,
        global: {
            mocks: { route: (nome: string) => `/${nome}` },
            stubs: {
                AppLayout: passa,
                UtentiLayout: { template: '<div><slot name="azioni" /><slot /></div>' },
                Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
                Popover: passa, PopoverTrigger: passa, PopoverContent: passa,
                CardUtente: {
                    props: { utente: Object, scelto: Boolean, sceglibile: Boolean },
                    emits: ['scegli', 'reinvita'],
                    template: '<article data-card-utente :data-scelto="scelto ? \'si\' : \'no\'">{{ utente.name }}<button v-if="sceglibile" type="button" data-scegli @click="$emit(\'scegli\', utente)" /><button type="button" data-reinvita-dalla-card @click="$emit(\'reinvita\', utente)" /></article>',
                },
                // Il pulsante della conferma chiude la finestra e poi conferma, nell'ordine di `AlertDialogAction`.
                ConfirmDialog: {
                    props: ['modelValue', 'title', 'description', 'confirmText', 'cancelText', 'variant', 'disabled'],
                    emits: ['confirm', 'update:modelValue'],
                    template: '<div v-if="modelValue" data-conferma :data-variant="variant"><h2>{{ title }}</h2><p>{{ description }}</p><button data-conferma-ok :disabled="disabled" @click="$emit(\'update:modelValue\', false); $emit(\'confirm\')">{{ confirmText }}</button><button data-conferma-no @click="$emit(\'update:modelValue\', false)">{{ cancelText }}</button></div>',
                },
                // Il calendario ha i suoi menu del mese e dell'anno: qui l'unico menu è quello dell'ordine.
                CampoGiorno: true,
                FinestraPermessi: true, BarraPaginazioneElenco: true,
            },
        },
    });
}

type Elenco = ReturnType<typeof apri>;

const card = (elenco: Elenco, chiave: string) => elenco.get(`[data-card="${chiave}"]`);
const parametri = () => inertia.get.mock.calls.at(-1)![1] as Record<string, unknown>;

/** Il server risponde: rimanda i filtri della richiesta, validati, come nuove props della pagina. */
function ilServerRisponde(elenco: () => Elenco) {
    inertia.get.mockImplementation(async (_url: string, richiesta: Record<string, unknown>, opzioni?: { onSuccess?: () => void; onFinish?: () => void }) => {
        const filtri = Object.fromEntries(Object.entries(richiesta).filter(([chiave]) => ['name', 'roles', 'stato', 'verifica', 'dal', 'al'].includes(chiave)));
        (pagina.props as Record<string, unknown>).filters = filtri;
        await elenco().setProps({ filters: filtri });
        opzioni?.onSuccess?.();
        opzioni?.onFinish?.();
    });
}

beforeEach(() => {
    vi.useFakeTimers();
    Object.values(inertia).forEach((f) => f.mockReset());
});

afterEach(() => {
    vi.useRealTimers();
});

describe('le tre card dei numeri (Coda 398)', () => {
    test('mostrano i numeri del server; senza filtri è accesa «Tutti»', () => {
        const elenco = apri();

        expect(card(elenco, 'tutti').text()).toContain('7');
        expect(card(elenco, 'da_verificare').text()).toContain('Email da verificare');
        expect(card(elenco, 'da_verificare').text()).toContain('3');
        expect(card(elenco, 'sospesi').text()).toContain('2');
        expect(card(elenco, 'tutti').attributes('aria-pressed')).toBe('true');
    });

    test('aperta senza toccare niente non manda nessuna richiesta, con i filtri accesi nell\'indirizzo', async () => {
        apri({ name: 'Anna', stato: ['sospeso'] });
        await vi.advanceTimersByTimeAsync(1000);

        expect(inertia.get).not.toHaveBeenCalled();
    });

    test('«Email da verificare» chiede i non verificati e toglie nome, ruolo e stato', async () => {
        await card(apri({ name: 'Anna', roles: ['utente'], stato: ['attivo'] }), 'da_verificare').trigger('click');

        expect(parametri()).toMatchObject({ verifica: ['non_verificato'], page: 1 });
        expect(parametri()).not.toHaveProperty('name');
        expect(parametri()).not.toHaveProperty('roles');
        expect(parametri()).not.toHaveProperty('stato');
    });

    test('«Sospesi» chiede lo stato sospeso e toglie «Verifica»', async () => {
        await card(apri({ verifica: ['verificato'] }), 'sospesi').trigger('click');

        expect(parametri()).toMatchObject({ stato: ['sospeso'] });
        expect(parametri()).not.toHaveProperty('verifica');
    });

    test('«Tutti» toglie ogni filtro', async () => {
        await card(apri({ name: 'Anna', verifica: ['non_verificato'] }), 'tutti').trigger('click');

        expect(Object.keys(parametri()).filter((k) => ['name', 'roles', 'stato', 'verifica'].includes(k))).toEqual([]);
    });

    test('il clic tiene le righe per pagina e l\'ordine, e torna a pagina 1', async () => {
        await card(apri(), 'sospesi').trigger('click');

        expect(parametri()).toMatchObject({ per_page: 40, sort: 'last_login_at', direction: 'desc', page: 1 });
    });

    test('un secondo clic sulla card accesa torna a «Tutti»', async () => {
        await card(apri({ stato: ['sospeso'] }), 'sospesi').trigger('click');

        expect(Object.keys(parametri())).not.toContain('stato');
    });

    test('a risposta arrivata la barra mostra il filtro della card e il nome cercato prima sparisce', async () => {
        let elenco!: Elenco;
        ilServerRisponde(() => elenco);
        elenco = apri({ name: 'Anna' });

        await card(elenco, 'da_verificare').trigger('click');
        await vi.advanceTimersByTimeAsync(1000);

        expect((elenco.get('[data-campo="cerca-utenti"]').element as HTMLInputElement).value).toBe('');
        expect(elenco.find('[data-chip-voce="verifica:non_verificato"]').exists()).toBe(true);
        expect(card(elenco, 'da_verificare').attributes('aria-pressed')).toBe('true');
        expect(inertia.get).toHaveBeenCalledTimes(1);
    });

    test('dopo un clic su una card, toccare un altro filtro tiene quello della card', async () => {
        let elenco!: Elenco;
        ilServerRisponde(() => elenco);
        elenco = apri();

        await card(elenco, 'sospesi').trigger('click');
        await elenco.get('[data-opzione-ruolo="utente"]').trigger('click');

        expect(parametri()).toMatchObject({ stato: ['sospeso'], roles: ['utente'] });
    });

    test('i numeri delle card seguono quelli che il server manda dopo una verifica tolta (Coda 416)', async () => {
        const elenco = apri();
        await elenco.setProps({ stats: { totale: 7, da_verificare: 4, sospesi: 2 } });

        expect(card(elenco, 'da_verificare').get('[data-numero]').text()).toBe('4');
    });
});

describe('la barra: ricerca, ruoli, «Filtri», ordine', () => {
    test('la ricerca per nome parte dopo la pausa, a pagina 1, e tiene gli altri filtri', async () => {
        const elenco = apri({ verifica: ['non_verificato'] });
        await elenco.get('[data-campo="cerca-utenti"]').setValue('  Mario ');
        await vi.advanceTimersByTimeAsync(400);

        expect(inertia.get).toHaveBeenCalledTimes(1);
        expect(parametri()).toMatchObject({ name: 'Mario', verifica: ['non_verificato'], page: 1 });
    });

    test('scrivere mentre la richiesta è in corso non si perde', async () => {
        let elenco!: Elenco;
        elenco = apri();
        await elenco.get('[data-campo="cerca-utenti"]').setValue('Mar');
        await vi.advanceTimersByTimeAsync(400);
        await elenco.get('[data-campo="cerca-utenti"]').setValue('Mario');

        // Il server risponde alla prima ricerca: il nome che rimanda è quello già inviato, e la barra non lo riscrive.
        (pagina.props as Record<string, unknown>).filters = { name: 'Mar' };
        await elenco.setProps({ filters: { name: 'Mar' } });

        expect((elenco.get('[data-campo="cerca-utenti"]').element as HTMLInputElement).value).toBe('Mario');
    });

    test('scegliere un ruolo manda `roles`, e il secondo si aggiunge', async () => {
        const elenco = apri({ roles: ['collaboratore'] });
        await elenco.get('[data-opzione-ruolo="utente"]').trigger('click');

        expect(parametri()).toMatchObject({ roles: ['collaboratore', 'utente'], page: 1 });
    });

    test('«Filtri» manda lo stato e la verifica; tutti e due i valori vanno così come sono', async () => {
        const elenco = apri();
        elenco.findComponent(MenuFiltriAGruppi).vm.$emit('update:modelValue', ['stato:attivo', 'verifica:verificato', 'verifica:non_verificato']);
        await elenco.vm.$nextTick();

        expect(parametri()).toMatchObject({ stato: ['attivo'], verifica: ['verificato', 'non_verificato'] });
    });

    test('la barra nasce con i filtri dell\'indirizzo: le etichette e «Azzera filtri»', () => {
        const elenco = apri({ roles: ['utente'], stato: ['sospeso'], verifica: ['non_verificato'] });

        expect(elenco.find('[data-chip-ruolo="utente"]').exists()).toBe(true);
        expect(elenco.find('[data-chip-voce="stato:sospeso"]').exists()).toBe(true);
        expect(elenco.find('[data-chip-voce="verifica:non_verificato"]').exists()).toBe(true);
        expect(elenco.find('[data-azione="azzera-filtri"]').exists()).toBe(true);
    });

    test('senza filtri non c\'è «Azzera filtri»', () => {
        expect(apri().find('[data-azione="azzera-filtri"]').exists()).toBe(false);
    });

    test('«Azzera filtri» toglie tutto, anche la verifica', async () => {
        await apri({ roles: ['utente'], verifica: ['non_verificato'] }).get('[data-azione="azzera-filtri"]').trigger('click');

        expect(Object.keys(parametri()).filter((k) => ['name', 'roles', 'stato', 'verifica'].includes(k))).toEqual([]);
    });

    test('togliere un\'etichetta toglie solo quel filtro', async () => {
        const elenco = apri({ stato: ['sospeso'], verifica: ['non_verificato'] });
        await elenco.get('[data-chip-voce="stato:sospeso"] button').trigger('click');

        expect(parametri()).toMatchObject({ verifica: ['non_verificato'] });
        expect(parametri()).not.toHaveProperty('stato');
    });

    test('l\'ordine manda la colonna e il verso, a pagina 1', async () => {
        const elenco = apri();
        elenco.findComponent(MenuFiltroSelect).vm.$emit('update:modelValue', 'name:desc');
        await elenco.vm.$nextTick();

        expect(parametri()).toMatchObject({ sort: 'name', direction: 'desc', page: 1 });
    });

    test('si ordina per data di registrazione, dalla più recente e dalla più vecchia', async () => {
        const elenco = apri();
        const ordine = elenco.findComponent(MenuFiltroSelect);
        expect((ordine.props('options') as { value: string; label: string }[]).filter((o) => o.value.startsWith('created_at'))).toEqual([
            { value: 'created_at:desc', label: 'Registrazione, la più recente' },
            { value: 'created_at:asc', label: 'Registrazione, la più vecchia' },
        ]);
        ordine.vm.$emit('update:modelValue', 'created_at:desc');
        await elenco.vm.$nextTick();

        expect(parametri()).toMatchObject({ sort: 'created_at', direction: 'desc', page: 1 });
    });

    describe('il filtro per data di registrazione', () => {
        const scelti = (elenco: Elenco) => elenco.findAll('[data-chip-data] > span').map((c) => c.text());

        test('un giorno scelto parte a pagina 1 e tiene gli altri filtri; «Filtri» lo conta', async () => {
            const elenco = apri({ stato: ['attivo'] });
            elenco.findComponent(FiltroDalAl).vm.$emit('date', { dal: '2026-01-01', al: '' });
            await elenco.vm.$nextTick();

            expect(parametri()).toMatchObject({ dal: '2026-01-01', stato: ['attivo'], page: 1 });
            expect(parametri()).not.toHaveProperty('al');
            expect(scelti(elenco)).toEqual(['Registrazione: dal 01/01/2026']);
            expect(elenco.get('[data-filtri-accesi]').text()).toBe('2');
        });

        test('la barra nasce con i giorni dell\'indirizzo; togliere un\'etichetta toglie solo quel giorno', async () => {
            const elenco = apri({ dal: '2026-01-01', al: '2026-06-30' });
            expect(scelti(elenco)).toEqual(['Registrazione: dal 01/01/2026', 'Registrazione: al 30/06/2026']);
            await elenco.get('[data-chip-data="al"] button').trigger('click');

            expect(parametri()).toMatchObject({ dal: '2026-01-01' });
            expect(parametri()).not.toHaveProperty('al');
        });

        test('una card dei numeri, «Azzera filtri» e «Pulisci» li tolgono; con un giorno scelto «Tutti» non è accesa', async () => {
            const aperto = { dal: '2026-01-01', al: '2026-06-30' };
            expect(card(apri(aperto), 'tutti').attributes('aria-pressed')).toBe('false');
            const modi: [string, (e: Elenco) => Promise<unknown>][] = [
                ['la card', (e) => card(e, 'sospesi').trigger('click')],
                ['«Azzera filtri»', (e) => e.get('[data-azione="azzera-filtri"]').trigger('click')],
                ['«Pulisci»', (e) => e.get('[data-pulisci-filtri]').trigger('click')],
            ];
            for (const [modo, premi] of modi) {
                inertia.get.mockReset();
                await premi(apri(aperto));
                expect(Object.keys(parametri()).filter((k) => ['dal', 'al'].includes(k)), modo).toEqual([]);
            }
        });
    });

    test('il conteggio dice gli utenti trovati', () => {
        expect(apri().get('[data-conteggio-utenti]').text()).toBe('7 utenti');
    });
});

describe('i comandi della pagina', () => {
    test('«Nuovo utente» c\'è con «Crea utenti»', () => {
        expect(apri().find('[data-azione="nuovo-utente"]').exists()).toBe(true);
    });

    test('senza «Crea utenti» «Nuovo utente» non c\'è', () => {
        expect(apri({}, { auth: { user: { roles: ['Segreteria'], permissions: ['Visualizza utenti'] } } }).find('[data-azione="nuovo-utente"]').exists()).toBe(false);
    });

    test('nessun utente con i filtri accesi lo dice, e invita a toglierli', async () => {
        const elenco = apri({ name: 'Zeno' });
        await elenco.setProps({ users: [] });

        expect(elenco.get('[data-stato-vuoto]').text()).toContain('Nessun utente con questi filtri');
    });
});

describe('le azioni in blocco (decisione 952)', () => {
    const bruno = { ...anna, id: 2, name: 'Bruno Neri', email: 'bruno@example.com', suspended_at: '2026-11-01', last_login_at: '2026-10-20T10:00:00Z' };
    const io = { ...anna, id: 3, name: 'Zeno Amministratore', email: 'zeno@example.com', roles: ['amministratore'], is_self: true };
    const amministratore = { auth: { user: { roles: ['amministratore'], permissions: ['Modifica utenti', 'Sospendi utenti'] } } };

    const conTre = () => apri({}, { users: [anna, bruno, io], ...amministratore });
    const pulsanti = (elenco: Elenco) => elenco.findAll('[data-azione-blocco]').map((b) => b.attributes('data-azione-blocco'));

    test('ogni card ha la casella; scelta una, la barra delle azioni prende il posto dei filtri', async () => {
        const elenco = conTre();
        expect(elenco.find('[data-barra-blocco]').exists()).toBe(false);
        expect(elenco.find('[data-scegli-tutti]').exists()).toBe(true);

        await elenco.findAll('[data-card-utente] [data-scegli]')[0].trigger('click');

        expect(elenco.get('[data-barra-blocco]').get('[data-quanti-scelti]').text()).toBe('1 selezionato');
        expect(elenco.find('[data-campo="cerca-utenti"]').exists()).toBe(false);
        expect(elenco.findAll('[data-card-utente]').map((c) => c.attributes('data-scelto'))).toEqual(['si', 'no', 'no']);
        expect(pulsanti(elenco)).toEqual(['sospendi', 'accesso', 'esporta']);
    });

    test('«Seleziona tutti» sceglie le card della pagina; «Togli la selezione» torna ai filtri', async () => {
        const elenco = conTre();
        await elenco.get('[data-scegli-tutti]').trigger('click');

        expect(elenco.get('[data-quanti-scelti]').text()).toBe('3 selezionati');
        expect(pulsanti(elenco)).toEqual(['sospendi', 'riattiva', 'accesso', 'esporta']);

        await elenco.get('[data-annulla-scelta]').trigger('click');
        expect(elenco.find('[data-barra-blocco]').exists()).toBe(false);
        expect(elenco.find('[data-campo="cerca-utenti"]').exists()).toBe(true);
    });

    test('«Sospendi» chiede conferma con il numero di chi la riceve; confermare manda gli id scelti', async () => {
        const elenco = conTre();
        await elenco.get('[data-scegli-tutti]').trigger('click');
        await elenco.get('[data-azione-blocco="sospendi"]').trigger('click');

        const conferma = elenco.get('[data-conferma]');
        expect(conferma.get('h2').text()).toBe('Sospendere 1 utente?');
        expect(conferma.get('p').text()).toContain('2 dei selezionati restano come sono');
        expect(conferma.attributes('data-variant')).toBe('destructive');
        expect(inertia.post).not.toHaveBeenCalled();

        await conferma.get('[data-conferma-ok]').trigger('click');

        expect(inertia.post).toHaveBeenCalledWith(
            '/utenti.sospendi-in-blocco',
            { ids: [1, 2, 3] },
            expect.objectContaining({ only: ['users', 'stats', 'meta', 'flash'], preserveScroll: true }),
        );

        (inertia.post.mock.calls[0][2] as { onFinish: () => void }).onFinish();
        await elenco.vm.$nextTick();
        expect(elenco.find('[data-conferma]').exists()).toBe(false);
    });

    test('«Riattiva» parte senza conferma, come nella card', async () => {
        const elenco = conTre();
        await elenco.findAll('[data-card-utente] [data-scegli]')[1].trigger('click');
        await elenco.get('[data-azione-blocco="riattiva"]').trigger('click');

        expect(elenco.find('[data-conferma]').exists()).toBe(false);
        expect(inertia.post).toHaveBeenCalledWith('/utenti.riattiva-in-blocco', { ids: [2] }, expect.objectContaining({ only: ['users', 'stats', 'meta', 'flash'] }));
    });

    test('«Invia l\'accesso» dice quanto vale il link e chi resta fuori; «Annulla» non manda niente', async () => {
        const elenco = conTre();
        await elenco.get('[data-scegli-tutti]').trigger('click');
        await elenco.get('[data-azione-blocco="accesso"]').trigger('click');

        const conferma = elenco.get('[data-conferma]');
        expect(conferma.get('h2').text()).toBe('Inviare l’accesso a 1 utente?');
        expect(conferma.get('p').text()).toContain('vale tre giorni');
        expect(conferma.get('p').text()).toContain('2 dei selezionati restano fuori');
        expect(conferma.get('[data-conferma-ok]').text()).toBe('Invia a 1 utente');

        await conferma.get('[data-conferma-no]').trigger('click');
        expect(elenco.find('[data-conferma]').exists()).toBe(false);
        expect(inertia.post).not.toHaveBeenCalled();
    });

    test('confermato, «Invia l\'accesso» manda l\'accesso e non «Sospendi», anche se la finestra si chiude prima', async () => {
        const elenco = conTre();
        await elenco.get('[data-scegli-tutti]').trigger('click');
        await elenco.get('[data-azione-blocco="accesso"]').trigger('click');
        await elenco.get('[data-conferma-ok]').trigger('click');

        expect(inertia.post).toHaveBeenCalledTimes(1);
        expect(inertia.post.mock.calls[0][0]).toBe('/utenti.accesso-in-blocco');
    });

    test('«Esporta CSV» è un collegamento al file, senza permessi in più', async () => {
        const elenco = apri({}, { users: [anna, bruno], auth: { user: { roles: ['Segreteria'], permissions: ['Visualizza utenti'] } } });
        await elenco.get('[data-scegli-tutti]').trigger('click');

        expect(pulsanti(elenco)).toEqual(['esporta']);
        expect(elenco.get('[data-azione-blocco="esporta"]').attributes('href')).toBe('/utenti.esporta-in-blocco');
    });
});

describe('«Invia l\'accesso» in blocco col portale dei condòmini spento (D4 della tappa 16)', () => {
    const PANNELLO = [{ name: 'Accesso pannello amministratore' }];
    const SPENTO = { acceso: false, riga: 'Il portale dei condòmini è spento: l\'invito al condòmino non parte. Per mandarlo accendi il portale in Impostazioni generali.', url_interruttore: '/impostazioni/generali' };
    const ACCESO = { acceso: true, riga: null, url_interruttore: '/impostazioni/generali' };
    const amministratore = { auth: { user: { roles: ['amministratore'], permissions: ['Modifica utenti'] } } };
    const entrato = '2026-10-20T10:00:00Z';

    // Il caso della prova a video: uno dello studio già entrato, un condòmino già entrato e due condòmini mai entrati.
    const carla = { ...anna, id: 11, name: 'Carla Studio', permissions: PANNELLO, last_login_at: entrato };
    const bruno = { ...anna, id: 12, name: 'Bruno Neri', roles: ['utente'], last_login_at: entrato };
    const dario = { ...anna, id: 13, name: 'Dario Galli', roles: ['utente'] };
    const elena = { ...anna, id: 14, name: 'Elena Riva', roles: ['utente'] };
    const quattro = [carla, bruno, dario, elena];
    // Uno dello studio mai entrato: lui l'email la riceve anche col portale spento.
    const franco = { ...anna, id: 15, name: 'Franco Studio', permissions: PANNELLO };

    async function chiedi(users: unknown[], portale: unknown) {
        const elenco = apri({}, { users, portale, ...amministratore });
        await elenco.get('[data-scegli-tutti]').trigger('click');
        await elenco.get('[data-azione-blocco="accesso"]').trigger('click');

        return elenco;
    }

    test('nessuno lo riceve: la finestra lo dice prima, non conta nessuno da inviare e non manda niente', async () => {
        const elenco = await chiedi(quattro, SPENTO);
        const conferma = elenco.get('[data-conferma]');

        expect(conferma.get('h2').text()).toBe('L’email del primo accesso non parte');
        expect(conferma.get('p').text()).toBe(
            '3 dei selezionati restano fuori: il portale dei condòmini è spento e l’invito ai condòmini non parte. Per mandarlo accendi il portale in Impostazioni generali.'
            + ' Un altro resta fuori: chi è già entrato riceve l’accesso dalla sua card.',
        );
        expect(conferma.get('[data-conferma-ok]').attributes('disabled')).toBeDefined();
        expect(conferma.get('[data-conferma-no]').text()).toBe('Chiudi');

        await conferma.get('[data-conferma-ok]').trigger('click');
        expect(inertia.post).not.toHaveBeenCalled();
    });

    test('scelti solo condòmini mai entrati: la frase del portale e basta', async () => {
        const elenco = await chiedi([dario, elena], SPENTO);

        expect(elenco.get('[data-conferma] h2').text()).toBe('L’email del primo accesso non parte');
        expect(elenco.get('[data-conferma] p').text()).toBe(
            'Il portale dei condòmini è spento e l’invito ai condòmini non parte. Per mandarlo accendi il portale in Impostazioni generali.',
        );
    });

    test('a chi ha il pannello parte: conta solo lui, e dice perché il condòmino resta fuori', async () => {
        const elenco = await chiedi([franco, dario, carla], SPENTO);
        const conferma = elenco.get('[data-conferma]');

        expect(conferma.get('h2').text()).toBe('Inviare l’accesso a 1 utente?');
        expect(conferma.get('p').text()).toBe(
            'Riceve l’email del primo accesso, con il link per scegliere la password: vale tre giorni.'
            + ' Uno dei selezionati resta fuori: il portale dei condòmini è spento e l’invito a un condòmino non parte. Per mandarlo accendi il portale in Impostazioni generali.'
            + ' Un altro resta fuori: chi è già entrato riceve l’accesso dalla sua card.',
        );
        expect(conferma.get('[data-conferma-ok]').text()).toBe('Invia a 1 utente');
        expect(conferma.get('[data-conferma-ok]').attributes('disabled')).toBeUndefined();
        expect(conferma.get('[data-conferma-no]').text()).toBe('Annulla');

        await conferma.get('[data-conferma-ok]').trigger('click');
        expect(inertia.post.mock.calls[0][0]).toBe('/utenti.accesso-in-blocco');
    });

    test('col portale acceso la finestra di oggi, uguale', async () => {
        const elenco = await chiedi(quattro, ACCESO);
        const conferma = elenco.get('[data-conferma]');

        expect(conferma.get('h2').text()).toBe('Inviare l’accesso a 2 utenti?');
        expect(conferma.get('p').text()).toBe(
            'Ricevono l’email del primo accesso, con il link per scegliere la password: vale tre giorni. 2 dei selezionati restano fuori: chi è già entrato riceve l’accesso dalla sua card.',
        );
        expect(conferma.get('[data-conferma-ok]').text()).toBe('Invia a 2 utenti');
        expect(conferma.get('[data-conferma-ok]').attributes('disabled')).toBeUndefined();
        expect(conferma.get('[data-conferma-no]').text()).toBe('Annulla');
    });
});

describe('«Invia di nuovo l\'accesso» dalla card col portale dei condòmini spento (Coda 1160)', () => {
    const PANNELLO = [{ name: 'Accesso pannello amministratore' }];
    const RIGA = 'Il portale dei condòmini è spento: l\'invito al condòmino non parte. Per mandarlo accendi il portale in Impostazioni generali.';
    const SPENTO = { acceso: false, riga: RIGA, url_interruttore: '/impostazioni/generali' };
    const ACCESO = { acceso: true, riga: null, url_interruttore: '/impostazioni/generali' };
    const amministratore = { auth: { user: { roles: ['amministratore'], permissions: ['Modifica utenti'] } } };
    const dario = { ...anna, id: 13, name: 'Dario Galli', roles: ['utente'] };
    const franco = { ...anna, id: 15, name: 'Franco Studio', permissions: PANNELLO };

    async function reinvita(utente: { id: number }, portale: unknown) {
        const elenco = apri({}, { users: [utente], portale, ...amministratore });
        await elenco.get('[data-reinvita-dalla-card]').trigger('click');

        return elenco;
    }

    test('al condòmino la finestra non promette l\'email: dice la riga del server e non manda niente', async () => {
        const elenco = await reinvita(dario, SPENTO);
        const conferma = elenco.get('[data-conferma]');

        expect(conferma.get('h2').text()).toBe('L’invito a Dario Galli non parte');
        expect(conferma.get('p').text()).toBe(RIGA);
        expect(conferma.text()).not.toContain('riceverà una email');
        expect(conferma.get('[data-conferma-ok]').attributes('disabled')).toBeDefined();
        expect(conferma.get('[data-conferma-no]').text()).toBe('Chiudi');

        await conferma.get('[data-conferma-ok]').trigger('click');
        expect(inertia.post).not.toHaveBeenCalled();
    });

    test('a chi ha il pannello, e col portale acceso, la finestra di sempre', async () => {
        for (const [utente, portale] of [[franco, SPENTO], [dario, ACCESO]] as const) {
            const elenco = await reinvita(utente, portale);
            const conferma = elenco.get('[data-conferma]');

            expect(conferma.get('h2').text()).toBe('users.dialogs.invite_user_title');
            expect(conferma.get('[data-conferma-ok]').attributes('disabled')).toBeUndefined();
            expect(conferma.get('[data-conferma-no]').text()).toBe('Annulla');
            elenco.unmount();
        }
    });
});
