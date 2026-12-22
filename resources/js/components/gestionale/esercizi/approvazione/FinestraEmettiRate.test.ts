// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra «Emetti le rate mai emesse»: le rate con la spunta, la data, «Emetti N rate»; l'emissione è quella della pagina del piano rate (stessa rotta, stessi
 * dati, la stessa domanda degli acconti da scalare), un piano alla volta, e finita dice `emesse`.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { defineComponent, h, nextTick } from 'vue';

const chiamate = vi.hoisted(() => ({ post: [] as Array<{ url: string; dati: any; opzioni: any }>, flash: {} as Record<string, unknown> }));
vi.mock('@inertiajs/vue3', async (originale) => {
    const vero = await originale<typeof import('@inertiajs/vue3')>();

    return {
        ...vero,
        router: { post: (url: string, dati: any, opzioni: any) => { chiamate.post.push({ url, dati, opzioni }); } },
        usePage: () => ({ props: { get flash() { return chiamate.flash; } } }),
    };
});

const Finestra = (await import('./FinestraEmettiRate.vue')).default;
import type { RataMaiEmessa } from '@/lib/gestionale/esercizi/approvazione';

const RATE: RataMaiEmessa[] = [
    { piano_rate_id: 4, piano: 'Rate tetto 2025', rata_id: 41, numero: 2, scadenza: '2025-07-01', importo: 300000, persone: 3, emetti_href: '/piani/4/emetti', acconti_href: '/piani/4/acconti' },
    { piano_rate_id: 5, piano: 'Rate scale 2025', rata_id: 51, numero: 3, scadenza: '2025-10-01', importo: 80000, persone: 3, emetti_href: '/piani/5/emetti', acconti_href: '/piani/5/acconti' },
];

const Acconti = defineComponent({
    name: 'AccontiDaScalare', props: ['modelValue', 'indirizzo', 'rateIds'], emits: ['update:modelValue'],
    setup: (p, { emit }) => () => h('button', { 'data-testid': `acconti-${p.indirizzo}`, 'data-rate': JSON.stringify(p.rateIds), onClick: () => emit('update:modelValue', [7]) }, 'acconti'),
});
const Rifiuto = defineComponent({ name: 'RifiutoEsercizioDaAprire', props: ['errore', 'condominioId', 'soloRifiuto'], setup: (p) => () => (p.errore ? h('p', { 'data-testid': 'rifiuto' }, p.errore) : null) });
const Giorno = defineComponent({ name: 'CampoGiorno', props: ['modelValue'], emits: ['update:modelValue'], setup: (p, { emit }) => () => h('input', { 'data-testid': 'data-di-emissione', value: p.modelValue, onInput: (e: Event) => emit('update:modelValue', (e.target as HTMLInputElement).value) }) });

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; chiamate.post = []; chiamate.flash = {}; document.body.innerHTML = ''; });

async function monta(rate = RATE) {
    w = mount(Finestra, { props: { open: true, anno: '2025', nuovo: '2026', condominioId: 12, rate }, attachTo: document.body, global: { stubs: { AccontiDaScalare: Acconti, RifiutoEsercizioDaAprire: Rifiuto, CampoGiorno: Giorno } } });
    await nextTick();
    await nextTick();

    return w;
}
const dentro = (sel: string) => document.body.querySelector(sel) as HTMLElement;
const emetti = () => dentro('[data-azione="emetti"]');

describe('la finestra', () => {
    test('titolo, le rate con la spunta già messa, la data di oggi e «Emetti 2 rate»', async () => {
        await monta();

        expect(dentro('[data-testid="finestra-emetti-rate"]').textContent).toContain('Emetti le rate mai emesse del 2025');
        const righe = [...document.body.querySelectorAll('[data-testid="rate-da-emettere"] tbody tr')].map((r) => [...r.querySelectorAll('td')].slice(1).map((c) => c.textContent!.trim()));
        expect(righe).toEqual([['Rate tetto 2025', '2', '01/07/2025', '€ 3.000,00'], ['Rate scale 2025', '3', '01/10/2025', '€ 800,00']]);
        expect(emetti().textContent!.trim()).toBe('Emetti 2 rate');
        expect(/^\d{4}-\d{2}-\d{2}$/.test((dentro('[data-testid="data-di-emissione"]') as HTMLInputElement).value)).toBe(true);
    });

    test('togliendo una spunta il pulsante dice «Emetti 1 rata»; senza spunte è spento', async () => {
        await monta();
        dentro('[data-testid="spunta-rata-51"]').click();
        await nextTick();
        expect(emetti().textContent!.trim()).toBe('Emetti 1 rata');

        dentro('[data-testid="spunta-rata-41"]').click();
        await nextTick();
        expect((emetti() as HTMLButtonElement).disabled).toBe(true);
    });

    test('la domanda degli acconti c\'è per ogni piano, con le rate scelte di quel piano e la sua rotta', async () => {
        await monta();

        expect(dentro('[data-testid="acconti-/piani/4/acconti"]').getAttribute('data-rate')).toBe('[41]');
        expect(dentro('[data-testid="acconti-/piani/5/acconti"]').getAttribute('data-rate')).toBe('[51]');
        dentro('[data-testid="spunta-rata-51"]').click();
        await nextTick();
        expect(document.body.querySelector('[data-testid="acconti-/piani/5/acconti"]')).toBeNull();
    });
});

