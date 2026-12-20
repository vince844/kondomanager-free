// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * `CampoGiorno`, il campo del giorno del programma al posto di quello del browser: un pulsante con il giorno e l'icona del calendario, che apre il
 * calendario in italiano (lo stesso dei filtri degli allegati).
 *
 * - Il giorno si mostra 14/12/2026, senza giorno «gg/mm/aaaa»; `id`, `aria-label` e `data-testid` vanno al pulsante, `class` al contenitore.
 * - Un giorno scelto nel calendario arriva al `v-model` come `2026-12-14`, e il calendario si chiude; Esc lo chiude senza cambiare niente.
 * - `min` e `max` spengono i giorni fuori: un clic su un giorno spento non cambia niente.
 * - La «×» c'è solo con `svuotabile` e un giorno, e lo toglie (`''`).
 * - Spento, il pulsante non apre il calendario e la «×» non c'è.
 * - Nessuno spostamento per il fuso: con l'ora di Los Angeles e di Kiritimati il giorno mostrato e quello scelto restano gli stessi.
 * - Coda 864: al posto del titolo, due menu «Mese» e «Anno»: si salta a un mese lontano senza premere la freccia venticinque volte. I menu seguono le
 *   frecce; gli anni e i mesi fuori da `min` e `max` non ci sono; con un menu aperto Esc chiude il menu e non il calendario.
 * - Decisione 1050 (5): l'aspetto dei menu dell'elenco delle segnalazioni. Il campo ha le classi di `MenuFiltroSelect` (fondo della card, bordo del tema,
 *   scuro con il calendario aperto, angoli `rounded-lg` quando è alto 36), la «×» sta prima dell'icona, il calendario è nella scatola dei menu, e i menu
 *   del mese e dell'anno sono `MenuFiltroSelect`, non `vSelect`.
 *
 * Che cosa non copre: Invio sul pulsante (in jsdom un tasto non diventa un clic; il pulsante è un `<button type="button">`, che il browser apre con Invio
 * e con lo spazio); la misura a 375 pixel e il tema scuro a video.
 */
import { afterEach, describe, expect, test } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { defineComponent, h, ref } from 'vue';
import { today } from '@internationalized/date';
import { apriAlGiorno, calendarioAperto, giornoMostrato, scegliIlGiorno } from './campoGiornoDiProva';

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const CampoGiorno = (await import('./CampoGiorno.vue')).default;
const { Dialog, DialogContent, DialogTitle } = await import('@/components/ui/dialog');

let w: VueWrapper | null = null;
const fusoDiPrima = process.env.TZ;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; process.env.TZ = fusoDiPrima; });

/** Il campo dentro un contenitore che tiene il `v-model`, come lo usa una finestra. */
async function monta(iniziale: string, piu: Record<string, unknown> = {}) {
    const valore = ref(iniziale);
    const Contenitore = defineComponent({
        setup: () => () => h(CampoGiorno, {
            modelValue: valore.value, 'onUpdate:modelValue': (v: string) => { valore.value = v; },
            id: 'giorno-di-prova', 'aria-label': 'Il giorno della prova', 'data-testid': 'giorno-di-prova', ...piu,
        }),
    });
    w = mount(Contenitore, { attachTo: document.body });
    await flushPromises();

    return { valore, pulsante: () => document.body.querySelector<HTMLButtonElement>('[data-testid="giorno-di-prova"]')! };
}

describe('il giorno mostrato', () => {
    test('con il giorno «14/12/2026», senza «gg/mm/aaaa»; il pulsante porta id, aria-label e data-testid', async () => {
        const { pulsante, valore } = await monta('2026-12-14');
        expect(giornoMostrato(pulsante())).toBe('14/12/2026');
        expect(pulsante().tagName).toBe('BUTTON');
        expect(pulsante().getAttribute('type')).toBe('button');
        expect(pulsante().id).toBe('giorno-di-prova');
        expect(pulsante().getAttribute('aria-label')).toBe('Il giorno della prova');
        valore.value = '';
        await flushPromises();
        expect(giornoMostrato(pulsante())).toBe('gg/mm/aaaa');
    });

    test('largo quanto il contenitore, alto 32 pixel di serie; `class` cambia il contenitore', async () => {
        const { pulsante } = await monta('2026-12-14', { class: 'h-9 text-sm sm:w-[190px]' });
        const contenitore = pulsante().parentElement!;
        expect(contenitore.tagName).toBe('SPAN');
        expect(contenitore.className).toContain('w-full');
        expect(contenitore.className).toContain('h-9');
        expect(contenitore.className).not.toContain('h-8');
        expect(contenitore.className).toContain('sm:w-[190px]');
        expect(pulsante().className).toContain('w-full');
        w!.unmount();
        const altro = await monta('');
        expect(altro.pulsante().parentElement!.className).toContain('h-8');
    });
});

