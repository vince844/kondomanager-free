// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra «Stampa» degli elenchi (decisione 1466): il nome c'è sempre, il foglio si sceglie da solo con più di quattro colonne finché
 * l'amministratore non lo cambia, la scelta resta per elenco nel `localStorage`, il foglio in piccolo ha le colonne scelte. Sotto `md` sale dal
 * basso, con gli interruttori e un esempio sotto ogni colonna, e senza il foglio in piccolo.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', () => ({ usePage: () => ({ props: { studio_nome: 'Studio Bianchi' } }) }));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave.split('.').pop() }));

const FinestraStampaElenco = (await import('./FinestraStampaElenco.vue')).default;
const { colonneAnagrafiche } = await import('@/lib/esporta/colonneDegliElenchi');

const STUB = {
    Dialog: { props: ['open'], template: '<div v-if="open" data-finestra><slot /></div>' },
    DialogContent: { template: '<div><slot /></div>' },
    DialogHeader: { template: '<div><slot /></div>' },
    DialogTitle: { template: '<h2><slot /></h2>' },
    DialogDescription: { template: '<p data-descrizione><slot /></p>' },
    Drawer: { props: ['open'], template: '<div v-if="open" data-cassetto><slot /></div>' },
    DrawerContent: { template: '<div><slot /></div>' },
    DrawerHeader: { template: '<div><slot /></div>' },
    DrawerTitle: { template: '<h2><slot /></h2>' },
    DrawerDescription: { template: '<p data-descrizione><slot /></p>' },
};

const RIGHE = [
    { id: 7, nome: 'Ada Conti', codice_fiscale: 'CNTDAA80A41H501U', indirizzo: 'Via Nazionale 12', email: 'ada@esempio.it', pec: null, telefono: '06 4410000', cellulare: null, condomini: [{ nome: 'Il Parco' }] },
    { id: 8, nome: 'Bruno Esposito', codice_fiscale: null, indirizzo: 'Via dei Mille 5', email: null, pec: 'bruno@pec.esempio.it', telefono: null, cellulare: '333 1200911', condomini: [] },
];

function monta(elenco: 'anagrafiche' | 'fornitori' = 'anagrafiche') {
    return mount(FinestraStampaElenco, {
        attachTo: document.body,
        props: {
            open: true,
            elenco,
            colonne: colonneAnagrafiche(),
            righe: RIGHE,
            titolo: "Stampa l'elenco delle anagrafiche",
            descrizione: '620 anagrafiche, con i filtri e la ricerca di ora.',
            titoloDelFoglio: 'Anagrafiche',
            rigaDelFoglio: '620 anagrafiche',
            indirizzo: ({ colonne, foglio }: { colonne: string[]; foglio: string }) => `/stampa?colonne=${colonne.join(',')}&foglio=${foglio}`,
        },
        global: { stubs: STUB },
    });
}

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

type Finestra = ReturnType<typeof monta>;
const casella = (w: Finestra, chiave: string) => w.get(`[data-colonna="${chiave}"] [role="checkbox"]`);
const foglio = (w: Finestra) => w.get('[data-testid="foglio-in-piccolo"]').attributes('data-foglio-in-piccolo');
const intestazioni = (w: Finestra) => w.findAll('[data-intestazione]').map((t) => t.attributes('data-intestazione'));
const stampa = (w: Finestra) => w.get('[data-testid="stampa-elenco"]').attributes('href');
const riepilogo = (w: Finestra) => w.get('[data-testid="riepilogo-stampa"]').text();

async function togli(w: Finestra, ...chiavi: string[]) {
    for (const c of chiavi) await casella(w, c).trigger('click');
    await flushPromises();
}

beforeEach(() => {
    localStorage.clear();
    telefono(false);
});

afterEach(() => {
    vi.unstubAllGlobals();
    document.body.innerHTML = '';
});

