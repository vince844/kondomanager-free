// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * I saldi che non sono entrati perché la posizione aveva già una cifra diversa non sono «già in archivio» (1.13.0-beta.3, Coda 1040).
 *
 * Il secondo straordinario importato da Danea finiva nella gestione del primo: i suoi saldi trovavano ogni posto occupato, e la riga «Saldi di
 * apertura» dell'esito diceva che era tutto a posto (zero creati, cinque saltati). Ora il livello porta l'avviso con le due cifre, e la riga dice
 * «cifre diverse, da controllare», come il rapporto in PDF. Nella grafica nuova la riga senza l'avviso dice «già in archivio» (prima «era già a
 * posto»). Le props sono come le manda `ImportController::esito()`, con i conti di `SaltatiDelLotto`; i nomi sono inventati.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { controllo, esito, rigaEsito, rotta, STUBS } from './datiDiProva';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ url: '/importa-dati/u-1/esito', props: { flash: {} } }),
    useForm: () => ({ processing: false, delete: vi.fn() }),
    router: { post: vi.fn(), put: vi.fn(), delete: vi.fn(), replace: vi.fn() },
}));
(globalThis as Record<string, unknown>).route = rotta;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Esito = (await import('./ImportEsito.vue')).default;

let pagina: VueWrapper | null = null;
afterEach(() => {
    pagina?.unmount();
    pagina = null;
});

const MESSAGGIO = '5 posizioni hanno già un saldo con una cifra diversa nella gestione «Facciata» dell\'esercizio 2025, e il saldo del file non è entrato.';
const avviso = (codice: string) => ({ codice, messaggio: MESSAGGIO, rimedio: null, riga: null });

/** La riga dei saldi, letta come si legge: il conto e il badge. */
function saldi(livello: Record<string, unknown>, saltati: Record<string, number>, codice: string | null) {
    pagina = mount(Esito, {
        props: esito(
            [rigaEsito('condominio', 'Condominio', { creati: 0, uniti: 1 }), rigaEsito('saldi', 'Saldi di apertura', { creati: 0, saltati: 5, gia_a_posto: true, ...livello })],
            { saltati: { saldi: { gia: 0, ripetuti: 0, fuori: 0, ...saltati } }, controlli: codice ? [controllo(codice, [MESSAGGIO], { livello: 'saldi' })] : [] },
        ) as never,
        global: { stubs: STUBS, mocks: { route: rotta } },
    });

    return pagina.find('[data-riga="saldi"]').text().replace(/\s+/g, ' ').trim();
}

describe('la riga dei saldi con le cifre diverse', () => {
    test('nell\'anno importato non dice «già in archivio»', () => {
        const riga = saldi({ avvisi: [avviso('saldi.posto_gia_occupato')] }, { fuori: 5 }, 'saldi.posto_gia_occupato');

        expect(riga).toContain('cifre diverse, da controllare');
        expect(riga).not.toContain('già in archivio');
        expect(riga).not.toContain('c\'erano già');
    });

    test('nemmeno nell\'esercizio in corso', () => {
        const riga = saldi({ avvisi: [avviso('saldi.posto_occupato_nell_in_corso')] }, { fuori: 5 }, 'saldi.posto_occupato_nell_in_corso');

        expect(riga).toContain('cifre diverse, da controllare');
        expect(riga).not.toContain('già in archivio');
    });

    test('con le stesse cifre è «già in archivio» davvero, e non «cifre diverse»', () => {
        const riga = saldi({}, { gia: 5 }, null);

        expect(riga).toContain('5 c\'erano già');
        expect(riga).toContain('già in archivio');
        expect(riga).not.toContain('cifre diverse');
    });

    test('con alcuni saldi entrati e altri no non dice «completo»', () => {
        const riga = saldi({ creati: 3, saltati: 2, gia_a_posto: false, avvisi: [avviso('saldi.posto_gia_occupato')] }, { fuori: 2 }, 'saldi.posto_gia_occupato');

        expect(riga).toContain('cifre diverse, da controllare');
        expect(riga).toContain('3 entrati, 2 non entrati');
        expect(riga).not.toContain('completo');
    });
});
