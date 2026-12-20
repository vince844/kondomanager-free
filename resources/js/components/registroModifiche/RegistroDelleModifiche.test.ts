// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La pagina del registro delle modifiche (scene 2 e 5 della bozza, §14 del progetto della 1.12.0-beta.13).
 *
 * - Le tre card: il mese con quante modifiche e da chi, l'integrità, la conservazione (lo slot `conservazione`).
 * - I filtri sono i menu dell'elenco delle segnalazioni (`MenuFiltroSelect`, «tutti» è il segnaposto) e **non ricaricano la pagina**: una visita parziale
 *   di `righe`, `riepilogo` e `filtri`, con `preserveState` e `preserveScroll`; un filtro cambiato torna alla prima pagina e tiene le righe per pagina.
 *   Nei test la voce si sceglie dal menu (`update:modelValue`), come la prova di «Nuovo utente»: il menu ha la sua prova (`MenuFiltroSelect.test.ts`).
 * - La tabella a colonne fisse con le intestazioni della bozza; un dato solo con il valore di prima barrato; «Il programma» con il suo badge; la riga
 *   annullata da un ripristino con il badge; «Storia» apre il cassetto della scheda, «Apri» è un collegamento.
 * - Un dato solo con «Prima» e «Dopo» di due righe ciascuno; quello tagliato apre il cassetto con i due testi interi (decisione 1452).
 * - **Le pagine delle altre tabelle** al posto di «Mostra altre»: il conto delle righe, «Righe per pagina» (20, 50, 100), «Pagina 2 di 16» e le quattro
 *   frecce; una freccia o le righe per pagina chiedono le sole righe (una visita parziale); al telefono il conto sopra, la pagina e le frecce sotto.
 * - Il menu «Registro» accanto a «Guida» (decisione 570): «Verifica l'integrità» e, nel condominio e solo all'amministratore, «Sospendi la cancellazione»
 *   («Togli la sospensione» se è in corso). «Stampa» è un pulsante accanto al menu (`FinestraDellaStampa.test.ts`). Nei test il menu si monta aperto: le sue parti diventano semplici contenitori, e una voce cliccata
 *   manda `select` come quella vera.
 * - «Verifica l'integrità»: le due frasi della bozza; con una riga che non torna, «Scarica il rapporto».
 * - La pagina del condominio passa il condominio al menu, che monta la sospensione; le due pagine montano la conservazione; nessuna pagina usa `v-html`.
 * - La guida e la frase in fondo alla pagina dicono la finestra della stampa e il periodo dal … al ….
 * - **La grafica nuova, nella sola pagina dello studio** (`grafica-nuova`): le card, la barra dei filtri con il conto delle righe e la tabella in tre
 *   riquadri bianchi; la testa della tabella come quella dei registri delle email; «Storia», «Apri», «Stampa» e «Registro» da 30 pixel; sotto il riquadro
 *   il piede delle altre pagine (`BarraPaginazioneElenco`); la pagina del condominio resta com'era (la grafica nuova del gestionale arriva con la 2.0).
 *
 * Che cosa non copre: le righe e i filtri del server (`tests/Feature/RegistroModifiche/PagineDelRegistroTest.php`).
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { nextTick } from 'vue';
import { simulaLeMisure } from '@/components/testoTagliatoDiProva';

const routerGet = vi.fn();
const routerReload = vi.fn();
const axiosGet = vi.fn();
const axiosPost = vi.fn();
vi.mock('axios', () => ({ default: { get: (...a: unknown[]) => axiosGet(...a), post: (...a: unknown[]) => axiosPost(...a) } }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    InfiniteScroll: { template: '<div><slot /><slot name="next" :fetch="() => {}" :has-more="true" :loading="false" /></div>' },
    router: { get: (...a: unknown[]) => routerGet(...a), reload: (...a: unknown[]) => routerReload(...a), visit: vi.fn() },
}));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (nome: string) => nome }) }));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };
// Il menu delle righe per pagina, quello dell'elenco delle segnalazioni (`Select`): aperto, con le voci, come nella prova di `BarraPaginazioneElenco`.
vi.mock('@/components/ui/select', () => ({
    Select: { name: 'Select', props: ['modelValue'], emits: ['update:modelValue'], template: '<div data-select-stub :data-value="modelValue"><slot /></div>' },
    SelectTrigger: { name: 'SelectTrigger', template: '<button type="button"><slot /></button>' },
    SelectValue: { name: 'SelectValue', props: ['placeholder'], template: '<span>{{ placeholder }}</span>' },
    SelectContent: { name: 'SelectContent', template: '<div><slot /></div>' },
    SelectItem: { name: 'SelectItem', props: ['value'], template: '<div data-select-item :data-item-value="value"><slot /></div>' },
}));

const Registro = (await import('./RegistroDelleModifiche.vue')).default;
const MenuFiltroSelect = (await import('@/components/MenuFiltroSelect.vue')).default;
const Pulsanti = (await import('./PulsantiDelRegistro.vue')).default;

const contenitore = { template: '<div><slot /></div>' };
const voce = { emits: ['select'], template: '<div role="menuitem" @click="$emit(\'select\', $event)"><slot /></div>' };
const MENU = { DropdownMenu: contenitore, DropdownMenuTrigger: contenitore, DropdownMenuContent: contenitore, DropdownMenuItem: voce };
/** Il menu «Registro» montato aperto. */
const montaPulsanti = (props: Record<string, unknown>) => mount(Pulsanti, { attachTo: document.body, props: { stampa: stampaDiProva(), ...props } as never,
    global: { stubs: MENU } });

const riga = (id: number, extra: Record<string, unknown> = {}) => ({
    id, avvenuta_il: '16/12/2026 09:12', registrata_il: '16/12/2026 09:12',
    autore: { tipo: 'persona', nome: 'Marco Galli', ruolo: 'collaboratore', origine: 'pagina', dettaglio: null },
    area: 'persone', azione: 'modificata', oggetto: { tipo: 'anagrafica', id: 7, nome: 'Anagrafica di Ida Romano' }, scheda: { tipo: 'anagrafica', id: 7 },
    riepilogo: null, perche: null, rimando: null, oscurata: false, annullata_dal_ripristino_del: null, fuori_dal_programma: false, nota: null, apri: null,
    storia: { tipo: 'anagrafica', id: 7 },
    azione_parola: 'Modificata', area_parola: 'Persone e fornitori', condomini: ['Via Roma 12'],
    campi: [{ chiave: 'telefono', etichetta: 'Telefono', prima: '333 120 4455', dopo: '347 880 1290', segreto: false }],
    cambiato: 'Telefono: 333 120 4455 → 347 880 1290',
    ...extra,
});
const scelta = (valore: string, nome: string) => ({ valore, nome });
/** Ciò che serve alla finestra della stampa (le sue prove sono in `FinestraDellaStampa.test.ts`). */
const stampaDiProva = () => ({ indirizzo: '/stampa', conto: '/conto', filtri: { chi: null, area: null, azione: null, mese: '2026-12', cerca: null, condominio: null },
    scelte: { chi: [scelta('', 'Tutti')], aree: [scelta('', 'Tutto')], azioni: [scelta('', 'Tutto')], mesi: [scelta('2026-12', 'Dicembre 2026'), scelta('tutti', 'Tutti i mesi')],
        condomini: [] }, esercizio: null, delloStudio: true, luogo: 'Tutti i condomini e lo studio' });
