// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le regole di «La mia posizione» che non hanno bisogno di una pagina: le parole e i toni degli stati, le date, e i
 * dati di prova.
 *
 * `resources/js/lib/portale/posizione.ts` esporta:
 * - `tonoDelloStato(stato)`: `positivo`, `attenzione`, `critico` o `neutro`;
 * - `classiDelTono(tono)`: le classi di colore del tono, nei due temi. È l'unico punto dove i colori degli stati sono
 *   scritti: i componenti le chiedono qui;
 * - `chiaveDelloStato(stato)`, `chiaveDellaSegnalazione(segnalazione)`, `chiaveDelMotivo(motivo)`: le chiavi di
 *   `lang/it/portale.php`;
 * - `giornoInItaliano(data)`: `AAAA-MM-GG` diventa `GG/MM/AAAA`, senza passare da un orologio;
 * - `chiaveDellAzione(segnalabile)`: la parola del pulsante della rata, `portale.rate.segnala` quando il server dice che il
 *   bonifico si può segnalare e `portale.rate.dettaglio` altrimenti;
 * - `promemoriaDellaPagina(unita, id)`: fra le rate ricevute, il promemoria con quell'id, o `null`. La pagina tiene l'id
 *   del promemoria aperto e chiede qui quale mostrare: dopo un ricarico la finestra dice lo stato di adesso.
 */

import { describe, expect, test } from 'vitest';
import { NOMI_DEI_CASI, paginaDelCaso, palazzoDiProva, posizioneDiProva, promemoriaDiProva } from './casiDiProva';
import { chiaveDellAzione, chiaveDellaSegnalazione, chiaveDelloStato, chiaveDelMotivo, classiDelTono, giornoInItaliano, promemoriaDellaPagina, rateAccorpate, tonoDelloStato } from './posizione';

const STATI = ['pagata', 'parziale', 'da_pagare', 'scaduta', 'non_emessa', 'credito'] as const;
const TONI = ['positivo', 'attenzione', 'critico', 'neutro'] as const;

describe('gli stati di una rata', () => {
    test('ogni stato ha il suo tono', () => {
        expect(tonoDelloStato('pagata')).toBe('positivo');
        expect(tonoDelloStato('credito')).toBe('positivo');
        expect(tonoDelloStato('parziale')).toBe('attenzione');
        expect(tonoDelloStato('scaduta')).toBe('critico');
        // Giro di correzioni 1: «Da pagare» è ambra, come nella bozza (scena 1, Rata 4); resta grigia la rata non ancora richiesta.
        expect(tonoDelloStato('da_pagare')).toBe('attenzione');
        expect(tonoDelloStato('non_emessa')).toBe('neutro');
    });

    test('ogni stato ha la sua chiave di traduzione', () => {
        for (const stato of STATI) {
            expect(chiaveDelloStato(stato)).toBe(`portale.stati.${stato}`);
        }
    });

    test('la segnalazione di un bonifico e il motivo di un palazzo senza cifre hanno le loro chiavi', () => {
        expect(chiaveDellaSegnalazione('in_verifica')).toBe('portale.segnalazione.in_verifica');
        expect(chiaveDellaSegnalazione('rifiutata')).toBe('portale.segnalazione.rifiutata');
        expect(chiaveDelMotivo('spenta')).toBe('portale.non_disponibile.spenta');
        expect(chiaveDelMotivo('senza_piano')).toBe('portale.non_disponibile.senza_piano');
    });
});

describe('i colori di un tono stanno in un posto solo', () => {
    test('ogni tono ha classi sue, per il tema chiaro e per quello scuro', () => {
        const viste = new Set<string>();
        for (const tono of TONI) {
            const classi = classiDelTono(tono);

            expect(classi.trim()).not.toBe('');
            expect(classi).toMatch(/(^|\s)dark:/);
            expect(viste.has(classi)).toBe(false);
            viste.add(classi);
        }
    });

    test('nessun carattere a spaziatura fissa', () => {
        for (const tono of TONI) {
            expect(classiDelTono(tono)).not.toContain('font-mono');
        }
    });
});

describe('le date', () => {
    test('una data del server diventa giorno, mese e anno', () => {
        expect(giornoInItaliano('2026-11-30')).toBe('30/11/2026');
        expect(giornoInItaliano('2027-01-05')).toBe('05/01/2027');
    });

    test('senza data non c\'è niente da scrivere', () => {
        expect(giornoInItaliano(null)).toBe('');
    });

    test('il giorno non dipende dal fuso di chi guarda', () => {
        const fuso = process.env.TZ;
        process.env.TZ = 'America/Los_Angeles';
        try {
            expect(giornoInItaliano('2026-11-01')).toBe('01/11/2026');
        } finally {
            process.env.TZ = fuso;
        }
    });
});

describe('il pulsante della rata', () => {
    test('la parola la decide il server: «segnala» dove il bonifico si può segnalare, «dettaglio» altrove', () => {
        expect(chiaveDellAzione(true)).toBe('portale.rate.segnala');
        expect(chiaveDellAzione(false)).toBe('portale.rate.dettaglio');
    });
});

