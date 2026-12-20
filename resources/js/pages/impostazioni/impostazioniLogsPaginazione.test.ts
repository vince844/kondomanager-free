// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 464 (1) e Coda 465 — la pagina «Audit & Logs»: le pagine del registro delle email si sfogliano, e la scheda «Attività Sistema» non c'è finché
 * non ha dati.
 *
 * Coda 464 (1). I pulsanti della paginazione si disegnavano con `Link` senza che la pagina lo importasse: Vue lo cercava fra le proprietà dell'istanza,
 * non lo trovava, e il pulsante restava un `<button>` con un `href` che non porta da nessuna parte. Chi aveva più di dieci invii nel registro vedeva i
 * numeri di pagina e non poteva usarli. Le etichette di «precedente» e «successiva» arrivano nella lingua dell'applicazione e con le entità HTML
 * («&laquo; Precedente», «Successiva &raquo;»: `tests/Feature/Impostazioni/Beta1_112Giro3PreesistentiLogsTest.php`): la pagina le sostituisce con
 * «<» e «>» dalla posizione, non dalla parola inglese. Sulla prima pagina «precedente» non ha un indirizzo e non è un collegamento (un `<a href="#">`
 * ricaricherebbe la pagina a ogni clic).
 *
 * Dalla decisione 1046 il piede è la barra delle altre pagine (`BarraPaginazioneElenco`, come le segnalazioni): le frecce chiedono la pagina con i filtri
 * di adesso, e le etichette del paginatore non si leggono più. Restano le due garanzie: la pagina si sfoglia, e sulla prima «precedente» non porta da
 * nessuna parte.
 *
 * Coda 465. Il controller mandava `activityLogs` come stringa vuota (la query è commentata) e la scheda leggeva `activityLogs.data.length`: aprendola il
 * render lanciava un `TypeError`. La scheda non c'è più, e il controller non manda più la proprietà: la pagina si disegna con le sole props che il
 * controller manda adesso.
 *
 * La pagina è quella vera, con il layout finto; `Link` è quello di Inertia.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';

const get = vi.fn();
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    router: { get: (...a: unknown[]) => get(...a) },
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const Registri = (await import('./impostazioniLogs.vue')).default;

/** I link come li costruisce il paginatore con la lingua italiana, sulla prima di due pagine. */
const LINK_PRIMA_PAGINA = [
    { url: null, label: '&laquo; Precedente', active: false },
    { url: 'http://localhost/logs?mail_page=1', label: '1', active: true },
    { url: 'http://localhost/logs?mail_page=2', label: '2', active: false },
    { url: 'http://localhost/logs?mail_page=2', label: 'Successiva &raquo;', active: false },
];
/** E sulla seconda, l'ultima: «successiva» non ha un indirizzo. */
const LINK_ULTIMA_PAGINA = [
    { url: 'http://localhost/logs?mail_page=1', label: '&laquo; Precedente', active: false },
    { url: 'http://localhost/logs?mail_page=1', label: '1', active: false },
    { url: 'http://localhost/logs?mail_page=2', label: '2', active: true },
    { url: null, label: 'Successiva &raquo;', active: false },
];

const righe = (quante: number) => Array.from({ length: quante }, (_, i) => ({
    id: i + 1, recipient: `destinatario${i + 1}@studio.example`, subject: `Avviso ${i + 1}`, mailer: 'smtp', status: 'sent', error_message: null, sent_at: '2026-11-03T10:00:00Z',
}));

let pagina: VueWrapper | null = null;

/** Le props che `LogsController` manda: il registro delle email e la ricerca. Niente `activityLogs`. */
function apri(links: typeof LINK_PRIMA_PAGINA, paginaCorrente = 1) {
    pagina = mount(Registri, {
        props: {
            mailLogs: { data: righe(paginaCorrente === 1 ? 10 : 5), total: 15, current_page: paginaCorrente, last_page: 2, links },
            filters: { search: '' },
        } as never,
        global: {
            stubs: {
                AppLayout: { template: '<div><slot /></div>' },
            },
        },
    });

    return pagina;
}

afterEach(() => {
    pagina?.unmount();
    pagina = null;
    get.mockReset();
});

const freccia = (quale: string) => pagina!.find(`[data-testid="pagine-email"] [data-paginazione="${quale}"]`);