const props = (extra: Record<string, unknown> = {}) => ({
    righe: {
        data: [
            riga(3, { autore: { tipo: 'programma', nome: 'Il programma', ruolo: null, origine: 'pianificato', dettaglio: 'pubblicazione' }, azione: 'gesto',
                oggetto: { tipo: 'comunicazione', id: 9, nome: 'Comunicazione «Lavori al portone»' }, campi: [], cambiato: 'Pubblicata in bacheca',
                perche: 'Programmata da Andrea Costa per il 09/12/2026 alle 08:00', apri: '/admin/comunicazioni/9', storia: null }),
            riga(2),
            riga(1, { campi: [{ chiave: 'email', etichetta: 'Email', prima: 'a', dopo: 'b', segreto: false }, { chiave: 'pec', etichetta: 'PEC', prima: null, dopo: 'c', segreto: false }],
                cambiato: 'Email e PEC (2 dati)', annullata_dal_ripristino_del: '15/12/2026' }),
        ],
        current_page: 2,
        last_page: 16,
        per_page: 20,
        total: 312,
    },
    riepilogo: { mese: { nome: 'Dicembre 2026', modifiche: 312, frase: 'da 2 persone e dal programma' },
        integrita: { stato: 'integro', parola: 'Integro', frase: '4.812 righe dal 01/11/2026 · verificato il 16/12 alle 10:10' } },
    scelte: {
        chi: [scelta('', 'Tutti'), scelta('2', 'Marco Galli'), scelta('programma', 'Il programma')],
        aree: [scelta('', 'Tutto'), scelta('persone', 'Persone e fornitori')],
        azioni: [scelta('', 'Tutto'), scelta('modificata', 'Modificata')],
        mesi: [scelta('2026-12', 'Dicembre 2026'), scelta('tutti', 'Tutti i mesi')],
        condomini: [],
    },
    filtri: { chi: null, area: null, azione: null, mese: '2026-12', cerca: null, condominio: null },
    delloStudio: false,
    ...extra,
});

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; routerGet.mockReset(); routerReload.mockReset(); axiosGet.mockReset(); axiosPost.mockReset(); document.body.innerHTML = ''; });
const pulito = (t: string | null | undefined) => (t ?? '').replace(/\s+/g, ' ').trim();
const corpo = () => document.body;
/** Il testo come si legge a video: i pezzi dei vari elementi separati da uno spazio (jsdom non mette gli spazi che a video fa il `gap`). */
const parole = (el: Element | null | undefined) => {
    if (!el) return '';
    const cammino = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
    const pezzi: string[] = [];
    while (cammino.nextNode()) {
        const t = (cammino.currentNode.textContent ?? '').trim();
        if (t) pezzi.push(t);
    }

    return pezzi.join(' ').replace(/\s+/g, ' ');
};
/** Il menu di un filtro: quello il cui pulsante sta nel riquadro con quel `data-testid`. */
const menu = (testid: string) => {
    const pulsante = corpo().querySelector(`[data-testid="${testid}"] [data-menu-filtro]`);

    return w!.findAllComponents(MenuFiltroSelect).find((m) => m.find('[data-menu-filtro]').element === pulsante)!;
};
/** Sceglie la voce con quel nome, come un clic nel menu. */
const nelMenu = async (testid: string, testo: string) => {
    if (testid === 'righe-per-pagina') {
        w!.findAllComponents({ name: 'Select' }).find((c) => corpo().querySelector('[data-testid="righe-per-pagina"]')!.contains(c.element))!.vm.$emit('update:modelValue', testo);
    } else {
        const m = menu(testid);
        const voce = (m.props('options') as Array<{ value: string; label: string }>).find((o) => o.label === testo)!;
        m.vm.$emit('update:modelValue', voce.value);
    }
    await flushPromises();
};