describe('il promemoria che la finestra mostra', () => {
    test('è quello con l\'id chiesto, così come è arrivato', () => {
        const unita = posizioneDiProva(2)!.unita;

        expect(promemoriaDellaPagina(unita, 990204)).toEqual(promemoriaDiProva(2, '4-21'));
        expect(promemoriaDellaPagina(unita, 990203)?.meta.rejection_reason).toBe(promemoriaDiProva(2, '3-21')!.meta.rejection_reason);
    });

    test('si cerca in tutte le unità', () => {
        const unita = posizioneDiProva(1)!.unita;
        unita[0].rate = unita[0].rate.filter((rata) => rata.numero !== 4);

        expect(promemoriaDellaPagina(unita, 990104)?.id).toBe(990104);
    });

    test('senza un id, con un id che non c\'è o senza rate non c\'è niente da mostrare', () => {
        const unita = posizioneDiProva(5)!.unita;

        expect(promemoriaDellaPagina(unita, null)).toBeNull();
        expect(promemoriaDellaPagina(unita, 123)).toBeNull();
        expect(promemoriaDellaPagina([], 990501)).toBeNull();
    });

    test('una rata senza promemoria non rompe la ricerca', () => {
        const unita = posizioneDiProva(5)!.unita;

        expect(unita[0].rate[1].promemoria).toBeNull();
        expect(promemoriaDellaPagina(unita, 990501)?.id).toBe(990501);
    });
});

describe('i dati di prova', () => {
    test('ci sono i nove casi: i sette di «La mia posizione» e i due della Casa', () => {
        expect(NOMI_DEI_CASI).toEqual(['in_regola', 'scaduto', 'due_palazzi', 'spenta', 'senza_piano', 'senza_conto', 'tutti', 'niente_da_fare', 'con_assemblea']);
    });

    test('ogni rata ha uno stato che le regole conoscono', () => {
        for (const nome of NOMI_DEI_CASI) {
            for (const palazzo of paginaDelCaso(nome).palazzi) {
                const posizione = paginaDelCaso(nome, palazzo.id).posizione;
                for (const unita of posizione?.unita ?? []) {
                    for (const rata of unita.rate) {
                        expect(STATI).toContain(rata.stato);
                        expect(Number.isInteger(rata.dovuto) && Number.isInteger(rata.versato) && Number.isInteger(rata.residuo)).toBe(true);
                    }
                }
            }
        }
    });

    test('un palazzo senza cifre non ha né riepilogo né dettaglio', () => {
        for (const id of [3, 4]) {
            const palazzo = palazzoDiProva(id);

            expect(palazzo.disponibile).toBe(false);
            expect(palazzo.riepilogo).toBeNull();
            expect(palazzo.motivo).not.toBeNull();
        }
        expect(paginaDelCaso('spenta').posizione).toBeNull();
        expect(paginaDelCaso('senza_piano').posizione).toBeNull();
    });

    test('con un palazzo solo la pagina si apre su quello; con più palazzi sul primo, senza la visione d\'insieme (1533 (1), tappa 16)', () => {
        expect(paginaDelCaso('in_regola').scelto).toBe(1);
        expect(paginaDelCaso('in_regola')).not.toHaveProperty('riepilogo_panoramica');
        expect(paginaDelCaso('due_palazzi').scelto).toBe(1);
        expect(paginaDelCaso('due_palazzi').posizione?.palazzo.nome).toBe('Condominio dei Tigli');
        expect(paginaDelCaso('due_palazzi')).not.toHaveProperty('riepilogo_panoramica');
        expect(paginaDelCaso('due_palazzi', 2).posizione?.palazzo.nome).toBe('Condominio delle Magnolie');
    });
});

describe('le rate di più unità «insieme» (8.6)', () => {
    // Due unità con la stessa rata del piano: il server dà a tutte e due la chiave `insieme` della rata, anche senza promemoria.
    const dueUnita = (insieme: (string | undefined)[]) => {
        const prima = structuredClone(posizioneDiProva(6)!.unita[0]);
        prima.rate = [{ ...prima.rate[3], id: 'r4-a', promemoria: null, insieme: insieme[0] }];
        const seconda = structuredClone(prima);
        seconda.id = prima.id + 1;
        seconda.nome = 'Box 2';
        seconda.rate = [{ ...prima.rate[0], id: 'r4-b', dovuto: 5000, residuo: 5000, insieme: insieme[1] }];

        return [prima, seconda];
    };

    test('con la stessa chiave del server le due quote sono una rata sola, con gli importi sommati', () => {
        const insieme = rateAccorpate(dueUnita(['rata-77', 'rata-77']))!;

        expect(insieme.rate).toHaveLength(1);
        expect(insieme.rate[0].dovuto).toBe(31200 + 5000);
        expect(insieme.rate[0].quote?.map((q) => q.dovuto)).toEqual([31200, 5000]);
    });

    test('con chiavi diverse, o senza chiave e senza promemoria, restano due righe', () => {
        expect(rateAccorpate(dueUnita(['rata-77', 'rata-78']))).toBeNull();
        expect(rateAccorpate(dueUnita([undefined, undefined]))).toBeNull();
    });

    test('la rata insieme tiene la richiesta del credito della quota in verifica e «il credito la paga tutta» (tappa 5, rilievi V1 e V3)', () => {
        const unita = dueUnita(['rata-77', 'rata-77']);
        unita[0].rate[0] = { ...unita[0].rate[0], segnalazione: null, paga_il_credito: true };
        unita[1].rate[0] = { ...unita[1].rate[0], segnalazione: 'in_verifica', richiesta_del_credito: true, paga_il_credito: true };
        const rata = rateAccorpate(unita)!.rate[0];

        expect([rata.segnalazione, rata.richiesta_del_credito, rata.paga_il_credito]).toEqual(['in_verifica', true, true]);
        expect(chiaveDellaSegnalazione('in_verifica', true)).toBe('portale.segnalazione.credito_in_verifica');
        // Solo la verifica ha la sua frase: una richiesta rifiutata dice «Da rivedere», come un bonifico.
        expect(chiaveDellaSegnalazione('rifiutata', true)).toBe('portale.segnalazione.rifiutata');
    });
});
