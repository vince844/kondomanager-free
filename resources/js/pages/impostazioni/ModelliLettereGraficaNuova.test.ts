// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Modelli delle lettere» nella grafica nuova (decisione 1049):
 * - in alto «‹ Stampe» (solo a chi gestisce le stampe) e «Guida» nera, per ultima; il titolo per i lettori di schermo; lo sfondo grigio;
 * - tre card con il solo dato: «Modelli dello studio» (lettere e verbale), «Per un condominio» con accanto in quanti condomini, «L'ultimo cambiato»
 *   con il giorno e accanto il nome; a zero il numero è grigio, senza modelli «Nessuno»;
 * - una scheda per tipo, con il numero dei modelli dello studio, e «Il verbale dell'assemblea» per ultima; si apre la prima;
 * - «Nuovo modello» apre la finestra con il tipo della scheda; nella scheda del verbale, la finestra del verbale;
 * - un clic su un campo lo mette nel testo dove c'è il cursore, o in fondo;
 * - salvare ed eliminare tengono la scheda aperta (`preserveState`);
 * - i modelli del verbale: le righe come quelle delle lettere, la riga vuota, «Elimina» con la conferma in una finestra e una richiesta sola;
 * - i menu sono quelli dell'elenco delle segnalazioni (`MenuFiltroSelect`); il tipo di un modello salvato si legge e basta.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { documento, paragrafo } from '@/lib/assemblee/verbale/struttura';

const inertia = vi.hoisted(() => ({ post: vi.fn(), put: vi.fn(), delete: vi.fn() }));
vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: inertia,
    usePage: () => ({ props: {} }),
}));
(globalThis as unknown as { route: unknown }).route = (nome: string, p?: Record<string, unknown> | number) => (p ? `/${nome}/${typeof p === 'number' ? p : Object.values(p).join('/')}` : `/${nome}`);
vi.setConfig({ testTimeout: 20000 });
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };
(globalThis as unknown as { ClipboardEvent: unknown }).ClipboardEvent ??= class extends Event { clipboardData = null; };

const Pagina = (await import('./ModelliLettere.vue')).default;
const ModelliDelVerbale = (await import('@/components/assemblee/verbale/ModelliDelVerbale.vue')).default;
const MenuFiltroSelect = (await import('@/components/MenuFiltroSelect.vue')).default;
const { AVVISO } = await import('@/components/impostazioni/caselle/classi');
const SORGENTE = readFileSync(resolve(process.cwd(), 'resources/js/pages/impostazioni/ModelliLettere.vue'), 'utf8');
const SORGENTE_VERBALE = readFileSync(resolve(process.cwd(), 'resources/js/components/assemblee/verbale/ModelliDelVerbale.vue'), 'utf8');

const sezioneDelVerbale = (modelli: unknown[] = []) => ({
    testo_del_programma: { prima: documento([paragrafo('Il giorno [giorno].')]), dopo: documento([paragrafo('Letto e sottoscritto.')]) },
    modelli,
    campi: { '[giorno]': 'il giorno della riunione' },
});
const MODELLO_DEL_VERBALE = { id: 4, nome: 'Verbale di Le Rose', prima: documento([paragrafo('Regolarmente convocata.')]), dopo: documento([paragrafo('Letto.')]),
    condominio: { id: 2, nome: 'Le Rose' }, cambiato_da: 'Andrea Costa', cambiato_il: '2026-04-02' };

const props = (extra: Record<string, unknown> = {}) => ({
    tipi: [{ tipo: 'promemoria', nome: 'Promemoria' }, { tipo: 'sollecito', nome: 'Sollecito' }, { tipo: 'diffida', nome: 'Diffida' }],
    testi_del_programma: { promemoria: 'Programma promemoria', sollecito: 'Programma sollecito', diffida: 'Programma diffida' },
    modelli: [
        { id: 5, tipo: 'sollecito', nome: 'Sollecito cortese', testo: 'Gentile [nome].', condominio: null, cambiato_da: 'Marta Neri', cambiato_il: '2026-03-20' },
        { id: 6, tipo: 'sollecito', nome: 'Per Le Rose', testo: 'Le Rose, [nome].', condominio: { id: 2, nome: 'Le Rose' }, cambiato_da: null, cambiato_il: '2026-03-21' },
        { id: 7, tipo: 'diffida', nome: 'Diffida di Via Verdi', testo: 'Verdi, [nome].', condominio: { id: 3, nome: 'Via Verdi 3' }, cambiato_da: 'Gino Rossi', cambiato_il: '2026-03-22' },
    ],
    condomini: [{ id: 2, nome: 'Le Rose' }, { id: 3, nome: 'Via Verdi 3' }],
    campi: { '[nome]': 'il nome della persona', '[totale]': 'il totale della lettera' },
    esempio: { nome: 'Maria Bianchi', totale: '€ 180,00', termine: '15 giorni', condominio: 'Le Rose' },
    puo_modificare: true,
    ...extra,
});