describe('la pagina del registro', () => {
    test('le tre card della bozza; la conservazione è lo slot', async () => {
        w = mount(Registro, { attachTo: document.body, props: props() as never, slots: { conservazione: '<div data-testid="nello-slot">10 anni</div>' } });
        await flushPromises();
        expect(parole(corpo().querySelector('[data-testid="card-mese"]'))).toBe('Dicembre 2026 312 modifiche da 2 persone e dal programma');
        expect(parole(corpo().querySelector('[data-testid="card-integrita"]'))).toBe('Integrità Integro 4.812 righe dal 01/11/2026 · verificato il 16/12 alle 10:10');
        expect(corpo().querySelector('[data-testid="card-conservazione"] [data-testid="nello-slot"]')).not.toBeNull();
    });

    test('i filtri sono i menu dell\'elenco delle segnalazioni e non ricaricano la pagina: una visita parziale delle righe, del riepilogo e dei filtri', async () => {
        w = mount(Registro, { attachTo: document.body, props: props() as never });
        await flushPromises();
        expect([...corpo().querySelectorAll('[data-testid="filtri"] [data-menu-filtro]')]).toHaveLength(4);
        expect(corpo().querySelector('[data-testid="filtri"] select')).toBeNull();
        expect(corpo().querySelector('[data-testid="filtri"] .v-select')).toBeNull();
        // «Tutti» e «Tutto» sono il segnaposto, non una voce: la «x» ci torna.
        expect(pulito(corpo().querySelector('[data-testid="filtro-chi"] [data-menu-filtro]')!.textContent)).toBe('Chi: tutti');
        expect((menu('filtro-chi').props('options') as Array<{ label: string }>).map((o) => o.label)).not.toContain('Tutti');
        expect(menu('filtro-mese').props('clearable')).toBe(false);

        await nelMenu('filtro-chi', 'Il programma');
        expect(routerGet).toHaveBeenCalledTimes(1);
        const [, parametri, opzioni] = routerGet.mock.calls[0];
        expect(parametri).toEqual({ chi: 'programma', mese: '2026-12' });
        expect(opzioni).toMatchObject({ only: ['righe', 'riepilogo', 'filtri'], preserveState: true, preserveScroll: true, replace: true });
        expect(opzioni.reset).toBeUndefined();

        // La «x» del menu torna a «Chi: tutti»: il filtro si toglie.
        menu('filtro-chi').vm.$emit('update:modelValue', null);
        await flushPromises();
        expect(routerGet).toHaveBeenCalledTimes(2);
        expect(routerGet.mock.calls[1][1]).toEqual({ mese: '2026-12' });
    });

    test('un filtro cambiato torna alla prima pagina e tiene le righe per pagina scelte', async () => {
        w = mount(Registro, { attachTo: document.body, props: props({ righe: { ...props().righe, per_page: 50, last_page: 7 } }) as never });
        await flushPromises();
        await nelMenu('filtro-area', 'Persone e fornitori');
        expect(routerGet.mock.calls[0][1]).toEqual({ area: 'persone', mese: '2026-12', per_page: 50 });
    });

    test('la pagina dello studio ha anche il condominio fra i filtri', async () => {
        w = mount(Registro, { attachTo: document.body, props: props({ delloStudio: true, scelte: { ...props().scelte, condomini: [scelta('', 'Tutti i condomini'), scelta('4', 'Via Roma 12')] } }) as never });
        await flushPromises();
        expect([...corpo().querySelectorAll('[data-testid="filtri"] [data-menu-filtro]')]).toHaveLength(5);
        await nelMenu('filtro-condominio', 'Via Roma 12');
        expect(routerGet.mock.calls[0][1]).toEqual({ mese: '2026-12', condominio: '4' });
    });

    test('la tabella a colonne fisse con le intestazioni della bozza, il programma, il valore di prima senza barrato, la riga annullata, «Storia» e «Apri»', async () => {
        w = mount(Registro, { attachTo: document.body, props: props() as never });
        await flushPromises();
        const tabella = corpo().querySelector('[data-testid="tabella-registro"]') as HTMLTableElement;
        expect(tabella.className).toContain('table-fixed');
        expect([...tabella.querySelectorAll('th')].map((t) => pulito(t.textContent))).toEqual(['Quando', 'Chi', 'Su che cosa', 'Che cosa è cambiato', 'Azioni']);
        const righe = [...tabella.querySelectorAll('[data-testid="riga-registro"]')];
        expect(pulito(righe[0].children[1].textContent)).toBe('Il programma');
        expect(righe[0].children[1].querySelector('span')!.className).toContain('rounded-md');
        expect(parole(righe[0].children[3])).toBe('Pubblicata in bacheca Perché: Programmata da Andrea Costa per il 09/12/2026 alle 08:00');
        expect((righe[0].querySelector('[data-testid="apri-riga"]') as HTMLAnchorElement).getAttribute('href')).toBe('/admin/comunicazioni/9');
        expect(righe[1].children[3].querySelector('[data-testid="valore-prima"]')?.textContent).toBe('333 120 4455');
        expect(tabella.querySelector('.line-through')).toBeNull();
        expect(pulito(righe[2].querySelector('[data-testid="annullata"]')?.textContent)).toBe('Annullata dal ripristino del 15/12/2026');
        expect(pulito(righe[2].children[3].textContent)).toContain('Email e PEC (2 dati)');

        axiosGet.mockResolvedValue({ data: { titolo: 'Storia di Ida Romano', sottotitolo: 'Anagrafica', totale: 0, pagina: 1, altre: 0, righe: [], oscuramento: null } });
        (righe[1].querySelector('[data-testid="storia-riga"]') as HTMLButtonElement).click();
        await flushPromises();
        expect(axiosGet.mock.calls[0][0]).toBe('/registro-modifiche.storia');
        expect(corpo().querySelector('[data-testid="cassetto-storia"]')).not.toBeNull();
    });

    test('nessuna riga con questi filtri: la pagina lo dice', async () => {
        w = mount(Registro, { attachTo: document.body, props: props({ righe: { data: [], total: 0, current_page: 1, last_page: 1, per_page: 20 } }) as never });
        await nextTick();
        expect(pulito(corpo().querySelector('[data-testid="nessuna-riga"]')?.textContent)).toBe('Nessuna riga con questi filtri. Prova un altro periodo, o «Tutti i mesi».');
        expect(corpo().querySelector('[data-testid="paginazione"]')).toBeNull();
    });
});

describe('le pagine, come nelle altre tabelle', () => {
    const freccia = (nome: string) => corpo().querySelector(`[data-testid="pagina-${nome}"]`) as HTMLButtonElement;

    test('il conto delle righe, «Righe per pagina» con 20, 50 e 100, «Pagina 2 di 16» e le quattro frecce; niente più «Mostra altre»', async () => {
        w = mount(Registro, { attachTo: document.body, props: props() as never });
        await flushPromises();
        const pagine = corpo().querySelector('[data-testid="paginazione"]')!;
        expect(pulito(pagine.querySelector('[data-testid="conto-righe"]')?.textContent)).toBe('312 righe');
        expect(pulito(pagine.querySelector('[data-testid="righe-per-pagina"]')?.textContent)).toContain('Righe per pagina');
        const righe = pagine.querySelector('[data-testid="righe-per-pagina"]')!;
        expect(righe.querySelector('[data-select-stub]')!.getAttribute('data-value')).toBe('20');
        expect(righe.querySelector('[data-selettore-righe]')!.className).toContain('h-8');
        expect([...righe.querySelectorAll('[data-select-item]')].map((o) => pulito(o.textContent))).toEqual(['20', '50', '100']);
        expect(pulito(pagine.querySelector('[data-testid="pagina-di"]')?.textContent)).toBe('Pagina 2 di 16');
        expect(['prima', 'precedente', 'successiva', 'ultima'].map((n) => pulito(freccia(n)?.textContent)))
            .toEqual(['Vai alla prima pagina', 'Vai alla pagina precedente', 'Vai alla pagina successiva', 'Vai all\'ultima pagina']);
        expect(['prima', 'precedente', 'successiva', 'ultima'].map((n) => freccia(n).disabled)).toEqual([false, false, false, false]);
        expect(corpo().querySelector('[data-testid="altre-righe"]')).toBeNull();
        expect(corpo().textContent).not.toContain('Mostra altre');
    });

    test('una freccia chiede l\'altra pagina con una visita parziale delle sole righe; le righe per pagina tornano alla prima', async () => {
        w = mount(Registro, { attachTo: document.body, props: props() as never });
        await flushPromises();
        const opzioni = { only: ['righe'], preserveState: true, preserveScroll: true, replace: true };
        freccia('successiva').click();
        freccia('ultima').click();
        freccia('prima').click();
        freccia('precedente').click();
        expect(routerGet.mock.calls.map((c) => c[1])).toEqual([{ mese: '2026-12', page: 3 }, { mese: '2026-12', page: 16 }, { mese: '2026-12', page: 1 },
            { mese: '2026-12', page: 1 }]);
        for (const c of routerGet.mock.calls) {
            expect(c[2]).toMatchObject(opzioni);
        }
        routerGet.mockReset();
        await nelMenu('righe-per-pagina', '50');
        expect(routerGet.mock.calls[0][1]).toEqual({ mese: '2026-12', per_page: 50 });
        expect(routerGet.mock.calls[0][2]).toMatchObject(opzioni);
    });

    test('alla prima pagina le frecce indietro sono spente, all\'ultima quelle avanti', async () => {
        w = mount(Registro, { attachTo: document.body, props: props({ righe: { ...props().righe, current_page: 1 } }) as never });
        await flushPromises();
        expect(['prima', 'precedente', 'successiva', 'ultima'].map((n) => freccia(n).disabled)).toEqual([true, true, false, false]);
        w.unmount();
        w = mount(Registro, { attachTo: document.body, props: props({ righe: { ...props().righe, current_page: 16 } }) as never });
        await flushPromises();
        expect(['prima', 'precedente', 'successiva', 'ultima'].map((n) => freccia(n).disabled)).toEqual([false, false, true, true]);
    });

    test('al telefono il conto sopra, «Pagina 2 di 16» e le frecce sotto, a tutta riga', async () => {
        w = mount(Registro, { attachTo: document.body, props: props() as never });
        await flushPromises();
        const pagine = corpo().querySelector('[data-testid="paginazione"]')!;
        expect(pagine.className).toContain('flex-wrap');
        const sotto = pagine.querySelector('[data-testid="pagina-e-frecce"]')!;
        expect(sotto.className).toContain('basis-full');
        expect(sotto.className).toContain('sm:basis-auto');
        expect(sotto.contains(pagine.querySelector('[data-testid="pagina-di"]'))).toBe(true);
        expect(sotto.contains(freccia('ultima'))).toBe(true);
        expect(sotto.contains(pagine.querySelector('[data-testid="conto-righe"]'))).toBe(false);
    });
});

