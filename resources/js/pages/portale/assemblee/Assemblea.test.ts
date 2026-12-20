// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Un'assemblea nella forma delle pagine di dettaglio (tappa 15, decisione 1533): `resources/js/pages/portale/assemblee/Assemblea.vue`.
 *
 * - In alto il ritorno alle assemblee, «Dai la delega» o «Cambia la delega» solo quando si può, «Guida».
 * - A sinistra la scheda: titolo, badge, riga, convocazioni, ordine del giorno con la frase del riservato, avviso; dopo la riunione le delibere.
 * - A destra i riquadri secondo lo stato: la delega, «Rappresenti anche», la convocazione, il verbale, com'eri.
 * - La finestra della delega si apre da sola con `apri_la_delega`, e solo se la delega si può dare.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { assembleaDiProva, paginaDellAssemblea } from '@/lib/portale/casiDiProva';
import type { PaginaAssemblea } from '@/types/portale';

const richieste = vi.hoisted(() => ({ revoca: vi.fn() }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', props: ['title'], template: '<div data-head :data-titolo="title" />' },
    Link: { name: 'Link', props: ['href', 'prefetch'], template: '<a data-link :href="href"><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, name: 'Mario Rossi', email: 'mario.rossi@example.it', roles: ['utente'], permissions: [] } }, errors: {} }, url: '/user/assemblee/990801' }),
}));
vi.mock('@/layouts/PortaleLayout.vue', () => ({
    default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout><slot /></div>' },
}));
vi.mock('@/components/portale/assemblee/GuidaDelleAssemblee.vue', () => ({
    default: { name: 'GuidaDelleAssemblee', props: ['open'], emits: ['update:open'], template: '<div data-guida-finta />' },
}));
vi.mock('@/components/portale/assemblee/FinestraDelega.vue', () => ({
    default: { name: 'FinestraDelega', props: ['open', 'assemblea', 'palazzo'], emits: ['update:open'], template: '<div data-finestra-finta />' },
}));
vi.mock('@/components/ConfirmDialog.vue', () => ({
    default: { name: 'ConfirmDialog', props: ['modelValue', 'title', 'description', 'confirmText', 'cancelText', 'loading', 'loadingText'], emits: ['update:modelValue', 'confirm'], template: '<div data-conferma-finta :data-aperta="modelValue"><button data-conferma-ok @click="$emit(\'confirm\')" /></div>' },
}));
vi.mock('@/lib/portale/delega', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/portale/delega')>()),
    revocaLaDelega: richieste.revoca,
}));

const rotta = vi.fn((nome?: string) => (nome === undefined ? { has: () => true, current: () => false } : `/${nome}`));
(globalThis as Record<string, unknown>).route = rotta;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Assemblea = (await import('./Assemblea.vue')).default;
const monta = (props: PaginaAssemblea) => mount(Assemblea, { props: props as never, global: { mocks: { route: rotta } } });
const riquadri = (w: ReturnType<typeof monta>) => w.findAll('[data-colonna="destra"] [data-riquadro]').map((r) => r.attributes('data-riquadro'));

beforeEach(() => richieste.revoca.mockReset());
afterEach(() => vi.useRealTimers());

