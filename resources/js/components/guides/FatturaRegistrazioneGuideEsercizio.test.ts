// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La guida della registrazione dice l'esercizio della fattura (decisione 1097) e lo spostamento nella modifica (1.13.0-beta.2): la riga
 * sotto la data, il pulsante «Mettila nell'…», la fattura del 20/10/2026 riportata nel 2025/2026, e che con un pagamento o in un piano rate non si sposta.
 * La pagina di modifica apre la stessa guida.
 *
 * Che cosa non copre: le scritture prima e dopo lo spostamento, che prova il server (`tests/Feature/Gestionale/Beta2_113FatturaCambiaEsercizioTest.php`).
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';

const leggi = (percorso: string) => readFileSync(resolve(process.cwd(), percorso), 'utf8').replace(/\s+/g, ' ');
const guida = leggi('resources/js/components/guides/FatturaRegistrazioneGuide.vue');
const modifica = leggi('resources/js/pages/gestionale/movimenti/fatture/FatturaRegisterEdit.vue');
const servizio = leggi('app/Services/Gestionale/FatturaPassivaService.php');

describe('la guida della registrazione: l\'esercizio della fattura', () => {
    test('una riga sua, con la proposta dalla data e il pulsante', () => {
        expect(guida).toContain('<strong>L\'esercizio della fattura</strong>');
        expect(guida).toContain('il programma propone l\'esercizio della data; «Mettila nell\'…» la porta nell\'altro;');
    });

    test('la modifica sposta la fattura, con il caso del 20/10/2026', () => {
        expect(guida).toContain('anche nella <strong>modifica</strong>: la fattura del 20/10/2026 messa per errore nel 2026/2027 si riporta nel 2025/2026');
        expect(guida).toContain('le sue scritture passano lì, alla sua data');
    });

    test('quando non si sposta, e che cosa fare prima: le stesse due strade che dice il server', () => {
        expect(guida).toContain('con un pagamento registrato o dentro un piano rate non si sposta');
        expect(guida).toContain('(stornare il pagamento, toglierla dal piano)');
        expect(servizio).toContain('La fattura ha già pagamenti: stornali, poi spostala.');
        expect(servizio).toContain('è nel piano rate «{$piano}»: toglila dal piano, poi spostala.');
    });

    test('la pagina di modifica apre la stessa guida', () => {
        expect(modifica).toContain('<PulsanteGuida testo="Guida completa" @click="showGuideCompleta = true" />');
        expect(modifica).toContain('<FatturaRegistrazioneGuide v-model:open="showGuideCompleta" />');
    });
});