/** Il verbale, nella pagina, sostituito da uno che dice quando gli si chiede un modello nuovo. */
const nuovoDelVerbale = vi.fn();
const VerbaleFinto = defineComponent({ props: ['verbale', 'condomini', 'puoModificare', 'filtroCondominio'], setup(_, { expose }) {
    expose({ nuovo: nuovoDelVerbale });

    return () => h('div', { 'data-testid': 'verbale-finto' });
} });

let w: VueWrapper | null = null;
const monta = (extra: Record<string, unknown> = {}, verbaleVero = false) => {
    w = mount(Pagina, { attachTo: document.body, props: props(extra) as any, global: { stubs: {
        AppLayout: { props: ['sfondo', 'breadcrumbs'], template: '<div data-testid="layout" :data-sfondo="sfondo"><slot /></div>' },
        ModelliLettereGuide: { props: ['open'], template: '<div data-testid="guida" :data-open="String(open)" />' },
        ...(verbaleVero ? {} : { ModelliDelVerbale: VerbaleFinto }),
    } } });

    return w;
};
const el = <T extends HTMLElement>(id: string) => document.body.querySelector(`[data-testid="${id}"]`) as T | null;
const tutti = (sel: string) => [...document.body.querySelectorAll<HTMLElement>(sel)];
const testoDi = (x: Element | null) => (x?.textContent ?? '').replace(/\s+/g, ' ').trim();
const card = (nome: string) => document.body.querySelector(`[data-card="${nome}"]`)!;
/** Il testo di una card come si legge: l'etichetta e il dato, separati (jsdom non mette lo spazio che a video fa il blocco). */
const testoCard = (nome: string) => [...card(nome).querySelectorAll('p')].map((p) => testoDi(p)).join(' ');
/** Il menu (quello dell'elenco delle segnalazioni) nel riquadro con quel `data-testid`; la voce si sceglie dal menu, che ha la sua prova. */
const menu = (id: string) => {
    const pulsante = document.body.querySelector(`[data-testid="${id}"] [data-menu-filtro]`);

    return pulsante ? w!.findAllComponents(MenuFiltroSelect).find((m) => m.find('[data-menu-filtro]').element === pulsante) : undefined;
};
const scegli = async (id: string, valore: string | null) => {
    menu(id)!.vm.$emit('update:modelValue', valore);
    await flushPromises();
};
const valore = (nome: string) => card(nome).querySelector('[data-valore]')!;
const scheda = async (tipo: string) => {
    el<HTMLButtonElement>(`scheda-${tipo}`)!.click();
    await flushPromises();
};
const bottone = (dentro: Element, etichetta: string) => [...dentro.querySelectorAll('button')].find((b) => b.textContent?.trim() === etichetta) as HTMLButtonElement | undefined;

beforeEach(() => { inertia.post.mockReset(); inertia.put.mockReset(); inertia.delete.mockReset(); nuovoDelVerbale.mockReset(); });
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });

