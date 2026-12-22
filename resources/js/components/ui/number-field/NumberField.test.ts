// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il campo numerico con «−» e «+» (decisioni 1461 (3) e 1462 (1)): i numeri all'italiana, i due pulsanti con il nome in italiano, l'unità dentro il
 * campo, e il campo vuoto che vale `null` (mai una stringa né `NaN`).
 *
 * Il punto decimale: in ogni campo il punto battuto o incollato diventa la virgola («12.5» → 12,5). Anche nei campi interi, dove la virgola entra già:
 * «30.5» non diventa mai 305. Un numero incollato con il punto delle migliaia («1.250», «1.250,5») non cambia il valore. I tasti e l'incolla si fanno
 * come il browser: prima l'evento che si può rifiutare (`paste`, poi `beforeinput`), e il testo entra solo se nessuno l'ha rifiutato.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, test } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { defineComponent, h, nextTick, ref } from 'vue';
import { NumberField, NumberFieldContent, NumberFieldDecrement, NumberFieldIncrement, NumberFieldInput } from '.';

let w: VueWrapper | null = null;

/** Un clic del mouse su «−» o «+»: reka-ui li fa scattare alla pressione (`pointerdown`), e tenendo premuto ripete. */
async function premi(el: Element) {
    // reka-ui ascolta la pressione dopo il montaggio: un giro prima.
    await nextTick();
    const Evento = (window as unknown as { PointerEvent?: typeof MouseEvent }).PointerEvent ?? MouseEvent;
    const giu = new Evento('pointerdown', { button: 0, bubbles: true, cancelable: true });
    Object.defineProperty(giu, 'pointerType', { value: 'mouse' });
    Object.defineProperty(giu, 'pointerId', { value: 1 });
    el.dispatchEvent(giu);
    const su = new Evento('pointerup', { button: 0, bubbles: true });
    Object.defineProperty(su, 'pointerId', { value: 1 });
    window.dispatchEvent(su);
    await nextTick();
}
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

function monta(iniziale: number | string | null, opzioni: { min?: number; max?: number; step?: number; unita?: string; interi?: boolean } = {}) {
    const valore = ref<number | string | null>(iniziale);
    const Prova = defineComponent({
        setup: () => () =>
            h(NumberField, { id: 'giorni', modelValue: valore.value, 'onUpdate:modelValue': (v: number | null) => (valore.value = v), min: opzioni.min, max: opzioni.max, step: opzioni.step, interi: opzioni.interi }, () =>
                h(NumberFieldContent, null, () => [h(NumberFieldDecrement), h(NumberFieldInput, { unita: opzioni.unita, 'data-testid': 'numero' }), h(NumberFieldIncrement)]),
            ),
    });
    w = mount(Prova, { attachTo: document.body });

    return { valore, campo: () => w!.get<HTMLInputElement>('[data-testid="numero"]') };
}

/** Mette `testo` al posto della selezione e manda `input`, come fa il browser quando nessuno ha rifiutato l'inserimento. */
function entra(el: HTMLInputElement, testo: string, inputType: string) {
    el.setRangeText(testo, el.selectionStart ?? el.value.length, el.selectionEnd ?? el.value.length, 'end');
    el.dispatchEvent(new InputEvent('input', { data: testo, inputType, bubbles: true }));
}

/** Batte i tasti uno alla volta, in fondo al campo: `beforeinput` (che il campo può rifiutare), poi il carattere entra se non è rifiutato. */
async function batti(el: HTMLInputElement, testo: string) {
    el.focus();
    for (const c of testo) {
        el.setSelectionRange(el.value.length, el.value.length);
        const prima = new InputEvent('beforeinput', { data: c, inputType: 'insertText', bubbles: true, cancelable: true });
        el.dispatchEvent(prima);
        if (!prima.defaultPrevented) entra(el, c, 'insertText');
        await nextTick();
    }
}

/** Incolla `testo` al posto di tutto il campo: `paste`, poi `beforeinput`; il testo entra se nessuno dei due è rifiutato. */
async function incolla(el: HTMLInputElement, testo: string) {
    el.focus();
    el.setSelectionRange(0, el.value.length);
    const incolla = new Event('paste', { bubbles: true, cancelable: true });
    Object.defineProperty(incolla, 'clipboardData', { value: { getData: () => testo } });
    el.dispatchEvent(incolla);
    if (incolla.defaultPrevented) return nextTick();
    const prima = new InputEvent('beforeinput', { data: testo, inputType: 'insertFromPaste', bubbles: true, cancelable: true });
    el.dispatchEvent(prima);
    if (!prima.defaultPrevented) entra(el, testo, 'insertFromPaste');
    await nextTick();
}