describe('la scelta nel calendario', () => {
    test('il giorno scelto arriva al v-model in ISO, il pulsante lo mostra e il calendario si chiude', async () => {
        const { valore, pulsante } = await monta('2026-12-14');
        pulsante().click();
        await flushPromises();
        expect(calendarioAperto()).not.toBeNull();
        expect(calendarioAperto()!.textContent).toContain('dicembre 2026');
        await scegliIlGiorno(pulsante(), '2027-01-11');
        expect(valore.value).toBe('2027-01-11');
        expect(giornoMostrato(pulsante())).toBe('11/01/2027');
        expect(calendarioAperto()).toBeNull();
    });

    test('un clic sul giorno già scelto non lo toglie', async () => {
        const { valore, pulsante } = await monta('2026-12-14');
        await scegliIlGiorno(pulsante(), '2026-12-14');
        expect(valore.value).toBe('2026-12-14');
    });

    test('Esc chiude il calendario senza cambiare il giorno', async () => {
        const { valore, pulsante } = await monta('2026-12-14');
        pulsante().click();
        await flushPromises();
        expect(calendarioAperto()).not.toBeNull();
        document.activeElement!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await flushPromises();
        expect(calendarioAperto()).toBeNull();
        expect(valore.value).toBe('2026-12-14');
    });
});

describe('min e max', () => {
    test('i giorni fuori sono spenti, e un clic su un giorno spento non cambia niente', async () => {
        const { valore, pulsante } = await monta('2026-12-10', { min: '2026-12-05', max: '2026-12-20' });
        const prima = await apriAlGiorno(pulsante(), '2026-12-04');
        expect(prima.hasAttribute('data-disabled')).toBe(true);
        expect(document.body.querySelector('[data-value="2026-12-05"]')!.hasAttribute('data-disabled')).toBe(false);
        expect(document.body.querySelector('[data-value="2026-12-20"]')!.hasAttribute('data-disabled')).toBe(false);
        expect(document.body.querySelector('[data-value="2026-12-21"]')!.hasAttribute('data-disabled')).toBe(true);
        prima.click();
        await flushPromises();
        expect(valore.value).toBe('2026-12-10');
        await expect(scegliIlGiorno(pulsante(), '2026-12-21')).rejects.toThrow('spento');
        await scegliIlGiorno(pulsante(), '2026-12-20');
        expect(valore.value).toBe('2026-12-20');
    });

    test('il mese dopo il massimo non si raggiunge con la freccia', async () => {
        const { pulsante } = await monta('2026-11-10', { max: '2026-11-20' });
        await expect(apriAlGiorno(pulsante(), '2026-12-01')).rejects.toThrow('non si raggiunge');
    });

    test('senza un giorno il calendario apre sul mese dei limiti', async () => {
        const { pulsante } = await monta('', { min: '2099-03-10' });
        pulsante().click();
        await flushPromises();
        expect(calendarioAperto()!.textContent).toContain('marzo 2099');
    });
});

describe('la «×»', () => {
    test('c\'è solo con `svuotabile` e un giorno, e lo toglie', async () => {
        const senza = await monta('2026-12-14');
        expect(document.body.querySelector('[aria-label="Togli il giorno"]')).toBeNull();
        expect(senza.valore.value).toBe('2026-12-14');
        w!.unmount();

        const { valore, pulsante } = await monta('2026-12-14', { svuotabile: true });
        const x = document.body.querySelector<HTMLButtonElement>('[aria-label="Togli il giorno"]')!;
        expect(x).not.toBeNull();
        expect(x.getAttribute('type')).toBe('button');
        x.click();
        await flushPromises();
        expect(valore.value).toBe('');
        expect(giornoMostrato(pulsante())).toBe('gg/mm/aaaa');
        expect(document.body.querySelector('[aria-label="Togli il giorno"]')).toBeNull();
    });
});

describe('spento', () => {
    test('il pulsante non apre il calendario, e la «×» non c\'è', async () => {
        const { pulsante } = await monta('2026-12-14', { disabled: true, svuotabile: true });
        expect(pulsante().disabled).toBe(true);
        pulsante().click();
        await flushPromises();
        expect(calendarioAperto()).toBeNull();
        expect(document.body.querySelector('[aria-label="Togli il giorno"]')).toBeNull();
        expect(giornoMostrato(pulsante())).toBe('14/12/2026');
    });
});