describe('la riga senza la firma del programma', () => {
    test('ha il badge rosso «Aggiunta fuori dal programma» e lo dice anche a parole, nella tabella e al telefono; le altre no', async () => {
        const conLaFinta = props();
        conLaFinta.righe.data[1] = riga(2, { fuori_dal_programma: true });
        w = mount(Registro, { attachTo: document.body, props: conLaFinta as never });
        await nextTick();
        const badge = corpo().querySelectorAll('[data-testid="fuori-dal-programma"]');
        expect(badge).toHaveLength(2);
        expect(pulito(badge[0].textContent)).toBe('Aggiunta fuori dal programma');
        expect(badge[0].className).toContain('bg-rose-50');
        expect(badge[0].className).toContain('text-rose-800');
        expect(pulito(corpo().querySelector('[data-testid="fuori-dal-programma-frase"]')?.textContent))
            .toBe('Questa riga non ha la firma del programma: è stata aggiunta o cambiata fuori dal programma, per esempio direttamente nel database.');
        const righe = corpo().querySelectorAll('[data-testid="tabella-registro"] tbody tr');
        expect(righe[0].querySelector('[data-testid="fuori-dal-programma"]')).toBeNull();
    });

    test('il ruolo di chi ha fatto la modifica in un badge grigio, sotto il nome (prova a video, 19/11)', async () => {
        w = mount(Registro, { attachTo: document.body, props: props({ righe: { data: [riga(2)], total: 1 } }) as never });
        await nextTick();
        const ruolo = corpo().querySelector('[data-testid="tabella-registro"] [data-testid="ruolo"]')!;
        expect(pulito(ruolo.textContent)).toBe('collaboratore');
        expect(ruolo.className).toContain('rounded-md');
        expect(ruolo.className).toContain('bg-muted');
    });

    test('un dato solo: «Dato cambiato:» e il nome del dato sopra, piccoli; sotto «Prima» e «Dopo» su due righe, senza barrato (decisioni 1008 e 1009)', async () => {
        w = mount(Registro, { attachTo: document.body, props: props({ righe: { data: [riga(2)], total: 1 } }) as never });
        await nextTick();
        for (const dove of ['[data-testid="tabella-registro"]', '[data-testid="elenco-registro"]']) {
            const zona = corpo().querySelector(dove)!;
            expect(pulito(zona.querySelector('[data-testid="etichetta-dato"]')?.textContent)).toBe('Telefono');
            expect(pulito(zona.querySelector('[data-testid="dato-cambiato"]')?.textContent)).toBe('Dato cambiato: Telefono');
            expect(zona.querySelector('[data-testid="dato-cambiato"]')!.className).toContain('text-xs');
            const pezzi = [...zona.querySelector('[data-testid="valore-dato"]')!.children].map((e) => pulito(e.textContent));
            expect(pezzi).toEqual(['Prima', '333 120 4455', 'Dopo', '347 880 1290']);
            expect(zona.querySelector('[data-testid="valore-dato"]')!.className).toContain('grid');
            expect(zona.querySelector('.line-through')).toBeNull();
        }
    });

    test('nella tabella il badge sta su una riga sua sotto il valore, non attaccato al valore, e la frase sotto il badge', async () => {
        w = mount(Registro, { attachTo: document.body, props: props({ righe: { data: [riga(9, { fuori_dal_programma: true, annullata_dal_ripristino_del: '15/12/2026' })], total: 1 } }) as never });
        await nextTick();
        const tabella = corpo().querySelector('[data-testid="tabella-registro"]')!;
        const segni = tabella.querySelector('[data-testid="segni-della-riga"]')!;
        expect(segni.tagName).toBe('DIV');
        expect(segni.querySelector('[data-testid="fuori-dal-programma"]')).not.toBeNull();
        expect(segni.querySelector('[data-testid="annullata"]')).not.toBeNull();
        expect(segni.querySelector('[data-testid="fuori-dal-programma-frase"]')).not.toBeNull();
        expect(segni.previousElementSibling?.textContent).toContain('347 880 1290');
    });
});

