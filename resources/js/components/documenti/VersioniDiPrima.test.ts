// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Versioni di prima» nella pagina di modifica del documento (1.12.0-beta.13, §9 del registro delle modifiche): ogni file sostituito con il giorno, chi l'ha
 * sostituito, la grandezza all'italiana, l'impronta breve e «Scarica» verso la rotta della versione; la frase del vuoto; nessuna scritta sotto i 12 pixel,
 * nessuna pillola.
 *
 * L'eliminazione (Coda 921, decisione 933): «Elimina» su ogni riga e «Elimina tutte» quando sono più d'una, solo all'amministratore; la conferma dice
 * che cosa sparisce; la richiesta va alla rotta della versione (o di tutte) e ricarica solo `versioni` e `flash`; l'esito si legge dentro la sezione.
 *
 * Che cosa non copre: lo scaricamento e l'eliminazione veri (li provano `VersioniDeiDocumentiTest` ed `EliminaVersioniDiPrimaTest` dalle rotte); la
 * pagina intera e il tema scuro a video.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { nextTick } from 'vue';
import { router } from '@inertiajs/vue3';

const chiGuarda = vi.hoisted(() => ({ amministratore: false }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { delete: vi.fn() },
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generateRoute: (nome: string) => `admin.${nome}`,
        hasPermission: () => true,
        hasRole: (ruoli: string[]) => chiGuarda.amministratore && ruoli.includes('amministratore'),
    }),
}));
(globalThis as unknown as { route: unknown }).route = (nome: string, p?: Record<string, unknown>) =>
    `/${nome}?${new URLSearchParams(Object.entries(p ?? {}).map(([k, v]) => [k, String(v)])).toString()}`;

const VersioniDiPrima = (await import('./VersioniDiPrima.vue')).default;
const { grandezza, improntaBreve } = await import('@/lib/documenti/versioniDiPrima');

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; });
beforeEach(() => {
    chiGuarda.amministratore = false;
    vi.mocked(router.delete).mockClear();
});

const versione = (id: number, altro: Record<string, unknown> = {}) => ({
    id, nome: 'Verbale 12-2026.pdf', sostituita_il: '16/12/2026 09:12', sostituita_da: 'Andrea Costa', grandezza: 1258291,
    impronta: '3f2a9c1b04de' + 'a'.repeat(52), ...altro,
});

describe('le parole e le cifre', () => {
    test('la grandezza come la riga del registro, all\'italiana', () => {
        expect(grandezza(820)).toBe('820 byte');
        expect(grandezza(2048)).toBe('2 KB');
        expect(grandezza(1258291)).toBe('1,2 MB');
    });

    test('l\'impronta breve: i primi dodici caratteri', () => {
        expect(improntaBreve('3f2a9c1b04de' + 'a'.repeat(52))).toBe('3f2a9c1b04de…');
    });
});

describe('la sezione', () => {
    test('una riga per versione, con il giorno, chi, la grandezza, l\'impronta e «Scarica» verso la rotta della versione', () => {
        w = mount(VersioniDiPrima, { props: { versioni: [versione(7), versione(5, { sostituita_da: null, grandezza: 2048 })], documentoId: 3 } });
        const righe = w.findAll('[data-testid="versione"]');
        expect(righe).toHaveLength(2);
        expect(righe[0].text()).toContain('Sostituita il 16/12/2026 09:12 da Andrea Costa · 1,2 MB');
        expect(righe[0].text()).toContain('Impronta 3f2a9c1b04de…');
        expect(righe[0].find('a').attributes('href')).toBe('/admin.documenti.versioni.download?documento=3&versione=7');
        expect(righe[0].find('a').text()).toBe('Scarica');
        expect(righe[1].text()).toContain('chi l\'ha sostituita non è più fra gli utenti');
        expect(w.text()).toContain('Versioni di prima');
    });

    test('nelle schede della persona, del fornitore e dell\'unità (decisione 559): la loro rotta, con i loro parametri', () => {
        w = mount(VersioniDiPrima, { props: { versioni: [versione(7)], documentoId: 3, rotta: 'gestionale.immobili.documenti.versioni.download',
            parametri: { condominio: 4, immobile: 12 } } });

        expect(w.find('a').attributes('href')).toBe('/admin.gestionale.immobili.documenti.versioni.download?condominio=4&immobile=12&documento=3&versione=7');
    });

    test('senza versioni, la frase del vuoto', () => {
        w = mount(VersioniDiPrima, { props: { versioni: [], documentoId: 3 } });
        expect(w.find('[data-testid="versioni-vuoto"]').text()).toBe('Nessuna versione di prima.');
        expect(w.findAll('[data-testid="versione"]')).toHaveLength(0);
    });

    test('di partenza mantiene l\'aspetto classico per le altre pagine', () => {
        w = mount(VersioniDiPrima, { props: { versioni: [versione(7)], documentoId: 3 } });
        const radice = w.get('[data-testid="versioni-di-prima"]');

        expect(radice.classes()).toContain('border-dashed');
        expect(radice.classes()).toContain('bg-slate-50/50');
    });

    test('con aspetto="scheda" usa la card del tema senza tratteggio né slate, mantenendo dati, vuoto e scaricamento', () => {
        w = mount(VersioniDiPrima, {
            props: {
                versioni: [versione(7)],
                documentoId: 3,
                rotta: 'anagrafiche.documenti.versioni.download',
                parametri: { anagrafica: 9 },
                aspetto: 'scheda',
            },
        });

        const radice = w.get('[data-testid="versioni-di-prima"]');
        expect(radice.attributes('data-aspetto')).toBe('scheda');
        expect(radice.classes()).toContain('rounded-xl');
        expect(radice.classes()).toContain('border-border');
        expect(radice.classes()).toContain('bg-card');
        expect(radice.classes()).not.toContain('border-dashed');
        expect(radice.html()).not.toMatch(/\bborder-dashed\b|\bslate-\d+/);

        const riga = w.get('[data-testid="versione"]');
        expect(riga.text()).toContain('Verbale 12-2026.pdf');
        expect(riga.text()).toContain('Sostituita il 16/12/2026 09:12 da Andrea Costa · 1,2 MB');
        expect(riga.text()).toContain('Impronta 3f2a9c1b04de…');
        expect(riga.find('a').attributes('href')).toBe('/admin.anagrafiche.documenti.versioni.download?anagrafica=9&documento=3&versione=7');
        expect(riga.find('a').text()).toBe('Scarica');

        w.unmount();
        w = mount(VersioniDiPrima, { props: { versioni: [], documentoId: 3, aspetto: 'scheda' } });
        expect(w.get('[data-testid="versioni-vuoto"]').text()).toBe('Nessuna versione di prima.');
    });

    test('nessuna scritta sotto i 12 pixel, nessuna pillola', () => {
        const sorgente = readFileSync(resolve(__dirname, 'VersioniDiPrima.vue'), 'utf8');
        expect(sorgente).not.toMatch(/text-\[(\d|10|11)px\]/);
        expect(sorgente).not.toContain('rounded-full');
    });
});