describe('nessuno spostamento per il fuso', () => {
    // Per ogni fuso la trappola che sposterebbe il giorno se passasse da un'ora: a Los Angeles la mezzanotte di Greenwich del 14/12 è ancora il 13; a
    // Kiritimati la mezzanotte locale del 14/12 per Greenwich è il 13.
    const trappole: Record<string, () => number | string> = {
        'America/Los_Angeles': () => new Date('2026-12-14T00:00:00Z').getDate(),
        'Pacific/Kiritimati': () => new Date(2026, 11, 14).toISOString().slice(0, 10),
    };
    const spostati: Record<string, number | string> = { 'America/Los_Angeles': 13, 'Pacific/Kiritimati': '2026-12-13' };
    for (const fuso of Object.keys(trappole)) {
        test(`con l'ora di ${fuso} il giorno mostrato e quello scelto sono gli stessi`, async () => {
            process.env.TZ = fuso;
            // Il fuso è cambiato davvero: la trappola qui sposta il giorno.
            expect(trappole[fuso]()).toBe(spostati[fuso]);
            const { valore, pulsante } = await monta('2026-12-14');
            expect(giornoMostrato(pulsante())).toBe('14/12/2026');
            await scegliIlGiorno(pulsante(), '2026-03-29');
            expect(valore.value).toBe('2026-03-29');
            expect(giornoMostrato(pulsante())).toBe('29/03/2026');
        });
    }
});

/**
 * Il menu «Mese» o «Anno» del calendario aperto (un `MenuFiltroSelect`): la voce scritta sopra, le voci che offre e la scelta di una voce. Le voci
 * stanno nella scatola del menu, portata in fondo alla pagina come il calendario.
 */
function menu(quale: 'mese' | 'anno') {
    const scatola = () => calendarioAperto()!.querySelector<HTMLElement>(`[data-testid="${quale}-del-calendario"]`)!;
    const pulsante = () => scatola().querySelector<HTMLButtonElement>('[data-menu-filtro]')!;
    const opzioni = () => [...document.body.querySelectorAll<HTMLElement>('[data-menu-filtro-opzione]')];
    const aperto = () => pulsante().getAttribute('aria-expanded') === 'true';
    const apri = async () => {
        if (!aperto()) pulsante().click();
        await flushPromises();
    };
    const chiudi = async () => {
        if (aperto()) pulsante().click();
        await flushPromises();
    };

    return {
        c: () => !!calendarioAperto()?.querySelector(`[data-testid="${quale}-del-calendario"] [data-menu-filtro]`),
        etichetta: () => pulsante().getAttribute('aria-label'),
        mostrata: () => pulsante().textContent?.trim(),
        aperto,
        apri,
        voci: async () => {
            await apri();
            const voci = opzioni().map((v) => v.textContent!.trim());
            await chiudi();

            return voci;
        },
        scegli: async (voce: string) => {
            await apri();
            const trovata = opzioni().find((v) => v.textContent!.trim() === voce);
            if (!trovata) throw new Error(`«${voce}» non è fra le voci del menu ${quale}`);
            trovata.click();
            await flushPromises();
        },
    };
}
const griglia = () => calendarioAperto()!.querySelector('[data-reka-calendar-cell-trigger]:not([data-outside-view])')?.getAttribute('data-value');

