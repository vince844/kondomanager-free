// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'elenco delle impostazioni dello studio nella grafica nuova (decisione 1029).
 *
 * - Le card sono quelle delle chiavi `schede` che manda il server (`ImpostazioniController::SCHEDE`); Patreon c'è sempre.
 * - La ricerca filtra per titolo e descrizione, senza maiuscole né accenti, e il conto segue; senza risultati c'è lo stato vuoto.
 * - Nella striscia: «Disabilitati» con «Gestisci» spento, «Backup in corso», e la versione nuova con il pulsante nero.
 * - Patreon in bianco e nero, in un'altra scheda; «Guida» apre il cassetto.
 *
 * Il server (chi vede quali card) lo provano `tests/Feature/Backup/BackupControllerTest.php` e le prove delle schede.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';

const pagina = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    usePage: () => pagina,
}));

const FRASI: Record<string, string> = {
    'impostazioni.dialogs.patreon_desc': 'Unisciti alla community e sostieni lo sviluppo di Kondomanager.',
    'impostazioni.dialogs.mail_settings_description': 'Le caselle dello studio: la posta per le email ai condòmini e la casella PEC per le convocazioni.',
    'impostazioni.dialogs.backups_settings_title': 'Backup e ripristino',
};
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, sostituzioni?: Record<string, string>) =>
        (FRASI[chiave] ?? chiave) + (sostituzioni ? ` ${Object.values(sostituzioni).join(' ')}` : ''),
    wTrans: (chiave: string) => ({ value: chiave }),
}));

const Impostazioni = (await import('./impostazioni.vue')).default;

const TUTTE = ['generali', 'registro', 'stampe', 'assemblee', 'utenti', 'posta', 'cron', 'errori', 'backup', 'installazione', 'aggiornamento'];

let aperta: VueWrapper | null = null;

function monta(props: Record<string, unknown> = {}) {
    pagina.props = { schede: TUTTE, backups_enabled: true, backup_running: false, ...props };
    aperta = mount(Impostazioni, {
        global: {
            stubs: {
                AppLayout: { props: ['sfondo'], template: '<div :data-sfondo="sfondo"><slot /></div>' },
                Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
                ImpostazioniStudioGuide: { props: ['open'], template: '<div data-guida :data-aperta="String(open)" />' },
            },
        },
    });

    return aperta;
}

const hrefDelleCard = (p: VueWrapper) => p.findAll('[data-card-impostazione]').map((c) => c.attributes('data-href'));
const card = (p: VueWrapper, href: string) => p.get(`[data-card-impostazione][data-href="${href}"]`);

afterEach(() => {
    aperta?.unmount();
    aperta = null;
});

describe('elenco delle impostazioni — le card', () => {
    test('una card per ogni scheda del server, nell\'ordine di sempre, più Patreon', () => {
        const p = monta();
        expect(hrefDelleCard(p)).toEqual([
            '/impostazioni/generali',
            '/impostazioni/registro-modifiche',
            '/impostazioni/stampe',
            '/impostazioni/assemblee',
            '/utenti',
            '/impostazioni/mail',
            '/impostazioni/cron',
            '/logs',
            '/impostazioni/backups',
            '/impostazioni/installazione',
            '/system/upgrade',
            'https://www.patreon.com/KondoManager',
        ]);
        expect(p.get('[data-conteggio-impostazioni]').text()).toBe('12 impostazioni');
    });

    test('senza le schede dell\'amministratore le loro card non ci sono', () => {
        const p = monta({ schede: ['generali', 'utenti', 'posta'] });
        expect(hrefDelleCard(p)).toEqual(['/impostazioni/generali', '/utenti', '/impostazioni/mail', 'https://www.patreon.com/KondoManager']);
    });

    test('il titolo è per chi legge con la voce, lo sfondo è grigio, e niente briciole', () => {
        const p = monta();
        expect(p.get('h1').classes()).toContain('sr-only');
        expect(p.get('[data-sfondo]').attributes('data-sfondo')).toBe('grigio');
    });

    test('«Gestisci» porta alla pagina della card, chiaro e alto 30 px', () => {
        const gestisci = card(monta(), '/impostazioni/stampe').get('[data-azione="gestisci"]');
        expect(gestisci.attributes('href')).toBe('/impostazioni/stampe');
        expect(gestisci.text()).toBe('impostazioni.label.manage');
        expect(gestisci.classes()).toEqual(expect.arrayContaining(['h-[30px]', 'border-neutral-300', 'dark:border-neutral-700', 'dark:bg-neutral-800']));
    });
});

