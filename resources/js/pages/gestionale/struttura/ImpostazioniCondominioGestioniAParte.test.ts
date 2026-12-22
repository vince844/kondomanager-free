// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Le gestioni che si pagano a parte» nella sezione «Il portale dei condòmini» delle impostazioni del condominio (1.13.0-beta.6, decisione 1611 (3)):
 * una riga per gestione, con l'interruttore e il menu del conto (`MenuFiltroSelect`); spenta, il menu dice «Il conto del palazzo» ed è fermo. «Salva»
 * manda anche le gestioni. Il caso: Via Roma 10, «Ordinaria 2027» nella cifra del palazzo, «Lavori facciata 2026» a parte sul conto della BCC.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';

const inertia = vi.hoisted(() => ({ post: vi.fn(), patch: vi.fn() }));
vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { post: inertia.post, patch: inertia.patch, on: () => () => undefined },
    usePage: () => ({ props: { flash: {} } }),
}));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (nome: string) => `admin.${nome}`, generatePath: (p: string) => `/${p}` }) }));
(globalThis as unknown as { route: unknown }).route = (nome: string, p?: Record<string, unknown>) => `/${nome}/${p?.condominio ?? ''}`;

const Pagina = (await import('./ImpostazioniCondominio.vue')).default;
const passa = { template: '<div><slot /></div>' };
let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; inertia.patch.mockReset(); });
const pulito = (t: string | null | undefined) => (t ?? '').replace(/\s+/g, ' ').trim();

const PORTALE = {
    mostra_situazione: false,
    conto_corrente_id: null,
    conti: [{ value: '7', label: 'Intesa San Paolo · IT60 X054 2811 1010 0000 0123 456 (predefinito)' }],
    adesso: { spento: 'Adesso: nessun condòmino di Via Verdi 12 vede cifre nel portale.', acceso: 'Adesso: Cecilia Angeli vede € 1,09 da pagare e i suoi 3 versamenti, e solo i suoi.' },
};
const menu = { props: ['modelValue', 'options', 'disabled'], emits: ['update:modelValue'],
    template: '<div role="listbox" :data-disabled="disabled ? \'si\' : \'no\'"><button v-for="o in options" :key="o.value" type="button" role="option" :data-value="o.value" @click="$emit(\'update:modelValue\', o.value)">{{ o.label }}</button></div>' };
function monta(portale: Record<string, unknown> = PORTALE, puo = true) {
    w = mount(Pagina, {
        props: { condominio: { id: 16, nome: 'Via Verdi 12' }, condomini: [], esercizio: null, impostazioni: { recupero_salita: 'avanti', recupero_suggerisce_azione: true },
            puo_modificare: puo, portale } as never,
        global: { stubs: {
            GestionaleLayout: passa, StrutturaLayout: passa, PageHeaderGuide: { template: '<header />' }, ImpostazioniCondominioGuide: true, MenuFiltroSelect: menu,
            TooltipProvider: passa, Tooltip: passa, TooltipTrigger: passa, TooltipContent: { template: '<div data-testid="suggerimento"><slot /></div>' },
            Switch: { props: ['modelValue', 'disabled'], emits: ['update:modelValue'],
                template: '<button type="button" role="switch" v-bind="$attrs" :aria-checked="modelValue ? \'true\' : \'false\'" :disabled="disabled" @click="$emit(\'update:modelValue\', !modelValue)" />' },
        } },
    });

    return w;
}


const CON_LE_GESTIONI = {
    ...PORTALE,
    mostra_situazione: true,
    conti: [...PORTALE.conti, { value: '9', label: 'BCC · IT12 A030 6909 6061 0000 0012 345' }],
    gestioni: [
        { id: 31, nome: 'Ordinaria 2027', a_parte: false, conto_corrente_id: null },
        { id: 32, nome: 'Lavori facciata 2026', a_parte: false, conto_corrente_id: null },
    ],
};