describe('la barra e la scheda', () => {
    test('in alto «Assemblee» per tornare, «Dai la delega» chiara e «Guida» nera; il titolo con il tipo e il giorno', async () => {
        const w = monta(paginaDellAssemblea(990801));
        expect(w.find('[data-head]').attributes('data-titolo')).toBe('portale.assemblee.del_giorno {"tipo":"portale.assemblee.tipi.ordinaria","giorno":"15/12/2026"}');
        const torna = w.find('[data-azione="elenco"]');
        expect(torna.attributes('href')).toBe('/user/assemblee?condominio=6');
        expect(torna.text()).toBe('portale.assemblee.titolo');
        const delega = w.find('[data-riga="intestazione"] [data-azione="delega"]');
        expect(delega.text()).toBe('portale.assemblee.dai_la_delega');
        expect(delega.classes()).not.toContain('bg-neutral-950');
        expect(w.find('[data-riga="intestazione"] [data-azione="guida"]').classes()).toContain('bg-neutral-950');
        expect(w.findComponent({ name: 'PortaleLayout' }).props('nomePalazzo')).toBe('Condominio Via Roma 12');
        await w.find('[data-riga="intestazione"] [data-azione="guida"]').trigger('click');
        expect(w.findComponent({ name: 'GuidaDelleAssemblee' }).props('open')).toBe(true);
    });

    test('i badge dello stato e del tipo, la riga, le convocazioni e l\'ordine del giorno con la frase del riservato', () => {
        const w = monta(paginaDellAssemblea(990801));
        expect(w.find('[data-campo="titolo"]').text()).toContain('portale.assemblee.del_giorno');
        expect(w.findAll('[data-riquadro="testo"] [data-badge]').map((b) => b.attributes('data-badge'))).toEqual(['stato', 'tipo']);
        expect(w.find('[data-campo="riga"]').text()).toContain('portale.assemblee.punti_odg#8');
        expect(w.findAll('[data-convocazione]').map((c) => c.attributes('data-convocazione'))).toEqual(['prima', 'seconda', 'luogo']);
        expect(w.findAll('[data-punto]').length).toBe(8);
        expect(w.find('[data-punto="6"] [data-campo="frase-riservato"]').text()).toBe('portale.assemblee.riservato');
        expect(w.find('[data-campo="avviso"]').text()).toContain('portale.assemblee.avviso_aiuta');
        expect(w.find('[data-campo="avviso"]').text()).toContain('portale.assemblee.avviso_vale');
        expect(w.html()).not.toMatch(/indigo|violet|purple/);
    });
});

