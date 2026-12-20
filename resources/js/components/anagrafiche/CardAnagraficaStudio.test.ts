// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il menù della card persona (`CardAnagraficaStudio.vue`) offre solo ciò che il server accetterebbe
 * (decisioni 137 e 138.1 — stessi 8 casi di `DataTableRowActions.test.ts` sul componente nuovo),
 * più la verifica di iniziali, codice fiscale, indirizzo, contatti (email, telefono, cellulare),
 * condomini (1 link, 2+ cassetto, 0 «Nessun condominio») e, sul telefono, codice fiscale e contatti in un cassetto «Dettagli»
 * chiuso (11/12/2026), con il condominio in fondo alla card accanto a «Dettagli».
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const chiGuarda = vi.hoisted(() => ({ ruoli: [] as string[], permessi: [] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn() },
    usePage: () => ({
        props: { auth: { user: { get roles() { return chiGuarda.ruoli; }, get permissions() { return chiGuarda.permessi; } } } },
    }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave, transChoice: (chiave: string) => chiave }));

const route = (nome: string, parametri?: Record<string, unknown>) =>
    `/${nome}/${parametri?.anagrafica ?? parametri?.id ?? parametri?.condominio ?? ''}`;
(globalThis as Record<string, unknown>).route = route;

const CardAnagraficaStudio = (await import('./CardAnagraficaStudio.vue')).default;

/** I permessi del collaboratore di serie (`App\Enums\Role::COLLABORATORE->permissions()`), come li manda il server. */
const COLLABORATORE = [
    'Accesso pannello amministratore', 'Crea utenti', 'Modifica utenti', 'Visualizza utenti', 'Crea anagrafiche',
    'Modifica anagrafiche', 'Visualizza anagrafiche', 'Crea condomini', 'Modifica condomini', 'Visualizza condomini',
    'Crea comunicazioni', 'Pubblica comunicazioni', 'Modifica comunicazioni', 'Visualizza comunicazioni', 'Commenta comunicazioni',
    'Pubblica commenti comunicazioni', 'Modifica commenti comunicazioni', 'Visualizza commenti comunicazioni', 'Crea segnalazioni',
    'Pubblica segnalazioni', 'Modifica segnalazioni', 'Visualizza segnalazioni', 'Commenta segnalazioni', 'Modifica commenti segnalazioni',
    'Pubblica commenti segnalazioni', 'Visualizza commenti segnalazioni', 'Visualizza documenti archivio', 'Crea documenti archivio',
    'Modifica documenti archivio', 'Pubblica documenti archivio', 'Approva documenti archivio', 'Visualizza scadenze in agenda',
    'Crea scadenza in agenda', 'Modifica scadenza in agenda', 'Pubblica scadenze in agenda', 'Approva scadenze in agenda',
];
const ANAGRAFICHE = ['Visualizza anagrafiche', 'Crea anagrafiche', 'Modifica anagrafiche', 'Elimina anagrafiche'];

function monta(extra: Record<string, unknown> = {}, altre: Record<string, unknown> = {}) {
    return mount(CardAnagraficaStudio, {
        props: {
            ...altre,
            anagrafica: {
                id: 7,
                nome: 'Mario Rossi',
                codice_fiscale: 'RSSMRA80A01H501U',
                indirizzo: 'Via Roma 1',
                email: 'mario.rossi@example.com',
                telefono: '02 5412 8890',
                cellulare: '+39 338 412 9087',
                pec: 'mario.rossi@pec.it',
                condomini: [],
                ...extra,
            } as never,
        },
        global: {
            mocks: { route },
            stubs: {
                DropdownMenu: { template: '<div class="menu"><slot /></div>' },
                DropdownMenuContent: { template: '<div><slot /></div>' },
                DropdownMenuTrigger: { template: '<div><slot /></div>' },
                DropdownMenuSeparator: true,
                DropdownMenuItem: { template: '<div class="voce"><slot /></div>' },
                Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
            },
        },
    });
}

function voci(): string {
    const primoMenu = monta().find('.menu');
    if (!primoMenu.exists()) return '';
    return primoMenu.findAll('.voce').map((voce) => voce.text().trim()).join('|');
}

beforeEach(() => {
    chiGuarda.ruoli = ['amministratore'];
    chiGuarda.permessi = ['Accesso pannello amministratore', ...ANAGRAFICHE];
});

