// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test } from 'vitest';
import fs, { existsSync, readFileSync } from 'node:fs';
import { frasiDelTesto, gruppiDelTesto, leggiNovita } from './novita';

describe('le novità di una versione, dalle voci «TIPO: titolo — testo»', () => {
    test('il tipo nelle tre lingue, il titolo e il testo separati', () => {
        const n = leggiNovita([
            'NUOVO: Il portale si spegne — Per chi usa il programma da solo.',
            'CHANGED: Old emails stop — They wait for you.',
            'ALTERADO: O código é único — Os repetidos aparecem.',
            'CORRIGIDO: O plano cria-se — Com o MySQL.',
            'FIXED: The plan is created — With MySQL.',
            'TOCCA IL DATABASE: Sei tabelle nuove — L\'aggiornamento esegue da solo le migrazioni.',
        ]);
        expect(n.map((v) => v.tipo)).toEqual(['database', 'cambia', 'cambia', 'nuovo', 'corretto', 'corretto']);
        expect(n[3]).toMatchObject({ titolo: 'Il portale si spegne', testo: 'Per chi usa il programma da solo.' });
    });

    test('prima il database, poi ciò che cambia, le cose nuove, le correzioni, il resto; dentro un tipo l\'ordine del file', () => {
        const n = leggiNovita(['CORRETTO: C1 — x', 'NUOVO: N1 — x', 'ERRATA DELLA 1.10.0 — La regolazione.', 'CAMBIA: M1 — x', 'CORRETTO: C2 — x']);
        expect(n.map((v) => v.titolo)).toEqual(['M1', 'N1', 'C1', 'C2', 'ERRATA DELLA 1.10.0']);
        expect(n[4]).toMatchObject({ tipo: 'altro', testo: 'La regolazione.' });
    });

    test('una voce senza trattino o senza tipo resta intera come titolo', () => {
        expect(leggiNovita(['Aggiornamento di sistema completato.'])).toMatchObject([{ tipo: 'altro', titolo: 'Aggiornamento di sistema completato.', testo: '' }]);
        expect(leggiNovita(['NUOVO: Una cosa senza testo'])).toMatchObject([{ tipo: 'nuovo', titolo: 'Una cosa senza testo', testo: '' }]);
    });

    test('ogni voce ha un numero proprio, anche dopo l\'ordine', () => {
        const n = leggiNovita(['CORRETTO: A — x', 'CAMBIA: B — x']);
        expect(new Set(n.map((v) => v.id)).size).toBe(2);
    });
});

describe('il testo di una voce diviso nei suoi gruppi, una frase per riga', () => {
    test('«Etichetta: frasi.» uno dopo l\'altro: l\'etichetta e le sue frasi, anche con le virgolette e la cifra dopo i due punti', () => {
        const g = gruppiDelTesto('«Action inbox»: Per ogni segnalazione nasce un compito. I compiti di prima si chiudono. Ritenute: I promemoria si chiudono. '
            + 'Le deleghe F24: 24 permessi nuovi. Nomi nuovi: «Prima nota» è «Registro di contabilità».');
        expect(g).toEqual([
            { etichetta: '«Action inbox»', frasi: ['Per ogni segnalazione nasce un compito.', 'I compiti di prima si chiudono.'] },
            { etichetta: 'Ritenute', frasi: ['I promemoria si chiudono.'] },
            { etichetta: 'Le deleghe F24', frasi: ['24 permessi nuovi.'] },
            { etichetta: 'Nomi nuovi', frasi: ['«Prima nota» è «Registro di contabilità».'] },
        ]);
    });

    test('nelle tre lingue, come sono scritte nel file della 1.12.0', () => {
        expect(gruppiDelTesto('Successions: Successions already recorded take the default choices. Other: Reports lose the assignment.')?.map((x) => x.etichetta))
            .toEqual(['Successions', 'Other']);
        expect(gruppiDelTesto('Sucessões: As sucessões já registadas recebem as escolhas. Outras coisas: As participações perdem a atribuição.')?.map((x) => x.etichetta))
            .toEqual(['Sucessões', 'Outras coisas']);
    });

    test('i due punti dentro una frase non aprono un gruppo: dopo c\'è la minuscola, o la frase è lunga, o comincia con la minuscola', () => {
        const g = gruppiDelTesto('Le ritenute: Ora la soglia vale sul totale del mese: per il 20 % vale «non supera». '
            + 'La pagina «Ricevute» stampa in blocco o manda per email: «Inviata» vuol dire accettata. Ciò che non sa (contratti, polizze, cause in corso) lo scrivi tu: «nessuna causa».');
        expect(g).toHaveLength(1);
        expect(g![0].frasi).toHaveLength(3);
    });

    test('un testo che non comincia con un\'etichetta resta un paragrafo, come le voci delle versioni di prima', () => {
        expect(gruppiDelTesto('Kondomanager sapeva creare un condominio. Prima sorgente supportata: Danea.')).toBeNull();
        expect(gruppiDelTesto('Per chi usa il programma da solo.')).toBeNull();
        expect(gruppiDelTesto('')).toBeNull();
    });

    test('le frasi: si va a capo dopo il punto e la maiuscola, non dentro «art. 63», «1.11.0», «.env» o una cifra', () => {
        expect(frasiDelTesto('Vale l\'art. 63, co. 4, disp. att. del codice. Dalla 1.11.0 si aggiorna. Il file .env resta. Ne restano 2. «Ricevute» stampa.'))
            .toEqual(['Vale l\'art. 63, co. 4, disp. att. del codice.', 'Dalla 1.11.0 si aggiorna.', 'Il file .env resta.', 'Ne restano 2.', '«Ricevute» stampa.']);
    });

    test('le voci della 1.12.0 nelle tre lingue: ogni testo si divide, e nessuna parola si perde', () => {
        for (const lingua of ['it', 'en', 'pt']) {
            const voci = leggiNovita(JSON.parse(fs.readFileSync(`resources/data/changelogs/${lingua}/1.12.0.json`, 'utf8')).features);
            expect(voci.length).toBeGreaterThan(15);
            for (const v of voci) {
                const g = gruppiDelTesto(v.testo);
                expect(g, `${lingua}: ${v.titolo}`).not.toBeNull();
                const ricomposto = g!.map((x) => `${x.etichetta}: ${x.frasi.join(' ')}`).join(' ');
                expect(ricomposto.replace(/\s+/g, ' ')).toBe(v.testo.replace(/\s+/g, ' '));
            }
        }
    });
});

// «Novità» mostra solo il changelog della versione installata: un'etichetta che non conosce (nel portoghese della 1.12.0 era «ALTERA A BASE DE
// DADOS») manda la voce in fondo, senza tipo e con l'etichetta nel titolo (Coda 937). I changelog delle versioni di prima non si riaprono.
describe('il changelog della versione di oggi', () => {
    const versione = readFileSync('config/app.php', 'utf8').match(/'version'\s*=>\s*env\('APP_VERSION',\s*'([^']+)'\)/)?.[1];

    test.each(['it', 'en', 'pt'])('ogni voce comincia con un\'etichetta che la pagina conosce (%s)', (lingua) => {
        const file = `resources/data/changelogs/${lingua}/${versione}.json`;
        expect(existsSync(file), file).toBe(true);
        const voci: string[] = JSON.parse(readFileSync(file, 'utf8')).features;

        expect(voci.length).toBeGreaterThan(0);
        expect(leggiNovita(voci).filter((voce) => voce.tipo === 'altro').map((voce) => voce.titolo)).toEqual([]);
    });
});
