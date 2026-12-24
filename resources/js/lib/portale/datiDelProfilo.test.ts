// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I dati di prova del profilo (compito 7): `profilo.casi.json` e le funzioni di `casiDiProva.ts` che compongono le props
 * delle tre schede, della pagina di benvenuto e della finestra già scritta di «Chiedi una correzione». È una prova del core,
 * verde prima del codice del compito: tiene i dati coerenti e controlla che ci siano tutti i casi che le pagine devono
 * mostrare.
 */

import { describe, expect, test } from 'vitest';
import dati from './profilo.casi.json';
import {
    NOMI_DEI_CASI,
    VOCI_DELL_ESSENZIALE,
    accessoDelCaso,
    avvisiDelCaso,
    benvenutoDiProva,
    elencoDelleSegnalazioni,
    giaScrittaDelCaso,
    profiloDelCaso,
    sceltaDelleVoci,
} from './casiDiProva';

const VOCI = [
    'comunicazione_nuova', 'comunicazione_da_confermare', 'commento_comunicazione', 'studio_risponde', 'a_che_punto',
    'commento_vicino', 'assemblea_nel_portale', 'delega', 'verbale', 'bonifico',
];

describe('i dati', () => {
    test('ogni caso del portale ha il suo profilo', () => {
        expect(Object.keys(dati.casi).sort()).toEqual([...NOMI_DEI_CASI].sort());
    });

    test('le voci degli avvisi: dieci, in quattro gruppi, nell\'ordine della bozza; l\'essenziale è quello della decisione 700 (4)', () => {
        expect(Object.keys(dati.voci)).toEqual(['bacheca', 'segnalazioni', 'assemblee', 'rate']);
        expect(Object.values(dati.voci).flat()).toEqual(VOCI);
        expect([...VOCI_DELL_ESSENZIALE].sort()).toEqual(['bonifico', 'comunicazione_da_confermare', 'delega', 'studio_risponde']);
    });

    test('le unità: id diversi, la quota in percento è i millesimi sul totale di 1.000, nulli insieme', () => {
        const unita = Object.values(dati.unita).flat();
        expect(new Set(unita.map((u) => u.id)).size).toBe(unita.length);
        for (const u of unita) {
            expect(u.quota === null).toBe(u.millesimi === null);
            if (u.millesimi !== null) {
                expect(u.quota).toBeCloseTo(u.millesimi / 10, 6);
            }
        }
    });

    test('la segnalazione già scritta nomina gli indirizzi di adesso, va solo allo studio, «Dove» è «Altro»', () => {
        for (const nome of NOMI_DEI_CASI) {
            const caso = dati.casi[nome as keyof typeof dati.casi];
            const gia = giaScrittaDelCaso(nome);
            expect(gia).toMatchObject({ titolo: 'Correzione dei miei indirizzi', dove: 'altro', pubblica: false });
            for (const indirizzo of [caso.raggiunge.convocazioni.indirizzo, caso.raggiunge.rate]) {
                if (indirizzo !== null) {
                    expect(gia.descrizione).toContain(indirizzo);
                }
            }
        }
    });
});

