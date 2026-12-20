// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le frasi dell'avviso del pianificatore: il rimedio secondo l'installazione, e chi non gestisce le impostazioni che legge «Avvisa
 * l'amministratore dello studio». Il server: `tests/Feature/Dashboard/AvvisoDelPianificatoreTest.php`.
 */
import { describe, expect, test } from 'vitest';
import { conCheCosaGira, daQuando, daQuanto, quantoFa, testiDellAvviso, tonoDellAvviso, type AvvisoPianificatore } from './avvisoDelPianificatore';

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
        // Decisione 1207: sul proprio computer basta accenderlo, senza cron.
        expect(t.testo).toBe(
            "Le scadenze e i promemoria F24 non arrivano in «Da fare» e le email restano in coda. Se KondoManager è sul tuo computer, basta accendere il pianificatore interno: non serve nessun cron.",
        );
        expect(t.pulsante).toBe('Accendi il pianificatore interno');
    });

    test('mai girato: il titolo senza durata', () => {
        expect(testiDellAvviso(avviso({}), adesso).titolo).toBe('Il pianificatore non gira');
    });

    test('con cron-job.org: «Apri Automazione cloud»', () => {
        expect(testiDellAvviso(avviso({ rimedio: 'automazione_cloud' }), adesso).pulsante).toBe('Apri Automazione cloud');
    });

    test('cPanel con la riga sola: i lavori in attesa, che cosa manca e «Mostra la riga da aggiungere» (decisione 1207)', () => {
        const t = testiDellAvviso(avviso({ tipo: 'arretrato', lavori_in_attesa: 12, rimedio: 'seconda_riga', dal: new Date(2026, 11, 1, 18, 40).toISOString() }), adesso);
        expect(t.titolo).toBe('12 lavori in attesa da ieri, 18:40');
        expect(t.testo).toBe(
            'Il cron del server fa partire i lavori a orario, ma non la coda: le email e gli aggiornamenti dello scadenziario restano fermi. Sul server manca la seconda riga.',
        );
        expect(t.pulsante).toBe('Mostra la riga da aggiungere');
    });

    test('con il pianificatore interno e lavori in attesa: «Non devi fare niente», nessun pulsante, la stessa frase per chi non gestisce le impostazioni', () => {
        for (const puo_cambiare of [true, false]) {
            const t = testiDellAvviso(avviso({ tipo: 'arretrato', lavori_in_attesa: 3, rimedio: 'alle_richieste', link: null, puo_cambiare }), adesso);
            expect(t.testo).toBe('Non devi fare niente: con il pianificatore interno i lavori in coda partono alla prossima pagina che apri.');
            expect(t.pulsante).toBeNull();
        }
    });

    test('il tono del riquadro: rosso fermo, grigio con il pianificatore interno, ambra negli altri casi', () => {
        expect(tonoDellAvviso(avviso({}))).toBe('rosso');
        expect(tonoDellAvviso(avviso({ tipo: 'arretrato', rimedio: 'alle_richieste' }))).toBe('neutro');
        expect(tonoDellAvviso(avviso({ tipo: 'arretrato', rimedio: 'seconda_riga' }))).toBe('ambra');
        expect(tonoDellAvviso(avviso({ tipo: 'arretrato', rimedio: 'automazione_cloud' }))).toBe('ambra');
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