describe('«Verifica l\'integrità» e «Stampa»', () => {
    test('integro: la frase verde della bozza, e la card si rilegge', async () => {
        axiosPost.mockResolvedValue({ data: { integro: true, titolo: 'Il registro è integro.', frase: 'Il registro è integro. 4.812 righe dal 01/11/2026; nessuna è stata toccata fuori dal programma.', verificata_il: '' } });
        w = montaPulsanti({});
        (corpo().querySelector('[data-testid="verifica-integrita"]') as HTMLButtonElement).click();
        await flushPromises();
        expect(axiosPost.mock.calls[0][0]).toBe('/registro-modifiche.verifica');
        expect(parole(corpo().querySelector('[data-testid="esito-integro"]')))
            .toBe('Il registro è integro. 4.812 righe dal 01/11/2026; nessuna è stata toccata fuori dal programma.');
        expect(routerReload).toHaveBeenCalledWith({ only: ['riepilogo'] });
    });

    test('una riga non torna: la frase rossa e «Scarica il rapporto»', async () => {
        axiosPost.mockResolvedValue({ data: { integro: false, titolo: 'Una riga non torna.',
            frase: 'Una riga non torna. Quella del 10/12/2026 alle 11:03 (regole del recupero dei crediti) è stata cambiata fuori dal programma, per esempio direttamente nel database. Le altre righe tornano.', verificata_il: '' } });
        w = montaPulsanti({});
        (corpo().querySelector('[data-testid="verifica-integrita"]') as HTMLButtonElement).click();
        await flushPromises();
        const esito = corpo().querySelector('[data-testid="esito-non-torna"]')!;
        expect(parole(esito)).toContain('Una riga non torna. Quella del 10/12/2026 alle 11:03 (regole del recupero dei crediti) è stata cambiata fuori dal programma');
        expect(pulito(esito.textContent)).toContain('Scarica il rapporto e chiedi a chi gestisce il server.');
        expect(esito.querySelector('[data-testid="scarica-rapporto"]')!.getAttribute('href')).toBe('/registro-modifiche.verifica.rapporto');
    });

    test('la finestra e la guida dicono che cosa la verifica vede e che cosa no: chi ha anche la chiave del server può riscrivere tutto', async () => {
        axiosPost.mockResolvedValue({ data: { integro: true, titolo: 'Il registro è integro.', frase: 'Il registro è integro.', verificata_il: '' } });
        w = montaPulsanti({});
        (corpo().querySelector('[data-testid="verifica-integrita"]') as HTMLButtonElement).click();
        await flushPromises();
        const finestra = pulito(corpo().querySelector('[data-testid="finestra-verifica"]')?.textContent);
        expect(finestra).toContain('Ogni riga nasce con la firma del programma e porta l\'impronta di quella prima: così una riga cambiata, aggiunta o tolta fuori dal programma si vede.');
        expect(finestra).toContain('La catena rende visibile una modifica fatta fuori dal programma; non la impedisce. Chi ha anche la chiave del server può riscrivere tutto');
        const guida = pulito(readFileSync(resolve(process.cwd(), 'resources/js/components/guides/RegistroModificheGuide.vue'), 'utf8'));
        expect(guida).toContain('non vede ciò che fa chi ha anche la chiave del server, che può riscrivere tutto. La catena rende visibile una modifica fatta fuori dal programma; non la impedisce.');
    });
});

describe('il menu «Registro» (decisione 570)', () => {
    const NON_SOSPESA = { sospesa: false, dal: null, motivo: null, da: null, puo_cambiare: true };
    const voci = () => [...corpo().querySelectorAll('[role="menuitem"]')].map((v) => pulito(v.textContent));

    test('il pulsante «Registro»; nello studio una voce, «Verifica l\'integrità» («Stampa» è un pulsante accanto)', async () => {
        w = montaPulsanti({});
        await flushPromises();
        expect(pulito(corpo().querySelector('[data-testid="menu-registro"]')?.textContent)).toBe('Registro');
        expect(voci()).toEqual(['Verifica l\'integrità']);
        expect(axiosGet).not.toHaveBeenCalled();
    });

    test('nel condominio, all\'amministratore, la terza voce «Sospendi la cancellazione» apre la finestra di oggi', async () => {
        axiosGet.mockResolvedValue({ data: NON_SOSPESA });
        w = montaPulsanti({ condominioId: 4, condominioNome: 'Via Roma 12' });
        await flushPromises();
        expect(voci()).toEqual(['Verifica l\'integrità', 'Sospendi la cancellazione']);
        expect(corpo().querySelector('[data-testid="sospendi"]')).toBeNull();
        (corpo().querySelector('[data-testid="voce-sospensione"]') as HTMLElement).click();
        await flushPromises();
        expect(pulito(corpo().textContent)).toContain('Le righe del registro di Via Roma 12 restano oltre la durata finché non togli la sospensione');
    });

    test('con la sospensione in corso la voce dice «Togli la sospensione»; a chi non è l\'amministratore la voce non c\'è', async () => {
        axiosGet.mockResolvedValue({ data: { sospesa: true, dal: '12/03/2035', motivo: 'causa Rossi', da: 'Andrea Costa', puo_cambiare: true } });
        w = montaPulsanti({ condominioId: 4 });
        await flushPromises();
        expect(voci().at(-1)).toBe('Togli la sospensione');
        w.unmount();
        w = null;
        document.body.innerHTML = '';

        axiosGet.mockResolvedValue({ data: { sospesa: true, dal: '12/03/2035', motivo: 'causa Rossi', da: 'Andrea Costa', puo_cambiare: false } });
        w = montaPulsanti({ condominioId: 4 });
        await flushPromises();
        expect(voci()).toEqual(['Verifica l\'integrità']);
    });
});

