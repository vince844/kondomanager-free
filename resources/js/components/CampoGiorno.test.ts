// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * `CampoGiorno`, il campo del giorno del programma al posto di quello del browser: un campo di testo dove il giorno si scrive come gg/mm/aaaa, e
 * l'icona del calendario, che apre il calendario in italiano (lo stesso dei filtri degli allegati).
 *
 * - Il giorno si mostra 14/12/2026, senza giorno il segnaposto «gg/mm/aaaa»; `id`, `aria-label` e `data-testid` vanno al campo di testo, `class` al
 *   contenitore; l'icona ha la sua etichetta, «Apri il calendario».
 * - Un giorno scelto nel calendario arriva al `v-model` come `2026-12-14`, e il calendario si chiude; Esc lo chiude senza cambiare niente e torna al testo.
 * - Il giorno scritto o incollato vale all'uscita dal campo o con Invio, che non invia il modulo; un giorno che non c'è, fuori dai limiti o un campo
 *   svuotato senza `svuotabile` danno l'errore sotto il campo, e il `v-model` non cambia.
 * - `min` e `max` spengono i giorni fuori: un clic su un giorno spento non cambia niente.
 * - La «×» c'è solo con `svuotabile` e un giorno, e lo toglie (`''`).
 * - Spento, non si scrive, l'icona non apre il calendario e la «×» non c'è.
 * - Nessuno spostamento per il fuso: con l'ora di Los Angeles e di Kiritimati il giorno mostrato, quello scelto e quello scritto restano gli stessi.
 * - Coda 864: al posto del titolo, due menu «Mese» e «Anno»: si salta a un mese lontano senza premere la freccia venticinque volte. I menu seguono le
 *   frecce; gli anni e i mesi fuori da `min` e `max` non ci sono; con un menu aperto Esc chiude il menu e non il calendario.
 *
 * Che cosa non copre: Invio e lo spazio sull'icona (in jsdom un tasto non diventa un clic; l'icona è un `<button type="button">`, che il browser apre
 * con Invio e con lo spazio); il cursore mentre si corregge in mezzo al testo; la misura a 375 pixel e il tema scuro a video.
 */
import { afterEach, describe, expect, test } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { defineComponent, h, ref } from 'vue';
import { today } from '@internationalized/date';
// Come nell'applicazione (`app.ts`): i menu si chiudono dopo la scelta, ed Esc con un menu aperto si ferma al menu.
import '@/lib/vSelectChiusoDopoLaScelta';
import '@/lib/vSelectDelProgramma';
import { giornoItaliano, piuGiorni } from '@/lib/giorno';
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

    return {
        valore,
        pulsante: () => document.body.querySelector<HTMLInputElement>('[data-testid="giorno-di-prova"]')!,
        icona: () => document.body.querySelector<HTMLButtonElement>('[data-testid="giorno-di-prova-calendario"]')!,
    };
}

/** Scrive nel campo come la tastiera: il testo intero, poi la maschera. */
async function scrivi(campo: HTMLInputElement, testo: string) {
    campo.value = testo;
    campo.dispatchEvent(new InputEvent('input', { inputType: 'insertText', bubbles: true }));
    await flushPromises();
}

/** Incolla nel campo: jsdom non ha gli appunti, l'evento porta il testo come `clipboardData`. */
async function incolla(campo: HTMLInputElement, testo: string) {
    const evento = new Event('paste', { bubbles: true, cancelable: true });
    Object.defineProperty(evento, 'clipboardData', { value: { getData: () => testo } });
    campo.dispatchEvent(evento);
    await flushPromises();
}

/** Esce dal campo: il giorno scritto vale. */
async function esci(campo: HTMLInputElement) {
    campo.dispatchEvent(new FocusEvent('blur'));
    await flushPromises();
}

/** L'errore sotto il campo, o vuoto. */
const errore = () => document.body.querySelector('p.text-red-600')?.textContent?.trim() ?? '';