/** Esce dal campo: reka-ui scrive il valore. */
async function esci(el: HTMLInputElement) {
    el.dispatchEvent(new FocusEvent('blur'));
    await nextTick();
}

describe('il campo numerico', () => {
    test('«−» e «+» cambiano il numero di un passo, dentro il minimo e il massimo, e hanno il nome in italiano', async () => {
        const { valore } = monta(2, { min: 1, max: 3 });
        const meno = w!.get('button[aria-label="Uno in meno"]');
        const piu = w!.get('button[aria-label="Uno in più"]');

        await premi(piu.element);
        expect(valore.value).toBe(3);
        expect(piu.attributes('disabled')).toBeDefined();

        await premi(meno.element);
        await premi(meno.element);
        expect(valore.value).toBe(1);
        expect(meno.attributes('disabled')).toBeDefined();
    });

    test('il numero si scrive all\'italiana, con la virgola, e un margine da mezzo millimetro si muove di 0,5', async () => {
        const { valore, campo } = monta(20.5, { min: 0, step: 0.5, unita: 'mm' });
        expect(campo().element.value).toBe('20,5');
        await premi(w!.get('button[aria-label="Uno in più"]').element);
        expect(valore.value).toBe(21);
        expect(campo().element.value).toBe('21');
    });

    test('il campo vuoto vale null, non una stringa né NaN; il valore si scrive uscendo dal campo', async () => {
        const { valore, campo } = monta(30, { min: 0 });
        await campo().setValue('');
        expect(valore.value).toBe(30);
        await campo().trigger('blur');
        expect(valore.value).toBeNull();

        await campo().setValue('45');
        await campo().trigger('blur');
        expect(valore.value).toBe(45);
    });

    test('un valore che arriva come stringa si legge come numero', () => {
        const { campo } = monta('60', { min: 0 });
        expect(campo().element.value).toBe('60');
    });

    test('l\'unità sta dentro il campo, nascosta a chi legge lo schermo, che sente il numero con l\'unità', () => {
        const { campo } = monta(30, { min: 0, unita: 'giorni' });
        const unita = w!.get('[data-slot="unita"]');
        expect(unita.text()).toBe('giorni');
        expect(unita.attributes('aria-hidden')).toBe('true');
        expect(campo().attributes('aria-valuetext')).toBe('30 giorni');
        expect(campo().attributes('role')).toBe('spinbutton');
        expect(campo().attributes('aria-roledescription')).toBe('campo numerico');
        expect(campo().attributes('id')).toBe('giorni');
    });

    test('la cornice ha gli angoli, il bordo e il fondo dei campi dei moduli, alta 36 pixel', () => {
        monta(1);
        expect(w!.get('[data-slot="number-field-content"]').classes()).toEqual(expect.arrayContaining(['h-9', 'rounded-lg', 'border-border', 'bg-card', 'shadow-none']));
    });
});

