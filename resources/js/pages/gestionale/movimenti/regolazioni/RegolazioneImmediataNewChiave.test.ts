// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il modulo della regolazione immediata manda la sua chiave (`idempotency_key`): lo stesso invio due volte fa una registrazione sola. La chiave nasce
 * all'apertura del modulo e resta la stessa per gli invii di quel modulo; dopo un salvataggio riuscito con «Registra e nuova» il modulo si svuota e la
 * chiave cambia, perché la regolazione dopo è un'altra. E i testi della pagina dicono il vero: la spesa entra nel consuntivo e nel riparto della voce, ma
 * non «come per una fattura»; il fornitore resta scritto sulla registrazione, non è «solo un'etichetta».
 *
 * Che cosa non copre: due schede aperte sullo stesso modulo (due chiavi, due regolazioni: il programma non distingue un doppione da due spese vere).
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { router } from '@inertiajs/core';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;

const RegolazioneImmediataNew = (await import('@/pages/gestionale/movimenti/regolazioni/RegolazioneImmediataNew.vue')).default;

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: { name: 'PageHeaderGuide', props: ['guides'], template: '<div><slot /></div>' },
    RegolazioneImmediataGuide: true,
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
};

let pagina: VueWrapper | null = null;

async function monta() {
    pagina = mount(RegolazioneImmediataNew, {
        attachTo: document.body,
        props: {
            condominio: { id: 28, nome: 'Via Verdi' }, condomini: [], esercizi: [{ id: 41, nome: '2026' }],
            gestioni: [{ id: 35, nome: 'Gestione ordinaria 2026', tipo: 'ordinaria', esercizio_ids: [41] }],
            capitoli: [{ id: 55, nome: 'Spese bancarie', parent_nome: null, label: 'Spese bancarie', gestione_id: 35 }],
            casse: [{ id: 3, nome: 'Banca principale', tipo: 'banca' }], fornitori: [], prossimo_protocollo: 'RIM-2026-00001',
            precompilata: { cassa_id: 3, esercizio_id: 41, conto_id: 55, data_operazione: '2026-06-30', importo: '2.50', causale: 'Commissione tenuta conto' },
        } as any,
        global: { stubs, mocks: { route: (n: string) => `/${n}` } },
    });
    await flushPromises();
}

const submit = (creaAltro: boolean) => (pagina!.vm as unknown as { $: { setupState: { submit: (c: boolean) => void } } }).$.setupState.submit(creaAltro);
const ultimoInvio = () => vi.mocked(router.post).mock.calls.at(-1)!;
const chiaveUuid = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

beforeEach(() => {
    vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
    vi.mocked(router.post).mockClear();
});
afterEach(() => { pagina?.unmount(); pagina = null; document.body.innerHTML = ''; });

describe('la chiave del modulo della regolazione immediata', () => {
    test('l\'invio manda la chiave del modulo, e due invii dello stesso modulo mandano la stessa', async () => {
        await monta();
        submit(false);
        const prima = (ultimoInvio()[1] as Record<string, unknown>).idempotency_key as string;
        submit(false);
        const seconda = (ultimoInvio()[1] as Record<string, unknown>).idempotency_key as string;

        expect(prima).toMatch(chiaveUuid);
        expect(seconda).toBe(prima);
    });

    test('dopo «Registra e nuova» riuscito la chiave cambia: la regolazione dopo è un\'altra', async () => {
        await monta();
        submit(true);
        const [, dati, opzioni] = ultimoInvio() as [string, Record<string, unknown>, { onSuccess: () => void }];
        const prima = dati.idempotency_key as string;
        opzioni.onSuccess();
        const form = (pagina!.vm as any).form;

        expect(form.idempotency_key).toMatch(chiaveUuid);
        expect(form.idempotency_key).not.toBe(prima);
    });
});

describe('i testi della pagina della regolazione immediata', () => {
    test('«Effetto contabile» dice dove entra la spesa e che cosa manca rispetto alla fattura, non «come per una fattura»', async () => {
        await monta();
        const guide = pagina!.findComponent({ name: 'PageHeaderGuide' }).props('guides') as { title: string; description: string }[];
        const effetto = guide.find((g) => g.title === 'Effetto contabile')!.description;

        expect(effetto).toBe('DARE sulla voce, AVERE sulla cassa. La spesa entra nel consuntivo della voce e nel riparto della sua gestione. '
            + 'A differenza della fattura: niente avviso di sforo, e non si addebita a una sola unità.');
        expect(effetto).not.toContain('come per una fattura');
    });

    test('il fornitore non è «solo un\'etichetta»: resta scritto sulla registrazione', async () => {
        await monta();
        const html = pagina!.html();

        expect(html).not.toContain('etichetta per la reportistica');
        expect(html).toContain('Facoltativo: il registro di contabilità lo nomina');
        expect(pagina!.text()).toContain('Resta scritto sulla registrazione.');
    });
});