describe('in alto e intorno', () => {
    test('«‹ Stampe» a sinistra, «Guida» nera per ultima, che apre la guida; il titolo per i lettori di schermo; lo sfondo grigio', async () => {
        monta();
        const azioni = tutti('[data-azione]').map((a) => a.getAttribute('data-azione'));
        expect(azioni).toEqual(['stampe', 'guida']);
        expect(document.body.querySelector('[data-azione="stampe"]')!.getAttribute('href')).toBe('/impostazioni/stampe');
        expect(document.body.querySelector('[data-azione="guida"]')!.className).toContain('bg-neutral-950');
        expect(el('guida')!.getAttribute('data-open')).toBe('false');
        (document.body.querySelector('[data-azione="guida"]') as HTMLButtonElement).click();
        await flushPromises();
        expect(el('guida')!.getAttribute('data-open')).toBe('true');
        expect(document.body.querySelector('h1')!.className).toContain('sr-only');
        expect(el('layout')!.getAttribute('data-sfondo')).toBe('grigio');
    });

    test('senza il permesso niente «‹ Stampe», e la frase su chi li cambia è un avviso', () => {
        monta({ puo_modificare: false });
        expect(document.body.querySelector('[data-azione="stampe"]')).toBeNull();
        expect(document.body.querySelector('[data-azione="guida"]')).not.toBeNull();
        expect(el('senza-permesso')!.className).toBe(AVVISO);
    });
});

describe('le card', () => {
    test('il solo dato: quanti modelli (lettere e verbale), quanti per un condominio e in quanti condomini, l\'ultimo cambiato con il nome', () => {
        monta({ verbale: sezioneDelVerbale([MODELLO_DEL_VERBALE]) });
        expect(tutti('[data-card]').map((c) => c.getAttribute('data-card'))).toEqual(['dello-studio', 'per-un-condominio', 'ultimo-cambiato']);
        expect(testoCard('dello-studio')).toBe('Modelli dello studio 4');
        // Le Rose (una lettera e il verbale) e Via Verdi 3: tre modelli in due condomini.
        expect(testoCard('per-un-condominio')).toBe('Per un condominio 3 in 2 condomini');
        expect(testoCard('ultimo-cambiato')).toBe('L\'ultimo cambiato 02/04/2026 Verbale di Le Rose');
        expect(card('ultimo-cambiato').querySelector('[data-accanto]')!.className).toContain('text-muted-foreground');
        // Solo il dato: nessuna frase sotto.
        for (const c of tutti('[data-card]')) expect(c.querySelectorAll('p')).toHaveLength(2);
    });

    test('un condominio solo si dice al singolare', () => {
        monta({ modelli: [props().modelli[1]] });
        expect(testoCard('per-un-condominio')).toBe('Per un condominio 1 in 1 condominio');
    });

    test('senza modelli: gli zeri grigi, l\'accanto non c\'è, «Nessuno»', () => {
        monta({ modelli: [] });
        expect(valore('dello-studio').className).toContain('text-muted-foreground');
        expect(valore('per-un-condominio').className).toContain('text-muted-foreground');
        expect(card('per-un-condominio').querySelector('[data-accanto]')).toBeNull();
        expect(testoCard('ultimo-cambiato')).toBe('L\'ultimo cambiato Nessuno');
        expect(valore('ultimo-cambiato').className).toContain('text-muted-foreground');
        w!.unmount();
        document.body.innerHTML = '';
        monta();
        expect(valore('dello-studio').className).toContain('text-foreground');
        expect(valore('dello-studio').className).not.toContain('text-muted-foreground');
    });
});

describe('le schede', () => {
    test('una per tipo con il numero dei modelli dello studio, il verbale per ultimo; si apre la prima', () => {
        monta({ verbale: sezioneDelVerbale([MODELLO_DEL_VERBALE]) });
        const schede = tutti('[role="tab"]');
        expect(schede.map((s) => s.getAttribute('data-testid'))).toEqual(['scheda-promemoria', 'scheda-sollecito', 'scheda-diffida', 'scheda-verbale']);
        expect(schede.map((s) => s.querySelector('[data-quanti]')!.textContent)).toEqual(['0', '2', '1', '1']);
        expect(testoDi(el('scheda-verbale'))).toBe('Il verbale dell\'assemblea 1');
        expect(schede.map((s) => s.getAttribute('aria-selected'))).toEqual(['true', 'false', 'false', 'false']);
        expect(el('tipo-promemoria')).not.toBeNull();
        expect(el('tipo-sollecito')).toBeNull();
    });

    test('senza la sezione del verbale non c\'è la sua scheda', () => {
        monta();
        expect(el('scheda-verbale')).toBeNull();
    });

    test('un clic apre la scheda: le altre si chiudono, il verbale c\'è solo nella sua', async () => {
        monta({ verbale: sezioneDelVerbale() });
        await scheda('sollecito');
        expect(el('scheda-sollecito')!.getAttribute('aria-selected')).toBe('true');
        expect(el('tipo-sollecito')).not.toBeNull();
        expect(el('tipo-promemoria')).toBeNull();
        expect(el('verbale-finto')).toBeNull();
        await scheda('verbale');
        expect(el('verbale-finto')).not.toBeNull();
        expect(el('tipo-sollecito')).toBeNull();
    });

    test('la scheda vuota lo dice; con il filtro, dice che è il filtro', async () => {
        monta();
        expect(testoDi(el('nessun-modello'))).toBe('Ancora nessun modello dello studio: «Duplica» il testo del programma, o «Nuovo modello».');
        await scheda('diffida');
        expect(el('nessun-modello')).toBeNull();
        await scegli('filtro-condominio', '2');
        expect(testoDi(el('nessun-modello'))).toBe('Nessun modello dello studio con questo filtro.');
    });
});

