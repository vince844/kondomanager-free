// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * «Avvisi per email» (compito 7, fase 5; bozza, scene 3 e 5): `resources/js/pages/portale/profilo/Avvisi.vue` e
 * `components/portale/profilo/GruppoDiAvvisi.vue`. Props di `PaginaAvvisi`. `TestaDelProfilo` con la scheda `avvisi`; sotto, le
 * tre scelte veloci e la riga «Adesso»; poi i gruppi su due colonne da `lg` (la bacheca e le segnalazioni a sinistra, le
 * assemblee e le rate a destra, con la nota azzurra in fondo). Ogni voce con il suo interruttore. La scelta la decide il
 * server: un interruttore o una scelta veloce mandano il cambio e chiedono indietro solo `avvisi`.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { avvisiDelCaso } from '@/lib/portale/casiDiProva';
import type { PaginaAvvisi } from '@/types/portale';

const richieste = vi.hoisted(() => ({ cambia: vi.fn() }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', props: ['title'], template: '<div data-head :data-titolo="title" />' },
    Link: { name: 'Link', props: ['href', 'prefetch'], template: '<a data-link :href="href"><slot /></a>' },
}));
vi.mock('@/layouts/PortaleLayout.vue', () => ({
    default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout><slot /></div>' },
}));
vi.mock('@/components/portale/profilo/TestaDelProfilo.vue', () => ({
    default: { name: 'TestaDelProfilo', props: ['persona', 'schede', 'scheda'], emits: ['guida'], template: '<div data-testa-finta :data-scheda-di-adesso="scheda" @click="$emit(\'guida\')" />' },
}));
vi.mock('@/components/portale/profilo/GuidaDelProfilo.vue', () => ({
    default: { name: 'GuidaDelProfilo', props: ['open'], emits: ['update:open'], template: '<div data-guida-finta :data-aperta="String(open)" />' },
}));
vi.mock('@/lib/portale/profilo', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/portale/profilo')>()),
    cambiaGliAvvisi: richieste.cambia,
}));

const Avvisi = (await import('./Avvisi.vue')).default;
const { classiDelBadge } = await import('@/lib/portale/casa');
const { classiDellInterruttore } = await import('@/lib/portale/profilo');

const monta = (props: PaginaAvvisi) => mount(Avvisi, { props: props as never });
const conLeClassi = (e: { classes: () => string[] }, classi: string) => classi.split(/\s+/).every((c) => e.classes().includes(c));

beforeEach(() => {
    richieste.cambia.mockReset();
});

describe('la pagina', () => {
    test('il titolo, la testa con la scheda «avvisi» e la guida', async () => {
        const w = monta(avvisiDelCaso('con_assemblea'));

        expect(w.find('[data-head]').attributes('data-titolo')).toBe('portale.persona.schede.avvisi');
        expect(w.find('[data-testa-finta]').attributes('data-scheda-di-adesso')).toBe('avvisi');
        await w.find('[data-testa-finta]').trigger('click');
        expect(w.find('[data-guida-finta]').attributes('data-aperta')).toBe('true');
    });

    test('le tre scelte veloci («Tutti», «Solo l\'essenziale», «Nessuno») e il badge «Su misura» solo quando personalizzato', () => {
        const w = monta(avvisiDelCaso('con_assemblea'));
        const riga = w.find('[data-riga="scelte"]');
        expect(conLeClassi(riga, 'flex flex-col sm:flex-row sm:flex-wrap sm:items-center sm:justify-between')).toBe(true);
        expect(conLeClassi(riga.find('[data-scelte]'), 'w-full sm:w-auto')).toBe(true);
        const scelte = riga.findAll('button[data-scelta]');
        expect(scelte.map((s) => s.attributes('data-scelta'))).toEqual(['tutti', 'essenziale', 'nessuno']);
        expect(scelte.map((s) => s.attributes('aria-pressed'))).toEqual(['false', 'false', 'false']);
        expect(scelte.every((s) => s.attributes('type') === 'button')).toBe(true);
        expect(scelte[0].text()).toBe('portale.avvisi_email.scelte.tutti');
        const essenziale = scelte[1];
        expect(essenziale.find('.sm\\:hidden').text()).toBe('portale.avvisi_email.scelte_breve.essenziale');
        expect(essenziale.findAll('span').find((s) => s.classes().includes('hidden') && s.classes().includes('sm:inline'))?.text()).toBe('portale.avvisi_email.scelte.essenziale');
        expect(scelte[2].text()).toBe('portale.avvisi_email.scelte.nessuno');
        expect(riga.find('[data-stato="su_misura"]').text()).toBe('portale.avvisi_email.scelte.su_misura');

        const tutti = monta(avvisiDelCaso('tutti'));
        expect(tutti.find('[data-stato="su_misura"]').exists()).toBe(false);
        expect(tutti.find('button[data-scelta="tutti"]').attributes('aria-pressed')).toBe('true');

        const nessuno = monta(avvisiDelCaso('con_assemblea', []));
        expect(nessuno.find('[data-stato="su_misura"]').exists()).toBe(false);
        expect(nessuno.find('button[data-scelta="nessuno"]').attributes('aria-pressed')).toBe('true');
    });

    test('«Adesso»: quanti avvisi su quanti in grassetto, e a quale email', () => {
        const adesso = monta(avvisiDelCaso('con_assemblea')).find('[data-campo="adesso"]');

        expect(adesso.text()).toContain('portale.avvisi_email.adesso');
        expect(adesso.find('b').text()).toBe('portale.avvisi_email.ricevi#7 {"accese":7,"totale":10}');
        expect(adesso.text()).toContain('portale.avvisi_email.a_email {"email":"mario.rossi@email.it"}');
    });

    test('i gruppi impilati uno sotto l\'altro con griglia interna a due colonne e la nota in fondo', () => {
        const w = monta(avvisiDelCaso('con_assemblea'));
        const corpo = w.find('[data-riga="corpo"]');

        expect(conLeClassi(corpo, 'flex flex-col gap-4')).toBe(true);
        expect(corpo.findAll('[data-gruppo-avvisi]').map((g) => g.attributes('data-gruppo-avvisi'))).toEqual(['bacheca', 'segnalazioni', 'assemblee', 'rate']);
        expect(corpo.find('[data-gruppo-avvisi="bacheca"] .lg\\:grid-cols-2').exists()).toBe(true);
        expect(corpo.find('[data-gruppo-avvisi="rate"] .lg\\:grid-cols-2').exists()).toBe(false);
        const nota = corpo.find('[data-campo="nota"]');
        expect(conLeClassi(nota, classiDelBadge('informazione'))).toBe(true);
        // La convocazione vale solo per PEC, raccomandata o a mano (decisione 1547 (4)): una chiave nuova, quella di prima resta nel file.
        expect(nota.find('b').text()).toBe('portale.avvisi_email.nota_grassetto_vale');
        expect(nota.text()).toContain('portale.avvisi_email.nota_prima');
        expect(nota.text()).toContain('portale.avvisi_email.nota_dopo');

        const senzaAssemblee = monta(avvisiDelCaso('scaduto')).findAll('[data-gruppo-avvisi]').map((g) => g.attributes('data-gruppo-avvisi'));
        expect(senzaAssemblee).toEqual(['bacheca', 'segnalazioni', 'rate']);
    });
});

