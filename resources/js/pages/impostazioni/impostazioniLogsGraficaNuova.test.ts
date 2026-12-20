// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La pagina «Registri» nella grafica nuova (decisione 1046), con le props come le manda `LogsController`:
 * - in alto «‹ Impostazioni» e «Guida» nera; niente «Storia», perché la pagina non cambia niente; il titolo solo per chi legge con lo schermo;
 * - tre card con i numeri: le email nel registro, gli errori da guardare (in rosso se ce ne sono), quanto restano gli errori; le prime due aprono la loro scheda;
 * - le schede sottolineate, con `aria-selected`;
 * - la scheda «Email» fatta come «Errori»: i menu dell'elenco delle segnalazioni (decisione 1050 (5); prima vSelect), lo stato scritto in un badge, «Invio con» con le parole della pagina della posta, le pagine con ‹ ›.
 * Le prove di prima (il motivo, le pagine, la scheda «Errori») restano nei loro file.
 */
import { readFileSync } from 'node:fs';
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import MenuFiltroSelect from '@/components/MenuFiltroSelect.vue';
import CampoGiorno from '@/components/CampoGiorno.vue';
import BarraPaginazioneElenco from '@/components/BarraPaginazioneElenco.vue';

const get = vi.fn();
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    router: { get: (...a: unknown[]) => get(...a) },
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Registri = (await import('./impostazioniLogs.vue')).default;
const SORGENTE = readFileSync('resources/js/pages/impostazioni/impostazioniLogs.vue', 'utf8');

const RIGHE = [
    { id: 1, recipient: 'rossi@studio.example', subject: 'Convocazione', mailer: 'smtp', status: 'sent', error_message: null, sent_at: '2026-11-03T10:00:00Z' },
    { id: 2, recipient: 'bianchi@studio.example', subject: 'Sollecito', mailer: 'phpmail', status: 'sent', error_message: null, sent_at: '2026-11-03T09:30:00Z' },
    { id: 3, recipient: 'verdi@studio.example', subject: 'Avviso', mailer: 'log', status: 'logged', error_message: null, sent_at: '2026-11-03T09:00:00Z' },
    { id: 4, recipient: 'neri@studio.example', subject: 'Rata', mailer: 'smtp', status: 'failed', error_message: 'Connection refused', sent_at: '2026-11-03T08:00:00Z' },
    { id: 5, recipient: 'gialli@studio.example', subject: 'Verbale', mailer: 'sendmail', status: 'sent', error_message: null, sent_at: '2026-11-02T08:00:00Z' },
    { id: 6, recipient: 'blu@studio.example', subject: 'Prova', mailer: 'mailgun', status: 'sent', error_message: null, sent_at: '2026-11-01T08:00:00Z' },
];
const DUE_PAGINE = [
    { url: null, label: '&laquo; Precedente', active: false },
    { url: 'http://localhost/logs?mail_page=1', label: '1', active: true },
    { url: 'http://localhost/logs?mail_page=2', label: '2', active: false },
    { url: 'http://localhost/logs?mail_page=2', label: 'Successiva &raquo;', active: false },
];

let pagina: VueWrapper | null = null;

function apri(altro: Record<string, unknown> = {}) {
    pagina = mount(Registri, {
        attachTo: document.body,
        props: {
            mailLogs: { data: RIGHE, total: 118, current_page: 1, last_page: 2, links: DUE_PAGINE },
            filters: { search: '', status: 'tutti', mailer: 'tutti', date_from: '', date_to: '', per_page: 10 },
            availableMailers: ['smtp', 'log', 'mailgun'],
            erroriNuovi: 1,
            ...altro,
        } as never,
        global: { stubs: { AppLayout: { template: '<div><slot /></div>' } } },
    });

    return pagina;
}

const card = (nome: string) => pagina!.find(`[data-card="${nome}"]`);
const valore = (nome: string) => card(nome).find('[data-valore]');
const rigaDi = (destinatario: string) => pagina!.findAll('[data-testid="riga-email"]').find((r) => r.text().includes(destinatario))!;
const menu = (id: string) => pagina!.findAllComponents(MenuFiltroSelect).find((m) => m.props('id') === id)!;
const etichette = (id: string) => (menu(id).props('options') as Array<{ label: string }>).map((o) => o.label);

afterEach(() => {
    pagina?.unmount();
    pagina = null;
    document.body.innerHTML = '';
    get.mockReset();
});

