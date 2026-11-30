// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le frasi dell'avviso del pianificatore: il rimedio secondo l'installazione, e chi non gestisce le impostazioni che legge «Avvisa
 * l'amministratore dello studio». Il server: `tests/Feature/Dashboard/AvvisoDelPianificatoreTest.php`.
 */
import { describe, expect, test } from 'vitest';
import { conCheCosaGira, daQuando, daQuanto, quantoFa, testiDellAvviso, type AvvisoPianificatore } from './avvisoDelPianificatore';

const adesso = new Date(2026, 11, 2, 9, 30);
const avviso = (a: Partial<AvvisoPianificatore>): AvvisoPianificatore => ({
    tipo: 'fermo', dal: null, lavori_in_attesa: 0, rimedio: 'accendi_interno', puo_cambiare: true, link: '/impostazioni/generali', comando: null, ...a,
});

describe('quanto e da quando', () => {
    test('minuti, ore, giorni, al singolare e al plurale', () => {
        expect(daQuanto(new Date(2026, 11, 2, 9, 29), adesso)).toBe('1 minuto');
        expect(daQuanto(new Date(2026, 11, 2, 9, 5), adesso)).toBe('25 minuti');
        expect(daQuanto(new Date(2026, 11, 2, 8, 0), adesso)).toBe('1 ora');
        expect(daQuanto(new Date(2026, 11, 1, 9, 0), adesso)).toBe('1 giorno');
        expect(daQuanto(new Date(2026, 10, 29, 9, 0), adesso)).toBe('3 giorni');
    });

    test('oggi, ieri, poi la data', () => {
        expect(daQuando(new Date(2026, 11, 2, 9, 10), adesso)).toBe('da oggi, 09:10');
        expect(daQuando(new Date(2026, 11, 1, 18, 40), adesso)).toBe('da ieri, 18:40');
        expect(daQuando(new Date(2026, 10, 30, 18, 40), adesso)).toBe('dal 30/11, 18:40');
    });

    test('quanto fa, per «Automazione cloud»', () => {
        expect(quantoFa(new Date(2026, 11, 2, 9, 29, 20), adesso)).toBe('40 secondi fa');
        expect(quantoFa(new Date(2026, 11, 2, 9, 27), adesso)).toBe('3 minuti fa');
    });
});

describe("l'avviso", () => {
    test('fermo da tre giorni, sul proprio computer: «Accendi il pianificatore interno»', () => {
        const t = testiDellAvviso(avviso({ dal: new Date(2026, 10, 29, 9, 0).toISOString() }), adesso);
        expect(t.titolo).toBe('Il pianificatore non gira da 3 giorni');
        expect(t.testo).toContain("non arrivano nell'Action inbox");
        expect(t.pulsante).toBe('Accendi il pianificatore interno');
    });

    test('mai girato: il titolo senza durata', () => {
        expect(testiDellAvviso(avviso({}), adesso).titolo).toBe('Il pianificatore non gira');
    });

    test('con cron-job.org: «Apri Automazione cloud»', () => {
        expect(testiDellAvviso(avviso({ rimedio: 'automazione_cloud' }), adesso).pulsante).toBe('Apri Automazione cloud');
    });

    test('cPanel con la riga sola: i lavori in attesa e «Aggiungi la seconda riga»', () => {
        const t = testiDellAvviso(avviso({ tipo: 'arretrato', lavori_in_attesa: 12, rimedio: 'seconda_riga', dal: new Date(2026, 11, 1, 18, 40).toISOString() }), adesso);
        expect(t.titolo).toBe('12 lavori in attesa da ieri, 18:40');
        expect(t.testo).toBe("Lo scadenziario e l'F24 non si aggiornano: sul server manca la riga che li fa partire.");
        expect(t.pulsante).toBe('Aggiungi la seconda riga');
    });

    test('con il pianificatore interno e lavori in attesa: partono alle prossime pagine, nessun pulsante (non cron-job.org)', () => {
        const t = testiDellAvviso(avviso({ tipo: 'arretrato', lavori_in_attesa: 3, rimedio: 'alle_richieste', link: null }), adesso);
        expect(t.testo).toBe("Lo scadenziario e l'F24 si aggiornano con un po' di ritardo: i lavori in attesa partono alle prossime pagine che apri.");
        expect(t.pulsante).toBeNull();
    });

    test('dove lo gestisce chi ospita: una frase, nessun pulsante', () => {
        const t = testiDellAvviso(avviso({ rimedio: 'chi_gestisce', link: null }), adesso);
        expect(t.testo).toContain("Avvisa chi gestisce l'installazione.");
        expect(t.pulsante).toBeNull();
    });

    test('nel contenitore: riavvia il contenitore, nessun pulsante', () => {
        const t = testiDellAvviso(avviso({ rimedio: 'contenitore', link: null }), adesso);
        expect(t.testo).toContain('riavvia il contenitore');
        expect(t.pulsante).toBeNull();
    });

    test("chi non gestisce le impostazioni: «Avvisa l'amministratore dello studio», senza pulsante, in tutti i casi", () => {
        for (const rimedio of ['accendi_interno', 'automazione_cloud', 'seconda_riga', 'chi_gestisce', 'contenitore'] as const) {
            for (const tipo of ['fermo', 'arretrato'] as const) {
                const t = testiDellAvviso(avviso({ rimedio, tipo, puo_cambiare: false, link: null, lavori_in_attesa: 1 }), adesso);
                expect(t.testo).toContain("Avvisa l'amministratore dello studio.");
                expect(t.pulsante).toBeNull();
            }
        }
    });
});

test('chi lo fa girare: le tre sorgenti e nessuno', () => {
    expect(conCheCosaGira('richiesta')).toBe('con il pianificatore interno');
    expect(conCheCosaGira('system')).toBe('con il cron del server');
    expect(conCheCosaGira('webhook')).toBe('con cron-job.org');
    expect(conCheCosaGira(null)).toBeNull();
});