describe('Coda 864 — i menu del mese e dell\'anno', () => {
    const MESI = ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];

    test('aperto il calendario ci sono, con il mese e l\'anno di oggi a Roma', async () => {
        const { pulsante } = await monta('');
        pulsante().click();
        await flushPromises();
        const oggi = today('Europe/Rome');

        expect(menu('mese').c()).toBe(true);
        expect(menu('anno').c()).toBe(true);
        expect(menu('mese').etichetta()).toBe('Mese');
        expect(menu('anno').etichetta()).toBe('Anno');
        expect(menu('mese').mostrata()).toBe(MESI[oggi.month - 1]);
        expect(menu('anno').mostrata()).toBe(String(oggi.year));
    });

    test('scelti «ottobre» e «2024», la griglia mostra ottobre 2024 e un clic sul 15 lo sceglie', async () => {
        const { valore, pulsante } = await monta('2026-11-30');
        pulsante().click();
        await flushPromises();
        await menu('anno').scegli('2024');
        await menu('mese').scegli('ottobre');

        expect(calendarioAperto()).not.toBeNull();
        expect(griglia()).toBe('2024-10-01');
        calendarioAperto()!.querySelector<HTMLElement>('[data-reka-calendar-cell-trigger][data-value="2024-10-15"]:not([data-outside-view])')!.click();
        await flushPromises();
        expect(valore.value).toBe('2024-10-15');
        expect(calendarioAperto()).toBeNull();
    });

    test('i menu seguono le frecce, e riaprendo il calendario torna sul giorno scelto', async () => {
        const { pulsante } = await monta('2026-12-14');
        pulsante().click();
        await flushPromises();
        calendarioAperto()!.querySelector<HTMLButtonElement>('[aria-label="Next page"]')!.click();
        await flushPromises();
        expect([menu('mese').mostrata(), menu('anno').mostrata()]).toEqual(['gennaio', '2027']);

        pulsante().click();
        await flushPromises();
        expect(calendarioAperto()).toBeNull();
        pulsante().click();
        await flushPromises();
        expect([menu('mese').mostrata(), menu('anno').mostrata()]).toEqual(['dicembre', '2026']);
        expect(griglia()).toBe('2026-12-01');
    });

    test('con max l\'anno più alto è quello del max, e i mesi dopo non ci sono', async () => {
        const oggi = today('Europe/Rome');
        const { pulsante } = await monta('', { max: oggi.toString() });
        pulsante().click();
        await flushPromises();

        const anni = await menu('anno').voci();
        expect(anni[0]).toBe(String(oggi.year));
        expect(anni.at(-1)).toBe('1990');
        expect(await menu('mese').voci()).toEqual(MESI.slice(0, oggi.month));
    });

    test('con min e max gli anni e i mesi fuori non ci sono, e cambiando anno il mese resta dentro', async () => {
        const { pulsante } = await monta('2027-01-10', { min: '2024-03-10', max: '2027-05-20' });
        pulsante().click();
        await flushPromises();

        expect(await menu('anno').voci()).toEqual(['2027', '2026', '2025', '2024']);
        await menu('anno').scegli('2024');
        // Gennaio 2024 è prima del minimo: si va al mese del minimo.
        expect(menu('mese').mostrata()).toBe('marzo');
        expect(griglia()).toBe('2024-03-01');
        expect(await menu('mese').voci()).toEqual(MESI.slice(2));
    });

    test('senza limiti, il giorno di un anno lontano ha il suo anno nel menu', async () => {
        const { pulsante } = await monta('1975-06-02');
        pulsante().click();
        await flushPromises();
        expect(menu('anno').mostrata()).toBe('1975');
        expect(await menu('anno').voci()).toContain(String(today('Europe/Rome').year + 10));
    });

    test('con un menu aperto Esc chiude il menu e non il calendario; un secondo Esc chiude il calendario', async () => {
        const { pulsante, valore } = await monta('2026-12-14');
        pulsante().click();
        await flushPromises();
        await menu('mese').apri();
        expect(menu('mese').aperto()).toBe(true);

        const esc = async () => {
            (document.activeElement ?? document.body).dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', keyCode: 27, bubbles: true }));
            await flushPromises();
        };
        await esc();
        expect(calendarioAperto()).not.toBeNull();
        expect(menu('mese').aperto()).toBe(false);
        await esc();
        expect(calendarioAperto()).toBeNull();
        expect(valore.value).toBe('2026-12-14');
    });

    test('aprendo il calendario nessun menu si apre da solo, nemmeno con la freccia indietro spenta', async () => {
        for (const piu of [{}, { min: '2026-12-01' }]) {
            const { pulsante } = await monta('2026-12-14', piu);
            pulsante().click();
            await flushPromises();
            expect(menu('mese').aperto()).toBe(false);
            expect(menu('anno').aperto()).toBe(false);
            expect(document.activeElement?.getAttribute('data-value')).toBe('2026-12-14');
            w!.unmount();
            w = null;
            document.body.innerHTML = '';
        }
    });

    test('dentro una finestra scegliere mese e anno lascia aperti il calendario e la finestra, e il giorno arriva', async () => {
        const valore = ref('2026-11-30');
        const aperta = ref(true);
        w = mount(defineComponent({
            setup: () => () => h(Dialog, { open: aperta.value, 'onUpdate:open': (v: boolean) => { aperta.value = v; } }, {
                default: () => h(DialogContent, null, { default: () => [h(DialogTitle, null, () => 'Versamento'), h(CampoGiorno, {
                    modelValue: valore.value, 'onUpdate:modelValue': (v: string) => { valore.value = v; }, 'data-testid': 'in-finestra',
                })] }),
            }),
        }), { attachTo: document.body });
        await flushPromises();
        document.body.querySelector<HTMLButtonElement>('[data-testid="in-finestra"]')!.click();
        await flushPromises();
        await menu('anno').scegli('2024');
        await new Promise((r) => setTimeout(r, 20));
        await menu('mese').scegli('ottobre');
        await new Promise((r) => setTimeout(r, 20));

        expect(aperta.value).toBe(true);
        expect(calendarioAperto()).not.toBeNull();
        calendarioAperto()!.querySelector<HTMLElement>('[data-reka-calendar-cell-trigger][data-value="2024-10-15"]:not([data-outside-view])')!.click();
        await flushPromises();
        expect(valore.value).toBe('2024-10-15');
        expect(aperta.value).toBe(true);
    });
});