describe('la grafica nuova, nella pagina dello studio', () => {
    const nuova = (extra: Record<string, unknown> = {}) => props({ delloStudio: true, graficaNuova: true,
        scelte: { ...props().scelte, condomini: [scelta('', 'Tutti i condomini'), scelta('4', 'Via Roma 12')] }, ...extra });

    test('le card, la barra dei filtri e la tabella in tre riquadri bianchi, come le altre pagine delle impostazioni', async () => {
        w = mount(Registro, { attachTo: document.body, props: nuova() as never });
        await flushPromises();
        for (const id of ['card-mese', 'card-integrita', 'card-conservazione', 'barra-filtri', 'riquadro-tabella']) {
            const cl = corpo().querySelector(`[data-testid="${id}"]`)!.className;
            expect(cl, id).toContain('rounded-xl');
            expect(cl, id).toContain('bg-card');
            expect(cl, id).toContain('shadow-2xs');
        }
        expect(corpo().querySelector('[data-testid="riquadro-tabella"]')!.className).toContain('overflow-hidden');
    });

    test('nella barra i menu delle segnalazioni, mai un menu del browser, e a destra il conto delle righe', async () => {
        w = mount(Registro, { attachTo: document.body, props: nuova() as never });
        await flushPromises();
        const barra = corpo().querySelector('[data-testid="barra-filtri"]')!;
        expect([...barra.querySelectorAll('[data-menu-filtro]')]).toHaveLength(5);
        expect(barra.querySelector('select')).toBeNull();
        expect(barra.querySelector('.v-select')).toBeNull();
        expect(pulito(barra.querySelector('[data-testid="conto-righe"]')?.textContent)).toBe('312 righe');
    });

    test('la testa della tabella come quella dei registri delle email: la fascia grigia e le intestazioni piccole, non maiuscole', async () => {
        w = mount(Registro, { attachTo: document.body, props: nuova() as never });
        await flushPromises();
        const tabella = corpo().querySelector('[data-testid="tabella-registro"]') as HTMLTableElement;
        expect(tabella.querySelector('thead')!.className).toContain('bg-neutral-50');
        for (const th of tabella.querySelectorAll('th')) {
            expect(th.className).toContain('h-10');
            expect(th.className).not.toContain('uppercase');
        }
        expect([...tabella.querySelectorAll('th')].map((t) => pulito(t.textContent))).toEqual(['Quando', 'Chi', 'Su che cosa', 'Che cosa è cambiato', 'Azioni']);
    });

    // Coda 1070: i cinque menu in colonna prendevano tutto lo schermo del telefono.
    test('sul telefono i menu stanno sotto «Filtri», che dice quanti sono accesi; nel registro del condominio restano com\'erano', async () => {
        w = mount(Registro, { attachTo: document.body, props: { ...nuova(), filtri: { ...nuova().filtri, area: 'anagrafiche' } } as never });
        await flushPromises();
        const menu = () => ['filtro-condominio', 'filtro-chi', 'filtro-area', 'filtro-azione', 'filtro-mese'].map((id) => corpo().querySelector(`[data-testid="${id}"]`)!.className);
        const filtri = corpo().querySelector<HTMLButtonElement>('[data-testid="apri-filtri"]')!;
        expect(menu().every((c) => c.includes('max-sm:hidden'))).toBe(true);
        expect(pulito(filtri.textContent)).toBe('Filtri1');
        expect(filtri.className).toContain('sm:hidden');
        filtri.click();
        await nextTick();
        expect(filtri.getAttribute('aria-expanded')).toBe('true');
        expect(menu().some((c) => c.includes('max-sm:hidden'))).toBe(false);
        w.unmount();

        w = mount(Registro, { attachTo: document.body, props: props() as never });
        await flushPromises();
        expect(corpo().querySelector('[data-testid="apri-filtri"]')).toBeNull();
        expect(corpo().querySelector('[data-testid="filtro-chi"]')!.className).not.toContain('max-sm:hidden');
    });

    test('«Storia» e «Apri» sono pulsanti da 30 pixel; i badge restano rounded-md', async () => {
        w = mount(Registro, { attachTo: document.body, props: nuova() as never });
        await flushPromises();
        const tabella = corpo().querySelector('[data-testid="tabella-registro"]')!;
        const pulsanti = [...tabella.querySelectorAll('[data-testid="apri-riga"], [data-testid="storia-riga"]')];
        expect(pulsanti.length).toBeGreaterThan(0);
        for (const p of pulsanti) expect(p.className).toContain('h-[30px]');
        expect(corpo().querySelector('.rounded-full')).toBeNull();
    });

    test('sotto il riquadro il piede delle altre pagine: le righe per pagina e le frecce, e una freccia chiede l\'altra pagina con una visita parziale', async () => {
        w = mount(Registro, { attachTo: document.body, props: nuova() as never });
        await flushPromises();
        expect(corpo().querySelector('[data-testid="paginazione"]')).toBeNull();
        const piede = corpo().querySelector('[data-testid="pagine-registro"]')!;
        expect(piede.getAttribute('aria-label')).toBe('Pagine del registro');
        expect([...piede.querySelectorAll('[data-select-item]')].map((o) => pulito(o.textContent))).toEqual(['20', '50', '100']);
        (piede.querySelector('[data-paginazione="successiva"]') as HTMLButtonElement).click();
        await flushPromises();
        expect(routerGet).toHaveBeenCalledTimes(1);
        expect(routerGet.mock.calls[0][1]).toMatchObject({ page: 3 });
    });

    test('la frase sulla stampa in fondo alla pagina sta nella guida; senza la grafica nuova (il condominio) tutto resta com\'era', async () => {
        w = mount(Registro, { attachTo: document.body, props: nuova() as never });
        await flushPromises();
        expect(corpo().textContent).not.toContain('«Stampa» apre la finestra');
        w.unmount();
        document.body.innerHTML = '';
        w = mount(Registro, { attachTo: document.body, props: props() as never });
        await flushPromises();
        expect(corpo().querySelector('[data-testid="pagine-registro"]')).toBeNull();
        expect(corpo().querySelector('[data-testid="paginazione"]')).not.toBeNull();
        expect(corpo().querySelector('[data-testid="barra-filtri"]')!.className).toContain('border-b');
        expect(corpo().querySelector('[data-testid="barra-filtri"] [data-testid="conto-righe"]')).toBeNull();
        expect(corpo().textContent).toContain('«Stampa» apre la finestra');
    });

    test('«Stampa» e «Registro» da 30 pixel nella grafica nuova; da 32 nel condominio', async () => {
        w = montaPulsanti({ graficaNuova: true });
        await flushPromises();
        for (const id of ['stampa-registro', 'menu-registro']) expect(corpo().querySelector(`[data-testid="${id}"]`)!.className, id).toContain('h-[30px]');
        w.unmount();
        document.body.innerHTML = '';
        w = montaPulsanti({});
        await flushPromises();
        for (const id of ['stampa-registro', 'menu-registro']) expect(corpo().querySelector(`[data-testid="${id}"]`)!.className, id).toContain('h-8');
    });
});