describe('CardAnagraficaStudio — ogni comando del menù chiede il permesso della sua azione (decisioni 137 e 138.1)', () => {
    test('con i quattro permessi delle anagrafiche il menù offre «Modifica» ed «Elimina», come prima', () => {
        expect(voci()).toBe('anagrafiche.actions.edit_resident|anagrafiche.actions.delete_resident');
    });

    test('il collaboratore di serie vede «Modifica» e non «Elimina»', () => {
        chiGuarda.ruoli = ['collaboratore'];
        chiGuarda.permessi = COLLABORATORE;

        expect(voci()).toBe('anagrafiche.actions.edit_resident');
    });

    test('decisione 138 — con «Modifica anagrafiche» e senza «Elimina anagrafiche» il menù ha solo «Modifica»', () => {
        chiGuarda.ruoli = ['Segreteria'];
        chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Modifica anagrafiche'];

        expect(voci()).toBe('anagrafiche.actions.edit_resident');
    });

    test('decisione 138 — con «Elimina anagrafiche» e senza «Modifica anagrafiche» il menù ha solo «Elimina»', () => {
        chiGuarda.ruoli = ['Pulizia archivio'];
        chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Elimina anagrafiche'];

        expect(voci()).toBe('anagrafiche.actions.delete_resident');
    });

    test('decisione 138 — con la sola consultazione la card non ha menù', () => {
        chiGuarda.ruoli = ['Consultazione'];
        chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza anagrafiche'];

        expect(monta().find('.menu').exists()).toBe(false);
    });

    test('decisione 138 — «Crea anagrafiche» senza «Modifica anagrafiche» non basta per «Modifica»', () => {
        chiGuarda.ruoli = ['Inserimento'];
        chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Crea anagrafiche'];

        expect(monta().find('.menu').exists()).toBe(false);
    });

    test('decisione 138 — «Modifica utenti» non basta per «Modifica»', () => {
        chiGuarda.ruoli = ['Segreteria'];
        chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Modifica utenti'];

        expect(monta().find('.menu').exists()).toBe(false);
    });

    test('decisione 138 — «Elimina utenti» non basta per «Elimina»', () => {
        chiGuarda.ruoli = ['Segreteria'];
        chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Elimina utenti'];

        expect(monta().find('.menu').exists()).toBe(false);
    });
});

describe('CardAnagraficaStudio — sul telefono senza codice fiscale né contatti «Dettagli» non c\'è', () => {
    test('niente da mostrare nel cassetto: niente «Dettagli», il condominio resta in fondo', () => {
        const w = monta({ codice_fiscale: null, email: null, pec: null, telefono: null, cellulare: null, condomini: [{ id: 12, nome: 'Via Roma 12' }] });
        expect(w.find('[data-cassetto-mobile-toggle]').exists()).toBe(false);
        expect(w.get('[data-riga-telefono]').text()).toContain('Via Roma 12');
    });
});

