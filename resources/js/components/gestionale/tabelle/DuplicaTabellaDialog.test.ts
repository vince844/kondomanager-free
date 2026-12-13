// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/** «Duplica tabella» (Coda 1015): il nome proposto dal server, il testo con il numero delle unità, «Duplica» che manda il nome. */
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { reactive } from 'vue';

const invii: Array<{ url: string; dati: unknown }> = [];
vi.mock('@inertiajs/vue3', () => ({
    useForm: (dati: Record<string, unknown>) => {
        const f = reactive({ ...dati, errors: {} as Record<string, string>, processing: false,
            reset() {}, clearErrors() {}, post(url: string) { invii.push({ url, dati: { nome: (f as any).nome } }); } });
        return f;
    },
}));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (n: string) => n }) }));
// `route` di Ziggy è globale: nella finestra si chiama dallo script.
(globalThis as any).route = (nome: string, p: Record<string, number>) => `/${nome}/${p.condominio}/${p.tabella}`;

const Finestra = (await import('./DuplicaTabellaDialog.vue')).default;
const slot = { template: '<div><slot /></div>' };
const monta = (aperta = false, unita = 24) => mount(Finestra, {
    props: { open: aperta, condominioId: 3, tabella: { id: 9, nome: 'Riscaldamento', nome_copia: 'Riscaldamento (copia 2)', immobili_count: unita } as any },
    global: { stubs: { Dialog: slot, DialogContent: slot, DialogHeader: slot, DialogTitle: slot, DialogDescription: slot, DialogFooter: slot } },
});

describe('la finestra «Duplica tabella»', () => {
    test('propone il nome del server e dice quante unità copia', async () => {
        const w = monta();
        await w.setProps({ open: true });
        expect((w.find('[data-test="duplica-nome"]').element as HTMLInputElement).value).toBe('Riscaldamento (copia 2)');
        expect(w.text()).toContain('Duplica «Riscaldamento»');
        expect(w.find('[data-test="duplica-testo"]').text()).toContain('Copio i millesimi delle 24 unità con i coefficienti');
        expect(w.find('[data-test="duplica-testo"]').text()).toContain('«Riscaldamento» resta com\'è');
        w.unmount();
    });

    // Rilievo B7 dello scettico della tappa 2: una tabella senza unità non dice «delle 0 unità».
    test('una tabella senza unità: «Copio la tabella, che non ha ancora unità», mai «delle 0 unità»', async () => {
        const w = monta(false, 0);
        await w.setProps({ open: true });
        const testo = w.find('[data-test="duplica-testo"]').text();
        expect(testo).toContain('Copio la tabella, che non ha ancora unità, con il tipo');
        expect(testo).not.toContain('0 unità');
        w.unmount();
    });

    test('«Duplica» manda il nome scritto alla rotta della tabella', async () => {
        invii.length = 0;
        const w = monta();
        await w.setProps({ open: true });
        await w.find('[data-test="duplica-nome"]').setValue('Riscaldamento 2027');
        await w.find('[data-test="duplica-conferma"]').trigger('click');
        expect(invii).toEqual([{ url: '/gestionale.tabelle.duplica/3/9', dati: { nome: 'Riscaldamento 2027' } }]);
        w.unmount();
    });
});
