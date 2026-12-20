// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Statistiche» differita, nello stesso gruppo di «Monitoraggio» (`DashboardController`): la barra delle schede la decide `vede_le_schede`, che
 * arriva con la pagina; finché le statistiche non arrivano, la scheda «Finanze» e il riquadro «Condomini recenti» mostrano il segnaposto.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { enableAutoUnmount, shallowMount } from '@vue/test-utils';
import { useMenuAmministratore } from '@/composables/useMenuAmministratore';
import { cronologia } from '@/test/cronologiaFinta';

const pagina = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));
const inViaggio = vi.hoisted(() => new Set<string>());
const routerMock = vi.hoisted(() => ({ reload: vi.fn(), get: vi.fn(), visit: vi.fn(), post: vi.fn() }));

vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const { ref } = await import('vue');

    return {
        ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
        Head: { template: '<div />' },
        Link: { template: '<a><slot /></a>' },
        InfiniteScroll: { template: '<div><slot /></div>' },
        usePage: () => pagina,
        useRemember: (await import('@/test/cronologiaFinta')).useRememberFinto,
        useProp: (nome: string) => ({ loading: ref(inViaggio.has(nome)) }),
        router: routerMock,
    };
});
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generatePath: (p: string) => `/admin/${p}`,
        generateRoute: (n: string) => `admin.${n}`,
        hasRole: () => true,
        hasPermission: () => true,
    }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const Dashboard = (await import('./Dashboard.vue')).default;

function monta(altreProps: Record<string, unknown> = {}) {
    pagina.props = {
        auth: { user: { id: 1, email: 'studio@example.com', roles: ['amministratore'], permissions: [] } },
        inbox_count: 0,
        is_demo: true,
        flash: {},
    };

    return shallowMount(Dashboard, {
        props: {
            stats: {
                total_condomini: 3,
                segnalazioni_aperte: 0,
                scadenze_imminenti: 0,
                storage: { used_bytes: 0, used_formatted: '0 B', total_files: 0 },
            },
            condomini: [{ id: 46, nome: 'Condominio Collaudo 46' }],
            condominio_scelto: null,
            segnalazioni: [],
            comunicazioni: [],
            documenti: [],
            eventi: { total: 0, data: [] },
            ...altreProps,
        },
        global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } },
    });
}

enableAutoUnmount(afterEach);

beforeEach(() => {
    window.localStorage.clear();
    cronologia.clear();
    inViaggio.clear();
    routerMock.reload.mockClear();
    useMenuAmministratore().impostaVistaDashboard('panoramica');
});

describe('Dashboard dello studio — le statistiche arrivano dopo la pagina', () => {
    test('con `vede_le_schede` la barra c\'è subito, anche senza le statistiche; senza, nessuna barra e i riquadri di prima', () => {
        const conLaBarra = monta({ vede_le_schede: true });
        expect(conLaBarra.find('[data-nav-dashboard] [role="tablist"]').exists()).toBe(true);
        expect(conLaBarra.find('[data-tab-dashboard="finanze"]').exists()).toBe(true);
        expect(conLaBarra.find('attivita-recenti-studio-stub').exists()).toBe(true);

        const senza = monta();
        expect(senza.find('[data-nav-dashboard]').exists()).toBe(false);
        expect(senza.find('attivita-recenti-studio-stub').exists()).toBe(false);
    });

    test('«Finanze» mostra il segnaposto finché le statistiche non arrivano, poi la scheda', async () => {
        inViaggio.add('statistiche');
        inViaggio.add('monitoraggio');
        useMenuAmministratore().impostaVistaDashboard('finanze');
        const w = monta({ vede_le_schede: true });

        expect(w.find('[data-caricamento-statistiche]').exists()).toBe(true);
        // L'icona degli elenchi, non i riquadri grigi (decisione 1446).
        expect(w.get('[data-caricamento-statistiche]').element.tagName.toLowerCase()).toBe('attesa-della-scheda-stub');
        expect(w.get('[data-caricamento-statistiche]').attributes('frase')).toBe('Carico le cifre…');
        expect(w.find('[data-caricamento-statistiche] .animate-pulse').exists()).toBe(false);
        expect(w.find('scheda-statistiche-studio-stub').exists()).toBe(false);
        // Il gruppo è già in viaggio: la pagina non lo chiede una seconda volta.
        expect(routerMock.reload).not.toHaveBeenCalled();

        await w.setProps({
            statistiche: {
                riepilogo: { emesso_cents: 0, incassato_cents: 0, tasso_riscossione: 0, insoluto_cents: 0, posizioni_scadute: 0, scadute_oltre_6_mesi: 0, liquidita_cents: 0, uscite_periodo_cents: 0 },
                serie_mensile: [],
                condomini_salute: [],
                operativita: {
                    f24_aperti_cents: 0, f24_aperti_count: 0, fatture_scadenza_30gg_cents: 0, fatture_scadenza_30gg_count: 0, segnalazioni_chiuse_30gg: 0,
                    segnalazioni_totali_30gg: 0, assemblee_anno_tenute: 0, assemblee_anno_totali: 0, prossime_f24: [],
                },
            },
        });
        expect(w.find('[data-caricamento-statistiche]').exists()).toBe(false);
        expect(w.find('scheda-statistiche-studio-stub').exists()).toBe(true);
    });

    test('in Panoramica «Condomini recenti» non dice «Nessun condominio» né «Tutti regolari» mentre le statistiche arrivano', () => {
        inViaggio.add('statistiche');
        const blocco = monta({ vede_le_schede: true }).get('[data-blocco-condomini-recenti]');

        // Lo spazio delle tre righe che verranno, senza riquadri grigi; se l'attesa si allunga, l'icona degli elenchi (decisione 1446).
        const attesa = blocco.get('[data-caricamento-condomini-recenti]');
        expect(attesa.element.tagName.toLowerCase()).toBe('attesa-della-scheda-stub');
        expect(attesa.attributes('frase')).toBe('Carico i condomini…');
        expect(attesa.attributes('compatta')).toBe('true');
        expect(attesa.findAll('[data-riga-in-arrivo]')).toHaveLength(3);
        expect(blocco.find('.animate-pulse').exists()).toBe(false);
        expect(blocco.text()).not.toContain('Nessun condominio registrato');
        expect(blocco.text()).not.toContain('Tutti i condomini regolari');
    });

    test('se il gruppo non è arrivato e nessuno lo porta, aprendo «Finanze» si chiedono Statistiche e Monitoraggio insieme', async () => {
        const w = monta({ vede_le_schede: true });
        expect(routerMock.reload).not.toHaveBeenCalled();

        await w.get('[data-tab-dashboard="finanze"]').trigger('click');
        expect(routerMock.reload).toHaveBeenCalledTimes(1);
        expect(routerMock.reload).toHaveBeenCalledWith(
            expect.objectContaining({ only: ['statistiche', 'monitoraggio'], preserveScroll: true, preserveState: true }),
        );
    });
});