describe('«Nuovo modello» e la finestra', () => {
    test('apre la finestra con il tipo della scheda; nella scheda del verbale, la finestra del verbale', async () => {
        monta({ verbale: sezioneDelVerbale() });
        await scheda('diffida');
        el<HTMLButtonElement>('nuovo-modello')!.click();
        await flushPromises();
        expect(menu('form-tipo')!.props('modelValue')).toBe('diffida');
        expect(menu('form-vale-per')!.props('modelValue')).toBeNull();
        expect(menu('form-vale-per')!.props('placeholder')).toBe('Scegli per quali condomini');
        el<HTMLButtonElement>('form-annulla')!.click();
        await flushPromises();
        expect(el('finestra-modello')).toBeNull();
        await scheda('verbale');
        el<HTMLButtonElement>('nuovo-modello')!.click();
        await flushPromises();
        expect(nuovoDelVerbale).toHaveBeenCalledTimes(1);
        expect(el('finestra-modello')).toBeNull();
    });

    test('la finestra dello standard: il riepilogo nel piede dice che le lettere già scritte non cambiano', async () => {
        monta();
        el<HTMLButtonElement>('nuovo-modello')!.click();
        await flushPromises();
        expect(el('finestra-modello')!.querySelector('[role="status"]')!.textContent).toBe('Cambiare un modello non cambia le lettere già scritte.');
        expect(testoDi(el('form-salva'))).toBe('Salva il modello');
    });

    test('un clic su un campo lo mette dove c\'è il cursore, e il cursore va dopo il campo; senza cursore, in fondo', async () => {
        monta();
        el<HTMLButtonElement>('nuovo-modello')!.click();
        await flushPromises();
        const area = el<HTMLTextAreaElement>('form-testo')!;
        const campo = (c: string) => document.body.querySelector<HTMLButtonElement>(`[data-campo="${c}"]`)!;
        // Il testo mai toccato: il campo va in fondo.
        campo('[nome]').click();
        await flushPromises();
        expect(area.value).toBe('[nome]');
        area.value = 'Gentile , il totale.';
        area.dispatchEvent(new Event('input'));
        await flushPromises();
        area.setSelectionRange(8, 8);
        area.dispatchEvent(new Event('keyup'));
        campo('[nome]').click();
        await flushPromises();
        expect(area.value).toBe('Gentile [nome], il totale.');
        expect(area.selectionStart).toBe(14);
        // Una parola selezionata si sostituisce.
        area.setSelectionRange(19, 25);
        area.dispatchEvent(new Event('select'));
        campo('[totale]').click();
        await flushPromises();
        expect(area.value).toBe('Gentile [nome], il [totale].');
    });
});

