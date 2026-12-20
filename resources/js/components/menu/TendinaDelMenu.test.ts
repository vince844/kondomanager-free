// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La tendina del menu in alto (decisioni 1426 e 1444): chiusa mostra solo la voce; si apre passandoci sopra o con un clic, con le voci in fila su due
 * colonne, ognuna con l'icona e la frase, senza i titoli dei gruppi; la pagina aperta è accesa. Il pannello si apre verso destra e resta dentro la
 * finestra. Una voce senza icona non lascia il posto vuoto (decisione 1459). Le prime sei prove sono quelle della fase A, sul componente comune.
 *
 * Che cosa non copre: il passaggio del mouse vero e l'animazione (si guardano a video, nel giro della tappa 9).
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { h, nextTick } from 'vue';
import { Banknote, CalendarClock, Library, UsersRound } from 'lucide-vue-next';
import { sullaPagina, voceDellaPagina } from '@/lib/menu/tendinaDelMenu';

vi.mock('@inertiajs/vue3', () => ({
    Link: { props: ['href'], setup: (p: { href: string }, { slots, attrs }: any) => () => h('a', { href: p.href, ...attrs }, slots.default?.()) },
}));

const TendinaDelMenu = (await import('./TendinaDelMenu.vue')).default;

const GRUPPI = [
    { titolo: 'Entrate', voci: [{ titolo: 'Rate scadute', href: '/g/7/rate-scadute', frase: 'Chi è in ritardo, i solleciti', icona: CalendarClock }] },
    { titolo: 'Banca', voci: [{ titolo: 'Altro incasso', href: '/g/7/incassi-da-terzi/create?da=incassi', frase: 'Da chi non è condòmino', icona: Banknote }] },
];

let w: VueWrapper | null = null;
afterEach(() => {
    w?.unmount();
    w = null;
    vi.restoreAllMocks();
    document.body.innerHTML = '';
});

async function monta(altro: Record<string, unknown> = {}) {
    w = mount(TendinaDelMenu, { props: { titolo: 'Movimenti', gruppi: GRUPPI, accesa: false, url: '/g/7/rate-scadute', ...altro }, attachTo: document.body });
    await nextTick();

    return w;
}

async function apri() {
    await w!.get('button').trigger('click');
    await nextTick();
    await nextTick();

    return document.querySelector<HTMLElement>('[data-voce-tendina]')!.closest('ul')!.parentElement!;
}

/** La voce della barra a `left` pixel dal bordo, in una finestra larga `finestra`. */
function voceA(left: number, finestra: number) {
    vi.spyOn(window, 'innerWidth', 'get').mockReturnValue(finestra);
    vi.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockReturnValue({ left, width: 100, top: 0, right: left + 100, bottom: 30, height: 30, x: left, y: 0, toJSON: () => ({}) });
}