describe('eliminare le versioni di prima (Coda 921, decisione 933)', () => {
    const conferma = {
        props: ['modelValue', 'title', 'description'],
        emits: ['confirm'],
        template: '<div v-if="modelValue" data-conferma><p data-titolo>{{ title }}</p><p data-testo>{{ description }}</p><button data-continua @click="$emit(\'confirm\')">Elimina</button></div>',
    };
    const monta = (versioni: ReturnType<typeof versione>[], aspetto: 'classico' | 'scheda' = 'scheda') =>
        mount(VersioniDiPrima, { props: { versioni, documentoId: 3, aspetto }, global: { stubs: { ConfirmDialog: conferma } } });

    test('chi non è amministratore non vede né «Elimina» né «Elimina tutte»; lo spazio in testa sì', () => {
        w = monta([versione(7), versione(5, { grandezza: 2048 })]);
        expect(w.find('[data-azione="elimina-versione"]').exists()).toBe(false);
        expect(w.find('[data-azione="elimina-tutte-versioni"]').exists()).toBe(false);
        expect(w.get('[data-spazio-versioni]').text()).toBe('2 file · 1,2 MB');
    });

    test('l\'amministratore: «Elimina» su ogni riga, «Elimina tutte» solo quando sono più d\'una, nei due aspetti', () => {
        chiGuarda.amministratore = true;
        for (const aspetto of ['scheda', 'classico'] as const) {
            w = monta([versione(7), versione(5)], aspetto);
            expect(w.findAll('[data-azione="elimina-versione"]')).toHaveLength(2);
            expect(w.find('[data-azione="elimina-tutte-versioni"]').exists()).toBe(true);
            w.unmount();

            w = monta([versione(7)], aspetto);
            expect(w.findAll('[data-azione="elimina-versione"]')).toHaveLength(1);
            expect(w.find('[data-azione="elimina-tutte-versioni"]').exists()).toBe(false);
            w.unmount();
            w = null;
        }
    });

    test('una: la conferma dice quale file sparisce, poi la richiesta va alla versione e ricarica solo versioni e flash; l\'esito si legge qui', async () => {
        chiGuarda.amministratore = true;
        w = monta([versione(7), versione(5, { sostituita_il: '06/11/2026 17:40', grandezza: 2048 })]);
        await w.findAll('[data-azione="elimina-versione"]')[1].trigger('click');
        await nextTick();
        expect(w.get('[data-conferma] [data-titolo]').text()).toBe('Eliminare questa versione di prima?');
        expect(w.get('[data-conferma] [data-testo]').text()).toBe(
            'Il file sostituito il 06/11/2026 17:40 (2 KB) sparisce dal disco e non si potrà più scaricare. Il file attuale resta. Non si può annullare.',
        );

        await w.get('[data-continua]').trigger('click');
        const [indirizzo, opzioni] = vi.mocked(router.delete).mock.calls.at(-1)! as [string, Record<string, unknown>];
        expect(indirizzo).toBe('/admin.documenti.versioni.destroy?documento=3&versione=5');
        expect(opzioni.only).toEqual(['versioni', 'flash']);
        expect(opzioni.preserveState).toBe(true);

        (opzioni.onSuccess as (p: unknown) => void)({ props: { flash: { message: { type: 'success', message: 'Versione di prima eliminata: il suo file è tolto dal disco.' } } } });
        await nextTick();
        expect(w.get('[data-esito-versioni]').text()).toBe('Versione di prima eliminata: il suo file è tolto dal disco.');
    });

    test('tutte: la conferma dice quanti file e quanto spazio, e la richiesta va al documento', async () => {
        chiGuarda.amministratore = true;
        w = monta([versione(7), versione(5, { grandezza: 2048 })]);
        await w.get('[data-azione="elimina-tutte-versioni"]').trigger('click');
        await nextTick();
        expect(w.get('[data-conferma] [data-titolo]').text()).toBe('Eliminare tutte le versioni di prima?');
        expect(w.get('[data-conferma] [data-testo]').text()).toContain('I 2 file sostituiti (1,2 MB) spariscono dal disco');

        await w.get('[data-continua]').trigger('click');
        expect(vi.mocked(router.delete).mock.calls.at(-1)![0]).toBe('/admin.documenti.versioni.destroy-tutte?documento=3');
    });
});