describe('in alto', () => {
    test('«‹ Impostazioni» a sinistra e «Guida» nera, ultima; niente «Storia»; il titolo solo per chi legge con lo schermo', async () => {
        apri();
        const impostazioni = pagina!.find('[data-azione="impostazioni"]');
        expect(impostazioni.attributes('href')).toBe('/impostazioni');
        const guida = pagina!.find('[data-azione="guida"]');
        expect(guida.text()).toBe('Guida');
        expect(guida.classes()).toContain('bg-neutral-950');
        expect(guida.classes()).toContain('h-[30px]');
        expect(pagina!.find('[data-azione="storia"]').exists()).toBe(false);
        expect(pagina!.text()).not.toContain('Storia');
        expect(pagina!.find('h1').classes()).toContain('sr-only');
        expect(pagina!.find('h1').text()).toBe('Registri');
        expect(document.body.querySelector('[data-testid="guida-registri"]')).toBeNull();
        await guida.trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[data-testid="guida-registri"]')).not.toBeNull();
    });
});

describe('le tre card', () => {
    test('i numeri: 118 email, «1 nuovo» in rosso, 90 giorni', () => {
        apri();
        expect(card('email').text()).toContain('Le email nel registro');
        expect(valore('email').text()).toBe('118');
        expect(valore('email').classes()).toContain('text-foreground');
        expect(card('errori').text()).toContain('Gli errori da guardare');
        expect(valore('errori').text()).toBe('1 nuovo');
        expect(valore('errori').classes()).toContain('text-rose-700');
        expect(card('restano').text()).toContain('Gli errori restano');
        expect(valore('restano').text()).toBe('90 giorni');
    });

    test('a zero in grigio: nessuna email, «Nessuno» fra gli errori', () => {
        apri({ mailLogs: { data: [], total: 0, current_page: 1, last_page: 1, links: [] }, erroriNuovi: 0 });
        expect(valore('email').text()).toBe('0');
        expect(valore('email').classes()).toContain('text-muted-foreground');
        expect(valore('errori').text()).toBe('Nessuno');
        expect(valore('errori').classes()).toContain('text-muted-foreground');
        expect(valore('errori').classes()).not.toContain('text-rose-700');
    });

    test('con un filtro sulle email la card lo dice; le righe per pagina non sono un filtro sul conto', () => {
        apri({ filters: { search: 'rossi', status: 'tutti', mailer: 'tutti', date_from: '', date_to: '', per_page: 10 } });
        expect(card('email').text()).toContain('Con i filtri di adesso.');
        pagina!.unmount();
        apri({ filters: { search: '', status: 'tutti', mailer: 'tutti', date_from: '', date_to: '', per_page: 25 } });
        expect(card('email').text()).toContain('Quelle che il programma ha provato a mandare.');
        expect(pagina!.find('[data-testid="email-azzera"]').exists()).toBe(true);
    });

    test('le prime due aprono la loro scheda senza ricaricare la pagina; la terza non è un pulsante', async () => {
        apri();
        await card('email').trigger('click');
        expect(get).not.toHaveBeenCalled();
        await card('errori').trigger('click');
        expect(get).toHaveBeenCalledTimes(1);
        const [rotta, dati, opzioni] = get.mock.calls[0];
        expect(rotta).toBe('/logs.index');
        expect(dati).toEqual({ scheda: 'errori' });
        expect(opzioni.only).toEqual(expect.arrayContaining(['scheda', 'errori', 'erroriNuovi']));
        expect(card('restano').element.tagName).toBe('DIV');
        pagina!.unmount();
        get.mockReset();
        apri({ scheda: 'errori', errori: { data: [], total: 0, current_page: 1, last_page: 1, links: [] } });
        await card('email').trigger('click');
        expect(get.mock.calls[0][1]).toEqual({});
        expect(get.mock.calls[0][2].only).toEqual(expect.arrayContaining(['scheda', 'mailLogs']));
    });
});

describe('le schede', () => {
    test('sottolineate, con aria-selected e il conto accanto a «Email»', () => {
        apri({ mailLogs: { data: RIGHE, total: 12345, current_page: 1, last_page: 2, links: DUE_PAGINE } });
        const email = pagina!.find('[data-testid="scheda-email"]');
        const errori = pagina!.find('[data-testid="scheda-errori"]');
        expect(pagina!.find('[role="tablist"]').attributes('aria-label')).toBe('I registri');
        expect(email.attributes('role')).toBe('tab');
        expect(email.attributes('aria-selected')).toBe('true');
        expect(errori.attributes('aria-selected')).toBe('false');
        expect(email.classes()).toContain('border-foreground');
        expect(errori.classes()).toContain('border-transparent');
        expect(email.text()).toContain('12.345');
        expect(errori.find('[data-testid="errori-nuovi"]').text()).toBe('1 nuovo');
        expect(pagina!.find('[role="tabpanel"]').attributes('aria-labelledby')).toBe('scheda-email');
    });
});