describe('elenco delle impostazioni — la ricerca', () => {
    test('cerca nella descrizione che si legge, anche quella di Patreon', async () => {
        const p = monta();
        await p.get('[data-campo="filtra-impostazioni"]').setValue('community');
        expect(hrefDelleCard(p)).toEqual(['https://www.patreon.com/KondoManager']);
        expect(p.get('[data-conteggio-impostazioni]').text()).toBe('1 impostazione');
    });

    test('maiuscole e accenti non contano', async () => {
        const p = monta();
        await p.get('[data-campo="filtra-impostazioni"]').setValue('CONDOMINI');
        expect(hrefDelleCard(p)).toContain('/impostazioni/mail');
    });

    test('senza risultati c\'è lo stato vuoto; la × svuota il campo', async () => {
        const p = monta();
        await p.get('[data-campo="filtra-impostazioni"]').setValue('zzzz');
        expect(p.find('[data-stato-vuoto]').exists()).toBe(true);
        expect(p.get('[data-conteggio-impostazioni]').text()).toBe('0 impostazioni');

        await p.get('[data-azione="azzera-ricerca"]').trigger('click');
        expect(p.find('[data-stato-vuoto]').exists()).toBe(false);
        expect(hrefDelleCard(p)).toHaveLength(12);
    });
});

describe('elenco delle impostazioni — la striscia', () => {
    test('backup spenti: «Disabilitati» e «Gestisci» che non si apre', () => {
        const backup = card(monta({ backups_enabled: false }), '/impostazioni/backups');
        expect(backup.get('[data-stato="disabilitati"]').text()).toBe('impostazioni.label.backups_disabled_badge');
        const gestisci = backup.get('[data-azione="gestisci"]');
        expect(gestisci.element.tagName).toBe('BUTTON');
        expect(gestisci.attributes('disabled')).toBeDefined();
    });

    test('un backup che gira: «Backup in corso»', () => {
        const backup = card(monta({ backup_running: true }), '/impostazioni/backups');
        expect(backup.get('[data-stato="in-corso"]').text()).toBe('impostazioni.label.backup_running_badge');
    });

    test('una versione nuova: il badge con il numero e «Aggiorna ora» nero', () => {
        const aggiornamenti = card(monta({ system_update: { available: true, new_version: '1.12.1' } }), '/system/upgrade');
        expect(aggiornamenti.get('[data-stato="versione"]').text()).toBe('Versione 1.12.1');
        expect(aggiornamenti.text()).toContain('impostazioni.dialogs.updates_desc_available 1.12.1');
        const pulsante = aggiornamenti.get('[data-azione="gestisci"]');
        expect(pulsante.text()).toBe('impostazioni.label.update_now');
        expect(pulsante.classes()).toContain('bg-neutral-950');
    });

    test('dove si aggiorna l\'immagine: «Come aggiornare» e la versione dell\'avviso', () => {
        const aggiornamenti = card(monta({ avviso_versione: { versione: '1.12.2' } }), '/system/upgrade');
        expect(aggiornamenti.get('[data-stato="versione"]').text()).toBe('Versione 1.12.2');
        expect(aggiornamenti.text()).toContain("È uscita la 1.12.2: aggiorna l'immagine");
        expect(aggiornamenti.get('[data-azione="gestisci"]').text()).toBe('impostazioni.aggiornamenti.come_aggiornare');
    });

    test('aggiornato: nessun badge e «Gestisci» chiaro', () => {
        const aggiornamenti = card(monta(), '/system/upgrade');
        expect(aggiornamenti.find('[data-stato]').exists()).toBe(false);
        expect(aggiornamenti.get('[data-azione="gestisci"]').classes()).toContain('border-neutral-300');
    });
});

describe('elenco delle impostazioni — Patreon e la guida', () => {
    test('Patreon in bianco e nero, in un\'altra scheda', () => {
        const p = monta();
        const patreon = card(p, 'https://www.patreon.com/KondoManager').get('[data-azione="gestisci"]');
        expect(patreon.attributes('target')).toBe('_blank');
        expect(patreon.attributes('rel')).toBe('noopener noreferrer');
        expect(patreon.text()).toBe('impostazioni.label.discover_patreon');
        expect(p.html()).not.toContain('orange');
    });

    test('«Guida» apre il cassetto', async () => {
        const p = monta();
        expect(p.get('[data-guida]').attributes('data-aperta')).toBe('false');
        await p.get('[data-azione="guida"]').trigger('click');
        expect(p.get('[data-guida]').attributes('data-aperta')).toBe('true');
    });
});
