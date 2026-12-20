// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Azioni» nella dashboard dello studio (decisione 1469, Coda 1133): il pulsante nero di 30 px con il fulmine e la freccia; il menu con «Scrivi» e
 * «Aggiungi», ogni voce con l'icona e una riga, solo per chi può creare quella cosa; senza nessuna voce il pulsante non c'è. Con il condominio scelto
 * gli indirizzi lo portano. Sotto `md` lo stesso menu sale dal basso, con le voci alte da toccare col dito, come «Esporta» degli elenchi (decisione 1466).
 * Le voci e gli indirizzi, uno per uno: `lib/dashboard/azioniDelloStudio.test.ts`.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const chiGuarda = vi.hoisted(() => ({ permessi: [] as string[] }));

vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generateRoute: (n: string) => `admin.${n}`,
        hasPermission: (permessi: string[]) => permessi.some((p) => chiGuarda.permessi.includes(p)),
    }),
}));

/** Ziggy finto: la rotta e i parametri come li scrive l'indirizzo. */
const route = (nome: string, parametri: Record<string, unknown> = {}) => {
    const query = new URLSearchParams();
    for (const [chiave, valore] of Object.entries(parametri)) {
        if (Array.isArray(valore)) valore.forEach((v, i) => query.append(`${chiave}[${i}]`, String(v)));
        else query.append(chiave, String(valore));
    }
    const q = query.toString();
    return `/${nome}${q ? `?${q}` : ''}`;
};
(globalThis as Record<string, unknown>).route = route;

const AzioniDelloStudio = (await import('./AzioniDelloStudio.vue')).default;

const TUTTI = [
    'Crea comunicazioni', 'Crea segnalazioni', 'Crea documenti archivio', 'Crea scadenza in agenda', 'Crea anagrafiche',
];

const STUB = {
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    DropdownMenu: { template: '<div data-menu><slot /></div>' },
    DropdownMenuTrigger: { template: '<div><slot /></div>' },
    DropdownMenuContent: { template: '<div data-contenuto><slot /></div>' },
    DropdownMenuLabel: { template: '<p data-gruppo><slot /></p>' },
    DropdownMenuSeparator: { template: '<hr />' },
    DropdownMenuItem: { template: '<div class="voce"><slot /></div>' },
    Drawer: { props: ['open'], template: '<div v-if="open" data-cassetto><slot /></div>' },
    DrawerContent: { template: '<div><slot /></div>' },
    DrawerTitle: { template: '<p><slot /></p>' },
    DrawerDescription: { template: '<p><slot /></p>' },
};

function telefono(si: boolean) {
    vi.stubGlobal('matchMedia', (query: string) => ({
        matches: si && query === '(max-width: 767px)',
        media: query,
        addEventListener: () => {},
        removeEventListener: () => {},
        addListener: () => {},
        removeListener: () => {},
    }));
}

function monta(condominioId: number | null = null) {
    return mount(AzioniDelloStudio, { props: { condominioId }, global: { stubs: STUB } });
}

const voci = (w: ReturnType<typeof monta>, dove = '[data-contenuto]') =>
    w.findAll(`${dove} [data-voce-azione]`).map((v) => ({ chiave: v.attributes('data-voce-azione'), testo: v.text(), href: v.attributes('href') }));

afterEach(() => {
    vi.unstubAllGlobals();
    (globalThis as Record<string, unknown>).route = route;
    chiGuarda.permessi = [];
});