describe('la scheda «Email»', () => {
    test('lo stato scritto in un badge squadrato, con il colore che lo accompagna', () => {
        apri();
        const stato = (d: string) => rigaDi(d).find('[data-testid="stato-email"]');
        expect(stato('rossi@').text()).toBe('Inviata');
        expect(stato('rossi@').classes()).toContain('text-emerald-700');
        expect(stato('bianchi@').text()).toBe('Presa dall\'hosting');
        expect(stato('bianchi@').attributes('data-presa-dall-hosting')).toBeDefined();
        expect(stato('bianchi@').attributes('title')).toBe('L\'hosting ha preso l\'email: non si sa se è arrivata.');
        expect(stato('verdi@').text()).toBe('Non partita');
        expect(stato('verdi@').classes()).toContain('text-slate-600');
        expect(stato('neri@').text()).toBe('Fallita');
        expect(stato('neri@').classes()).toContain('text-rose-700');
        expect(stato('neri@').attributes('title')).toBeUndefined();
        for (const r of pagina!.findAll('[data-testid="stato-email"]')) {
            expect(r.classes()).toContain('rounded-md');
            expect(r.classes()).not.toContain('rounded-full');
        }
    });

    test('«Invio con» dice come è partita, con le parole della pagina della posta; un modo che non conosciamo resta com\'è', () => {
        apri();
        const invio = (d: string) => rigaDi(d).findAll('p').at(-2)!.text();
        expect(invio('rossi@')).toBe('Server SMTP');
        expect(invio('bianchi@')).toBe('Posta dell\'hosting');
        expect(invio('verdi@')).toBe('Nessun server');
        expect(invio('gialli@')).toBe('Sendmail');
        expect(invio('blu@')).toBe('MAILGUN');
        expect(pagina!.text()).not.toContain('Driver');
        expect(etichette('email-invio')).toEqual(['Server SMTP', 'Nessun server', 'Sendmail', 'Posta dell\'hosting', 'MAILGUN']);
        expect(menu('email-invio').props('placeholder')).toBe('Tutti');
    });

    test('i menu dei filtri sono quelli dell\'elenco delle segnalazioni (decisione 1050 (5)): «tutti» è il menu vuoto; i giorni nel campo del programma', () => {
        apri();
        expect(etichette('email-stato')).toEqual(['Inviata', 'Non partita', 'Fallita']);
        expect(menu('email-stato').props('placeholder')).toBe('Tutti gli stati');
        expect(menu('email-stato').props('modelValue')).toBeNull();
        expect(pagina!.findAllComponents(MenuFiltroSelect).map((m) => m.props('id'))).toEqual(['email-stato', 'email-invio']);
        expect(pagina!.findAllComponents(CampoGiorno).map((c) => c.props('id'))).toEqual(['email-dal', 'email-al']);
        expect(pagina!.find('.v-select').exists()).toBe(false);
        expect(pagina!.html()).not.toContain('<select');
        expect(SORGENTE).not.toMatch(/<Select\b|<SelectItem\b/);
    });

    test('un filtro si applica da solo, e «Azzera i filtri» li toglie tutti', async () => {
        apri();
        expect(pagina!.find('[data-testid="email-azzera"]').exists()).toBe(false);
        menu('email-stato').vm.$emit('update:modelValue', 'failed');
        await flushPromises();
        expect(get).toHaveBeenCalledTimes(1);
        expect(get.mock.calls[0][1]).toMatchObject({ status: 'failed' });
        menu('email-invio').vm.$emit('update:modelValue', 'phpmail');
        await flushPromises();
        expect(get.mock.calls[1][1]).toMatchObject({ status: 'failed', mailer: 'phpmail' });
        // La «×» di un menu toglie il filtro, come «Tutti» prima.
        menu('email-invio').vm.$emit('update:modelValue', null);
        await flushPromises();
        expect(get.mock.calls[2][1]).toMatchObject({ status: 'failed', mailer: undefined });
        menu('email-stato').vm.$emit('update:modelValue', null);
        await flushPromises();
        expect(get.mock.calls[3][1]).toMatchObject({ status: undefined, mailer: undefined });
        expect(menu('email-stato').props('modelValue')).toBeNull();
        menu('email-stato').vm.$emit('update:modelValue', 'failed');
        await flushPromises();
        await pagina!.find('[data-testid="email-azzera"]').trigger('click');
        expect(get.mock.calls[5][1]).toEqual({ search: undefined, status: undefined, mailer: undefined, date_from: undefined, date_to: undefined, per_page: undefined });
        await flushPromises();
        expect(pagina!.find('[data-testid="email-azzera"]').exists()).toBe(false);
    });

    test('i giorni «Dal» e «Al» filtrano appena scelti, e la «×» li toglie; l\'uno limita l\'altro', async () => {
        apri();
        const [dal, al] = pagina!.findAllComponents(CampoGiorno);
        expect(dal.props('svuotabile')).toBe(true);
        dal.vm.$emit('update:modelValue', '2026-11-01');
        await flushPromises();
        expect(get.mock.calls[0][1]).toMatchObject({ date_from: '2026-11-01', date_to: undefined });
        expect(al.props('min')).toBe('2026-11-01');
        al.vm.$emit('update:modelValue', '2026-11-30');
        await flushPromises();
        expect(get.mock.calls[1][1]).toMatchObject({ date_from: '2026-11-01', date_to: '2026-11-30' });
        expect(dal.props('max')).toBe('2026-11-30');
        dal.vm.$emit('update:modelValue', '');
        await flushPromises();
        expect(get.mock.calls[2][1]).toMatchObject({ date_from: undefined, date_to: '2026-11-30' });
    });

    test('il piede è la barra delle altre pagine, come le segnalazioni, con le righe che il server dei registri accetta', async () => {
        apri();
        const barra = pagina!.findComponent(BarraPaginazioneElenco);
        expect(barra.props('meta')).toEqual({ current_page: 1, last_page: 2, total: 118, per_page: 10 });
        expect(barra.props('righe')).toEqual([10, 25, 50, 100]);
        expect(pagina!.text()).not.toContain('Pagina 1 di 2');
        expect(pagina!.text()).not.toContain('118 email');
        barra.vm.$emit('cambia-righe', 25);
        expect(get.mock.calls[0][1]).toMatchObject({ per_page: 25 });
        expect(get.mock.calls[0][1].mail_page).toBeUndefined();
        await flushPromises();
        expect(pagina!.findComponent(BarraPaginazioneElenco).props('meta').per_page).toBe(25);
    });

    test('vuota: senza email lo dice; con un filtro dice che non ce ne sono con quei filtri', () => {
        apri({ mailLogs: { data: [], total: 0, current_page: 1, last_page: 1, links: [] } });
        expect(pagina!.find('[data-testid="nessuna-email"]').text()).toBe('Nessuna email nel registro: il programma non ne ha ancora mandate.');
        expect(pagina!.find('[data-testid="pagine-email"]').exists()).toBe(false);
        pagina!.unmount();
        apri({ mailLogs: { data: [], total: 0, current_page: 1, last_page: 1, links: [] }, filters: { search: 'zzz' } });
        expect(pagina!.find('[data-testid="nessuna-email"]').text()).toBe('Nessuna email con questi filtri.');
    });

    test('la scheda «Errori» è quella di prima: la pagina la usa com\'è', () => {
        apri({ scheda: 'errori', errori: { data: [], total: 0, current_page: 1, last_page: 1, links: [] } });
        expect(pagina!.find('[data-testid="scheda-email-pannello"]').exists()).toBe(false);
        expect(SORGENTE).toContain('<SchedaErrori :errori="props.errori" :filtri="props.erroriFiltri"');
        expect(SORGENTE).toContain('<FinestraDellErrore :dettaglio="props.dettaglio ?? null" :open="finestraAperta" @update:open="cambiaFinestra" />');
    });
});

describe('il sorgente segue lo standard delle pagine', () => {
    const template = SORGENTE.slice(SORGENTE.indexOf('<template>'));

    test('niente spaziatura fissa, maiuscole, pillole, testo sotto i 12 px', () => {
        expect(template).not.toMatch(/font-mono|<code\b/);
        expect(template).not.toMatch(/\buppercase\b/);
        expect(SORGENTE).not.toMatch(/rounded-full/);
        expect(SORGENTE).not.toMatch(/text-\[(?:[0-9]|1[01])px\]/);
    });

    test('niente sottotitolo né intestazione di prima, niente card che spiegano', () => {
        expect(SORGENTE).not.toContain('PageHeaderGuide');
        expect(SORGENTE).not.toContain('Le email che il programma ha mandato, con il motivo di quelle non partite');
        expect(SORGENTE).not.toContain('dati personali');
    });
});
