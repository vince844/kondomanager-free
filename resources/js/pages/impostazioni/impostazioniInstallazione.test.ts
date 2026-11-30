// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Questa installazione», la riga dell'ultimo avvio (Coda 625): c'è solo quando il server la manda (nel contenitore), dice com'è
 * andato con data, ora e durata, e con un avvio non riuscito rimanda al registro. Con la riga compare la «Guida».
 */
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    usePage: () => ({ props: { locale: 'it' } }),
}));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, sostituzioni?: Record<string, string>) => (sostituzioni ? `${chiave} ${JSON.stringify(sostituzioni)}` : chiave),
}));
(globalThis as Record<string, unknown>).route = (n: string) => `/${n}`;

const Pagina = (await import('./impostazioniInstallazione.vue')).default;

const Intestazione = {
    props: { hasTextGuide: Boolean, textGuideTitle: String },
    emits: ['open-text-guide'],
    template: '<div><button v-if="hasTextGuide" data-testid="apri-guida" @click="$emit(\'open-text-guide\')">{{ textGuideTitle }}</button></div>',
};

function monta(ultimo_avvio: Record<string, unknown> | null) {
    return mount(Pagina, {
        props: {
            versione: '1.12.0', condomini: 1, condomini_dimostrativi: 0, limite_condomini: 0, spazio_usato_byte: null, limite_spazio_byte: null,
            funzioni: {}, documenti_stato: 'su_volume', gestione_piano_url: null, ultimo_avvio,
        } as never,
        global: {
            stubs: {
                AppLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: Intestazione,
                InstallazioneGuide: { props: ['open'], template: '<div data-testid="guida" :data-open="String(open)" />' },
            },
        },
    });
}

const riga = (w: ReturnType<typeof monta>) => w.find('[data-testid="ultimo-avvio"]');
const testo = (w: ReturnType<typeof monta>) => riga(w).text().replace(/\s+/g, ' ');

describe('l\'ultimo avvio', () => {
    test('fuori dal contenitore la riga non c\'è, e nemmeno la guida', () => {
        const w = monta(null);
        expect(riga(w).exists()).toBe(false);
        expect(w.find('[data-testid="apri-guida"]').exists()).toBe(false);
        w.unmount();
    });

    test('riuscito: data, ora e durata, senza il rimando al registro', async () => {
        const w = monta({ esito: 'riuscito', passo: 'Processi', data: '30/11', ora: '03:12', secondi: 48 });
        expect(testo(w)).toContain('impostazioni.installazione.ultimo_avvio_riuscito {"data":"30/11","ora":"03:12","secondi":"48"}');
        expect(testo(w)).not.toContain('ultimo_avvio_dettaglio');
        await w.find('[data-testid="apri-guida"]').trigger('click');
        expect(w.find('[data-testid="guida"]').attributes('data-open')).toBe('true');
        w.unmount();
    });

    test.each([
        ['fallito', 'ultimo_avvio_fallito'],
        ['interrotto', 'ultimo_avvio_interrotto'],
    ])('%s: il passo e il rimando al registro del contenitore', (esito, chiave) => {
        const w = monta({ esito, passo: 'Aggiornamento del database', data: '30/11', ora: '03:12', secondi: null });
        expect(testo(w)).toContain(`impostazioni.installazione.${chiave} {"passo":"Aggiornamento del database","data":"30/11","ora":"03:12"}`);
        expect(testo(w)).toContain('impostazioni.installazione.ultimo_avvio_dettaglio');
        w.unmount();
    });
});