describe('la tendina del menu in alto', () => {
    test('chiusa mostra la voce; un clic la apre con le voci in fila, l\'icona e la frase, senza i titoli dei gruppi; la pagina aperta è accesa', async () => {
        await monta();
        expect(w!.get('button').text()).toBe('Movimenti');
        expect(document.querySelector('[data-voce-tendina]')).toBeNull();

        await apri();
        const voci = [...document.querySelectorAll<HTMLAnchorElement>('[data-voce-tendina]')];
        expect(voci.map((a) => a.getAttribute('href'))).toEqual(['/g/7/rate-scadute', '/g/7/incassi-da-terzi/create?da=incassi']);
        expect(voci[0].textContent).toContain('Chi è in ritardo, i solleciti');
        expect(voci[0].querySelector('svg')).not.toBeNull();
        expect(voci[0].hasAttribute('data-active')).toBe(true);
        expect(voci[1].hasAttribute('data-active')).toBe(false);
        expect(voci[0].closest('ul')!.className).toContain('grid-cols-2');
        expect(document.body.textContent).not.toContain('Entrate');
        // Per chi legge lo schermo: la voce dice se è aperta.
        expect(w!.get('button').attributes('aria-expanded')).toBe('true');
    });

    test("si accende una voce sola, la più precisa: sulla pagina dei piani rate «Piani rate», non anche «Esercizi»", async () => {
        const esercizio = [
            { titolo: "L'anno", voci: [{ titolo: 'Esercizi', href: '/g/7/esercizi', frase: 'Gli anni contabili', icona: Library }] },
            { titolo: "Nell'esercizio aperto", voci: [{ titolo: 'Piani rate', href: '/g/7/esercizi/3/piani-rate', frase: 'Le rate da chiedere', icona: CalendarClock }] },
        ];
        await monta({ titolo: 'Esercizio', gruppi: esercizio, url: '/g/7/esercizi/3/piani-rate/12' });
        await apri();
        const accese = [...document.querySelectorAll<HTMLAnchorElement>('[data-voce-tendina][data-active]')].map((a) => a.dataset.voceTendina);
        expect(accese).toEqual(['Piani rate']);
    });

    test('la voce accesa ha il fondo grigio anche a tendina chiusa', async () => {
        await monta({ accesa: true });
        expect(w!.get('button').classes()).toContain('bg-muted');
    });

    test('si apre anche passandoci sopra', async () => {
        await monta();
        expect(w!.findComponent({ name: 'NavigationMenuRoot' }).props('disableHoverTrigger')).toBe(false);
    });

    test('con una voce sola la tendina ha una colonna', async () => {
        await monta({ titolo: 'Esercizio', gruppi: [{ titolo: "L'anno", voci: [{ titolo: 'Esercizi', href: '/g/7/esercizi', frase: 'Gli anni contabili', icona: Library }] }] });
        const pannello = await apri();
        expect(pannello.querySelector('ul')!.className).toContain('grid-cols-1');
        expect(pannello.style.width).toBe('272px');
    });

    test('si apre verso destra, sotto l\'inizio della voce; se a destra non ci sta, si sposta a sinistra quanto basta', async () => {
        voceA(800, 1440);
        await monta();
        let pannello = await apri();
        expect(pannello.style.width).toBe('528px');
        expect(pannello.style.left).toBe('0px');
        w!.unmount();
        w = null;

        // 1200 + 528 = 1728: oltre la finestra di 1440 meno 16 pixel di margine, si sposta di 304.
        voceA(1200, 1440);
        await monta();
        pannello = await apri();
        expect(pannello.style.left).toBe('-304px');
    });

    test('una voce senza icona non lascia il posto vuoto (decisione 1459)', async () => {
        await monta({ gruppi: [{ titolo: 'Uno', voci: [{ titolo: 'Senza icona', href: '/g/7/altro', frase: 'Una frase' }, { titolo: 'Con icona', href: '/g/7/rate', icona: Banknote }] }] });
        await apri();
        const [senza, con] = [...document.querySelectorAll<HTMLAnchorElement>('[data-voce-tendina]')];
        expect(senza.querySelector('svg')).toBeNull();
        expect(senza.children).toHaveLength(1);
        expect(con.querySelector('svg')).not.toBeNull();
        // Senza frase, nessuna riga vuota sotto il nome.
        expect(con.querySelectorAll('span span')).toHaveLength(1);
    });

    test('nello studio la voce è il pulsante della barra, con l\'icona e la freccia (decisione 1472); la regola che accende le voci la dà chi usa la tendina', async () => {
        const rubrica = [{ titolo: 'Rubrica', voci: [
            { titolo: 'Anagrafiche', href: 'https://studio.example/admin/anagrafiche', frase: 'Persone, condòmini e collaboratori', icona: UsersRound },
            { titolo: 'Fornitori', href: '/admin/fornitori', frase: 'Ditte e professionisti' },
        ] }];
        // Le categorie dei fornitori hanno un indirizzo loro: le accende la regola del menu dello studio, non il confronto degli indirizzi.
        const accende = (href: string) => href === '/admin/fornitori';
        await monta({ titolo: 'Rubrica', gruppi: rubrica, url: '/admin/categorie-fornitore', aspetto: 'studio', icona: UsersRound, accesa: true, accende });
        const voce = w!.get('button');
        expect(voce.classes()).toEqual(expect.arrayContaining(['group', 'h-9', 'px-2', 'text-sm', 'bg-accent', 'text-accent-foreground']));
        // L'icona e la freccia: la freccia del gestionale, che si gira quando la tendina è aperta, a 4 pixel dal nome.
        expect(voce.findAll('svg')).toHaveLength(2);
        expect(voce.get('[data-freccia-tendina]').classes()).toEqual(expect.arrayContaining(['size-3.5', 'opacity-60', 'group-data-[state=open]:rotate-180', '-ml-1']));
        await apri();
        expect([...document.querySelectorAll<HTMLAnchorElement>('[data-voce-tendina][data-active]')].map((a) => a.dataset.voceTendina)).toEqual(['Fornitori']);
    });
});

describe('la freccia e la frase su una riga (decisioni 1471 e 1472)', () => {
    test('nel gestionale e nello studio la voce con la tendina ha la stessa freccia; la frase di ogni voce non va a capo', async () => {
        for (const aspetto of ['gestionale', 'studio'] as const) {
            await monta({ gruppi: [{ titolo: 'Rubrica', voci: [{ titolo: 'Fornitori', href: '/admin/fornitori', frase: 'Ditte e professionisti', icona: UsersRound }] }], aspetto, icona: UsersRound });
            const freccia = w!.get('button [data-freccia-tendina]');
            expect(freccia.classes()).toEqual(expect.arrayContaining(['size-3.5', 'opacity-60', 'transition-transform', 'group-data-[state=open]:rotate-180']));
            expect(w!.get('button').classes()).toContain('group');
            await apri();
            const frase = document.querySelector<HTMLElement>('[data-voce-tendina="Fornitori"] [data-frase-tendina]')!;
            expect(frase.textContent).toBe('Ditte e professionisti');
            expect(frase.classList.contains('whitespace-nowrap')).toBe(true);
            w!.unmount();
            w = null;
            document.body.innerHTML = '';
        }
    });
});

describe('le regole delle voci', () => {
    test('una voce contiene le sue pagine, con o senza il dominio e la ricerca', () => {
        expect(sullaPagina('/admin/fornitori/5/edit?x=1', 'https://studio.example/admin/fornitori')).toBe(true);
        expect(sullaPagina('/admin/fornitori-altro', '/admin/fornitori')).toBe(false);
        expect(sullaPagina('/admin/fornitori/5', '/admin/fornitori', true)).toBe(false);
        expect(voceDellaPagina([{ titolo: 'A', href: '/g/7/esercizi' }, { titolo: 'B', href: '/g/7/esercizi/3/piani-rate' }], '/g/7/esercizi/3/piani-rate/1')).toBe('/g/7/esercizi/3/piani-rate');
        expect(voceDellaPagina([{ titolo: 'A', href: '/g/7/esercizi' }], '/g/8')).toBeNull();
    });
});