describe('le pagine del registro', () => {
    const leggi = (f: string) => readFileSync(resolve(process.cwd(), f), 'utf8');
    test('la pagina del condominio passa il condominio al menu, che monta la sospensione; le due pagine la conservazione; nessuna pagina del registro usa v-html', () => {
        const condominio = leggi('resources/js/pages/gestionale/registroModifiche/RegistroModifiche.vue');
        expect(condominio).toMatch(/<PulsantiDelRegistro[^>]*:condominio-id="props\.condominio\.id"/);
        expect(leggi('resources/js/components/registroModifiche/PulsantiDelRegistro.vue')).toContain('<SospensioneDellaCancellazione');
        expect(condominio).toContain('<ConservazioneDelRegistro');
        expect(leggi('resources/js/pages/impostazioni/registroModifiche.vue')).toContain('<ConservazioneDelRegistro');
        for (const f of ['resources/js/pages/gestionale/registroModifiche/RegistroModifiche.vue', 'resources/js/pages/impostazioni/registroModifiche.vue',
            'resources/js/components/registroModifiche/RegistroDelleModifiche.vue', 'resources/js/components/registroModifiche/StoriaCassetto.vue',
            'resources/js/components/registroModifiche/RipristinaFinestra.vue', 'resources/js/components/registroModifiche/PulsantiDelRegistro.vue']) {
            expect(leggi(f)).not.toContain('v-html');
        }
    });

    test('le tre card della guida in testa alla pagina del condominio, come nelle altre schede (prova a video, 19/11); nello studio stanno nella guida', async () => {
        const { cardDelRegistro } = await import('@/lib/registroModifiche/cardDellaGuida');
        for (const delloStudio of [false, true]) {
            const card = cardDelRegistro(delloStudio);
            expect(card.map((c) => c.title)).toEqual(['Che cosa tiene', 'La «Storia» e «Ripristina»', 'Nessuno la può cambiare']);
            expect(card.map((c) => c.colorVariant)).toEqual(['blue', 'emerald', 'amber']);
            expect(card.every((c) => !!c.icon && c.description.length > 0)).toBe(true);
        }
        expect(cardDelRegistro(false)[0].description).toContain('di questo condominio');
        expect(cardDelRegistro(true)[0].description).toContain('in tutti i condomini e nello studio');
        expect(leggi('resources/js/pages/gestionale/registroModifiche/RegistroModifiche.vue')).toContain(':guides="cardDelRegistro(false)"');
        const studio = leggi('resources/js/pages/impostazioni/registroModifiche.vue');
        expect(studio).not.toContain('cardDelRegistro');
        expect(studio).not.toContain('PageHeaderGuide');
    });

    test('la pagina dello studio nella grafica nuova: fondo grigio, «‹ Impostazioni», «Stampa» e «Registro» chiari e «Guida» nera per ultima, la durata da «Cambia»', () => {
        const studio = leggi('resources/js/pages/impostazioni/registroModifiche.vue');
        expect(studio).toContain('sfondo="grigio"');
        expect(studio).toContain('max-w-7xl');
        expect(studio).toMatch(/<Link href="\/impostazioni" data-azione="impostazioni" :class="PULSANTE_CHIARO">/);
        expect(studio).toMatch(/<PulsantiDelRegistro :stampa="stampa" grafica-nuova \/>/);
        expect(studio).toMatch(/data-azione="guida" :class="PULSANTE_NERO"/);
        expect(studio.indexOf('data-azione="guida"')).toBeGreaterThan(studio.indexOf('<PulsantiDelRegistro'));
        expect(studio).toMatch(/<RegistroDelleModifiche[^>]*grafica-nuova>/);
        expect(studio).toContain('<ConservazioneDelRegistro cambia @cambiata="quandoCambiaLaDurata" />');
        expect(studio).toContain('<RegistroModificheGuide v-model:open="mostraGuida" grafica-nuova />');
        expect(studio).toContain('router.reload({ only: [\'righe\', \'riepilogo\'] })');
        // La pagina del condominio resta com'era: la grafica nuova del gestionale arriva con la 2.0.
        const condominio = leggi('resources/js/pages/gestionale/registroModifiche/RegistroModifiche.vue');
        expect(condominio).not.toContain('grafica-nuova');
        expect(condominio).not.toMatch(/<ConservazioneDelRegistro[^>]*\bcambia\b/);
    });

    test('la guida nella grafica nuova: le parti della pagina in bianco e nero, al posto delle card colorate', () => {
        const guida = leggi('resources/js/components/guides/RegistroModificheGuide.vue');
        for (const sezione of ['che-cosa-tiene', 'barra', 'conservazione']) {
            expect(guida, sezione).toContain(`data-sezione="${sezione}"`);
        }
        expect(guida).toContain('graficaNuova?: boolean');
    });

    test('la guida e la frase in fondo alla pagina dicono la finestra della stampa, il periodo dal … al … e le pagine', () => {
        const guida = pulito(leggi('resources/js/components/guides/RegistroModificheGuide.vue'));
        for (const frase of ['«Stampa», accanto a «Registro», apre la finestra', 'dal … al …', '«Questo mese»', '«L\'esercizio» (solo nel registro del condominio)',
            '«Dall\'inizio»', '«Scegli le date»', 'Stamperai 134 righe, dal 01/01/2026 al 31/12/2026', 'la riga arancio', '«Stampa il PDF» resta spento',
            'un esercizio alla volta', '«Righe per pagina» (20, 50 o 100)']) {
            expect(guida, frase).toContain(frase);
        }
        expect(guida).not.toContain('Mostra altre');
        const pagina = pulito(leggi('resources/js/components/registroModifiche/RegistroDelleModifiche.vue'));
        expect(pagina).toContain('«Stampa» apre la finestra per scegliere il periodo dal … al … e i filtri, e dice quante righe usciranno prima del PDF');
    });

    test('le due pagine danno alla stampa i loro indirizzi e i filtri: il condominio con l\'esercizio, lo studio senza', () => {
        const condominio = leggi('resources/js/pages/gestionale/registroModifiche/RegistroModifiche.vue');
        expect(condominio).toContain('generateRoute(\'gestionale.registro-modifiche.stampa.conto\')');
        expect(condominio).toMatch(/<PulsantiDelRegistro[^>]*:stampa="stampa"/);
        expect(condominio).toContain('esercizio: periodoDellEsercizio(props.esercizio)');
        const studio = leggi('resources/js/pages/impostazioni/registroModifiche.vue');
        expect(studio).toContain('route(\'impostazioni.registro-modifiche.stampa.conto\')');
        expect(studio).toMatch(/<PulsantiDelRegistro[^>]*:stampa="stampa"/);
        expect(studio).toContain('esercizio: null');
    });

    test('la voce in fondo al sottomenu della struttura, e la card in Impostazioni', () => {
        const struttura = leggi('resources/js/layouts/gestionale/StrutturaLayout.vue');
        expect(struttura.indexOf('Registro delle modifiche')).toBeGreaterThan(struttura.indexOf('\'Impostazioni\''));
        expect(struttura).toContain('Permission.VIEW_REGISTRO_MODIFICHE');
        const impostazioni = leggi('resources/js/pages/impostazioni/impostazioni.vue');
        expect(impostazioni).toContain('href: "/impostazioni/registro-modifiche"');
        // La card c'è per chi vede il registro: lo decide il server, nell'elenco delle schede della pagina.
        expect(impostazioni).toMatch(/mostra\('registro'\)[\s\S]*?\/impostazioni\/registro-modifiche/);
        const schede = leggi('app/Http/Controllers/Impostazioni/ImpostazioniController.php');
        expect(schede).toContain("'registro'      => Permission::VIEW_REGISTRO_MODIFICHE");
    });
});

