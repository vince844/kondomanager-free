// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

import { router } from '@inertiajs/core';
import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, test, vi } from 'vitest';
import type { ComeTiRaggiunge, PalazzoDelPortale, RichiestaDiCorrezioneDati } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) =>
        valori ? `${chiave} ${JSON.stringify(valori)}` : chiave,
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) =>
        `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { name: 'Link', props: ['href'], template: '<a data-link :href="href"><slot /></a>' },
}));

vi.mock('@/components/ui/dialog', () => ({
    Dialog: { name: 'Dialog', props: ['open'], emits: ['update:open'], template: '<div v-if="open" data-dialog><slot /></div>' },
    DialogContent: { name: 'DialogContent', template: '<div v-bind="$attrs"><slot /></div>' },
    DialogHeader: { name: 'DialogHeader', template: '<div><slot /></div>' },
    DialogTitle: { name: 'DialogTitle', template: '<h2><slot /></h2>' },
    DialogDescription: { name: 'DialogDescription', template: '<p><slot /></p>' },
}));

vi.mock('vue-select', () => ({
    default: {
        name: 'VSelect',
        props: ['modelValue', 'options', 'label', 'reduce', 'searchable', 'clearable', 'appendToBody'],
        emits: ['update:modelValue'],
        template: '<div class="v-select-finto" />',
    },
}));

const FinestraCorrezioneDati = (await import('./FinestraCorrezioneDati.vue')).default;
const ComeTiRaggiungeComp = (await import('./ComeTiRaggiunge.vue')).default;

const RAGGIUNGE: ComeTiRaggiunge = {
    convocazioni: { mezzo: 'pec', indirizzo: 'mario.rossi@pec.it' },
    rate: 'mario.rossi@email.it',
    portale: 'mario.rossi@email.it',
    correzione_href: '/user/segnalazioni/create?condominio=6&correzione=1',
};

const DUE_PALAZZI: PalazzoDelPortale[] = [
    { id: 1, nome: 'Condominio dei Tigli', qualifica: 'Proprietario', disponibile: true, motivo: null, riepilogo: null },
    { id: 2, nome: 'Condominio delle Magnolie', qualifica: 'Inquilino', disponibile: true, motivo: null, riepilogo: null },
];

beforeEach(() => {
    vi.restoreAllMocks();
});

describe('FinestraCorrezioneDati', () => {
    test('ancorata in alto, mostra i dati attuali e l\'avviso esplicito solo in simulazione', () => {
        const w = mount(FinestraCorrezioneDati, {
            props: {
                open: true,
                mandaUrl: '/user/profilo/correzione',
                raggiunge: RAGGIUNGE,
                palazzi: [DUE_PALAZZI[0]],
                simulazione: true,
            },
        });

        const finestra = w.find('[data-finestra="correzione-dati"]');
        expect(finestra.classes()).toEqual(expect.arrayContaining(['top-[8vh]', 'translate-y-0']));
        expect(w.find('[data-avviso="simulazione"]').exists()).toBe(true);
        expect(w.find('[data-gruppo="attuali"]').text()).toContain('mario.rossi@pec.it');
        expect(w.find('[data-gruppo="attuali"]').text()).toContain('mario.rossi@email.it');
        expect(w.find('[data-gruppo="ambito"]').exists()).toBe(false);

        const reale = mount(FinestraCorrezioneDati, {
            props: {
                open: true,
                mandaUrl: '/user/profilo/correzione',
                raggiunge: RAGGIUNGE,
                palazzi: DUE_PALAZZI,
                simulazione: false,
            },
        });
        expect(reale.find('[data-avviso="simulazione"]').exists()).toBe(false);
        expect(reale.find('[data-gruppo="ambito"]').exists()).toBe(true);
    });

    test('abilita l\'invio con campo e nuovo valore o nota, invia i dati e mostra eventuali errori di duplicazione', async () => {
        const post = vi.spyOn(router, 'post').mockImplementation((_url, _data, opzioni: any) => {
            opzioni?.onError?.({ richiesta: 'Richiesta già aperta.' });
            opzioni?.onFinish?.();
            return undefined as never;
        });

        const w = mount(FinestraCorrezioneDati, {
            props: {
                open: true,
                mandaUrl: '/user/profilo/correzione',
                raggiunge: RAGGIUNGE,
                palazzi: DUE_PALAZZI,
                simulazione: true,
            },
        });

        const bottone = () => w.find('button[data-azione="invia-correzione"]');
        expect(bottone().attributes('disabled')).toBeDefined();

        await w.find('[data-campo-correzione="rate"]').trigger('click');
        expect(bottone().attributes('disabled')).toBeDefined();

        await w.find('input[data-campo="nuova-email-rate"]').setValue('nuova@esempio.it');
        expect(bottone().attributes('disabled')).toBeUndefined();

        await w.find('form').trigger('submit.prevent');

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/user/profilo/correzione');
        expect(post.mock.calls[0][1]).toEqual({
            campi: ['rate'],
            condominio_id: null,
            nuova_pec: null,
            nuova_email_rate: 'nuova@esempio.it',
            nuovo_telefono: null,
            nota: null,
        });
        expect(w.find('[data-errore="richiesta"]').text()).toBe('Richiesta già aperta.');
        expect(w.emitted('update:open')).toBeUndefined();
    });
});

describe('ComeTiRaggiunge con modulo dedicato', () => {
    test('senza richiesta aperta emette l\'apertura del modulo; con richiesta aperta mostra lo stato e permette di annullare', async () => {
        const del = vi.spyOn(router, 'delete').mockImplementation((_url, opzioni: any) => {
            opzioni?.onFinish?.();
            return undefined as never;
        });

        const senzaAperta: RichiestaDiCorrezioneDati = {
            manda_url: '/user/profilo/correzione',
            aperta: null,
            simulazione: true,
        };
        const w1 = mount(ComeTiRaggiungeComp, {
            props: { raggiunge: RAGGIUNGE, correzione: senzaAperta, oggi: '2026-11-22' },
        });
        await w1.find('button[data-azione="correzione"]').trigger('click');
        expect(w1.emitted('correzione')).toHaveLength(1);

        const conAperta: RichiestaDiCorrezioneDati = {
            manda_url: '/user/profilo/correzione',
            simulazione: true,
            aperta: {
                chiesta_il: '2026-11-22',
                campi: ['convocazioni'],
                palazzo: 'Condominio dei Tigli',
                riepilogo: 'Convocazioni: nuova@pec.it',
                annulla_url: '/user/profilo/correzione',
            },
        };
        const w2 = mount(ComeTiRaggiungeComp, {
            props: { raggiunge: RAGGIUNGE, correzione: conAperta, oggi: '2026-11-22' },
        });
        expect(w2.find('[data-campo="richiesta-correzione"]').text().trim()).toBe('portale.persona.correzione.in_attesa {"giorno":"22/11"}');
        expect(w2.find('[data-azione="correzione"]').exists()).toBe(false);

        await w2.find('button[data-azione="annulla-correzione"]').trigger('click');
        expect(del).toHaveBeenCalledWith('/user/profilo/correzione', expect.objectContaining({ preserveScroll: true, only: ['correzione', 'flash'] }));
    });
});