describe('«Azioni» della dashboard dello studio — al computer', () => {
    test('il pulsante è nero, alto 30 px, con il fulmine, «Azioni» e la freccia; sul telefono è largo tutta la riga', () => {
        telefono(false);
        chiGuarda.permessi = TUTTI;
        const pulsante = monta().get('[data-azione="azioni"]');
        expect(pulsante.text()).toBe('Azioni');
        expect(pulsante.findAll('svg')).toHaveLength(2);
        expect(pulsante.classes()).toEqual(
            expect.arrayContaining(['h-[30px]', 'bg-neutral-950', 'text-white', 'dark:bg-white', 'dark:text-neutral-950', 'w-full', 'sm:w-auto']),
        );
    });

    test('con tutti i permessi sei voci in «Scrivi» e «Aggiungi», ognuna con l\'icona e la sua riga', () => {
        telefono(false);
        chiGuarda.permessi = TUTTI;
        const w = monta();
        expect(w.findAll('[data-contenuto] [data-gruppo]').map((g) => g.text())).toEqual(['Scrivi', 'Aggiungi']);
        const elenco = voci(w);
        expect(elenco.map((v) => v.chiave)).toEqual(['comunicazione', 'segnalazione', 'documento', 'evento', 'persona', 'fornitore']);
        expect(elenco[0].testo).toBe('Una comunicazioneA tutti i condòmini o solo ad alcuni');
        expect(elenco[5].testo).toBe('Un fornitoreUna ditta o un professionista');
        expect(w.findAll('[data-contenuto] [data-voce-azione] svg')).toHaveLength(6);
    });

    test('senza nessun permesso di creare il pulsante non c\'è', () => {
        telefono(false);
        chiGuarda.permessi = ['Visualizza comunicazioni', 'Visualizza anagrafiche'];
        const w = monta(46);
        expect(w.find('[data-azione="azioni"]').exists()).toBe(false);
        expect(w.find('[data-menu]').exists()).toBe(false);
        expect(w.text()).toBe('');
    });

    test('con solo «Crea comunicazioni» c\'è «Scrivi» con la comunicazione, e il gruppo «Aggiungi» non c\'è', () => {
        telefono(false);
        chiGuarda.permessi = ['Crea comunicazioni'];
        const w = monta();
        expect(w.findAll('[data-contenuto] [data-gruppo]').map((g) => g.text())).toEqual(['Scrivi']);
        expect(voci(w).map((v) => v.chiave)).toEqual(['comunicazione']);
        expect(w.text()).not.toContain('Aggiungi');
        expect(w.find('[data-contenuto] hr').exists()).toBe(false);
    });

    test('senza condominio scelto le pagine si aprono vuote; con il condominio scelto lo portano le quattro che hanno il campo', () => {
        telefono(false);
        chiGuarda.permessi = TUTTI;
        expect(voci(monta()).map((v) => v.href)).toEqual([
            '/admin.comunicazioni.create', '/admin.segnalazioni.create', '/admin.documenti.create', '/admin.eventi.create',
            '/admin.anagrafiche.create', '/admin.fornitori.create',
        ]);
        expect(voci(monta(46)).map((v) => v.href)).toEqual([
            '/admin.comunicazioni.create?condomini%5B0%5D=46', '/admin.segnalazioni.create?condominio=46', '/admin.documenti.create?condominio=46',
            '/admin.eventi.create?condominio=46', '/admin.anagrafiche.create', '/admin.fornitori.create',
        ]);
    });
});

describe('«Azioni» della dashboard dello studio — sotto md, dal basso', () => {
    test('il pulsante apre il cassetto, con gli stessi gruppi e le voci alte da toccare col dito', async () => {
        telefono(true);
        chiGuarda.permessi = TUTTI;
        const w = monta(46);
        expect(w.find('[data-menu]').exists()).toBe(false);
        expect(w.find('[data-cassetto]').exists()).toBe(false);

        await w.get('[data-azione="azioni"]').trigger('click');
        const cassetto = w.get('[data-cassetto]');
        expect(cassetto.findAll('[data-gruppo]').map((g) => g.text())).toEqual(['Scrivi', 'Aggiungi']);
        const elenco = voci(w, '[data-cassetto]');
        expect(elenco.map((v) => v.chiave)).toEqual(['comunicazione', 'segnalazione', 'documento', 'evento', 'persona', 'fornitore']);
        expect(elenco[1].href).toBe('/admin.segnalazioni.create?condominio=46');
        expect(cassetto.findAll('[data-voce-azione]').every((v) => v.classes().includes('min-h-14'))).toBe(true);

        await cassetto.get('[data-voce-azione="segnalazione"]').trigger('click');
        expect(w.find('[data-cassetto]').exists()).toBe(false);
    });

    test('anche dal basso, con solo «Crea comunicazioni» il gruppo «Aggiungi» non c\'è; senza permessi niente pulsante', async () => {
        telefono(true);
        chiGuarda.permessi = ['Crea comunicazioni'];
        const w = monta();
        await w.get('[data-azione="azioni"]').trigger('click');
        expect(w.findAll('[data-cassetto] [data-gruppo]').map((g) => g.text())).toEqual(['Scrivi']);

        chiGuarda.permessi = [];
        expect(monta().find('[data-azione="azioni"]').exists()).toBe(false);
    });
});
