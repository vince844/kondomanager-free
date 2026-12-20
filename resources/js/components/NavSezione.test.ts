// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La barra di una sezione: con `unaRiga` (il menu dei Movimenti) da `md` in su le voci stanno su una riga che non va a capo e, se non ci stanno,
 * scorre di lato; una voce con il nome corto lo mostra nella riga e porta il nome intero al passaggio del mouse; sotto `md`, nella tendina, il nome
 * intero. Senza `unaRiga` la barra è quella di sempre: va a capo, nessun nome corto.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { h } from 'vue';

vi.mock('@inertiajs/vue3', () => ({ Link: { props: ['href'], setup: (p: { href: string }, { slots, attrs }: any) => () => h('a', { href: p.href, ...attrs }, slots.default?.()) } }));

const NavSezione = (await import('./NavSezione.vue')).default;
const Icona = { render: () => h('svg', { 'data-icona': '1' }) };

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; });

const voci = [
    { icon: Icona, title: 'Incassi rate', breve: 'Incassi', href: '/admin/gestionale/7/movimenti-rate' },
    { icon: Icona, title: 'Rate scadute', href: '/admin/gestionale/7/rate-scadute' },
];

describe('la barra su una riga', () => {
    test('da md in su non va a capo e scorre di lato, con meno spazio fra le voci', () => {
        w = mount(NavSezione, { props: { items: voci, unaRiga: true } });
        const nav = w.get('nav').classes();
        expect(nav).toContain('md:flex-nowrap');
        expect(nav).toContain('md:overflow-x-auto');
        expect(nav).not.toContain('md:flex-wrap');
        expect(nav).toContain('md:gap-1');
        // Meno spazio anche dentro le voci: il pulsante più stretto, l'icona senza il margine in più.
        const voce = w.get('nav a');
        // Il pulsante con l'icona ha il suo margine (`has-[>svg]:px-3`): anche quello si stringe.
        expect(voce.classes()).toContain('md:has-[>svg]:px-2');
        expect(voce.get('[data-icona]').classes()).not.toContain('mr-1');
    });

    test('la voce con il nome corto: corto nella riga, intero nella tendina e al passaggio del mouse; le icone restano', () => {
        w = mount(NavSezione, { props: { items: voci, unaRiga: true } });
        const [incassi, scadute] = w.findAll('nav a');
        expect(incassi.attributes('title')).toBe('Incassi rate');
        expect(incassi.get('.hidden.md\\:inline').text()).toBe('Incassi');
        expect(incassi.get('.md\\:hidden').text()).toBe('Incassi rate');
        expect(incassi.find('[data-icona]').exists()).toBe(true);
        // Una voce senza nome corto non ha il nome due volte né un title.
        expect(scadute.attributes('title')).toBeUndefined();
        expect(scadute.text()).toBe('Rate scadute');
    });
});

describe('le altre barre non cambiano', () => {
    test('senza «una riga» la barra va a capo come prima', () => {
        w = mount(NavSezione, { props: { items: [{ title: 'Utenti', href: '/utenti' }, { title: 'Ruoli', href: '/ruoli' }] } });
        const nav = w.get('nav').classes();
        expect(nav).toContain('md:flex-wrap');
        expect(nav).not.toContain('md:flex-nowrap');
        expect(nav).not.toContain('md:overflow-x-auto');
        expect(nav).toContain('gap-2');
        expect(w.findAll('nav a').map((a) => a.attributes('title'))).toEqual([undefined, undefined]);
        expect(w.get('nav a').classes()).not.toContain('md:px-2');
    });
});

describe('una voce accesa anche su un altro indirizzo', () => {
    test('«anche»: la voce si accende sul suo indirizzo, sotto di lui e sugli indirizzi in più; non altrove', () => {
        const rendiconto = [{ title: 'Libro Giornale', href: '/g/7/esercizi/3/scritture' },
            { title: 'Rendiconto', href: '/g/7/esercizi/3/rendiconto', anche: ['/g/7/esercizi/3/stato-patrimoniale'] }];
        const accesa = (percorso: string) => {
            window.history.pushState({}, '', percorso);
            w?.unmount();
            w = mount(NavSezione, { props: { items: rendiconto, unaRiga: true } });
            return w.findAll('nav a').filter((a) => a.classes().includes('bg-muted')).map((a) => a.text());
        };
        expect(accesa('/g/7/esercizi/3/rendiconto')).toEqual(['Rendiconto']);
        expect(accesa('/g/7/esercizi/3/rendiconto/controlli')).toEqual(['Rendiconto']);
        expect(accesa('/g/7/esercizi/3/stato-patrimoniale')).toEqual(['Rendiconto']);
        expect(accesa('/g/7/esercizi/3/stato-patrimoniale-altro')).toEqual([]);
        expect(accesa('/g/7/esercizi/3/scritture')).toEqual(['Libro Giornale']);
        window.history.pushState({}, '', '/');
    });
});

describe('le linguette in basso sul telefono (scheda della persona, 11/12)', () => {
    const scheda = [
        { icon: Icona, title: 'Dettagli', exact: true, href: '/admin/anagrafiche/5' },
        { icon: Icona, title: 'Documenti', href: '/admin/anagrafiche/5/documenti' },
        { icon: Icona, title: 'Assemblee', href: '/admin/anagrafiche/5/assemblee', badge: '0' },
    ];

    test('sotto md la barra fissa in basso, una colonna per voce; la card delle linguette solo da md in su', () => {
        window.history.pushState({}, '', '/admin/anagrafiche/5/documenti');
        w = mount(NavSezione, { props: { items: scheda, schede: true, inBassoSulTelefono: true } });

        const card = w.get('nav[aria-label="Sezioni della scheda"]:not([data-barra-mobile])');
        expect(card.classes()).toEqual(expect.arrayContaining(['hidden', 'md:flex']));

        const barra = w.get('nav[data-barra-mobile]');
        expect(barra.classes()).toEqual(expect.arrayContaining(['fixed', 'bottom-0', 'md:hidden', 'grid-cols-3']));
        const pulsanti = barra.findAll('a');
        expect(pulsanti.map((a) => a.text().replace(/\s+/g, ' ').trim())).toEqual(['Dettagli', 'Documenti', 'Assemblee (0)']);
        expect(pulsanti.map((a) => a.attributes('href'))).toEqual(scheda.map((v) => v.href));
        expect(pulsanti.filter((a) => a.attributes('aria-current') === 'page').map((a) => a.text())).toEqual(['Documenti']);
        expect(pulsanti[1].classes()).toContain('bg-muted');
        expect(pulsanti.every((a) => a.find('[data-icona]').exists())).toBe(true);
        window.history.pushState({}, '', '/');
    });

    test('senza l\'opzione la card delle linguette c\'è anche sul telefono e non c\'è la barra in basso', () => {
        w = mount(NavSezione, { props: { items: scheda, schede: true } });
        expect(w.find('nav[data-barra-mobile]').exists()).toBe(false);
        const card = w.get('nav[aria-label="Sezioni della scheda"]');
        expect(card.classes()).toContain('flex');
        expect(card.classes()).not.toContain('hidden');
    });
});