describe('i casi che le pagine devono mostrare', () => {
    test('il caso della bozza: Via Roma 12, la PEC, le due unità, i due passaggi spenti, l\'ultimo accesso di oggi, 7 avvisi su 10', () => {
        const p = profiloDelCaso('con_assemblea');
        expect(p.persona.palazzi).toEqual([{ qualifica: 'Proprietario', palazzo: 'Condominio Via Roma 12' }]);
        expect(p.raggiunge).toEqual({
            convocazioni: { mezzo: 'pec', indirizzo: 'mario.rossi@pec.it' },
            rate: 'mario.rossi@email.it',
            portale: 'mario.rossi@email.it',
            correzione_href: '/user/segnalazioni/create?condominio=6&correzione=1',
        });
        expect(p.casa.map((c) => c.unita.map((u) => [u.nome, u.millesimi]))).toEqual([[['Scala B, interno 4', 38.5], ['Box 2', 4.2]]]);
        expect(p.sicurezza).toEqual({ due_passaggi: false, ultimo_accesso: '2026-11-22 18:12', due_passaggi_href: '/user/profilo/accesso?attiva=1' });
        const a = avvisiDelCaso('con_assemblea').avvisi;
        expect(a.scelta).toBe('su_misura');
        expect(a.gruppi.flatMap((g) => g.voci).filter((v) => v.acceso)).toHaveLength(7);
    });

    test('ci sono tutti i mezzi, l\'email delle rate che manca, l\'ultimo accesso che manca e quello di un altro anno', () => {
        const casi = NOMI_DEI_CASI.map((n) => profiloDelCaso(n));
        expect(new Set(casi.map((p) => p.raggiunge.convocazioni.mezzo))).toEqual(new Set(['pec', 'raccomandata', 'a_mano', 'fax']));
        expect(casi.some((p) => p.raggiunge.convocazioni.mezzo === 'raccomandata' && p.raggiunge.convocazioni.indirizzo !== null)).toBe(true);
        expect(casi.some((p) => p.raggiunge.convocazioni.mezzo === 'raccomandata' && p.raggiunge.convocazioni.indirizzo === null)).toBe(true);
        expect(casi.some((p) => p.raggiunge.rate === null)).toBe(true);
        expect(casi.some((p) => p.sicurezza.ultimo_accesso === null)).toBe(true);
        expect(casi.some((p) => p.sicurezza.ultimo_accesso?.startsWith('2025-'))).toBe(true);
        expect(casi.some((p) => p.sicurezza.due_passaggi)).toBe(true);
    });

    test('più palazzi: una voce di «La tua casa» per palazzo, ognuna con le sue cifre e la sua posizione', () => {
        const p = profiloDelCaso('due_palazzi');
        expect(p.casa.map((c) => c.palazzo.id)).toEqual([1, 2]);
        expect(p.casa.map((c) => c.posizione_href)).toEqual(['/user/posizione?condominio=1', '/user/posizione?condominio=2']);
        expect(p.persona.palazzi).toHaveLength(2);
        expect(profiloDelCaso('tutti').casa).toHaveLength(5);
    });

    test('un\'unità fuori dalla tabella, una senza descrizione né qualifica; un palazzo senza cifre', () => {
        const unita = NOMI_DEI_CASI.flatMap((n) => profiloDelCaso(n).casa.flatMap((c) => c.unita));
        expect(unita.some((u) => u.millesimi === null)).toBe(true);
        expect(unita.some((u) => u.descrizione === null && u.qualifica === null)).toBe(true);
        expect(profiloDelCaso('spenta').casa[0].palazzo.disponibile).toBe(false);
    });

    test('«Chiedi una correzione» porta al primo palazzo in cui si può fare una segnalazione; senza, non c\'è', () => {
        expect(profiloDelCaso('spenta').raggiunge.correzione_href).toBeNull();
        expect(profiloDelCaso('tutti').raggiunge.correzione_href).toBe('/user/segnalazioni/create?condominio=1&correzione=1');
    });

    test('le tre scelte veloci ci sono tutte; un caso senza un gruppo', () => {
        const scelte = NOMI_DEI_CASI.map((n) => avvisiDelCaso(n).avvisi.scelta);
        expect(new Set(scelte)).toEqual(new Set(['tutti', 'su_misura', 'essenziale']));
        expect(avvisiDelCaso('scaduto').avvisi.gruppi.map((g) => g.gruppo)).toEqual(['bacheca', 'segnalazioni', 'rate']);
    });

    test('la scelta la decide il server dalle voci: tutte, solo l\'essenziale, altrimenti su misura', () => {
        expect(avvisiDelCaso('con_assemblea', VOCI as never).avvisi.scelta).toBe('tutti');
        expect(avvisiDelCaso('con_assemblea', VOCI_DELL_ESSENZIALE).avvisi.scelta).toBe('essenziale');
        expect(avvisiDelCaso('con_assemblea', ['bonifico']).avvisi.scelta).toBe('su_misura');
        expect(sceltaDelleVoci([])).toBe('tutti');
    });

    test('i due passaggi (compito 8): le cinque richieste, il giorno di attivazione nei casi attivi, la password mai recente nei dati', () => {
        expect(accessoDelCaso('in_regola').due_passaggi).toEqual({
            attiva: true, attiva_dal: '2026-10-15', codici_rimasti: 8, password_recente: false,
            password_url: '/user/profilo/due-passaggi/password', prepara_url: '/user/profilo/due-passaggi/prepara',
            conferma_url: '/user/profilo/due-passaggi/conferma', codici_url: '/user/profilo/due-passaggi/codici',
            disattiva_url: '/user/profilo/due-passaggi',
        });
        for (const nome of NOMI_DEI_CASI) {
            const d = accessoDelCaso(nome).due_passaggi;
            expect(d.attiva_dal !== null).toBe(d.attiva);
        }
        expect(accessoDelCaso('con_assemblea').apri_attivazione).toBe(false);
    });

    test('«Password e accesso»: il minimo vero (10), i due passaggi del caso', () => {
        expect(accessoDelCaso('con_assemblea')).toMatchObject({ minimo: 10, password_url: '/user/profilo/password', due_passaggi: { attiva: false } });
        expect(accessoDelCaso('in_regola').due_passaggi.attiva).toBe(true);
    });

    test('la richiesta di eliminare l\'account (decisione 709): una sola in attesa, nel caso senza_conto; altrimenti nessuna', () => {
        expect(profiloDelCaso('senza_conto').eliminazione).toEqual({
            manda_url: '/user/profilo/eliminazione', chiesta_il: '2026-11-20', annulla_url: '/user/profilo/eliminazione',
        });
        expect(profiloDelCaso('con_assemblea').eliminazione).toEqual({ manda_url: '/user/profilo/eliminazione', chiesta_il: null, annulla_url: null });
        expect(NOMI_DEI_CASI.filter((n) => profiloDelCaso(n).eliminazione.chiesta_il !== null)).toEqual(['senza_conto']);
    });

    test('la pagina di benvenuto: il nome, l\'email, lo studio da scrivere, i dati vuoti', () => {
        expect(benvenutoDiProva()).toEqual({
            nome_breve: 'Mario',
            email: 'mario.rossi@email.it',
            scrivi_url: 'mailto:segreteria@studio-esempio.it',
            dati: { nome: 'Mario Rossi', indirizzo: null, codice_fiscale: null, cellulare: null, pec: null, tipologia_documento: null, numero_documento: null, scadenza_documento: null },
            // Dal collegamento ai dati veri (decisioni 986–988): l'indirizzo, la rotta di sempre, l'invito, chi è stato scollegato e l'agenda.
            salva_url: '/user/anagrafiche',
            salvati_il: null,
            invito_per: [],
            scollegato_da: [],
            agenda_href: '/user/eventi',
            conteggi: { assemblee: 0, documenti: 0 },
        });
    });

    test('l\'elenco delle segnalazioni porta la segnalazione già scritta solo con la finestra aperta', () => {
        const gia = giaScrittaDelCaso('con_assemblea');
        expect(elencoDelleSegnalazioni('con_assemblea', { apriLaNuova: true, giaScritta: gia }).gia_scritta).toEqual(gia);
        expect(elencoDelleSegnalazioni('con_assemblea', { giaScritta: gia }).gia_scritta).toBeNull();
        expect(elencoDelleSegnalazioni('con_assemblea').gia_scritta).toBeNull();
    });
});
