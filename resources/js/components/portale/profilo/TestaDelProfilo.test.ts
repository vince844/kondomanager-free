// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Il profilo (compito 7, fase 3; bozza, scene 1–3 e 5): `components/portale/profilo/TestaDelProfilo.vue`, la testa comune alle
 * tre schede. Props `persona`, `schede`, `scheda` (quella di adesso); emette `guida`.
 * 1. `[data-riga="intestazione"]`: a sinistra `[data-persona]`, la sigla nel tondo grande, il nome (`h1`) e la riga sotto; al
 *    telefono la sigla sopra il nome (scena 5). A destra «Aspetto» (apre la finestra «Aspetto» del telaio) e «Guida», larghi
 *    al telefono.
 * 2. `[data-riga="schede"]`: le tre schede, `Link` alle pagine di `schede`; quella di adesso premuta. Al telefono le parole
 *    brevi della scena 5 e la riga larga quanto lo schermo.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { personaDelCaso, schedeDelProfilo } from '@/lib/portale/casiDiProva';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { name: 'Link', props: ['href', 'prefetch'], template: '<a data-link :href="href"><slot /></a>' },
}));
vi.mock('@/components/portale/telaio/FinestraAspetto.vue', () => ({
    default: { name: 'FinestraAspetto', props: ['open'], emits: ['update:open'], template: '<div data-finestra-aspetto-finta :data-aperta="String(open)" />' },
}));

const Testa = (await import('./TestaDelProfilo.vue')).default;

const monta = (scheda: 'profilo' | 'accesso' | 'avvisi' = 'profilo', caso = 'con_assemblea') =>
    mount(Testa, { props: { persona: personaDelCaso(caso), schede: schedeDelProfilo(), scheda } });
const conLeClassi = (e: { classes: () => string[] }, classi: string) => classi.split(/\s+/).every((c) => e.classes().includes(c));

describe('la persona', () => {
    test('la testata compatta conserva un titolo per i lettori di schermo', () => {
        const w = monta();

        expect(w.find('[data-sigla]').exists()).toBe(false);
        expect(w.find('[data-campo="sottotitolo"]').exists()).toBe(false);
        expect(w.find('h1.sr-only').text()).toBe('Mario Rossi');
    });

    test('«Guida» è il pulsante nero a destra accanto alle schede, senza il pulsante «Aspetto» duplicato', async () => {
        const w = monta();
        const guida = w.find('button[data-azione="guida"]');

        expect(w.find('[data-azione="aspetto"]').exists()).toBe(false);
        expect(guida.attributes('type')).toBe('button');
        expect(guida.text()).toBe('portale.guida.pulsante');
        expect(conLeClassi(guida, 'bg-neutral-950 text-white dark:bg-white dark:text-neutral-950')).toBe(true);
        expect(conLeClassi(w.find('[data-pulsanti]'), 'ml-auto flex items-center')).toBe(true);
        expect(w.find('[data-riga="intestazione"] [data-riga="schede"]').exists()).toBe(true);

        await guida.trigger('click');
        expect(w.emitted('guida')).toHaveLength(1);
    });
});

describe('le schede', () => {
    test('tre collegamenti alle tre pagine, nell\'ordine della bozza; quella di adesso nera', () => {
        for (const scheda of ['profilo', 'accesso', 'avvisi'] as const) {
            const w = monta(scheda);
            const link = w.findAll('[data-riga="schede"] [data-scheda]');
            expect(link.map((l) => l.attributes('data-scheda'))).toEqual(['profilo', 'accesso', 'avvisi']);
            expect(link.map((l) => l.attributes('href'))).toEqual(['/user/profilo', '/user/profilo/accesso', '/user/profilo/avvisi']);
            expect(link.map((l) => l.attributes('aria-current') ?? null)).toEqual(['profilo', 'accesso', 'avvisi'].map((s) => (s === scheda ? 'page' : null)));
            const premuta = w.find(`[data-scheda="${scheda}"]`);
            expect(conLeClassi(premuta, 'bg-neutral-950 text-white dark:bg-white dark:text-neutral-950')).toBe(true);
            expect(w.findAll('[data-scheda]').filter((l) => l.classes().includes('bg-neutral-950'))).toHaveLength(1);
        }
    });

    test('al telefono le parole brevi e la riga larga; dal telefono grande le parole intere', () => {
        const w = monta();
        const riga = w.find('[data-riga="schede"]');
        expect(conLeClassi(riga, 'flex w-full sm:w-max rounded-[10px] border bg-card p-1')).toBe(true);

        const profilo = w.find('[data-scheda="profilo"]');
        expect(conLeClassi(profilo, 'flex-1 sm:flex-none')).toBe(true);
        expect(profilo.find('.sm\\:hidden').text()).toBe('portale.persona.schede_breve.profilo');
        const intera = profilo.findAll('span').find((s) => s.classes().includes('hidden') && s.classes().includes('sm:inline'));
        expect(intera?.text()).toBe('portale.persona.schede.profilo');
    });
});