describe('prima della riunione', () => {
    test('delega non data: «La tua delega» con la spiegazione e il pulsante, «La tua convocazione» con «Scarica il tuo avviso»; niente verbale né com\'eri', () => {
        const w = monta(paginaDellAssemblea(990801));
        expect(riquadri(w)).toEqual(['la-tua-delega', 'la-tua-convocazione']);
        expect(w.find('[data-riquadro="la-tua-delega"] [data-campo="spiegazione"]').exists()).toBe(true);
        expect(w.find('[data-riquadro="la-tua-delega"] [data-azione="delega"]').text()).toBe('portale.assemblee.dai_la_delega');
        expect(w.find('[data-riquadro="la-tua-delega"] [data-azione="revoca"]').exists()).toBe(false);
        expect(w.find('[data-azione="scarica-avviso"]').attributes('href')).toBe('/user/assemblee/990801/avviso');
        expect(w.find('[data-campo="spedita"]').text()).toContain('portale.assemblee.convocazione.spedita_valore');
        expect(w.find('[data-campo="consegnata"]').text()).toContain('portale.assemblee.convocazione.consegnata_alle');
    });

    test('delega non accettata: il motivo e «Scegli un\'altra persona»; «Rappresenti anche» con chi gliel\'ha data, solo nome e scala', () => {
        const w = monta(paginaDellAssemblea(990802));
        expect(riquadri(w)).toEqual(['la-tua-delega', 'rappresenti-anche', 'la-tua-convocazione']);
        expect(w.find('[data-stato-delega]').attributes('data-stato')).toBe('non_accettata');
        expect(w.find('[data-campo="motivo"]').text()).toBe('portale.delega.motivi.quinto');
        expect(w.find('[data-riquadro="la-tua-delega"] [data-azione="delega"]').text()).toBe('portale.delega.scegli_altra');
        const ricevuta = assembleaDiProva(990802).deleghe_ricevute[0];
        expect(w.find(`[data-delega="${ricevuta.id}"] [data-campo="delegante"]`).text()).toBe(ricevuta.delegante);
        expect(w.find('[data-riquadro="rappresenti-anche"] [data-campo="quante"]').text()).toContain('#1');
    });

    test('delega ricevuta: a chi, per quali punti, come è firmata, quando; «Cambia la delega», «Revoca» e «Scarica la delega»', () => {
        const pagina = paginaDellAssemblea(990801);
        pagina.assemblea.delega = {
            ...pagina.assemblea.delega!,
            stato: 'ricevuta',
            delegato: 'Lucia Bianchi',
            punti: [1, 2],
            firma: 'mano',
            mandata_il: '2026-11-21 18:32',
            delega_url: '/user/assemblee/990801/delega/file',
            revoca_url: '/user/assemblee/990801/delega',
        };
        const w = monta(pagina);
        expect(w.find('[data-riga="intestazione"] [data-azione="delega"]').text()).toBe('portale.delega.cambia');
        const r = w.find('[data-riquadro="la-tua-delega"]');
        expect(r.find('[data-campo="delegato"]').text()).toBe('Lucia Bianchi');
        expect(r.find('[data-campo="punti"]').text()).toContain('portale.delega.alcuni_punti#2');
        expect(r.find('[data-campo="firma"]').text()).toBe('portale.delega.firme.mano');
        expect(r.find('[data-campo="mandata"]').text()).toContain('portale.delega.mandata {"giorno":"21/11/2026","ora":"18:32"}');
        // Nella colonna stretta la parola breve, il nome intero per chi legge con la voce (decisione 1541, pulsanti su una riga).
        expect(r.find('[data-azione="delega"]').attributes('aria-label')).toBe('portale.delega.cambia');
        expect(r.find('[data-azione="delega"]').text()).toContain('portale.delega.cambia_breve');
        expect(r.find('[data-azione="revoca"]').exists()).toBe(true);
        expect(r.find('[data-azione="scarica-delega"]').attributes('href')).toBe('/user/assemblee/990801/delega/file');
    });

    test('«Revoca» chiede conferma; alla conferma la richiesta DELETE parte con l\'indirizzo del server', async () => {
        const pagina = paginaDellAssemblea(990801);
        pagina.assemblea.delega = { ...pagina.assemblea.delega!, stato: 'ricevuta', delegato: 'Lucia Bianchi', firma: 'accesso', mandata_il: '2026-11-21 18:32', revoca_url: '/user/assemblee/990801/delega' };
        const w = monta(pagina);
        expect(w.find('[data-conferma-finta]').attributes('data-aperta')).toBe('false');
        await w.find('[data-azione="revoca"]').trigger('click');
        expect(w.find('[data-conferma-finta]').attributes('data-aperta')).toBe('true');
        expect(richieste.revoca).not.toHaveBeenCalled();
        await w.find('[data-conferma-ok]').trigger('click');
        expect(richieste.revoca).toHaveBeenCalledWith('/user/assemblee/990801/delega', expect.any(Object));
    });

    test('quando la delega non è modificabile: la frase del perché e nessun pulsante, né in alto né nel riquadro; «Scarica la delega» resta', () => {
        const pagina = paginaDellAssemblea(990801);
        pagina.assemblea.delega = { ...pagina.assemblea.delega!, stato: 'ricevuta', modificabile: false, chiusa: 'cominciata', revoca_url: null, delegato: 'Lucia Bianchi', firma: 'mano', mandata_il: '2026-11-21 18:32', delega_url: '/user/assemblee/990801/delega/file?delega=7' };
        const w = monta(pagina);
        expect(w.find('[data-azione="delega"]').exists()).toBe(false);
        expect(w.find('[data-azione="revoca"]').exists()).toBe(false);
        expect(w.find('[data-campo="chiusa"]').text()).toBe('portale.delega.chiusa.cominciata');
        expect(w.find('[data-azione="scarica-delega"]').exists()).toBe(true);
    });

    test('con la delega spenta (null) non c\'è il riquadro né il pulsante né la finestra', () => {
        const pagina = paginaDellAssemblea(990801);
        pagina.assemblea.delega = null;
        pagina.assemblea.tu = null;
        const w = monta(pagina);
        expect(riquadri(w)).toEqual(['la-tua-convocazione']);
        expect(w.find('[data-azione="delega"]').exists()).toBe(false);
        expect(w.findComponent({ name: 'FinestraDelega' }).exists()).toBe(false);
    });

    test('senza l\'invio registrato la convocazione lo dice; l\'avviso dice che vale quella per PEC, raccomandata o a mano', () => {
        const pagina = paginaDellAssemblea(990801);
        pagina.assemblea.convocazione = null;
        const w = monta(pagina);
        expect(w.find('[data-campo="non-registrata"]').text()).toBe('portale.assemblee.convocazione.non_registrata');
        expect(w.find('[data-campo="avviso"]').text()).toContain('portale.assemblee.avviso_senza_invio');
    });
});