describe('il punto decimale', () => {
    test('«12.5» battuto in un margine diventa «12,5» mentre si batte, e il valore è 12,5', async () => {
        const { valore, campo } = monta(null, { min: 0, step: 0.5, unita: 'mm' });
        await batti(campo().element, '12.5');
        expect(campo().element.value).toBe('12,5');
        await esci(campo().element);
        expect(valore.value).toBe(12.5);
        expect(campo().element.value).toBe('12,5');
    });

    test('«12.5» incollato in un margine dà 12,5, anche con gli spazi intorno', async () => {
        const { valore, campo } = monta(20, { min: 0, step: 0.5 });
        await incolla(campo().element, '12.5');
        expect(campo().element.value).toBe('12,5');
        await esci(campo().element);
        expect(valore.value).toBe(12.5);

        await incolla(campo().element, ' 7.25 ');
        await esci(campo().element);
        expect(valore.value).toBe(7.25);
    });

    test('«12,5» resta 12,5, battuto e incollato', async () => {
        const { valore, campo } = monta(null, { min: 0, step: 0.5 });
        await batti(campo().element, '12,5');
        await esci(campo().element);
        expect(valore.value).toBe(12.5);

        await incolla(campo().element, '30,5');
        await esci(campo().element);
        expect(valore.value).toBe(30.5);
    });

    test('in un campo intero «30.5» battuto non dà 305: diventa 30,5 come con la virgola, e il numero lo controlla il server', async () => {
        const { valore, campo } = monta(null, { min: 0, step: 1, unita: 'giorni' });
        await batti(campo().element, '30.5');
        expect(campo().element.value).toBe('30,5');
        await esci(campo().element);
        expect(valore.value).toBe(30.5);
        expect(campo().element.value).toBe('30,5');

        await incolla(campo().element, '12.5');
        await esci(campo().element);
        expect(valore.value).toBe(12.5);

        // Come la virgola, che nei campi interi entra già.
        await incolla(campo().element, '7,5');
        await esci(campo().element);
        expect(valore.value).toBe(7.5);
    });

    test('un numero incollato con il punto delle migliaia non cambia il valore', async () => {
        const { valore, campo } = monta(20, { min: 0, step: 0.5 });
        for (const testo of ['1.250', '12.500', '1.250,5', '1,250.5', '1.000.000']) {
            await incolla(campo().element, testo);
            expect(campo().element.value, testo).toBe('20');
            await esci(campo().element);
            expect(valore.value, testo).toBe(20);
        }

        // Con lo zero davanti, o con più o meno di tre cifre dopo il punto, il punto è quello dei decimali.
        for (const [testo, numero] of [['0.125', 0.125], ['12.50', 12.5], ['1234.5', 1234.5]] as const) {
            await incolla(campo().element, testo);
            await esci(campo().element);
            expect(valore.value, testo).toBe(numero);
        }
    });
});

describe('i campi interi (Coda 1154)', () => {
    test('«12.5» battuto nei giorni diventa 13 quando si esce dal campo, nel campo e nel valore', async () => {
        const { valore, campo } = monta(null, { min: 0, step: 1, unita: 'giorni', interi: true });
        await batti(campo().element, '12.5');
        expect(campo().element.value).toBe('12,5');
        await esci(campo().element);
        expect(valore.value).toBe(13);
        expect(campo().element.value).toBe('13');
    });

    test('incollati, «7,4» dà 7 e «30» resta 30', async () => {
        const { valore, campo } = monta(null, { min: 0, step: 1, interi: true });
        await incolla(campo().element, '7,4');
        await esci(campo().element);
        expect(valore.value).toBe(7);

        await incolla(campo().element, '30');
        await esci(campo().element);
        expect(valore.value).toBe(30);
    });

    test('«−» e «+» restano di uno in uno, e il campo vuoto vale ancora null', async () => {
        const { valore, campo } = monta(30, { min: 0, step: 1, interi: true });
        await premi(w!.get('button[aria-label="Uno in più"]').element);
        expect(valore.value).toBe(31);

        await incolla(campo().element, '');
        await esci(campo().element);
        expect(valore.value).toBeNull();
    });
});

/*
 * Coda 1154, poi tutti i campi interi (20/12/2026): i sei campi che accettano solo numeri interi arrotondano quando si esce dal campo. Si legge il file:
 * il `<NumberField>` con quel `v-model` deve avere `interi`. Un campo intero nuovo va aggiunto qui.
 */
describe('i campi interi delle pagine hanno «interi»', () => {
    const CAMPI_INTERI: Array<[string, string]> = [
        ['resources/js/pages/fornitori/FornitoriNew.vue', 'giorni_scadenza'],
        ['resources/js/pages/fornitori/FornitoriEdit.vue', 'giorni_scadenza'],
        ['resources/js/components/eventi/ModuloEventoStudio.vue', 'recurrence_interval'],
        ['resources/js/components/portale/moduli/ModuloEventoDelCondomino.vue', 'recurrence_interval'],
        ['resources/js/pages/impostazioni/impostazioniBackups.vue', 'retention_keep_last'],
        ['resources/js/pages/impostazioni/impostazioniGenerali.vue', 'allegati_massimo_per_elemento'],
    ];

    test.each(CAMPI_INTERI)('%s, «%s»', (file, campo) => {
        const testo = readFileSync(resolve(process.cwd(), file), 'utf8');
        const apertura = [...testo.matchAll(/<NumberField\b[^>]*>/g)].map((m) => m[0]).find((t) => t.includes(`.${campo}"`));
        expect(apertura, `nessun <NumberField> con v-model su ${campo}`).toBeDefined();
        expect(apertura).toMatch(/\sinteri[\s>]/);
    });
});