describe('FinestraStampaElenco, sul computer', () => {
    test('la prima volta tutte le colonne, il nome spuntato e fermo con «· sempre»', () => {
        const w = monta();
        expect(w.get('h2').text()).toBe("Stampa l'elenco delle anagrafiche");
        expect(w.get('[data-descrizione]').text()).toBe('620 anagrafiche, con i filtri e la ricerca di ora. Scegli le colonne: il foglio qui accanto cambia con te.');
        expect(casella(w, 'nome').attributes('data-state')).toBe('checked');
        expect(casella(w, 'nome').attributes('disabled')).toBeDefined();
        expect(w.get('[data-colonna="nome"]').text()).toBe('nome · sempre');
        expect(intestazioni(w)).toEqual(['nome', 'codice_fiscale', 'indirizzo', 'email', 'pec', 'telefono', 'cellulare', 'condomini']);
        expect(w.text()).toContain('La scelta resta per la prossima stampa.');
        expect(w.text()).toContain('Così esce la prima pagina');
    });

    test('il foglio in piccolo ha le colonne scelte, le righe della pagina e lo studio in testa; il PDF le stesse colonne', async () => {
        const w = monta();
        await togli(w, 'indirizzo', 'pec', 'cellulare', 'condomini');
        expect(intestazioni(w)).toEqual(['nome', 'codice_fiscale', 'email', 'telefono']);
        const foglioInPiccolo = w.get('[data-testid="foglio-in-piccolo"]');
        expect(foglioInPiccolo.text()).toContain('Studio Bianchi');
        expect(foglioInPiccolo.text()).toContain('Anagrafiche');
        expect(foglioInPiccolo.text()).toContain('620 anagrafiche');
        expect(foglioInPiccolo.findAll('tbody tr').map((r) => r.findAll('td').map((c) => c.text()))).toEqual([
            ['Ada Conti', 'CNTDAA80A41H501U', 'ada@esempio.it', '06 4410000'],
            ['Bruno Esposito', '', '', ''],
        ]);
        expect(stampa(w)).toBe('/stampa?colonne=nome,codice_fiscale,email,telefono&foglio=verticale');
    });

    test('il nome resta anche quando si toglie tutto il resto', async () => {
        const w = monta();
        await togli(w, 'nome', 'codice_fiscale', 'indirizzo', 'email', 'pec', 'telefono', 'cellulare', 'condomini');
        expect(intestazioni(w)).toEqual(['nome']);
        expect(stampa(w)).toBe('/stampa?colonne=nome&foglio=verticale');
        expect(riepilogo(w)).toBe('1 colonna · A4 verticale');
    });

    test('il foglio si sceglie da solo: più di quattro colonne orizzontale, quattro verticale', async () => {
        const w = monta();
        expect(foglio(w)).toBe('orizzontale');
        expect(riepilogo(w)).toBe('8 colonne · A4 orizzontale');
        await togli(w, 'pec', 'cellulare', 'condomini');
        expect(riepilogo(w)).toBe('5 colonne · A4 orizzontale');
        await togli(w, 'indirizzo');
        expect(foglio(w)).toBe('verticale');
        expect(riepilogo(w)).toBe('4 colonne · A4 verticale');
        expect(w.get('[data-foglio="verticale"]').attributes('data-acceso')).toBe('si');
    });

    test('la scelta del foglio fatta a mano resta, anche cambiando le colonne e riaprendo', async () => {
        const w = monta();
        await w.get('[data-foglio="verticale"]').trigger('click');
        await flushPromises();
        expect(foglio(w)).toBe('verticale');
        await togli(w, 'pec');
        await casella(w, 'pec').trigger('click');
        await flushPromises();
        expect(riepilogo(w)).toBe('8 colonne · A4 verticale');

        await w.setProps({ open: false });
        await w.setProps({ open: true });
        expect(foglio(w)).toBe('verticale');
        expect(stampa(w)).toContain('foglio=verticale');
    });

    test('la scelta si salva con una chiave per elenco, e si ritrova alla prossima apertura', async () => {
        const w = monta();
        await togli(w, 'pec', 'cellulare');
        expect(Object.keys(localStorage)).toEqual(['km_stampa_elenco_anagrafiche']);
        expect(JSON.parse(localStorage.getItem('km_stampa_elenco_anagrafiche')!)).toEqual({
            colonne: ['nome', 'codice_fiscale', 'indirizzo', 'email', 'telefono', 'condomini'],
            foglio: null,
        });
        w.unmount();

        const di_nuovo = monta();
        expect(intestazioni(di_nuovo)).toEqual(['nome', 'codice_fiscale', 'indirizzo', 'email', 'telefono', 'condomini']);
        di_nuovo.unmount();

        // Un altro elenco non la vede.
        const altro = monta('fornitori');
        expect(intestazioni(altro)).toHaveLength(8);
    });

    test('«Stampa» apre il PDF in un\'altra scheda e chiude la finestra; prima «Stampa», poi «Annulla»', async () => {
        const w = monta();
        const pulsante = w.get('[data-testid="stampa-elenco"]');
        expect(pulsante.attributes('target')).toBe('_blank');
        const fila = pulsante.element.parentElement!;
        expect(Array.from(fila.children).map((e) => e.textContent?.trim())).toEqual(['Stampa', 'Annulla']);
        await pulsante.trigger('click');
        expect(w.emitted('update:open')).toEqual([[false]]);
    });
});

describe('FinestraStampaElenco, sotto md', () => {
    test('sale dal basso: interruttori con un esempio, il foglio in due schede, niente foglio in piccolo', async () => {
        telefono(true);
        const w = monta();
        expect(w.find('[data-cassetto]').exists()).toBe(true);
        expect(w.find('[data-finestra]').exists()).toBe(false);
        expect(w.find('[data-testid="foglio-in-piccolo"]').exists()).toBe(false);
        expect(w.get('[data-descrizione]').text()).toBe('620 anagrafiche, con i filtri e la ricerca di ora.');

        const righe = w.findAll('[data-colonna]');
        expect(righe).toHaveLength(8);
        expect(righe.map((r) => r.get('[data-testid="esempio"]').text())).toEqual([
            'Ada Conti', 'CNTDAA80A41H501U', 'Via Nazionale 12', 'ada@esempio.it', 'bruno@pec.esempio.it', '06 4410000', '333 1200911', 'Il Parco',
        ]);
        const interruttoreNome = w.get('[data-colonna="nome"] [role="switch"]');
        expect(interruttoreNome.attributes('disabled')).toBeDefined();
        expect(interruttoreNome.attributes('data-state')).toBe('checked');

        await w.get('[data-testid="solo-il-nome"]').trigger('click');
        expect(riepilogo(w)).toBe('1 colonna · A4 verticale');
        expect(stampa(w)).toBe('/stampa?colonne=nome&foglio=verticale');

        await w.get('[data-colonna="email"] [role="switch"]').trigger('click');
        await flushPromises();
        expect(stampa(w)).toBe('/stampa?colonne=nome,email&foglio=verticale');

        await w.get('[data-foglio="orizzontale"]').trigger('click');
        expect(w.get('[data-foglio="orizzontale"]').attributes('aria-checked')).toBe('true');
        expect(riepilogo(w)).toBe('2 colonne · A4 orizzontale');

        await w.get('[data-testid="tutte-le-colonne"]').trigger('click');
        expect(riepilogo(w)).toBe('8 colonne · A4 orizzontale');
    });
});