describe('la finestra della delega', () => {
    test('si apre da «Dai la delega» in alto e dal riquadro; di serie è chiusa', async () => {
        const w = monta(paginaDellAssemblea(990801));
        const finestra = () => w.findComponent({ name: 'FinestraDelega' });
        expect(finestra().props('open')).toBe(false);
        expect(finestra().props('palazzo')).toBe('Condominio Via Roma 12');
        await w.find('[data-riga="intestazione"] [data-azione="delega"]').trigger('click');
        expect(finestra().props('open')).toBe(true);
        finestra().vm.$emit('update:open', false);
        await w.vm.$nextTick();
        expect(finestra().props('open')).toBe(false);
        await w.find('[data-riquadro="la-tua-delega"] [data-azione="delega"]').trigger('click');
        expect(finestra().props('open')).toBe(true);
    });

    test('con apri_la_delega si apre da sola, una volta; non si apre se la delega non si può dare', async () => {
        const w = monta(paginaDellAssemblea(990801, { apriLaDelega: true }));
        const finestra = () => w.findComponent({ name: 'FinestraDelega' });
        expect(finestra().props('open')).toBe(true);
        finestra().vm.$emit('update:open', false);
        await w.vm.$nextTick();
        expect(finestra().props('open')).toBe(false);
        await w.setProps({ conteggi: { ...w.props('conteggi') } } as never);
        expect(finestra().props('open')).toBe(false);

        const pagina = paginaDellAssemblea(990801, { apriLaDelega: true });
        pagina.assemblea.delega = { ...pagina.assemblea.delega!, modificabile: false };
        expect(monta(pagina).findComponent({ name: 'FinestraDelega' }).props('open')).toBe(false);
    });
});

describe('dopo la riunione', () => {
    test('chiusa: le delibere con l\'esito e il voto, il verbale, com\'eri; niente delega né pulsanti della delega', () => {
        const w = monta(paginaDellAssemblea(990811));
        expect(riquadri(w)).toEqual(['la-tua-convocazione', 'il-verbale', 'come-c-eri']);
        const a = assembleaDiProva(990811);
        expect(w.findAll('[data-delibera]').map((d) => Number(d.attributes('data-delibera')))).toEqual(a.delibere!.map((d) => d.numero));
        expect(w.find('[data-delibera="1"] [data-campo="voto"]').text()).toContain('portale.assemblee.voti.astenuto');
        expect(w.find('[data-delibera="1"] [data-esito]').attributes('data-esito')).toBe(a.delibere![0].esito);
        expect(w.find('[data-azione="scarica-verbale"]').attributes('href')).toBe(a.verbale!.scarica_url);
        expect(w.find('[data-azione="apri-verbale"]').attributes('target')).toBe('_blank');
        expect(w.find('[data-campo="in-sala"]').text()).toContain('portale.assemblee.come_c_eri.valori.in_sala');
        expect(w.find('[data-azione="delega"]').exists()).toBe(false);
        expect(w.find('[data-riga="intestazione"] [data-azione="delega"]').exists()).toBe(false);
        expect(w.find('[data-badge="stato"]').text()).toBe('portale.assemblee.stati.chiusa');
    });

    test('per delega: com\'eri dice a chi', () => {
        const w = monta(paginaDellAssemblea(990812));
        expect(w.find('[data-campo="in-sala"]').text()).toContain('"delegato":"Lucia Bianchi"');
    });

    test('svolta ma senza verbale nel portale: né verbale né com\'eri né delibere; l\'avviso lo spiega', () => {
        const w = monta(paginaDellAssemblea(990814));
        expect(riquadri(w)).toEqual(['la-tua-convocazione']);
        expect(w.find('[data-riquadro="le-delibere"]').exists()).toBe(false);
        expect(w.find('[data-campo="avviso"]').text()).toContain('portale.assemblee.avviso_tenuta');
        expect(w.find('[data-badge="stato"]').text()).toBe('portale.assemblee.stati.tenuta');
    });

    test('annullata: il badge rosso e l\'avviso con il giorno; deserta: il suo avviso', () => {
        const annullata = monta(paginaDellAssemblea(990815));
        expect(annullata.find('[data-badge="stato"] .bg-red-500').exists()).toBe(true);
        expect(annullata.find('[data-campo="avviso"]').text()).toContain('portale.assemblee.avviso_annullata');
        expect(annullata.find('[data-azione="delega"]').exists()).toBe(false);

        const pagina = paginaDellAssemblea(990814);
        pagina.assemblea.stato = 'deserta';
        const deserta = monta(pagina);
        expect(deserta.find('[data-badge="stato"]').text()).toBe('portale.assemblee.stati.deserta');
        expect(deserta.find('[data-campo="avviso"]').text()).toContain('portale.assemblee.avviso_deserta');
    });
});