describe('il giorno mostrato', () => {
    test('con il giorno «14/12/2026», senza «gg/mm/aaaa»; il campo di testo porta id, aria-label e data-testid, l\'icona la sua etichetta', async () => {
        const { pulsante, icona, valore } = await monta('2026-12-14');
        expect(giornoMostrato(pulsante())).toBe('14/12/2026');
        expect(pulsante().tagName).toBe('INPUT');
        expect(pulsante().getAttribute('type')).toBe('text');
        expect(pulsante().id).toBe('giorno-di-prova');
        expect(pulsante().getAttribute('aria-label')).toBe('Il giorno della prova');
        expect(icona().getAttribute('type')).toBe('button');
        expect(icona().getAttribute('aria-label')).toBe('Apri il calendario');
        valore.value = '';
        await flushPromises();
        expect(giornoMostrato(pulsante())).toBe('gg/mm/aaaa');
    });

    test('largo quanto il contenitore, alto 32 pixel di serie; `class` cambia il contenitore, e la sua altezza la riga del campo', async () => {
        const { pulsante } = await monta('2026-12-14', { class: 'h-9 text-sm sm:w-[190px]' });
        const riga = pulsante().parentElement!;
        const contenitore = riga.parentElement!;
        expect(contenitore.tagName).toBe('SPAN');
        expect(contenitore.className).toContain('w-full');
        expect(contenitore.className).toContain('sm:w-[190px]');
        expect(contenitore.className).not.toContain('h-9');
        expect(riga.className).toContain('h-9');
        expect(riga.className).not.toContain('h-8');
        expect(pulsante().className).toContain('w-full');
        w!.unmount();
        const altro = await monta('');
        expect(altro.pulsante().parentElement!.className).toContain('h-8');
    });

    test('l\'errore sta sotto il campo, nello stesso contenitore: in una griglia accanto all\'ora non prende la colonna dell\'ora', async () => {
        const { pulsante } = await monta('2026-12-14', { class: 'h-9 text-sm' });
        const contenitore = pulsante().parentElement!.parentElement!;
        await scrivi(pulsante(), '31022026');
        await esci(pulsante());
        expect(contenitore.querySelector('p.text-red-600')?.textContent).toBe('Il 31/02/2026 non esiste.');
        expect(contenitore.parentElement!.children).toHaveLength(1);
    });
});