describe('«Le gestioni che si pagano a parte»', () => {
    test('una riga per gestione: spenta di serie, il menu dice «Il conto del palazzo» ed è fermo; senza gestioni la parte non c\'è', () => {
        const s = monta(CON_LE_GESTIONI).get('[data-testid="gestioni-a-parte"]');
        expect(pulito(s.text())).toContain('Di serie il condòmino versa tutto in un bonifico solo. Una gestione a parte ha una cifra e un bonifico suoi.');
        const riga = s.get('[data-testid="gestione-a-parte-32"]');
        expect(pulito(riga.text())).toContain('Lavori facciata 2026');
        expect(riga.get('[role="switch"]').attributes('aria-checked')).toBe('false');
        expect(riga.get('[role="listbox"]').attributes('data-disabled')).toBe('si');
        expect(riga.findAll('[role="option"]').map((o) => pulito(o.text()))).toEqual(['Il conto del palazzo', PORTALE.conti[0].label, 'BCC · IT12 A030 6909 6061 0000 0012 345']);
        expect(s.find('select').exists()).toBe(false);
        w?.unmount();
        expect(monta(PORTALE).find('[data-testid="gestioni-a-parte"]').exists()).toBe(false);
    });

    test('i lavori a parte sul conto della BCC: «Salva» manda le gestioni, con il conto solo per quella a parte', async () => {
        const p = monta(CON_LE_GESTIONI);
        const riga = p.get('[data-testid="gestione-a-parte-32"]');
        await riga.get('[role="switch"]').trigger('click');
        expect(pulito(riga.text())).toContain('Si paga a parte');
        expect(riga.get('[role="listbox"]').attributes('data-disabled')).toBe('no');
        await riga.get('[role="option"][data-value="9"]').trigger('click');
        await p.get('[data-testid="salva-portale"]').trigger('click');
        expect(inertia.patch).toHaveBeenCalledWith('/admin.gestionale.impostazioni.portale/16', {
            portale_mostra_situazione: true, portale_conto_corrente_id: null, portale_usa_credito: true, portale_segnalazioni: true,
            gestioni: [{ id: 31, a_parte: false, conto_corrente_id: null }, { id: 32, a_parte: true, conto_corrente_id: 9 }],
        }, expect.objectContaining({ preserveScroll: true }));
    });

    test('il menu della gestione offre solo i conti di una cassa bancaria attiva con l\'IBAN (`conti_a_parte`); quello del palazzo resta com\'è', () => {
        // La cassa della BCC disattivata: il server non la mette fra i conti di una gestione a parte, e la gestione dice «Il conto del palazzo».
        const p = monta({ ...CON_LE_GESTIONI, conti_a_parte: [PORTALE.conti[0]], gestioni: [{ id: 32, nome: 'Lavori facciata 2026', a_parte: true, conto_corrente_id: null }] });
        const riga = p.get('[data-testid="gestione-a-parte-32"]');
        expect(riga.findAll('[role="option"]').map((o) => pulito(o.text()))).toEqual(['Il conto del palazzo', PORTALE.conti[0].label]);
        expect(pulito(p.text())).toContain('BCC · IT12 A030 6909 6061 0000 0012 345');
    });

    test('spenta di nuovo, torna al conto del palazzo: il conto scelto non resta', async () => {
        const p = monta({ ...CON_LE_GESTIONI, gestioni: [{ id: 32, nome: 'Lavori facciata 2026', a_parte: true, conto_corrente_id: 9 }] });
        const riga = p.get('[data-testid="gestione-a-parte-32"]');
        await riga.get('[role="switch"]').trigger('click');
        await p.get('[data-testid="salva-portale"]').trigger('click');
        expect(inertia.patch).toHaveBeenCalledWith('/admin.gestionale.impostazioni.portale/16', expect.objectContaining({
            gestioni: [{ id: 32, a_parte: false, conto_corrente_id: null }],
        }), expect.anything());
    });
});