describe('l\'emissione', () => {
    test('«Rendi visibili ai condòmini» è accesa come nel piano rate; spenta, l\'emissione non avvisa e le rate restano da pubblicare', async () => {
        await monta();
        const casella = dentro('[data-testid="rendi-visibili"] button') ?? dentro('[data-testid="rendi-visibili"] [role="checkbox"]');
        expect(casella.getAttribute('aria-checked') ?? casella.getAttribute('data-state')).toMatch(/true|checked/);
        casella.click();
        await nextTick();
        emetti().click();
        await nextTick();

        expect(chiamate.post[0].dati.invia_notifiche).toBe(false);
    });

    test('un piano alla volta, con la rotta del piano e i dati dell\'emissione di sempre; gli acconti scelti vanno con il loro piano', async () => {
        await monta();
        dentro('[data-testid="acconti-/piani/4/acconti"]').click();
        await nextTick();
        emetti().click();
        await nextTick();

        expect(chiamate.post).toHaveLength(1);
        expect(chiamate.post[0].url).toBe('/piani/4/emetti');
        expect(chiamate.post[0].dati).toMatchObject({ rate_ids: [41], descrizione_personalizzata: '', invia_notifiche: true, acconti_da_scalare: [7] });
        expect(chiamate.post[0].dati.data_emissione).toMatch(/^\d{4}-\d{2}-\d{2}$/);
        expect(chiamate.post[0].opzioni).toMatchObject({ preserveScroll: true, preserveState: true });

        chiamate.post[0].opzioni.onSuccess({});
        await nextTick();
        expect(chiamate.post).toHaveLength(2);
        expect(chiamate.post[1].url).toBe('/piani/5/emetti');
        expect(chiamate.post[1].dati).toMatchObject({ rate_ids: [51], acconti_da_scalare: [] });
        expect(w!.emitted('emesse')).toBeUndefined();

        chiamate.post[1].opzioni.onSuccess({});
        await nextTick();
        expect(w!.emitted('emesse')).toHaveLength(1);
        expect(w!.emitted('update:open')!.at(-1)).toEqual([false]);
    });

    test('la data scritta è quella che parte', async () => {
        await monta();
        const campo = dentro('[data-testid="data-di-emissione"]') as HTMLInputElement;
        campo.value = '2025-12-31';
        campo.dispatchEvent(new Event('input'));
        await nextTick();
        emetti().click();

        expect(chiamate.post[0].dati.data_emissione).toBe('2025-12-31');
    });

    test('il rifiuto «apri il 2026» si legge sotto la data; le altre rate non partono, e le già emesse si dicono con `emesse`', async () => {
        await monta();
        emetti().click();
        await nextTick();
        chiamate.post[0].opzioni.onSuccess({});
        await nextTick();
        chiamate.post[1].opzioni.onError({ esercizio_da_aprire: 'La data è dopo la fine dell\'esercizio.' });
        await nextTick();

        expect(dentro('[data-testid="rifiuto"]').textContent).toBe('La data è dopo la fine dell\'esercizio.');
        expect(chiamate.post).toHaveLength(2);
        expect(w!.emitted('emesse')).toHaveLength(1);
        expect(w!.emitted('update:open')).toBeUndefined();
    });

    test('un errore del server o un avviso nel flash ferma la fila e lo dice, senza dire emessa una rata che non lo è', async () => {
        await monta();
        emetti().click();
        await nextTick();
        chiamate.flash = { message: { type: 'error', message: 'Il piano non è approvato.' } };
        chiamate.post[0].opzioni.onSuccess({});
        await nextTick();

        expect(dentro('[data-testid="errore-dell-emissione"]').textContent).toBe('Il piano non è approvato.');
        expect(chiamate.post).toHaveLength(1);
        expect(w!.emitted('emesse')).toBeUndefined();
    });
});