describe('CardAnagraficaStudio — aspetto a card, contatti a parole, PEC, condomini e striscia mobile', () => {
    test('mostra iniziali, nome alla scheda, codice fiscale, indirizzo con icona, contatti a parole senza icone (senza duplicare la PEC) e, sul telefono, il cassetto «Dettagli»', async () => {
        const w = monta({ condomini: [] });

        expect(w.text()).toContain('MR');
        expect(w.get('[data-azione="apri-anagrafica"]').attributes('href')).toBe('/admin.anagrafiche.show/7');
        expect(w.get('[data-codice-fiscale]').text()).toBe('RSSMRA80A01H501U');
        // Il codice fiscale apre il piede, come una voce dei contatti (decisione 997); accanto al nome non c'è più.
        expect(w.get('[data-contatti-desktop]').text()).toMatch(/^Codice fiscale\s*RSSMRA80A01H501U\s*·\s*Email/);
        // Sul telefono la striscia è in un cassetto chiuso che si apre con «Dettagli» (11/12/2026).
        expect(w.find('[data-striscia-mobile]').exists()).toBe(false);
        expect(w.get('[data-riga-telefono]').text()).toContain('Nessun condominio');
        const toggle = w.get('[data-cassetto-mobile-toggle]');
        expect(toggle.text()).toBe('Dettagli');
        await toggle.trigger('click');
        expect(toggle.text()).toBe('Nascondi');
        expect(w.get('[data-striscia-mobile]').text()).toContain('RSSMRA80A01H501U');
        expect(w.findAll('[data-cassetto-voce]').map((v) => v.attributes('data-cassetto-voce'))).toEqual(['codice-fiscale', 'email', 'telefono', 'cellulare']);
        expect(w.text()).toContain('Via Roma 1');
        // Sul telefono l'indirizzo sta sotto il nome, accanto alle iniziali, non su una riga sua sotto (11/12).
        const indirizzo = w.get('[data-indirizzo-telefono]');
        expect(indirizzo.text()).toBe('Via Roma 1');
        expect(indirizzo.element.previousElementSibling?.textContent?.trim()).toBe(w.get('.md\\:hidden a').text());
        expect(indirizzo.element.parentElement!.className).toContain('flex-1');

        // Contatti a parole: Email · Telefono · Cellulare, senza icone busta/cornetta/telefonino
        const strisciaContatti = w.get('[data-contatti-desktop]');
        expect(strisciaContatti.text()).toContain('Email');
        expect(strisciaContatti.text()).toContain('mario.rossi@example.com');
        expect(strisciaContatti.text()).toContain('Telefono');
        expect(strisciaContatti.text()).toContain('02 5412 8890');
        expect(strisciaContatti.text()).toContain('Cellulare');
        expect(strisciaContatti.text()).toContain('+39 338 412 9087');
        expect(strisciaContatti.findAll('svg')).toHaveLength(0);

        expect(w.text()).not.toContain('mario.rossi@pec.it');
        expect(w.text()).toContain('Nessun condominio');

        const strisciaMobile = w.get('[data-striscia-mobile]');
        expect(strisciaMobile.find('dl').exists()).toBe(true);
        expect(strisciaMobile.text()).toContain('Email');
        expect(strisciaMobile.text()).toContain('Telefono');
        expect(strisciaMobile.text()).toContain('Cellulare');
        expect(strisciaMobile.find('dl').findAll('svg')).toHaveLength(0);
    });

    test('con la sola PEC (senza email) mostra la PEC sotto l’etichetta «Email», senza badge «PEC» e senza «Nessun contatto»', async () => {
        const w = monta({ email: null, telefono: null, cellulare: null, pec: 'solo@pec.it' });
        await w.get('[data-cassetto-mobile-toggle]').trigger('click');

        expect(w.get('[data-contatti-desktop]').text()).toContain('Email');
        expect(w.get('[data-contatti-desktop]').text()).toContain('solo@pec.it');
        expect(w.get('[data-striscia-mobile]').text()).toContain('solo@pec.it');
        expect(w.text()).not.toContain('anagrafiche.table.no_contacts');
        expect(w.findAll('span').some((s) => s.text().trim() === 'PEC')).toBe(false);
    });

    test('mostra «Nessun contatto» solo quando mancano email, PEC, telefono e cellulare', async () => {
        const w = monta({ email: null, pec: null, telefono: null, cellulare: null });
        await w.get('[data-cassetto-mobile-toggle]').trigger('click');

        expect(w.get('[data-contatti-desktop]').text()).toContain('anagrafiche.table.no_contacts');
        expect(w.get('[data-striscia-mobile]').text()).toContain('anagrafiche.table.no_contacts');
    });

    test('con un condominio mostra il suo nome in un badge che porta al gestionale, senza icona; con due o più «N condomini» nel badge, che emette condomini (decisione 997)', async () => {
        const uno = monta({ condomini: [{ id: 12, nome: 'Via Roma 12' }] });
        const linkCondominio = uno.get('[data-condominio-link]');
        expect(linkCondominio.text()).toContain('Via Roma 12');
        expect(linkCondominio.attributes('href')).toBe('/admin.gestionale.index/12');
        expect(linkCondominio.findAll('svg')).toHaveLength(0);
        expect(linkCondominio.classes()).toContain('rounded-md');
        expect(uno.find('[data-apri-condomini]').exists()).toBe(false);

        const molti = monta({
            condomini: [
                { id: 1, nome: 'Condominio Aurora' },
                { id: 2, nome: 'Via Roma 12' },
                { id: 3, nome: 'Palazzo Dante' },
            ],
        });
        const btn = molti.get('[data-apri-condomini]');
        expect(btn.text()).toContain('3 condomini');
        expect(btn.findAll('svg')).toHaveLength(0);
        expect(molti.text()).not.toContain('+1');

        await btn.trigger('click');
        expect(molti.emitted('condomini')).toHaveLength(1);
    });
});

describe('CardAnagraficaStudio — «N unità» nel piede apre il cassetto delle unità (decisione 1544)', () => {
    beforeEach(() => {
        chiGuarda.ruoli = ['amministratore'];
        chiGuarda.permessi = ANAGRAFICHE;
    });

    test('sul computer a destra nella striscia, sul telefono accanto a «Dettagli»: il clic chiede il cassetto', async () => {
        const card = monta({}, { numeroUnita: 3 });
        const computer = card.find('[data-apri-unita]');

        expect(computer.text()).toBe('3 unità');
        expect(computer.classes()).toContain('ml-auto');
        expect(computer.attributes('aria-haspopup')).toBe('dialog');
        expect(card.find('[data-apri-unita-telefono]').text()).toBe('3 unità');

        await computer.trigger('click');
        await card.find('[data-apri-unita-telefono]').trigger('click');
        expect(card.emitted('unita')).toHaveLength(2);
        expect((card.emitted('unita')![0][0] as { id: number }).id).toBe(7);
    });

    test('con una sola unità: «1 unità»', () => {
        expect(monta({}, { numeroUnita: 1 }).find('[data-apri-unita]').text()).toBe('1 unità');
    });

    test('senza unità «Nessuna unità», che non apre niente; senza il numero non c\'è niente', () => {
        const senza = monta({}, { numeroUnita: 0 });
        expect(senza.find('[data-apri-unita]').exists()).toBe(false);
        expect(senza.find('[data-apri-unita-telefono]').exists()).toBe(false);
        expect(senza.find('[data-nessuna-unita]').text()).toBe('Nessuna unità');

        const nessunNumero = monta();
        expect(nessunNumero.find('[data-apri-unita]').exists()).toBe(false);
        expect(nessunNumero.find('[data-nessuna-unita]').exists()).toBe(false);
    });
});