describe('Dashboard dello studio — «Condomini recenti» con le parole della scheda «Finanze» (scettico D4)', () => {
    const condominio = (id: number, nome: string, stato: string, tasso: number) => ({
        id, nome, unita: 10, emesso_cents: tasso > 0 ? 100000 : 0, incassato_cents: tasso * 1000, tasso_riscossione: tasso, insoluto_cents: 0,
        liquidita_cents: 0, stato, gestionale_url: `/admin/gestionale/${id}`,
    });

    test('un condominio senza rate è «Nessuna rata» in grigio, non «Regolare» in verde con «Riscossione 0%»; il badge è rounded-md', () => {
        const w = monta({
            vede_le_schede: true,
            statistiche: {
                riepilogo: { emesso_cents: 0, incassato_cents: 0, tasso_riscossione: 0, insoluto_cents: 0, posizioni_scadute: 0, scadute_oltre_6_mesi: 0, liquidita_cents: 0, uscite_periodo_cents: 0 },
                serie_mensile: [],
                condomini_salute: [
                    condominio(1, 'Aurora', 'senza_dati', 0),
                    condominio(2, 'Borgo', 'in_linea', 92),
                    condominio(3, 'Cedri', 'attenzione', 60),
                    condominio(4, 'Dalie', 'critico', 40),
                ],
                operativita: {
                    f24_aperti_cents: 0, f24_aperti_count: 0, fatture_scadenza_30gg_cents: 0, fatture_scadenza_30gg_count: 0, segnalazioni_chiuse_30gg: 0,
                    segnalazioni_totali_30gg: 0, assemblee_anno_tenute: 0, assemblee_anno_totali: 0, prossime_f24: [],
                },
            },
        });
        const blocco = w.get('[data-blocco-condomini-recenti]');
        const righe = blocco.findAll('[data-apri-condominio]').map((b) => b.element.closest('.flex.items-center.justify-between')!);
        const riga = (i: number) => ({
            testo: (righe[i].textContent ?? '').replace(/\s+/g, ' ').trim(),
            badge: righe[i].querySelector('[data-stato-condominio]')!,
        });

        // «Nessuna rata» una volta sola, nel badge: la riga dice le unità.
        expect(riga(0).testo).toContain('10 unità');
        expect(riga(0).testo).not.toContain('Riscossione');
        expect(riga(0).testo.match(/Nessuna rata/g)).toHaveLength(1);
        expect(riga(0).badge.textContent?.trim()).toBe('Nessuna rata');
        expect(riga(0).badge.className).toContain('bg-muted');
        expect(riga(0).badge.className).not.toContain('emerald');
        expect(riga(1).testo).toContain('Riscossione 92%');
        expect(riga(1).badge.textContent?.trim()).toBe('In linea');
        expect(riga(2).badge.textContent?.trim()).toBe('Attenzione');
        expect(riga(3).badge.textContent?.trim()).toBe('Critico');
        expect(blocco.text()).not.toContain('Regolare');
        for (const i of [0, 1, 2, 3]) {
            expect(riga(i).badge.classList.contains('rounded-md')).toBe(true);
            expect(riga(i).badge.classList.contains('rounded')).toBe(false);
        }
    });
});