describe('le pagine del registro delle email si sfogliano (Coda 464), con la barra delle altre pagine (decisione 1046)', () => {
    test('il piede è la barra delle segnalazioni: le righe per pagina e le quattro frecce, senza numeri di pagina', () => {
        apri(LINK_PRIMA_PAGINA);

        const barra = pagina!.find('nav[data-testid="pagine-email"]');
        expect(barra.exists()).toBe(true);
        expect(barra.attributes('aria-label')).toBe('Pagine delle email');
        expect(barra.findAll('[data-paginazione]').map((b) => b.attributes('data-paginazione'))).toEqual(['prima', 'precedente', 'successiva', 'ultima']);
        expect(barra.find('[data-selettore-righe]').exists()).toBe(true);
        expect(pagina!.text()).not.toContain('Precedente');
        expect(pagina!.text()).not.toContain('Successiva');
        expect(pagina!.text()).not.toContain('&laquo;');
        expect(pagina!.text()).not.toContain('Pagina 1 di 2');
    });

    test('«successiva» chiede la seconda pagina, senza ricaricare la pagina', async () => {
        apri(LINK_PRIMA_PAGINA);

        await freccia('successiva').trigger('click');

        expect(get).toHaveBeenCalledTimes(1);
        const [rotta, dati, opzioni] = get.mock.calls[0];
        expect(rotta).toBe('/logs.index');
        expect(dati).toMatchObject({ mail_page: 2 });
        expect(opzioni).toMatchObject({ preserveState: true, preserveScroll: true });
    });

    test('la pagina si sfoglia con i filtri di adesso', async () => {
        pagina = mount(Registri, {
            props: {
                mailLogs: { data: righe(10), total: 15, current_page: 1, last_page: 2, links: LINK_PRIMA_PAGINA },
                filters: { search: 'rossi', status: 'failed', mailer: 'smtp', date_from: '', date_to: '', per_page: 25 },
            } as never,
            global: { stubs: { AppLayout: { template: '<div><slot /></div>' } } },
        });

        await freccia('ultima').trigger('click');

        expect(get.mock.calls[0][1]).toMatchObject({ search: 'rossi', status: 'failed', mailer: 'smtp', per_page: 25, mail_page: 2 });
    });

    test('sulla prima pagina «precedente» e «prima» sono spente e non chiedono niente', async () => {
        apri(LINK_PRIMA_PAGINA);

        expect(freccia('precedente').attributes('disabled')).toBeDefined();
        expect(freccia('prima').attributes('disabled')).toBeDefined();
        expect(freccia('precedente').attributes('href')).toBeUndefined();
        await freccia('precedente').trigger('click');
        expect(get).not.toHaveBeenCalled();
    });

    test('sull\'ultima pagina «successiva» è spenta, e «precedente» torna alla prima, senza il numero nell\'indirizzo', async () => {
        apri(LINK_ULTIMA_PAGINA, 2);

        expect(freccia('successiva').attributes('disabled')).toBeDefined();
        await freccia('precedente').trigger('click');
        expect(get.mock.calls[0][1].mail_page).toBeUndefined();
    });

    test('con una pagina sola la barra c\'è, con le frecce spente, come nelle altre pagine; senza email non c\'è', () => {
        pagina = mount(Registri, {
            props: {
                mailLogs: { data: righe(3), total: 3, current_page: 1, last_page: 1, links: [] },
                filters: { search: '' },
            } as never,
            global: { stubs: { AppLayout: { template: '<div><slot /></div>' } } },
        });

        expect(freccia('successiva').attributes('disabled')).toBeDefined();
        expect(freccia('precedente').attributes('disabled')).toBeDefined();
        pagina.unmount();
        pagina = mount(Registri, {
            props: { mailLogs: { data: [], total: 0, current_page: 1, last_page: 1, links: [] }, filters: { search: '' } } as never,
            global: { stubs: { AppLayout: { template: '<div><slot /></div>' } } },
        });
        expect(pagina.find('[data-testid="pagine-email"]').exists()).toBe(false);
    });

    test('la pagina dice che cosa mostra: le email e gli errori, non più l\'attività di sistema (Coda 465)', () => {
        apri(LINK_PRIMA_PAGINA);

        expect(pagina!.text()).not.toContain('attività di sistema');
        // Nella grafica nuova (decisione 1046) il sottotitolo non c'è più: lo dicono le card, «Le email nel registro» e «Gli errori da guardare».
        expect(pagina!.find('h1').text()).toBe('Registri');
        expect(pagina!.find('[data-card="email"]').text()).toContain('Le email nel registro');
        expect(pagina!.find('[data-card="errori"]').text()).toContain('Gli errori da guardare');
    });
});

describe('la scheda «Attività Sistema» non c\'è finché non ha dati (Coda 465)', () => {
    test('la pagina si disegna con le props che il controller manda adesso: la scheda dei registri delle email e le sue righe', () => {
        apri(LINK_PRIMA_PAGINA);

        const testo = pagina!.text();

        // 1.12.0-beta.14 (proposta 15 della bozza): la pagina si chiama «Registri», e le schede «Email» ed «Errori».
        expect(testo).toContain('Registri');
        expect(testo).not.toContain('Audit & Logs');
        expect(pagina!.find('[data-testid="scheda-email"]').text()).toContain('Email');
        expect(pagina!.find('[data-testid="scheda-errori"]').text()).toContain('Errori');
        expect(testo).toContain('destinatario1@studio.example');
        // Il contatore accanto a «Email» legge il totale del registro delle email.
        expect(pagina!.findAll('[role="tablist"] button')[0].text()).toContain('15');
    });

    test('non c\'è nessun pulsante «Attività Sistema», né il suo contatore, né la sua tabella', () => {
        apri(LINK_PRIMA_PAGINA);

        expect(pagina!.text()).not.toContain('Attività Sistema');
        expect(pagina!.text()).not.toContain('Nessuna attività registrata');
        // Le schede sono due dalla 1.12.0-beta.14: «Email» ed «Errori»; «Attività Sistema» no.
        expect(pagina!.findAll('[role="tablist"] button').map((b) => b.attributes('data-testid'))).toEqual(['scheda-email', 'scheda-errori']);
    });

    test('la prop «activityLogs» non è più fra quelle della pagina', () => {
        apri(LINK_PRIMA_PAGINA);

        const dichiarate = Object.keys((Registri as unknown as { props?: Record<string, unknown> }).props ?? {});

        expect(dichiarate).not.toContain('activityLogs');
    });
});
