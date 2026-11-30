// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il riquadro «Chi paga l'ordinaria dal giorno dell'atto» mostra solo la prima frase del server, la conclusione: le altre dicono ciò che l'elenco delle voci
 * mostra già. Qui l'elenco mostra tutto: il nome di ogni voce, «Entrata», l'art. 984 c.c., le unità di «Vale per tutta la tabella» e «Resta sul
 * «Proprietario»» della voce senza spunta.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, shallowMount } from '@vue/test-utils';
import { nextTick } from 'vue';
import axios from 'axios';
import VueDatePicker from '@vuepic/vue-datepicker';
import vSelect from 'vue-select';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    usePage: () => ({ props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
vi.mock('axios', () => ({ default: { post: vi.fn() } }));

(globalThis as unknown as { route: unknown }).route = (name: string) => `/${name}`;

const PassaggioNew = (await import('./PassaggioNew.vue')).default;
const post = vi.mocked(axios.post);

beforeEach(() => { vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] }); post.mockReset(); });
afterEach(() => { vi.useRealTimers(); });

const voce = (id: number, conto: string, tipo: 'spesa' | 'entrata', altre: unknown[] = []) => ({
    id, conto_id: id, conto, tabella: 'Proprietà', gestione: 'Ordinaria 2026', percentuale: 100, bloccata: false, bloccata_da: null, piani_bloccanti: [], altre_unita: altre, spostata: true, tipo,
});

describe('PassaggioNew — l\'elenco delle voci dice quello che le altre frasi del server ripetono', () => {
    test('nomi, entrata, art. 984, le altre unità e la voce tenuta', async () => {
        const conclusione = 'Dal 1 maggio 2026 le spese ordinarie sono di Elsa, usufruttuario.';
        post.mockImplementation(() => Promise.resolve({ data: {
            nudi: null, riferimento: { uscente_fino_al: null, entrante_dal: '', frase: '' }, anagrafica: { frasi: [], pertinenze: [] },
            rate: { stato: 'senza_rate', emesse: [], piani_distinti: 0, totale_emesso: 0, totale_emesso_formattato: '€ 0,00', altre: { quote: 0, intestatari: [] }, morosita: null,
                conguaglio: null, piano_da_ricalcolare: null, frasi: [], frasi_del_conguaglio: [], scelta_del_conguaglio: false, fermata_coinquilino: [] },
            obbligati: { frasi: [], copia_autentica_mancante: false }, invarianti: { frasi: [] }, cancello: { richiesto: false, motivi: [], informazioni: [], avvisi: [] },
            ordinaria: { applicabile: true, scelta: 'usufruttuario', usufruttuario: 'Elsa', nudo: 'Ugo', impronta: 'abc', ereditata: null, frasi_bloccate: [], frasi_altri_usufrutti: [],
                voci: [voce(1, 'Affitto antenna', 'entrata'), voce(2, 'Pulizie scale', 'spesa', [{ immobile_id: 9, immobile: 'Interno 2', usufruttuari: 'Nina', nudi: 'Oreste' }]), voce(3, 'Rifacimento intonaco', 'spesa')],
                frasi: [conclusione, 'seconda frase del server', 'terza frase del server'] },
        } }));
        const w = shallowMount(PassaggioNew, {
            props: { condominio: { id: 1, nome: 'Condominio Demo' } as never, immobile: { id: 7, nome: 'Interno A' } as never, tipo: 'usufrutto' as never, rigaPreselezionata: 10,
                titolari: [{ id: 10, anagrafica: { id: 1, nome: 'Ugo', codice_fiscale: null }, tipologia: 'proprietario', quota: 100, data_inizio: '2019-01-01', data_fine: null }] as never,
                anagrafiche: [{ id: 4, nome: 'Elsa', codice_fiscale: null, indirizzo: 'Via Roma 1' }] as never, pertinenze: [], rateEmesseCount: 0 },
            global: { renderStubDefaultSlot: true, mocks: { route: (name: string) => `/${name}` } },
        });
        w.findAllComponents(vSelect).find((s) => s.attributes('id') === 'anagrafica_entrante_id')!.vm.$emit('update:modelValue', 4);
        w.findAllComponents(VueDatePicker)[0].vm.$emit('update:modelValue', '2026-05-01');
        await nextTick();
        for (let i = 0; i < 2; i++) { await vi.advanceTimersByTimeAsync(350); await flushPromises(); }
        const intonaco = w.findAll('label').find((l) => l.find('input[type="checkbox"]').exists() && l.text().includes('Rifacimento intonaco'))!;
        await intonaco.find('input[type="checkbox"]').setValue(false);

        const testo = w.text().replace(/\s+/g, ' ');
        for (const pezzo of ['Affitto antenna', 'Pulizie scale', 'Rifacimento intonaco', 'Entrata', 'art. 984', 'Vale per tutta la tabella', 'Interno 2', 'Resta sul «Proprietario»', conclusione]) {
            expect(testo).toContain(pezzo);
        }
        expect(testo).not.toContain('seconda frase del server');
    });
});