describe('salvare ed eliminare tengono la scheda aperta', () => {
    test('nuovo, modifica ed elimina con `preserveState` e `preserveScroll`', async () => {
        monta();
        await scheda('sollecito');
        bottone(el('modello-5')!, 'Modifica')!.click();
        await flushPromises();
        el<HTMLButtonElement>('form-salva')!.click();
        expect(inertia.put.mock.calls[0][2]).toMatchObject({ preserveState: true, preserveScroll: true });
        bottone(el('programma-sollecito')!, 'Duplica')!.click();
        await flushPromises();
        await scegli('form-vale-per', 'tutti');
        el<HTMLButtonElement>('form-salva')!.click();
        expect(inertia.post.mock.calls[0][2]).toMatchObject({ preserveState: true, preserveScroll: true });
        bottone(el('modello-6')!, 'Elimina')!.click();
        await flushPromises();
        el<HTMLButtonElement>('elimina-conferma')!.click();
        expect(inertia.delete.mock.calls[0][1]).toMatchObject({ preserveState: true, preserveScroll: true });
    });
});

describe('i modelli del verbale, nella loro scheda', () => {
    const montaVerbale = (modelli: unknown[], puoModificare = true) => {
        w = mount(ModelliDelVerbale, { attachTo: document.body, props: { verbale: sezioneDelVerbale(modelli), condomini: [{ id: 2, nome: 'Le Rose' }], puoModificare, filtroCondominio: null } });

        return w;
    };

    test('le righe come quelle delle lettere: «Vale per», «Cambiato da», i pulsanti; la riga vuota', () => {
        montaVerbale([MODELLO_DEL_VERBALE]);
        const riga = document.body.querySelector('[data-testid="modello-verbale"]')!;
        expect(testoDi(riga)).toContain('Vale per Le Rose');
        expect(testoDi(riga)).toContain('Cambiato da Andrea Costa il 02/04/2026');
        expect(['Modifica', 'Duplica', 'Elimina'].map((b) => !!bottone(riga, b))).toEqual([true, true, true]);
        w!.unmount();
        document.body.innerHTML = '';
        montaVerbale([]);
        expect(el('nessun-modello-verbale')).not.toBeNull();
        expect(el('programma-verbale')).not.toBeNull();
    });

    test('«Elimina» chiede la conferma in una finestra, con il pulsante rosso; premuto due volte manda una richiesta sola', async () => {
        montaVerbale([MODELLO_DEL_VERBALE]);
        bottone(document.body.querySelector('[data-testid="modello-verbale"]')!, 'Elimina')!.click();
        await flushPromises();
        expect(testoDi(el('conferma-elimina-verbale'))).toContain('Eliminare «Verbale di Le Rose»?');
        const conferma = el<HTMLButtonElement>('elimina-conferma-verbale')!;
        expect(conferma.className).toContain('bg-red-600');
        conferma.click();
        conferma.click();
        await flushPromises();
        expect(inertia.delete).toHaveBeenCalledTimes(1);
        expect(inertia.delete.mock.calls[0][1]).toMatchObject({ preserveState: true, preserveScroll: true });
    });

    test('«nuovo» si chiama dalla pagina: apre la finestra del verbale', async () => {
        montaVerbale([]);
        (w!.vm as unknown as { nuovo: () => void }).nuovo();
        await flushPromises();
        expect(el('salva-modello-verbale')).not.toBeNull();
    });

    test('senza il permesso, nessun pulsante', () => {
        montaVerbale([MODELLO_DEL_VERBALE], false);
        expect(document.body.querySelectorAll('[data-testid="modello-verbale"] button')).toHaveLength(0);
        expect(el('duplica-programma-verbale')).toBeNull();
    });
});

describe('lo standard delle pagine', () => {
    test('niente pillole, niente maiuscolo, niente spaziatura fissa, niente testo sotto i 12 px; i menu con vSelect', () => {
        for (const s of [SORGENTE, SORGENTE_VERBALE]) {
            const template = s.slice(s.indexOf('<template>'));
            expect(template).not.toMatch(/rounded-full/);
            expect(template).not.toMatch(/\buppercase\b/);
            expect(template).not.toMatch(/font-mono/);
            expect(template).not.toMatch(/text-\[(?:[0-9]|1[01])px\]/);
            expect(template).not.toMatch(/<select\b/);
            // I menu sono quelli dell'elenco delle segnalazioni, non più `v-select`.
            expect(s).not.toMatch(/v-select|vue-select/);
            expect(template).toContain('<MenuFiltroSelect');
        }
        expect(SORGENTE).not.toContain('PageHeaderGuide');
    });
});
