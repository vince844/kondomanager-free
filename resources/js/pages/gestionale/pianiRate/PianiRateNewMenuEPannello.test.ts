// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Nuovo piano rate»: il menu della competenza e il pannello che ferma il salvataggio.
 *
 * L'elenco delle voci con la competenza scorre dentro il suo riquadro: con una voce sola il menu si apriva lì dentro, tagliato. Ora si apre appeso al
 * documento. La casella di «Forza in giorni specifici» segue il giorno scelto (Coda 1041). Il pannello di stop compare sopra «Salva piano rate» quando il server risponde, e poteva restare fuori dallo schermo: la pagina ci scorre.
 *
 * Cosa resta scoperto: dove cade davvero il menu e lo scorrimento (jsdom non ha un layout), guardati a video.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const axios = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }));
const stato = vi.hoisted(() => ({ props: null as any }));
vi.mock('axios', () => ({ default: axios }));
vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const { reactive } = await import('vue');
    stato.props = reactive({ flash: {} as Record<string, unknown>, auth: { user: { roles: ['amministratore'], permissions: [] } } });

    return {
        ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
        Head: { template: '<span />' },
        Link: { template: '<a><slot /></a>' },
        router: { get: (_u: string, _d: unknown, o: any) => o.onSuccess({ props: { saldoInfo: { applicabile: false } } }), post: vi.fn(), reload: vi.fn() },
        usePage: () => ({ props: stato.props }),
    };
});
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;

const PianiRateNew = (await import('@/pages/gestionale/pianiRate/PianiRateNew.vue')).default;

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: { template: '<div><slot /></div>' },
    PianoRateGuide: true,
    ScopertoWarning: { template: '<p>Attenzione: c\'è qualcosa da sistemare</p>' },
    DestinatariWarning: { template: '<p>Il periodo di competenza cambia chi paga</p>' },
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
};
const PULIZIA = { id: 2, nome: '[CAPITOLO] Pulizia scale', tipo: 'spesa', importo_totale: 300, speso_reale: 0, residuo: 300, disabled: false, is_sforo: false,
    da_sposta_spesa: false, note: 'Disp: € 300,00', is_radice: true, parent_id: null };

let pagina: VueWrapper | null = null;
const scorre = vi.fn();

beforeEach(async () => {
    scorre.mockReset();
    HTMLElement.prototype.scrollIntoView = scorre as never;
    stato.props.flash = {};
    axios.get.mockImplementation(async (url?: string) => ({ data: url?.includes('fetch-capitoli-gestione') ? [PULIZIA] : [] }));
    pagina = mount(PianiRateNew, {
        attachTo: document.body,
        props: {
            condominio: { id: 28, nome: 'Condominio Demo KM' } as never, esercizio: { id: 41, nome: '2026' } as never,
            gestioni: [{ id: 35, nome: 'Gestione ordinaria 2026', tipo: 'ordinaria', data_inizio: '2026-01-01' }] as never,
            saldoInfo: { saldo: 0, applicabile: false, motivo: '' }, anagraficheDisponibili: [],
        },
        global: { stubs, mocks: { route: (n: string) => `/${n}` } },
    });
    await flushPromises();
    (pagina.vm as any).form.gestione_id = 35;
    await flushPromises();
});
afterEach(() => { pagina?.unmount(); pagina = null; document.body.innerHTML = ''; });

const pannello = () => document.body.querySelector<HTMLElement>('[data-testid="pannello-di-stop"]');

describe('il menu della competenza', () => {
    test('si apre fuori dal riquadro che scorre, e la scelta arriva alla voce', async () => {
        const campo = [...document.body.querySelectorAll<HTMLElement>('.v-select')].find((m) => m.closest('.max-h-\\[400px\\]'));
        expect(campo, 'il menu della competenza non c\'è').toBeTruthy();
        campo!.querySelector('.vs__dropdown-toggle')!.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
        await flushPromises();

        const elenco = document.body.querySelector<HTMLElement>('ul.vs__dropdown-menu')!;
        expect(elenco.closest('.overflow-y-auto')).toBeNull();
        expect(elenco.parentElement).toBe(document.body);
        expect(elenco.style.position).toBe('fixed');

        const aMano = [...elenco.querySelectorAll('li')].find((l) => /mano|date/i.test(l.textContent ?? ''))!;
        aMano.dispatchEvent(new MouseEvent('click', { bubbles: true }));
        await flushPromises();
        expect((pagina!.vm as any).competenzaDi(2).preset).not.toBe('gestione');
    });
});

describe('«Forza in giorni specifici»', () => {
    test('la casella è spuntata per i giorni scelti, e un clic conta una volta sola, sulla casella e sulla riga', async () => {
        const form = (pagina!.vm as any).form;
        (pagina!.vm as any).showRecurrence = true;
        await flushPromises();

        const riga = [...document.body.querySelectorAll<HTMLElement>('label')].find((l) => l.textContent?.trim().startsWith('Lun'))!.parentElement!;
        const casella = () => riga.querySelector<HTMLElement>('[role="checkbox"]')!;
        const primo = form.recurrence_by_day.length;
        expect(casella().getAttribute('data-state')).toBe('unchecked');

        casella().click();
        await flushPromises();
        expect(form.recurrence_by_day).toHaveLength(primo + 1);
        expect(casella().getAttribute('data-state')).toBe('checked');

        riga.click();
        await flushPromises();
        expect(form.recurrence_by_day).toHaveLength(primo);
        expect(casella().getAttribute('data-state')).toBe('unchecked');
    });
});

describe('il pannello che ferma il salvataggio', () => {
    test('quando arriva, la pagina ci scorre', async () => {
        expect(pannello()).toBeNull();
        stato.props.flash = { scoperti_warning: [{ conto_id: 2, nome: 'Pulizia scale' }] };
        await flushPromises();

        expect(pannello()!.textContent).toContain('c\'è qualcosa da sistemare');
        expect(scorre).toHaveBeenCalledTimes(1);
        expect(scorre.mock.contexts[0]).toBe(pannello());
    });

    test('anche il secondo, dopo aver risposto al primo; quando il pannello va via la pagina resta ferma', async () => {
        stato.props.flash = { scoperti_warning: [{ conto_id: 2 }] };
        await flushPromises();
        stato.props.flash = { destinatari_warning: [{ immobile_id: 1 }] };
        await flushPromises();
        expect(pannello()!.textContent).toContain('cambia chi paga');
        expect(scorre).toHaveBeenCalledTimes(2);

        stato.props.flash = {};
        await flushPromises();
        expect(pannello()).toBeNull();
        expect(scorre).toHaveBeenCalledTimes(2);
    });
});