describe('la scelta nel calendario', () => {
    test('il giorno scelto arriva al v-model in ISO, il campo lo mostra e il calendario si chiude', async () => {
        const { valore, pulsante, icona } = await monta('2026-12-14');
        icona().click();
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

    test('Esc chiude il calendario senza cambiare il giorno, e si torna al testo', async () => {
        const { valore, pulsante, icona } = await monta('2026-12-14');
        icona().click();
        await flushPromises();
        expect(calendarioAperto()).not.toBeNull();
        document.activeElement!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await flushPromises();
        expect(calendarioAperto()).toBeNull();
        expect(valore.value).toBe('2026-12-14');
        expect(document.activeElement).toBe(pulsante());
    });

    test('il clic sul testo non apre il calendario; Alt+Freccia giù lo apre', async () => {
        const { pulsante } = await monta('2026-12-14');
        pulsante().click();
        await flushPromises();
        expect(calendarioAperto()).toBeNull();
        pulsante().dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', altKey: true, bubbles: true }));
        await flushPromises();
        expect(calendarioAperto()).not.toBeNull();
    });

    test('un giorno scelto nel calendario prende il posto del testo sbagliato e toglie l\'errore', async () => {
        const { valore, pulsante } = await monta('2026-12-14');
        await scrivi(pulsante(), '31022026');
        await esci(pulsante());
        expect(errore()).toBe('Il 31/02/2026 non esiste.');
        await scegliIlGiorno(pulsante(), '2026-12-20');
        expect(valore.value).toBe('2026-12-20');
        expect(giornoMostrato(pulsante())).toBe('20/12/2026');
        expect(errore()).toBe('');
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
        const { icona } = await monta('', { min: '2099-03-10' });
        icona().click();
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
    test('non si scrive, l\'icona non apre il calendario, e la «×» non c\'è', async () => {
        const { pulsante, icona } = await monta('2026-12-14', { disabled: true, svuotabile: true });
        expect(pulsante().disabled).toBe(true);
        expect(icona().disabled).toBe(true);
        icona().click();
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
            await scrivi(pulsante(), '30032026');
            await esci(pulsante());
            expect(valore.value).toBe('2026-03-30');
            expect(giornoMostrato(pulsante())).toBe('30/03/2026');
        });
    }
});

/** Il menu «Mese» o «Anno» del calendario aperto: la voce scritta sopra, le voci che offre e la scelta di una voce. */
function menu(quale: 'mese' | 'anno') {
    const scatola = () => calendarioAperto()!.querySelector<HTMLElement>(`[data-testid="${quale}-del-calendario"]`)!;
    const apri = async () => {
        scatola().querySelector<HTMLInputElement>('input.vs__search')!.focus();
        await flushPromises();
    };

    return {
        c: () => !!calendarioAperto()?.querySelector(`[data-testid="${quale}-del-calendario"]`),
        etichetta: () => scatola().querySelector('label')?.textContent?.trim(),
        mostrata: () => scatola().querySelector('.vs__selected')?.textContent?.trim(),
        aperto: () => scatola().querySelector('.v-select')!.classList.contains('vs--open'),
        apri,
        voci: async () => {
            await apri();
            const voci = [...scatola().querySelectorAll('.vs__dropdown-option')].map((v) => v.textContent!.trim());
            scatola().querySelector<HTMLInputElement>('input.vs__search')!.blur();
            await flushPromises();

            return voci;
        },
        scegli: async (voce: string) => {
            await apri();
            const trovata = [...scatola().querySelectorAll<HTMLElement>('.vs__dropdown-option')].find((v) => v.textContent!.trim() === voce);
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
        const { icona } = await monta('');
        icona().click();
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
        const { valore, icona } = await monta('2026-11-30');
        icona().click();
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
        const { icona } = await monta('2026-12-14');
        icona().click();
        await flushPromises();
        calendarioAperto()!.querySelector<HTMLButtonElement>('[aria-label="Next page"]')!.click();
        await flushPromises();
        expect([menu('mese').mostrata(), menu('anno').mostrata()]).toEqual(['gennaio', '2027']);

        icona().click();
        await flushPromises();
        expect(calendarioAperto()).toBeNull();
        icona().click();
        await flushPromises();
        expect([menu('mese').mostrata(), menu('anno').mostrata()]).toEqual(['dicembre', '2026']);
        expect(griglia()).toBe('2026-12-01');
    });

    test('con max l\'anno più alto è quello del max, e i mesi dopo non ci sono', async () => {
        const oggi = today('Europe/Rome');
        const { icona } = await monta('', { max: oggi.toString() });
        icona().click();
        await flushPromises();

        const anni = await menu('anno').voci();
        expect(anni[0]).toBe(String(oggi.year));
        expect(anni.at(-1)).toBe('1990');
        expect(await menu('mese').voci()).toEqual(MESI.slice(0, oggi.month));
    });

    test('con min e max gli anni e i mesi fuori non ci sono, e cambiando anno il mese resta dentro', async () => {
        const { icona } = await monta('2027-01-10', { min: '2024-03-10', max: '2027-05-20' });
        icona().click();
        await flushPromises();

        expect(await menu('anno').voci()).toEqual(['2027', '2026', '2025', '2024']);
        await menu('anno').scegli('2024');
        // Gennaio 2024 è prima del minimo: si va al mese del minimo.
        expect(menu('mese').mostrata()).toBe('marzo');
        expect(griglia()).toBe('2024-03-01');
        expect(await menu('mese').voci()).toEqual(MESI.slice(2));
    });

    test('senza limiti, il giorno di un anno lontano ha il suo anno nel menu', async () => {
        const { icona } = await monta('1975-06-02');
        icona().click();
        await flushPromises();
        expect(menu('anno').mostrata()).toBe('1975');
        expect(await menu('anno').voci()).toContain(String(today('Europe/Rome').year + 10));
    });

    test('con un menu aperto Esc chiude il menu e non il calendario; un secondo Esc chiude il calendario', async () => {
        const { icona, valore } = await monta('2026-12-14');
        icona().click();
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
            const { icona } = await monta('2026-12-14', piu);
            icona().click();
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
        document.body.querySelector<HTMLButtonElement>('[data-testid="in-finestra-calendario"]')!.click();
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

describe('il giorno scritto', () => {
    test('gli slash compaiono da soli; all\'uscita dal campo il giorno arriva al v-model', async () => {
        const { valore, pulsante } = await monta('');
        await scrivi(pulsante(), '1412');
        expect(pulsante().value).toBe('14/12/');
        await scrivi(pulsante(), '14/12/2026');
        expect(valore.value).toBe('');
        await esci(pulsante());
        expect(valore.value).toBe('2026-12-14');
        expect(errore()).toBe('');
    });

    test('un separatore dopo una cifra sola la completa con lo zero', async () => {
        const { valore, pulsante } = await monta('');
        await scrivi(pulsante(), '1/3/2026');
        expect(pulsante().value).toBe('01/03/2026');
        await esci(pulsante());
        expect(valore.value).toBe('2026-03-01');
    });

    test('Invio fa valere il giorno e non invia il modulo', async () => {
        const { valore, pulsante } = await monta('2026-12-14');
        await scrivi(pulsante(), '15122026');
        const invio = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true });
        pulsante().dispatchEvent(invio);
        await flushPromises();
        expect(invio.defaultPrevented).toBe(true);
        expect(valore.value).toBe('2026-12-15');
    });

    test('incompleto: l\'errore sotto il campo, e il v-model resta com\'era', async () => {
        const { valore, pulsante } = await monta('2026-12-14');
        await scrivi(pulsante(), '1512');
        await esci(pulsante());
        expect(errore()).toBe('Scrivi il giorno come gg/mm/aaaa.');
        expect(pulsante().getAttribute('aria-invalid')).toBe('true');
        expect(valore.value).toBe('2026-12-14');
    });

    test('un giorno che non c\'è: l\'errore, il v-model resta com\'era; corretto, l\'errore sparisce', async () => {
        const { valore, pulsante } = await monta('2026-12-14');
        await scrivi(pulsante(), '31022026');
        await esci(pulsante());
        expect(errore()).toBe('Il 31/02/2026 non esiste.');
        expect(valore.value).toBe('2026-12-14');
        await scrivi(pulsante(), '28022026');
        await esci(pulsante());
        expect(errore()).toBe('');
        expect(pulsante().getAttribute('aria-invalid')).toBeNull();
        expect(valore.value).toBe('2026-02-28');
    });

    test('un v-model cambiato da fuori riscrive il testo e toglie l\'errore', async () => {
        const { valore, pulsante } = await monta('2026-12-14');
        await scrivi(pulsante(), '31022026');
        await esci(pulsante());
        valore.value = '2026-12-20';
        await flushPromises();
        expect(giornoMostrato(pulsante())).toBe('20/12/2026');
        expect(errore()).toBe('');
    });
});

describe('il giorno incollato', () => {
    test('con il trattino, il punto, una cifra sola, in ISO o con le sole cifre diventa gg/mm/aaaa', async () => {
        const { valore, pulsante } = await monta('');
        for (const [incollato, mostrato] of [['1-3-2026', '01/03/2026'], ['14.12.2026', '14/12/2026'], ['14122026', '14/12/2026'], [' 2026-12-14 ', '14/12/2026']]) {
            await incolla(pulsante(), incollato);
            expect(pulsante().value).toBe(mostrato);
        }
        await esci(pulsante());
        expect(valore.value).toBe('2026-12-14');
    });

    test('con l\'ora attorno resta com\'è e all\'uscita dà l\'errore', async () => {
        const { valore, pulsante } = await monta('2026-12-14');
        await incolla(pulsante(), '15/12/2026 10:30');
        expect(pulsante().value).toBe('15/12/2026 10:30');
        await esci(pulsante());
        expect(errore()).toBe('Scrivi il giorno come gg/mm/aaaa.');
        expect(valore.value).toBe('2026-12-14');
    });
});

describe('il giorno scritto fuori dai limiti', () => {
    async function fuori(limiti: Record<string, string>, scritto: string) {
        w?.unmount();
        const { valore, pulsante } = await monta('2030-03-10', limiti);
        await scrivi(pulsante(), scritto);
        await esci(pulsante());
        expect(valore.value).toBe('2030-03-10');

        return errore();
    }

    test('prima di min, dopo max, fuori da entrambi', async () => {
        expect(await fuori({ min: '2030-03-05' }, '04/03/2030')).toBe('Il giorno non può essere prima del 05/03/2030.');
        expect(await fuori({ max: '2030-03-20' }, '21/03/2030')).toBe('Il giorno non può essere dopo il 20/03/2030.');
        expect(await fuori({ min: '2030-03-05', max: '2030-03-20' }, '21/03/2030')).toBe('Il giorno deve essere fra il 05/03/2030 e il 20/03/2030.');
    });

    test('quando il limite è oggi: «dopo oggi», «prima di oggi»', async () => {
        const oggi = today('Europe/Rome').toString();
        expect(await fuori({ max: oggi }, giornoItaliano(piuGiorni(oggi, 1)))).toBe('Il giorno non può essere dopo oggi.');
        expect(await fuori({ min: oggi }, giornoItaliano(piuGiorni(oggi, -1)))).toBe('Il giorno non può essere prima di oggi.');
    });

    test('il giorno del limite si scrive: min e max sono compresi', async () => {
        const { valore, pulsante } = await monta('2030-03-10', { min: '2030-03-05', max: '2030-03-20' });
        await scrivi(pulsante(), '05/03/2030');
        await esci(pulsante());
        expect(valore.value).toBe('2030-03-05');
        expect(errore()).toBe('');
    });
});

describe('il campo svuotato a mano', () => {
    test('senza `svuotabile` chiede un giorno, e il v-model resta com\'era', async () => {
        const { valore, pulsante } = await monta('2026-12-14');
        await scrivi(pulsante(), '');
        await esci(pulsante());
        expect(errore()).toBe('Inserisci un giorno.');
        expect(valore.value).toBe('2026-12-14');
    });

    test('con `svuotabile` vale come la «×»', async () => {
        const { valore, pulsante } = await monta('2026-12-14', { svuotabile: true });
        await scrivi(pulsante(), '');
        await esci(pulsante());
        expect(errore()).toBe('');
        expect(valore.value).toBe('');
    });

    test('vuoto fin dall\'inizio non dà errore', async () => {
        const { valore, pulsante } = await monta('');
        await esci(pulsante());
        expect(errore()).toBe('');
        expect(valore.value).toBe('');
    });
});