describe('i gruppi e le voci', () => {
    test('ogni gruppo una card con il titolo e la riga sotto; ogni voce con l\'interruttore, il titolo e l\'esempio', () => {
        const w = monta(avvisiDelCaso('con_assemblea'));
        const bacheca = w.find('[data-gruppo-avvisi="bacheca"]');

        expect(conLeClassi(bacheca, 'rounded-xl border bg-card')).toBe(true);
        expect(bacheca.find('h3').text()).toBe('portale.avvisi_email.gruppi.bacheca.titolo');
        expect(bacheca.text()).toContain('portale.avvisi_email.gruppi.bacheca.testo');
        expect(bacheca.findAll('[data-voce]').map((v) => v.attributes('data-voce'))).toEqual(['comunicazione_nuova', 'comunicazione_da_confermare', 'commento_comunicazione']);
        const voce = bacheca.find('[data-voce="comunicazione_nuova"]');
        const interruttore = voce.find('button[role="switch"]');
        expect(interruttore.attributes('type')).toBe('button');
        expect(interruttore.attributes('aria-checked')).toBe('true');
        expect(conLeClassi(interruttore, classiDellInterruttore(true))).toBe(true);
        const titolo = voce.find('h4');
        expect(titolo.text()).toBe('portale.avvisi_email.voci.comunicazione_nuova.titolo');
        expect(interruttore.attributes('aria-labelledby')).toBe(titolo.attributes('id'));
        expect(voce.text()).toContain('portale.avvisi_email.voci.comunicazione_nuova.testo');
        const spento = bacheca.find('[data-voce="commento_comunicazione"] button[role="switch"]');
        expect(spento.attributes('aria-checked')).toBe('false');
        expect(conLeClassi(spento, classiDellInterruttore(false))).toBe(true);
    });

    test('un interruttore manda la voce con il contrario di adesso; mentre va, gli interruttori sono spenti', async () => {
        const props = avvisiDelCaso('con_assemblea');
        const w = monta(props);
        await w.find('[data-voce="verbale"] button[role="switch"]').trigger('click');

        expect(richieste.cambia).toHaveBeenCalledTimes(1);
        expect(richieste.cambia.mock.calls[0].slice(0, 2)).toEqual([props.avvisi.cambia_url, { voce: 'verbale', acceso: true }]);
        expect(w.findAll('button[role="switch"]').every((b) => b.attributes('disabled') !== undefined)).toBe(true);
        richieste.cambia.mock.calls[0][2].onFinish();
        await w.vm.$nextTick();
        expect(w.findAll('button[role="switch"]').every((b) => b.attributes('disabled') === undefined)).toBe(true);
    });

    test('«Tutti», «Solo l\'essenziale» e «Nessuno» mandano la scelta; quella già attiva non manda niente', async () => {
        const props = avvisiDelCaso('con_assemblea');
        const w = monta(props);
        expect(w.find('button[data-scelta="su_misura"]').exists()).toBe(false);
        await w.find('[data-scelta="essenziale"]').trigger('click');
        expect(richieste.cambia.mock.calls[0].slice(0, 2)).toEqual([props.avvisi.cambia_url, { scelta: 'essenziale' }]);

        richieste.cambia.mockReset();
        const w2 = monta(props);
        await w2.find('[data-scelta="nessuno"]').trigger('click');
        expect(richieste.cambia.mock.calls[0].slice(0, 2)).toEqual([props.avvisi.cambia_url, { scelta: 'nessuno' }]);

        richieste.cambia.mockReset();
        const tutti = monta(avvisiDelCaso('tutti'));
        await tutti.find('[data-scelta="tutti"]').trigger('click');
        expect(richieste.cambia).not.toHaveBeenCalled();
    });
});