describe('«Prima» e «Dopo» di due righe, con il cassetto quando sono tagliati (decisione 1452)', () => {
    let rimetti: (() => void) | null = null;
    afterEach(() => {
        rimetti?.();
        rimetti = null;
    });
    const descrizione = (prima: string | null, dopo: string | null) => riga(5, {
        area: 'documenti', oggetto: { tipo: 'documento', id: 12, nome: 'Documento «Duis euismod»' },
        campi: [{ chiave: 'description', etichetta: 'Descrizione', prima, dopo, segreto: false }],
    });

    test('nella tabella e al telefono due righe per valore; i valori corti non sono pulsanti', async () => {
        rimetti = simulaLeMisure();
        w = mount(Registro, { attachTo: document.body, props: props({ righe: { data: [riga(2)], total: 1 } }) as never });
        await flushPromises();
        for (const dove of ['[data-testid="tabella-registro"]', '[data-testid="elenco-registro"]']) {
            const zona = corpo().querySelector(dove)!;
            for (const quale of ['valore-prima', 'valore-dopo']) {
                const valore = zona.querySelector(`[data-testid="${quale}"]`)!;
                expect(valore.tagName).toBe('SPAN');
                expect(valore.querySelector('span')!.className).toContain('line-clamp-2');
                expect(valore.querySelector('.decoration-dotted')).toBeNull();
            }
            expect(zona.querySelector('[data-apri-dato-cambiato]')).toBeNull();
        }
    });

    test('tagliati: sottolineati a puntini, un pulsante che apre il cassetto con «Dato cambiato: …», su che cosa, e «Prima» e «Dopo» interi', async () => {
        rimetti = simulaLeMisure();
        w = mount(Registro, { attachTo: document.body, props: props({ righe: { data: [descrizione('Duis euismod, lorem in tristique pulvinar, ipsum nibh feugiat sem, a viverra lacus metus nec risus.\nSeconda riga di prima.', 'Duis euismod, lorem in tristique pulvinar, ipsum nibh feugiat sem, a viverra lacus metus nec risus e orci.\nSeconda riga di dopo.')], total: 1 } }) as never });
        await flushPromises();
        const tabella = corpo().querySelector('[data-testid="tabella-registro"]')!;
        const pulsanti = [...tabella.querySelectorAll('[data-apri-dato-cambiato]')];
        expect(pulsanti.map((p) => p.getAttribute('data-apri-dato-cambiato'))).toEqual(['prima', 'dopo']);
        expect(pulsanti.map((p) => p.tagName)).toEqual(['BUTTON', 'BUTTON']);
        expect(pulsanti.map((p) => p.getAttribute('aria-label'))).toEqual(['Prima: apri il testo intero', 'Dopo: apri il testo intero']);
        expect(pulsanti[1].querySelector('span')!.className).toContain('decoration-dotted');
        // I quattro pezzi restano quelli della decisione 1008.
        expect([...tabella.querySelector('[data-testid="valore-dato"]')!.children].map((e) => e.getAttribute('data-testid') ?? pulito(e.textContent)))
            .toEqual(['Prima', 'valore-prima', 'Dopo', 'valore-dopo']);
        expect(corpo().querySelectorAll('[data-testid="elenco-registro"] [data-apri-dato-cambiato]')).toHaveLength(2);

        (pulsanti[1] as HTMLButtonElement).click();
        await flushPromises();
        const cassetto = corpo().querySelector('[data-cassetto-testo-intero]')!;
        expect(cassetto).not.toBeNull();
        expect(pulito(cassetto.querySelector('[data-slot="sheet-title"]')?.textContent)).toBe('Dato cambiato: Descrizione');
        expect(pulito(cassetto.querySelector('[data-slot="sheet-description"]')?.textContent)).toBe('Documento «Duis euismod»');
        expect(pulito(cassetto.querySelector('[data-testo-intero="prima"] h3')?.textContent)).toBe('Prima');
        expect(cassetto.querySelector('[data-testo-intero="prima"] p')!.textContent).toBe('Duis euismod, lorem in tristique pulvinar, ipsum nibh feugiat sem, a viverra lacus metus nec risus.\nSeconda riga di prima.');
        expect(pulito(cassetto.querySelector('[data-testo-intero="dopo"] h3')?.textContent)).toBe('Dopo');
        expect(cassetto.querySelector('[data-testo-intero="dopo"] p')!.textContent).toBe('Duis euismod, lorem in tristique pulvinar, ipsum nibh feugiat sem, a viverra lacus metus nec risus e orci.\nSeconda riga di dopo.');
    });

    test('tagliato uno solo: è pulsante solo quello, e il cassetto ha i due testi; il vuoto resta «vuoto»', async () => {
        rimetti = simulaLeMisure();
        w = mount(Registro, { attachTo: document.body, props: props({ righe: { data: [descrizione(null, 'Duis euismod, lorem in tristique pulvinar, ipsum nibh feugiat sem, a viverra lacus metus nec risus e orci.\nSeconda riga di dopo.')], total: 1 } }) as never });
        await flushPromises();
        const tabella = corpo().querySelector('[data-testid="tabella-registro"]')!;
        expect([...tabella.querySelectorAll('[data-apri-dato-cambiato]')].map((p) => p.getAttribute('data-apri-dato-cambiato'))).toEqual(['dopo']);
        expect(tabella.querySelector('[data-testid="valore-prima"]')!.tagName).toBe('SPAN');
        expect(tabella.querySelector('[data-testid="valore-prima"]')!.className).toContain('italic');

        (tabella.querySelector('[data-apri-dato-cambiato="dopo"]') as HTMLButtonElement).click();
        await flushPromises();
        const cassetto = corpo().querySelector('[data-cassetto-testo-intero]')!;
        expect(cassetto.querySelector('[data-testo-intero="prima"] p')!.textContent).toBe('vuoto');
        expect(cassetto.querySelector('[data-testo-intero="prima"] p')!.className).toContain('italic');
        expect(cassetto.querySelector('[data-testo-intero="dopo"] p')!.textContent).toBe('Duis euismod, lorem in tristique pulvinar, ipsum nibh feugiat sem, a viverra lacus metus nec risus e orci.\nSeconda riga di dopo.');
    });

    test('un dato segreto dice ancora solo «cambiata», senza pulsante', async () => {
        rimetti = simulaLeMisure();
        const segreto = riga(6, { campi: [{ chiave: 'password', etichetta: 'Password della posta', prima: 'cambiata', dopo: 'cambiata', segreto: true }] });
        w = mount(Registro, { attachTo: document.body, props: props({ righe: { data: [segreto], total: 1 } }) as never });
        await flushPromises();
        const tabella = corpo().querySelector('[data-testid="tabella-registro"]')!;
        expect(pulito(tabella.querySelector('[data-testid="valore-dato"]')?.textContent)).toBe('cambiata');
        expect(tabella.querySelector('[data-testid="valore-prima"]')).toBeNull();
        expect(tabella.querySelector('[data-apri-dato-cambiato]')).toBeNull();
    });
});