describe('decisione 1050 (5) — l\'aspetto dei menu dell\'elenco delle segnalazioni', () => {
    test('il campo ha le classi di MenuFiltroSelect: fondo della card, bordo del tema, scuro con il calendario aperto; niente colori slate', async () => {
        const { pulsante } = await monta('2026-12-14');
        const classi = () => pulsante().className.split(/\s+/);
        for (const c of ['bg-card', 'border', 'border-border', 'rounded-md', 'px-2.5', 'focus:border-foreground', 'font-medium', 'text-foreground']) {
            expect(classi()).toContain(c);
        }
        expect(pulsante().className).not.toMatch(/slate|border-input|bg-background|ring-offset/);
        pulsante().click();
        await flushPromises();
        expect(classi()).toContain('border-foreground');
        expect(classi()).not.toContain('border-border');
        expect(pulsante().getAttribute('aria-expanded')).toBe('true');
    });

    test('senza giorno «gg/mm/aaaa» è grigio; alto 36 gli angoli sono quelli del menu alto 36', async () => {
        const { pulsante } = await monta('');
        expect(pulsante().className.split(/\s+/)).toEqual(expect.arrayContaining(['font-normal', 'text-muted-foreground']));
        w!.unmount();
        const alto = await monta('2026-12-14', { class: 'h-9 text-sm' });
        expect(alto.pulsante().className.split(/\s+/)).toContain('rounded-lg');
        expect(alto.pulsante().className.split(/\s+/)).not.toContain('rounded-md');
    });

    test('il calendario è nella scatola dei menu', async () => {
        const { pulsante } = await monta('2026-12-14');
        pulsante().click();
        await flushPromises();
        const classi = calendarioAperto()!.className.split(/\s+/);
        expect(classi).toEqual(expect.arrayContaining(['rounded-lg', 'border', 'border-border', 'bg-card', 'shadow-md']));
        expect(calendarioAperto()!.className).not.toMatch(/slate/);
    });

    test('i menu del mese e dell\'anno sono MenuFiltroSelect, non vSelect; quello del mese non ha la ricerca, quello dell\'anno sì', async () => {
        const { pulsante } = await monta('2026-12-14');
        pulsante().click();
        await flushPromises();
        expect(calendarioAperto()!.querySelector('.v-select, .vs__search')).toBeNull();
        expect(calendarioAperto()!.querySelectorAll('[data-menu-filtro]')).toHaveLength(2);
        expect(calendarioAperto()!.querySelector('[data-menu-filtro-azzera]')).toBeNull();
        await menu('mese').apri();
        expect(document.body.querySelector('[data-menu-filtro-ricerca]')).toBeNull();
        await menu('mese').scegli('dicembre');
        await menu('anno').apri();
        expect(document.body.querySelector('[data-menu-filtro-ricerca]')).not.toBeNull();
    });

    test('la «×» sta prima dell\'icona del calendario, dentro il campo, con il posto tenuto nel pulsante', async () => {
        const { pulsante } = await monta('2026-12-14', { svuotabile: true });
        const x = document.body.querySelector<HTMLElement>('[data-testid="giorno-di-prova-togli"]')!;
        expect(x.className.split(/\s+/)).toEqual(expect.arrayContaining(['absolute', 'right-[26px]', 'size-[18px]', 'text-muted-foreground']));
        const destra = pulsante().lastElementChild!;
        expect(destra.children).toHaveLength(2);
        expect(destra.children[0].className).toBe('size-[18px]');
        expect(destra.children[1].tagName.toLowerCase()).toBe('svg');
    });
});
