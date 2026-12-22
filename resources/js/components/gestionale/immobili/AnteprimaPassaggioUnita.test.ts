// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/** Coda 1248 — con una pertinenza spuntata «Rate già emesse» dice di quale unità è ogni riga; con una sola unità no. */

import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';

import AnteprimaPassaggio from './AnteprimaPassaggio.vue';

const riga = (rata: number, unita: string | null, importo: string) => ({
    unita, rata, scadenza: `2026-0${rata}-05`, importo: 24399, importo_formattato: importo, intestatario: 'Bice Viola', piano: 'Rate 2026', natura: 'ordinaria',
});

function monta(emesse: ReturnType<typeof riga>[]) {
    return mount(AnteprimaPassaggio, {
        props: {
            dati: {
                nudi: null, riferimento: { uscente_fino_al: null, entrante_dal: '', frase: '' }, anagrafica: { frasi: [], pertinenze: [] },
                rate: { stato: 'nessuno', emesse, piani_distinti: 1, totale_emesso: 28858, totale_emesso_formattato: '€ 288,58', altre: { quote: 0, intestatari: [] }, morosita: null,
                    conguaglio: null, piano_da_ricalcolare: null, frasi: [], frasi_del_conguaglio: [], scelta_del_conguaglio: false, fermata_coinquilino: [] },
                obbligati: { frasi: [], copia_autentica_mancante: false }, invarianti: { frasi: [] }, cancello: { richiesto: false, motivi: [], informazioni: [], avvisi: [] },
                ordinaria: { applicabile: false, scelta: null, usufruttuario: null, nudo: null, voci: [], frasi: [], frasi_bloccate: [], frasi_altri_usufrutti: [], impronta: null, ereditata: null },
            } as never,
            inCorso: false, errore: false, bloccato: false, mancante: [], tipo: 'vendita', rinuncia: false, notaRinuncia: '', sceltaConguaglio: null,
        } as never,
    });
}
const celle = (w: ReturnType<typeof monta>) => w.findAll('tbody tr').map((r) => r.find('td').text().replace(/\s+/g, ' '));

describe('AnteprimaPassaggio — le rate emesse con una pertinenza (Coda 1248)', () => {
    test('due «Rata 1», ciascuna con la sua unità', () => {
        expect(celle(monta([riga(1, 'Interno 1', '€ 243,99'), riga(1, 'Box B', '€ 44,59')]))).toEqual(['Rata 1 Interno 1', 'Rata 1 Box B']);
    });

    test('con una sola unità la riga dice solo la rata', () => {
        expect(celle(monta([riga(1, null, '€ 243,99'), riga(2, null, '€ 243,99')]))).toEqual(['Rata 1', 'Rata 2']);
    });
});
