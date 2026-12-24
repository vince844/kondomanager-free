// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La sezione «Il portale dei condòmini» delle impostazioni del condominio (1.13.0-beta.5, tappa 13; decisione 1505): «I condòmini vedono la loro
 * posizione», spento di serie, con la riga «Adesso: …» che manda il server per le due posizioni; «Il conto per i bonifici» con `MenuFiltroSelect` (mai un
 * `<select>`), «Nessuno» e i conti del condominio, grigio a interruttore spento. «Salva» manda le due scelte alla sua rotta.
 *
 * Dalla 1.13.0-beta.6 (decisioni 1614 e 1615) «Salva» manda anche «I condòmini possono usare il loro credito» e «I condòmini possono segnalare i
 * bonifici», accesi di serie e grigi a portale spento, ciascuno con il suo esempio nella «i».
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

describe('la sezione «Il portale dei condòmini» delle impostazioni del condominio', () => {
    test('spento di serie: «Adesso» dice che nessuno vede cifre, il menu dei conti è grigio, ha «Nessuno» e il conto del condominio, nessun <select>', () => {
        const s = monta().get('[data-testid="sezione-portale"]');
        expect(pulito(s.find('h3').text())).toBe('Il portale dei condòmini');
        expect(pulito(s.get('[data-testid="titolo-portale"]').text())).toBe('I condòmini vedono la loro posizione');
        expect(s.get('[data-testid="interruttore-portale"]').attributes('aria-checked')).toBe('false');
        expect(pulito(s.get('[data-testid="adesso-portale"]').text())).toBe(PORTALE.adesso.spento);
        expect(s.get('[role="listbox"]').attributes('data-disabled')).toBe('si');
        expect(s.findAll('[role="option"]').map((o) => pulito(o.text()))).toEqual(['Nessuno (il portale non mostra l\'IBAN)', PORTALE.conti[0].label]);
        expect(s.find('select').exists()).toBe(false);
        expect(pulito(s.get('[data-testid="da-sapere-portale"]').text())).toContain('Il cambio resta nel registro delle modifiche.');
        expect(s.get('[data-testid="salva-portale"]').attributes('disabled')).toBeDefined();
    });

    test('acceso: «Adesso» con l\'esempio vero, il menu si sceglie, «Salva» manda le due scelte alla sua rotta', async () => {
        const p = monta();
        await p.get('[data-testid="interruttore-portale"]').trigger('click');
        expect(pulito(p.get('[data-testid="adesso-portale"]').text())).toBe(PORTALE.adesso.acceso);
        expect(p.get('[role="listbox"]').attributes('data-disabled')).toBe('no');
        await p.get('[role="option"][data-value="7"]').trigger('click');
        await p.get('[data-testid="salva-portale"]').trigger('click');
        expect(inertia.patch).toHaveBeenCalledWith('/admin.gestionale.impostazioni.portale/16', { portale_mostra_situazione: true, portale_conto_corrente_id: 7,
            portale_usa_credito: true, portale_segnalazioni: true },
            expect.objectContaining({ preserveScroll: true }));
    });

    test('«Nessuno» salva il conto vuoto; chi non modifica il condominio non ha «Salva»', async () => {
        const p = monta({ ...PORTALE, mostra_situazione: true, conto_corrente_id: 7 });
        await p.get('[role="option"][data-value="nessuno"]').trigger('click');
        await p.get('[data-testid="salva-portale"]').trigger('click');
        expect(inertia.patch).toHaveBeenCalledWith('/admin.gestionale.impostazioni.portale/16', { portale_mostra_situazione: true, portale_conto_corrente_id: null,
            portale_usa_credito: true, portale_segnalazioni: true }, expect.anything());
        p.unmount();
        w = null;
        expect(monta(PORTALE, false).find('[data-testid="salva-portale"]').exists()).toBe(false);
    });

    test('il credito e le segnalazioni: accesi di serie, grigi a portale spento, e «Salva» manda le scelte spente', async () => {
        const p = monta();
        const credito = p.get('[data-testid="riga-portale-credito"]');
        const segnalazioni = p.get('[data-testid="riga-portale-segnalazioni"]');
        expect(pulito(credito.get('label').text())).toBe('I condòmini possono usare il loro credito');
        expect(pulito(segnalazioni.get('label').text())).toBe('I condòmini possono segnalare i bonifici');
        expect(credito.get('[data-testid="interruttore-credito"]').attributes('aria-checked')).toBe('true');
        expect(segnalazioni.get('[data-testid="interruttore-segnalazioni"]').attributes('aria-checked')).toBe('true');
        // Il caso nella «i»: Anna, € 150,00 di credito e la rata 1 da € 100,00; lo studio che registra dall'estratto conto.
        expect(credito.get('[data-testid="info-credito"]').attributes('aria-label')).toContain('Anna ha € 150,00 di credito sull\'ordinaria e la rata 1 da € 100,00');
        // Quando il credito copre tutte le rate già chieste, il portale non ha il pulsante e lo studio le compensa (Coda 1271).
        expect(credito.get('[data-testid="info-credito"]').attributes('aria-label')).toContain('legge «Coperta dal tuo credito» e la compensi tu');
        expect(pulito(credito.text())).toContain('quando il credito paga tutte le rate da versare adesso, il condòmino ti chiede di usarlo; quando copre tutte le rate già chieste di quella gestione non ti arriva nessuna richiesta, e le compensi tu.');
        expect(segnalazioni.get('[data-testid="info-segnalazioni"]').attributes('aria-label')).toContain('registra gli incassi dall\'estratto conto');
        // A portale spento non si cambiano.
        expect(credito.get('[data-testid="interruttore-credito"]').attributes('disabled')).toBeDefined();
        expect(segnalazioni.get('[data-testid="interruttore-segnalazioni"]').attributes('disabled')).toBeDefined();

        await p.get('[data-testid="interruttore-portale"]').trigger('click');
        await p.get('[data-testid="interruttore-credito"]').trigger('click');
        await p.get('[data-testid="interruttore-segnalazioni"]').trigger('click');
        await p.get('[data-testid="salva-portale"]').trigger('click');
        expect(inertia.patch).toHaveBeenCalledWith('/admin.gestionale.impostazioni.portale/16', { portale_mostra_situazione: true, portale_conto_corrente_id: null,
            portale_usa_credito: false, portale_segnalazioni: false }, expect.anything());
    });

    test('spenti dallo studio, la pagina li mostra spenti; riaccenderne uno basta per «Salva»', async () => {
        const p = monta({ ...PORTALE, mostra_situazione: true, usa_credito: false, segnalazioni: false });
        expect(p.get('[data-testid="interruttore-credito"]').attributes('aria-checked')).toBe('false');
        expect(p.get('[data-testid="interruttore-segnalazioni"]').attributes('aria-checked')).toBe('false');
        expect(p.get('[data-testid="salva-portale"]').attributes('disabled')).toBeDefined();
        await p.get('[data-testid="interruttore-segnalazioni"]').trigger('click');
        expect(p.get('[data-testid="salva-portale"]').attributes('disabled')).toBeUndefined();
        await p.get('[data-testid="salva-portale"]').trigger('click');
        expect(inertia.patch).toHaveBeenCalledWith('/admin.gestionale.impostazioni.portale/16', expect.objectContaining({ portale_usa_credito: false, portale_segnalazioni: true }),
            expect.anything());
    });
});
