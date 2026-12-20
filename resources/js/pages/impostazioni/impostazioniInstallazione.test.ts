// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Questa installazione», l'ultimo avvio (Coda 625): c'è solo quando il server lo manda (nel contenitore), dice com'è andato con data, ora e
 * durata, e con un avvio non riuscito dice il passo. Nella grafica nuova (decisione 1048) è una card: la parola nel suo colore, accanto quando; il
 * rimando al registro del contenitore è nella guida, che c'è sempre.
 */
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ props: { locale: 'it' } }),
}));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, sostituzioni?: Record<string, string>) => (sostituzioni ? `${chiave} ${JSON.stringify(sostituzioni)}` : chiave),
}));
(globalThis as Record<string, unknown>).route = (n: string) => `/${n}`;

const Pagina = (await import('./impostazioniInstallazione.vue')).default;

function monta(ultimo_avvio: Record<string, unknown> | null) {
    return mount(Pagina, {
        props: {
            versione: '1.12.0', condomini: 1, condomini_dimostrativi: 0, limite_condomini: 0, spazio_usato_byte: null, limite_spazio_byte: null,
            funzioni: {}, documenti_stato: 'su_volume', gestione_piano_url: null, ultimo_avvio,
        } as never,
        global: {
            stubs: {
                AppLayout: { template: '<div><slot /></div>' },
                InstallazioneGuide: { props: ['open'], template: '<div data-testid="guida" :data-open="String(open)" />' },
            },
        },
    });
}

const card = (w: ReturnType<typeof monta>) => w.find('[data-testid="ultimo-avvio"]');
const testo = (w: ReturnType<typeof monta>) => card(w).findAll('p').map((p) => p.text().replace(/\s+/g, ' ').trim()).join(' ');

describe('l\'ultimo avvio', () => {
    test('fuori dal contenitore la card non c\'è; la guida sì, come in ogni pagina', async () => {
        const w = monta(null);
        expect(card(w).exists()).toBe(false);
        await w.find('[data-azione="guida"]').trigger('click');
        expect(w.find('[data-testid="guida"]').attributes('data-open')).toBe('true');
        w.unmount();
    });

    test('riuscito: in verde, con data, ora e durata', () => {
        const w = monta({ esito: 'riuscito', passo: 'Processi', data: '30/11', ora: '03:12', secondi: 48 });
        expect(testo(w)).toBe('L\'ultimo avvio Riuscito 30/11, 03:12, in 48 secondi');
        expect(card(w).find('[data-valore]').classes()).toContain('text-emerald-700');
        expect(testo(w)).not.toContain('Processi');
        w.unmount();
    });

    test.each([
        ['fallito', 'Non riuscito', 'text-rose-700'],
        ['interrotto', 'Non concluso', 'text-amber-700'],
    ])('%s: la parola nel suo colore, con il passo', (esito, parola, colore) => {
        const w = monta({ esito, passo: 'Aggiornamento del database', data: '30/11', ora: '03:12', secondi: null });
        expect(testo(w)).toBe(`L'ultimo avvio ${parola} 30/11, 03:12, al passo «Aggiornamento del database»`);
        expect(card(w).find('[data-valore]').classes()).toContain(colore);
        w.unmount();
    });
});
