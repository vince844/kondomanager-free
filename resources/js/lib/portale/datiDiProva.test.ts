// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I dati di prova del portale (`posizione.casi.json` e `casa.casi.json`) hanno la forma dei tipi di
 * `resources/js/types/portale.ts` e cifre coerenti fra loro. Sono guardie sul contratto: verdi anche prima del codice del
 * compito, e devono restarlo. All'ingresso il core confronta la stessa forma con ciò che il server manda.
 *
 * - Ogni oggetto ha i campi del suo tipo, né più né meno.
 * - I totali sono le somme vere delle rate: il `totale` di una gestione è la somma del `dovuto` delle sue rate; i `totali`
 *   di un'unità sono la somma di `dovuto`, di `versato` e di `residuo` (delle sole rate chieste: una `non_emessa` non conta);
 *   il `da_pagare` del riepilogo è la somma dei `residuo` delle unità.
 * - `versato_anno` è la somma dei versamenti; i versamenti vanno dal più recente; i mesi sono dodici di fila, l'ultimo è il
 *   mese di `riepilogo.alla`, e ognuno è la somma dei versamenti di quel mese.
 * - I casi della Casa sono gli stessi di «La mia posizione», con gli stessi palazzi; il promemoria di una cosa da fare è
 *   quello della stessa rata in «La mia posizione», e quella rata si può segnalare.
 */

import { describe, expect, test } from 'vitest';
import datiDellaCasa from './casa.casi.json';
import datiDellaBacheca from './bacheca.casi.json';
import { ID_DELLE_COMUNICAZIONI, NOMI_DEI_CASI, OGGI_DELLA_BACHECA, bachecaDelCaso, casaDelCaso, casaDelPalazzo, comunicazioneDelCaso, conteggiDelCaso, paginaDelCaso, palazzoDiProva, posizioneDiProva, promemoriaDellaCasa, rateDiProva, tuttiIPromemoriaDiProva } from './casiDiProva';

const CASI = ['in_regola', 'scaduto', 'due_palazzi', 'spenta', 'senza_piano', 'senza_conto', 'tutti', 'niente_da_fare', 'con_assemblea'];
const PALAZZI = [1, 2, 3, 4, 5, 6, 7];
const CON_LE_RATE = [1, 2, 5, 6, 7];
const STATI = ['pagata', 'parziale', 'da_pagare', 'scaduta', 'non_emessa', 'credito'];
const MESI = ['gen', 'feb', 'mar', 'apr', 'mag', 'giu', 'lug', 'ago', 'set', 'ott', 'nov', 'dic'];

const CAMPI = {
    rata: ['id', 'numero', 'titolo', 'sigla', 'nota', 'gestione', 'gestione_chiave', 'scadenza', 'dovuto', 'versato', 'residuo', 'credito', 'stato', 'giorni_ritardo', 'pregresso', 'segnalazione', 'promemoria', 'segnalabile'],
    unita: ['id', 'nome', 'rate', 'gestioni', 'totali'],
    gestione: ['chiave', 'nome', 'nota', 'numero_rate', 'totale', 'assemblea_href'],
    totali: ['dovuto', 'versato', 'residuo'],
    comePagare: ['intestatario', 'iban', 'banca', 'causale'],
    posizione: ['palazzo', 'come_pagare', 'unita', 'versamenti', 'mesi', 'versato_anno', 'anno', 'estratto_conto_url', 'rate_grafico', 'da_pagare_adesso', 'differenza_versato'],
    versamento: ['id', 'giorno', 'importo', 'descrizione', 'ricevuta_url'],
    mese: ['mese', 'etichetta', 'importo'],
    // Senza `riepilogo_panoramica`: la visione d'insieme non c'è più (decisione 1533 (1), tappa 16).
    paginaPosizione: ['palazzi', 'scelto', 'posizione', 'conteggi'],
    conteggi: ['assemblee', 'documenti'],
    paginaCasa: ['saluto', 'sottotitolo', 'palazzi', 'scelto', 'da_fare', 'situazione', 'anno', 'ultimo_versamento', 'rate_grafico', 'oggi', 'prossima_assemblea', 'bacheca', 'segnalazioni', 'agenda', 'documenti', 'linguette', 'conteggi'],
    cosa: ['id', 'tipo', 'palazzo', 'titolo', 'testo', 'importo', 'stato', 'giorno', 'azioni'],
    azione: ['etichetta', 'principale', 'href', 'promemoria'],
    rataNelGrafico: ['etichetta', 'importo', 'stato', 'pagata_il', 'passata'],
    assemblea: ['tipo', 'giorno', 'mese', 'settimana', 'dettaglio', 'convocazione', 'punti', 'punti_anteprima', 'quando', 'delega', 'href', 'delega_href'],
    comunicazione: ['id', 'titolo', 'dettaglio', 'stato', 'href'],
    segnalazione: ['id', 'titolo', 'dettaglio', 'stato', 'href'],
    // Dalla decisione 1528 la data intera e il tipo (agenda), il tipo, il peso, la cartella e il giorno (documenti): le righe come nello studio.
    data: ['id', 'data', 'tipo', 'giorno', 'mese', 'settimana', 'titolo', 'dettaglio', 'href'],
    documento: ['id', 'nome', 'dettaglio', 'tipo', 'peso', 'cartella', 'caricato_il', 'href'],
};
const campi = (oggetto: object) => Object.keys(oggetto).sort();
const attesi = (nome: keyof typeof CAMPI) => [...CAMPI[nome]].sort();
const intero = (n: unknown) => Number.isInteger(n);
const somma = (cifre: number[]) => cifre.reduce((a, b) => a + b, 0);

describe('i casi', () => {
    test('sono nove, con gli stessi nomi nei due file e nello stesso ordine', () => {
        expect(NOMI_DEI_CASI).toEqual(CASI);
        expect(Object.keys(datiDellaCasa.casi)).toEqual(CASI);
    });

    test('ogni palazzo ha le sue righe della Casa', () => {
        expect(Object.keys(datiDellaCasa.palazzi).map(Number)).toEqual(PALAZZI);
    });
});

describe('«La mia posizione»: la forma dei tipi', () => {
    test('la pagina ha anche i numeri del menu, quelli della Casa dello stesso caso', () => {
        for (const nome of CASI) {
            const pagina = paginaDelCaso(nome);

            expect(campi(pagina), nome).toEqual(attesi('paginaPosizione'));
            expect(pagina.conteggi, nome).toEqual(casaDelCaso(nome).conteggi);
            expect(campi(pagina.conteggi), nome).toEqual(attesi('conteggi'));
            expect(intero(pagina.conteggi.assemblee) && pagina.conteggi.assemblee >= 0 && intero(pagina.conteggi.documenti) && pagina.conteggi.documenti >= 0, nome).toBe(true);
        }
    });

    test('ogni posizione, unità, gestione, rata, versamento e mese ha i campi del suo tipo', () => {
        for (const id of CON_LE_RATE) {
            const posizione = posizioneDiProva(id)!;

            expect(campi(posizione), `posizione ${id}`).toEqual(attesi('posizione'));
            if (posizione.come_pagare !== null) {
                expect(campi(posizione.come_pagare), `come pagare ${id}`).toEqual(attesi('comePagare'));
            }
            for (const unita of posizione.unita) {
                expect(campi(unita), `unità ${unita.id}`).toEqual(attesi('unita'));
                expect(campi(unita.totali), `totali ${unita.id}`).toEqual(attesi('totali'));
                for (const gestione of unita.gestioni) {
                    expect(campi(gestione), `gestione ${gestione.chiave}`).toEqual(attesi('gestione'));
                }
                for (const rata of unita.rate) {
                    expect(campi(rata), `rata ${rata.id}`).toEqual(attesi('rata'));
                    expect(STATI).toContain(rata.stato);
                    expect(rata.nota === null || (typeof rata.nota === 'string' && rata.nota.trim() !== ''), rata.id).toBe(true);
                }
            }
            for (const versamento of posizione.versamenti) {
                expect(campi(versamento), versamento.id).toEqual(attesi('versamento'));
            }
            for (const mese of posizione.mesi) {
                expect(campi(mese), `${id} ${mese.mese}`).toEqual(attesi('mese'));
            }
            expect(typeof posizione.anno).toBe('string');
            expect(posizione.estratto_conto_url === null || posizione.estratto_conto_url.startsWith('/')).toBe(true);
        }
    });

    test('ci sono una causale e una senza, una ricevuta e un versamento senza, un estratto conto e uno senza', () => {
        const posizioni = CON_LE_RATE.map((id) => posizioneDiProva(id)!);
        const causali = posizioni.filter((p) => p.come_pagare !== null).map((p) => p.come_pagare!.causale);
        const ricevute = posizioni.flatMap((p) => p.versamenti.map((v) => v.ricevuta_url));
        const estratti = posizioni.map((p) => p.estratto_conto_url);

        expect(causali.some((c) => c === null) && causali.some((c) => c !== null)).toBe(true);
        expect(ricevute.some((r) => r === null) && ricevute.some((r) => r !== null)).toBe(true);
        expect(estratti.some((e) => e === null) && estratti.some((e) => e !== null)).toBe(true);
    });
});

describe('«La mia posizione» nella forma P4 (tappa 14): credito netto, «Da pagare adesso», più palazzi', () => {
    const CAMPI_P4 = {
        // `credito` e `gestione` dalla decisione 1554 (4): il credito delle gestioni dell'elenco, e il nome quando è di una sola fra più.
        daPagare: ['rate', 'scadute', 'scaduto', 'totale', 'copre', 'credito', 'gestione'],
        rata: ['id', 'titolo', 'unita', 'gestione', 'scadenza', 'scaduta', 'giorni_ritardo', 'residuo', 'segnalazione', 'promemoria', 'segnalabile'],
    };
    const ordinati = (c: string[]) => [...c].sort();

    // I palazzi di prova hanno una gestione sola: il netto per gestione (decisione 1554 (4)) è il credito meno lo scaduto.
    test('il credito al netto dello scaduto è il credito meno lo scaduto, mai sotto zero', () => {
        for (const id of CON_LE_RATE) {
            const r = palazzoDiProva(id).riepilogo!;

            expect(r.credito_netto, `palazzo ${id}`).toBe(Math.max(0, r.credito - r.scaduto));
        }
    });

    test('«Da pagare adesso»: i campi del server; badge e piede sono le somme delle righe; lo scaduto è quello della casella', () => {
        for (const id of CON_LE_RATE) {
            const posizione = posizioneDiProva(id)!;
            const d = posizione.da_pagare_adesso!;
            const scadute = d.rate.filter((r) => r.scaduta);

            expect(campi(d), `palazzo ${id}`).toEqual(ordinati(CAMPI_P4.daPagare));
            d.rate.forEach((r) => expect(campi(r), `${id} ${r.id}`).toEqual(ordinati(CAMPI_P4.rata)));
            expect(d.scadute, `palazzo ${id}`).toBe(scadute.length);
            expect(d.scaduto, `palazzo ${id}`).toBe(somma(scadute.map((r) => r.residuo)));
            expect(d.scaduto, `palazzo ${id}`).toBe(posizione.palazzo.riepilogo!.scaduto);
            expect(d.totale, `palazzo ${id}`).toBe(somma(d.rate.map((r) => r.residuo)));
            // Al più una rata non scaduta: la prossima.
            expect(d.rate.filter((r) => !r.scaduta).length, `palazzo ${id}`).toBeLessThanOrEqual(1);
        }
        // Il palazzo delle Magnolie ha tre scadute (una col bonifico in verifica, una rifiutata) e la prossima; nei Larici non c'è niente.
        expect(posizioneDiProva(2)!.da_pagare_adesso!.rate.map((r) => [r.titolo, r.scaduta, r.segnalazione])).toEqual([
            ['Situazione a inizio gestione', true, null],
            ['Rata 2', true, 'in_verifica'],
            ['Rata 3', true, 'rifiutata'],
            ['Rata 4', false, null],
        ]);
        expect(posizioneDiProva(7)!.da_pagare_adesso!.rate).toEqual([]);
        expect(posizioneDiProva(1)!.da_pagare_adesso!.copre).toBe('parte');
        // Il credito della frase è quello del palazzo, con una gestione sola; senza copertura 0.
        for (const id of CON_LE_RATE) {
            const d = posizioneDiProva(id)!.da_pagare_adesso!;
            expect(d.credito, `palazzo ${id}`).toBe(d.copre === null ? 0 : palazzoDiProva(id).riepilogo!.credito);
            expect(d.gestione, `palazzo ${id}`).toBeNull();
        }
    });

    test('la linea delle scadenze della posizione è quella della Casa dello stesso palazzo', () => {
        for (const id of CON_LE_RATE) {
            expect(posizioneDiProva(id)!.rate_grafico, `palazzo ${id}`).toEqual(casaDelPalazzo(id).rate_grafico);
        }
    });

    test('con più palazzi la pagina si apre sul primo, senza la visione d\'insieme (decisione 1533 (1)); con uno solo niente', () => {
        for (const nome of CASI) {
            const pagina = paginaDelCaso(nome);

            expect(pagina, nome).not.toHaveProperty('riepilogo_panoramica');
            if (pagina.palazzi.length > 1) {
                expect(pagina.scelto, nome).toBe(pagina.palazzi[0].id);
            }
        }
    });
});

describe('«La mia posizione»: le cifre tornano', () => {
    test('il totale di una gestione è la somma del dovuto delle sue rate, e il numero di rate il loro numero', () => {
        for (const id of CON_LE_RATE) {
            for (const unita of posizioneDiProva(id)!.unita) {
                const chiavi = unita.gestioni.map((g) => g.chiave);
                expect(new Set(chiavi).size, `unità ${unita.id}`).toBe(chiavi.length);
                for (const rata of unita.rate) {
                    expect(chiavi, rata.id).toContain(rata.gestione_chiave);
                }
                for (const gestione of unita.gestioni) {
                    const rate = unita.rate.filter((r) => r.gestione_chiave === gestione.chiave);

                    expect(rate.length, gestione.chiave).toBeGreaterThan(0);
                    expect(gestione.numero_rate, gestione.chiave).toBe(rate.length);
                    expect(gestione.totale, gestione.chiave).toBe(somma(rate.map((r) => r.dovuto)));
                    expect(rate.every((r) => r.gestione === gestione.nome), gestione.chiave).toBe(true);
                }
            }
        }
    });

    test('i totali di un\'unità sono le somme delle sue rate; quanto resta conta le sole rate chieste', () => {
        for (const id of CON_LE_RATE) {
            for (const unita of posizioneDiProva(id)!.unita) {
                expect(unita.totali, `unità ${unita.id}`).toEqual({
                    dovuto: somma(unita.rate.map((r) => r.dovuto)),
                    versato: somma(unita.rate.map((r) => r.versato)),
                    residuo: somma(unita.rate.filter((r) => r.stato !== 'non_emessa').map((r) => r.residuo)),
                });
            }
        }
    });

    test('una segnalazione in verifica ha il giorno in cui è stata fatta; una non accolta ha il motivo dello studio', () => {
        const rate = CON_LE_RATE.flatMap((id) => rateDiProva(id));
        const inVerifica = rate.filter((r) => r.segnalazione === 'in_verifica');
        const rifiutate = rate.filter((r) => r.segnalazione === 'rifiutata');

        expect(inVerifica.length).toBeGreaterThan(0);
        expect(rifiutate.length).toBeGreaterThan(0);
        for (const rata of inVerifica) {
            expect(rata.promemoria?.meta.reported_at, rata.id).toMatch(/^\d{4}-\d{2}-\d{2}T/);
        }
        for (const rata of rifiutate) {
            expect((rata.promemoria?.meta.rejection_reason ?? '').trim(), rata.id).not.toBe('');
        }
    });

    test('le note delle rate di Mario sono quelle della bozza', () => {
        const rate = posizioneDiProva(6)!.unita[0].rate;

        expect(rate.find((r) => r.id === 'o4-61')!.nota).toBe('fra 39 giorni');
        expect(rate.find((r) => r.id === 't2-61')!.nota).toBe('lo studio la chiederà più avanti');
        expect(rate.filter((r) => r.nota !== null).map((r) => r.id)).toEqual(['o4-61', 't2-61']);
    });

    test('i giorni di ritardo del riepilogo sono quelli della rata scaduta più vecchia, e mancano senza niente di scaduto', () => {
        for (const id of CON_LE_RATE) {
            const posizione = posizioneDiProva(id)!;
            const giorni = posizione.unita.flatMap((u) => u.rate).filter((r) => r.stato === 'scaduta' && r.giorni_ritardo !== null).map((r) => r.giorni_ritardo as number);
            const riepilogo = posizione.palazzo.riepilogo!;

            expect(riepilogo.giorni_ritardo, `palazzo ${id}`).toBe(giorni.length ? Math.max(...giorni) : null);
            if (riepilogo.scaduto === 0) {
                expect(riepilogo.giorni_ritardo, `palazzo ${id}`).toBeNull();
            }
        }
        expect(posizioneDiProva(2)!.palazzo.riepilogo!.giorni_ritardo).toBe(60);
    });

    test('il «resta da pagare» del riepilogo è la somma di quanto resta nelle unità', () => {
        for (const id of CON_LE_RATE) {
            const posizione = posizioneDiProva(id)!;

            expect(posizione.palazzo.riepilogo!.da_pagare, `palazzo ${id}`).toBe(somma(posizione.unita.map((u) => u.totali.residuo)));
        }
    });

    test('il versato dell\'anno è la somma dei versamenti, che vanno dal più recente', () => {
        for (const id of CON_LE_RATE) {
            const posizione = posizioneDiProva(id)!;
            const giorni = posizione.versamenti.map((v) => v.giorno);

            expect(posizione.versato_anno, `palazzo ${id}`).toBe(somma(posizione.versamenti.map((v) => v.importo)));
            expect(giorni, `palazzo ${id}`).toEqual([...giorni].sort().reverse());
            expect(new Set(posizione.versamenti.map((v) => v.id)).size).toBe(posizione.versamenti.length);
            for (const versamento of posizione.versamenti) {
                expect(versamento.giorno).toMatch(/^\d{4}-\d{2}-\d{2}$/);
                expect(intero(versamento.importo) && versamento.importo > 0, versamento.id).toBe(true);
            }
        }
    });

    test('i mesi sono dodici di fila, l\'ultimo è quello del riepilogo, e ognuno è la somma dei suoi versamenti', () => {
        for (const id of CON_LE_RATE) {
            const posizione = posizioneDiProva(id)!;
            const alla = posizione.palazzo.riepilogo!.alla;

            expect(posizione.mesi, `palazzo ${id}`).toHaveLength(12);
            expect(posizione.mesi.at(-1)!.mese).toBe(alla.slice(0, 7));
            posizione.mesi.forEach((mese, i) => {
                const [anno, numero] = mese.mese.split('-').map(Number);
                expect(mese.etichetta, mese.mese).toBe(MESI[numero - 1]);
                if (i > 0) {
                    const [annoPrima, numeroPrima] = posizione.mesi[i - 1].mese.split('-').map(Number);
                    expect(anno * 12 + numero, mese.mese).toBe(annoPrima * 12 + numeroPrima + 1);
                }
                expect(mese.importo, `${id} ${mese.mese}`).toBe(somma(posizione.versamenti.filter((v) => v.giorno.startsWith(mese.mese)).map((v) => v.importo)));
            });
        }
    });

    test('gli importi sono centesimi interi', () => {
        for (const id of CON_LE_RATE) {
            const posizione = posizioneDiProva(id)!;
            const cifre = [
                posizione.versato_anno,
                ...posizione.mesi.map((m) => m.importo),
                ...posizione.unita.flatMap((u) => [u.totali.dovuto, u.totali.versato, u.totali.residuo, ...u.gestioni.map((g) => g.totale)]),
            ];

            expect(cifre.every(intero), `palazzo ${id}`).toBe(true);
        }
    });
});

describe('Mario Rossi, Condominio Via Roma 12 (il caso delle bozze)', () => {
    test('quattro rate ordinarie da € 312,00, tre pagate; il tetto con due rate da € 450,00, la seconda non ancora richiesta', () => {
        const pagina = paginaDelCaso('con_assemblea');
        const unita = pagina.posizione!.unita;

        expect(pagina.scelto).toBe(6);
        expect(pagina.posizione!.palazzo.nome).toBe('Condominio Via Roma 12');
        expect(unita).toHaveLength(1);
        expect(unita[0].nome).toBe('Scala B, interno 4');
        expect(unita[0].gestioni.map((g) => [g.chiave, g.numero_rate, g.totale, g.nota, g.assemblea_href !== null])).toEqual([
            ['ordinaria-2026', 4, 124800, null, false],
            ['tetto-2026', 2, 90000, 'deliberata il 12/05', true],
        ]);
        expect(unita[0].rate.map((r) => [r.id, r.dovuto, r.versato, r.stato])).toEqual([
            ['o1-61', 31200, 31200, 'pagata'],
            ['o2-61', 31200, 31200, 'pagata'],
            ['o3-61', 31200, 31200, 'pagata'],
            ['o4-61', 31200, 0, 'da_pagare'],
            ['t1-61', 45000, 45000, 'pagata'],
            ['t2-61', 45000, 0, 'non_emessa'],
        ]);
        expect(unita[0].totali).toEqual({ dovuto: 214800, versato: 138600, residuo: 31200 });
        expect(pagina.posizione!.versato_anno).toBe(138600);
        expect(pagina.posizione!.versamenti).toHaveLength(4);
        expect(pagina.posizione!.anno).toBe('2026');
        expect(pagina.posizione!.come_pagare!.causale).toBe('Rossi, int. 4, rata 4/2026');
    });

    test('nella Casa: tre cose da fare, l\'assemblea del 15/12, tre comunicazioni, tre segnalazioni, quattro date, quattro documenti', () => {
        const casa = casaDelCaso('con_assemblea');

        expect(casa.saluto).toBe('Buongiorno, Mario');
        expect(casa.da_fare.map((c) => c.tipo)).toEqual(['rata', 'delega', 'conferma']);
        expect(casa.prossima_assemblea).toMatchObject({ giorno: '15', mese: 'DIC', settimana: 'mar', tipo: 'Assemblea ordinaria', delega: 'non_data' });
        expect(casa.bacheca).toHaveLength(3);
        expect(casa.segnalazioni).toHaveLength(3);
        expect(casa.agenda).toHaveLength(4);
        expect(casa.documenti).toHaveLength(4);
        expect(casa.rate_grafico.map((r) => [r.etichetta, r.importo, r.stato])).toEqual([
            ['31/03', 31200, 'pagata'], ['30/06', 31200, 'pagata'], ['30/09', 31200, 'pagata'], ['31/12', 31200, 'da_pagare'],
        ]);
        expect(casa.conteggi).toEqual({ assemblee: 1, documenti: 4 });
    });
});

describe('la Casa: la forma dei tipi', () => {
    test('ogni caso dà le props della Casa, con i palazzi di «La mia posizione» e il primo scelto', () => {
        for (const nome of CASI) {
            const casa = casaDelCaso(nome);
            const posizione = paginaDelCaso(nome);

            expect(campi(casa), nome).toEqual(attesi('paginaCasa'));
            expect(casa.palazzi, nome).toEqual(posizione.palazzi);
            expect(casa.scelto, nome).toBe(posizione.palazzi[0].id);
            expect(casa.situazione, nome).toEqual(palazzoDiProva(casa.scelto!));
            expect(casa.conteggi, nome).toEqual(conteggiDelCaso(nome));
            expect(typeof casa.saluto === 'string' && casa.saluto.trim() !== '', nome).toBe(true);
            expect(typeof casa.sottotitolo === 'string' && casa.sottotitolo.trim() !== '', nome).toBe(true);
        }
    });

    test('l\'anno e l\'ultimo versamento della Casa sono quelli di «La mia posizione» dello stesso palazzo', () => {
        for (const id of PALAZZI) {
            const casa = casaDelPalazzo(id);
            const posizione = posizioneDiProva(id);
            const ultimo = posizione?.versamenti[0] ?? null;

            expect(casa.anno, `palazzo ${id}`).toBe(posizione?.anno ?? null);
            expect(casa.ultimo_versamento, `palazzo ${id}`).toEqual(ultimo === null ? null : { giorno: ultimo.giorno, importo: ultimo.importo });
        }
        expect(casaDelCaso('con_assemblea').ultimo_versamento).toEqual({ giorno: '2026-09-30', importo: 31200 });
        expect(casaDelCaso('spenta').ultimo_versamento).toBeNull();
    });

    test('scegliendo un altro palazzo del caso cambia tutto, tranne «Da fare per te» e i numeri del menu', () => {
        const prima = casaDelCaso('due_palazzi');
        const dopo = casaDelCaso('due_palazzi', 2);

        expect(dopo.scelto).toBe(2);
        expect(dopo.situazione!.id).toBe(2);
        expect(dopo.da_fare).toEqual(prima.da_fare);
        expect(dopo.conteggi).toEqual(prima.conteggi);
        expect(dopo.bacheca).toEqual(casaDelPalazzo(2).bacheca);
        expect(dopo.sottotitolo).not.toBe(prima.sottotitolo);
    });

    test('ogni cosa da fare e ogni sua azione hanno i campi del loro tipo', () => {
        for (const nome of CASI) {
            for (const cosa of casaDelCaso(nome).da_fare) {
                expect(campi(cosa), cosa.id).toEqual(attesi('cosa'));
                expect(['rata', 'delega', 'conferma', 'verbale']).toContain(cosa.tipo);
                expect(cosa.azioni.length, cosa.id).toBeGreaterThan(0);
                expect(cosa.azioni.filter((a) => a.principale), cosa.id).toHaveLength(1);
                expect(cosa.importo === null || (intero(cosa.importo) && cosa.importo > 0), cosa.id).toBe(true);
                expect(cosa.tipo === 'rata' ? cosa.importo !== null : cosa.importo === null, cosa.id).toBe(true);
                for (const azione of cosa.azioni) {
                    expect(campi(azione), cosa.id).toEqual(attesi('azione'));
                    // Il bonifico ha le parole della riga della rata di «La mia posizione» (decisione del 22/11/2026); il bonifico da
                    // rivedere, «Segnala di nuovo» (compito 9, decisione 724).
                    expect(azione.etichetta, cosa.id).toMatch(/^portale\.(casa\.azioni\.[a-z_]+|rate\.segnala|rate\.segnala_di_nuovo)$/);
                    expect(azione.promemoria === null || ['portale.rate.segnala', 'portale.rate.segnala_di_nuovo'].includes(azione.etichetta), cosa.id).toBe(true);
                    // O porta a una pagina o apre la finestra della rata: mai tutte e due, mai nessuna.
                    expect((azione.href === null) !== (azione.promemoria === null), `${cosa.id} ${azione.etichetta}`).toBe(true);
                }
            }
        }
    });

    test('in un caso le cose da fare hanno id diversi; il palazzo è scritto solo quando i palazzi sono più d\'uno', () => {
        for (const nome of CASI) {
            const casa = casaDelCaso(nome);
            const id = casa.da_fare.map((c) => c.id);

            expect(new Set(id).size, nome).toBe(id.length);
            for (const cosa of casa.da_fare) {
                if (casa.palazzi.length > 1) {
                    expect(casa.palazzi.map((p) => p.nome), cosa.id).toContain(cosa.palazzo);
                } else {
                    expect(cosa.palazzo, cosa.id).toBeNull();
                }
            }
        }
    });

    test('il promemoria di una cosa da fare è quello della stessa rata in «La mia posizione», e la rata si può segnalare', () => {
        let visti = 0;
        for (const nome of CASI) {
            const palazzi = paginaDelCaso(nome).palazzi.map((p) => p.id);
            for (const { cosa, promemoria } of promemoriaDellaCasa(nome)) {
                const righe = palazzi.flatMap((id) => rateDiProva(id)).filter((r) => r.promemoria?.id === promemoria.id);

                expect(righe.length, cosa.id).toBeGreaterThan(0);
                expect(righe.every((r) => r.segnalabile), cosa.id).toBe(true);
                expect(promemoria, cosa.id).toEqual(righe[0].promemoria);
                expect(cosa.tipo, cosa.id).toBe('rata');
                visti++;
            }
        }
        expect(visti).toBeGreaterThanOrEqual(6);
    });

    test('c\'è una cosa da fare che apre un promemoria salvato da una versione precedente (senza il versato e il da compensare)', () => {
        const diPrima = CASI.flatMap((nome) => promemoriaDellaCasa(nome)).filter(({ promemoria }) => promemoria.meta.importo_versato === undefined && promemoria.meta.da_compensare === undefined);

        expect(diPrima.map(({ promemoria }) => promemoria.id)).toContain(990604);
        expect(tuttiIPromemoriaDiProva().map((p) => p.id)).toContain(990604);
    });

    test('le righe del palazzo hanno i campi dei loro tipi, con id diversi e stati che le regole conoscono', () => {
        for (const id of PALAZZI) {
            const casa = casaDelPalazzo(id);

            for (const rata of casa.rate_grafico) {
                expect(campi(rata)).toEqual(attesi('rataNelGrafico'));
                expect(STATI).toContain(rata.stato);
                expect(intero(rata.importo) && rata.importo > 0).toBe(true);
                expect(rata.etichetta).toMatch(/^\d{2}\/\d{2}$/);
            }
            if (casa.prossima_assemblea !== null) {
                const a = casa.prossima_assemblea;
                expect(campi(a)).toEqual(attesi('assemblea'));
                expect(a.giorno).toMatch(/^\d{2}$/);
                expect(a.mese).toMatch(/^[A-Z]{3}$/);
                expect(a.settimana).toMatch(/^[a-z]{3}$/);
                expect([null, 'non_data', 'data', 'non_accettata']).toContain(a.delega);
                expect(a.delega === null ? a.delega_href === null : true).toBe(true);
            }
            const elenchi = [
                ['comunicazione', casa.bacheca, ['da_confermare', 'da_leggere', 'letta']],
                ['segnalazione', casa.segnalazioni, ['aperta', 'in_lavorazione', 'chiusa']],
                ['data', casa.agenda, null],
                ['documento', casa.documenti, null],
            ] as const;
            for (const [tipo, elenco, stati] of elenchi) {
                if (elenco === null) {
                    continue;
                }
                const chiavi = elenco.map((e: { id: unknown }) => e.id);
                expect(new Set(chiavi).size, `${id} ${tipo}`).toBe(chiavi.length);
                for (const elemento of elenco as object[]) {
                    const chiaviElemento =
                        tipo === 'comunicazione'
                            ? campi(elemento).filter((chiave) => chiave !== 'allegati')
                            : campi(elemento);
                    expect(chiaviElemento, `${id} ${tipo}`).toEqual(attesi(tipo));
                    if (tipo === 'comunicazione' && 'allegati' in elemento) {
                        const numeroAllegati = (elemento as { allegati: unknown }).allegati;
                        expect(intero(numeroAllegati) && (numeroAllegati as number) > 0, `${id} ${tipo} allegati`).toBe(true);
                    }
                    if (stati !== null) {
                        expect(stati).toContain((elemento as { stato: string }).stato);
                    }
                }
            }
            for (const data of casa.agenda ?? []) {
                expect(data.giorno).toMatch(/^\d{2}$/);
                expect(data.mese).toMatch(/^[A-Z]{3}$/);
                expect(data.settimana).toMatch(/^[a-z]{3}$/);
            }
        }
    });

    test('ci sono tutte le strade: niente da fare, più di tre cose, riquadri che non si vedono, elenchi vuoti e più lunghi del riquadro', () => {
        const palazzi = PALAZZI.map(casaDelPalazzo);

        expect(casaDelCaso('niente_da_fare').da_fare).toEqual([]);
        expect(casaDelCaso('niente_da_fare').prossima_assemblea).toBeNull();
        expect(CASI.some((nome) => casaDelCaso(nome).da_fare.length > 3)).toBe(true);
        for (const riquadro of ['bacheca', 'segnalazioni', 'agenda', 'documenti'] as const) {
            expect(palazzi.some((p) => p[riquadro] === null), `${riquadro} null`).toBe(true);
            expect(palazzi.some((p) => Array.isArray(p[riquadro]) && p[riquadro]!.length === 0), `${riquadro} vuoto`).toBe(true);
        }
        expect(palazzi.some((p) => (p.bacheca?.length ?? 0) > 5)).toBe(true);
        expect(palazzi.some((p) => (p.agenda?.length ?? 0) > 4)).toBe(true);
        expect(palazzi.some((p) => (p.documenti?.length ?? 0) > 4)).toBe(true);
        expect(palazzi.some((p) => p.prossima_assemblea !== null && p.prossima_assemblea.delega === null)).toBe(true);
        expect(palazzi.some((p) => p.prossima_assemblea !== null && p.prossima_assemblea.href === null)).toBe(true);
    });

    test('le linguette (tappa 14): null dove il riquadro è null, un numero intero dove c\'è, mai meno delle righe che conta', () => {
        for (const id of PALAZZI) {
            const p = casaDelPalazzo(id);
            for (const riquadro of ['bacheca', 'segnalazioni', 'agenda', 'documenti'] as const) {
                const numero = p.linguette[riquadro];
                expect(numero === null, `${id} ${riquadro}`).toBe(p[riquadro] === null);
                if (numero !== null) {
                    expect(Number.isInteger(numero) && numero >= 0, `${id} ${riquadro}`).toBe(true);
                }
            }
            const daLeggere = (p.bacheca ?? []).filter((c) => c.stato !== 'letta').length;
            expect(p.linguette.bacheca ?? 0, `${id} bacheca`).toBeGreaterThanOrEqual(daLeggere);
            expect(p.linguette.segnalazioni ?? 0, `${id} segnalazioni`).toBeGreaterThanOrEqual(p.segnalazioni?.length ?? 0);
            expect(p.linguette.agenda ?? 0, `${id} agenda`).toBeGreaterThanOrEqual(p.agenda?.length ?? 0);
            // Nella Casa solo le segnalazioni aperte o in lavorazione (scelta D3).
            expect((p.segnalazioni ?? []).every((s) => s.stato !== 'chiusa'), `${id} segnalazioni`).toBe(true);
        }
        // Un palazzo ha più date in arrivo di quante la Casa ne mostri: il numero viene dal server (scelta D5).
        expect(PALAZZI.some((id) => (casaDelPalazzo(id).linguette.agenda ?? 0) > (casaDelPalazzo(id).agenda?.length ?? 0))).toBe(true);
        expect(casaDelCaso('con_assemblea').linguette).toEqual({ bacheca: 3, segnalazioni: 3, agenda: 6, documenti: 4 });
    });
});

describe('la Casa rivista (compito 9, decisione 724): lo stato, il giorno e l\'ordine delle cose da fare, la linea del tempo', () => {
    const OGGI = (datiDellaCasa as unknown as { oggi: string }).oggi;
    const ORDINE = { rata: 0, delega: 1, conferma: 2, verbale: 3 } as const;

    test('«oggi» c\'è ed è il giorno dei dati di prova', () => {
        expect(OGGI).toBe('2026-11-22');
        expect(casaDelCaso('con_assemblea').oggi).toBe(OGGI);
    });

    test('ogni cosa ha lo stato del suo badge e il suo giorno, coerenti con la rata, la delega, la conferma, il verbale', () => {
        for (const nome of CASI) {
            for (const cosa of casaDelCaso(nome).da_fare) {
                const promemoria = cosa.azioni.find((a) => a.promemoria !== null)?.promemoria ?? null;
                if (cosa.tipo === 'rata') {
                    const scadenza = promemoria!.start_time.slice(0, 10);
                    const atteso = promemoria!.meta.status === 'rejected' ? 'da_rivedere' : scadenza < OGGI ? 'scaduta' : 'da_pagare';
                    expect([cosa.stato, cosa.giorno], cosa.id).toEqual([atteso, scadenza]);
                } else if (cosa.tipo === 'delega') {
                    expect(cosa.stato, cosa.id).toBe('entro');
                    expect(cosa.giorno, cosa.id).toMatch(/^\d{4}-\d{2}-\d{2}$/);
                } else if (cosa.tipo === 'conferma') {
                    expect([cosa.stato, cosa.giorno], cosa.id).toEqual(['da_confermare', null]);
                } else {
                    expect([cosa.stato, cosa.giorno], cosa.id).toEqual([null, null]);
                }
            }
        }
    });

    test('l\'ordine: le rate dalla scadenza più vecchia, poi le deleghe, le conferme e i verbali', () => {
        for (const nome of CASI) {
            const cose = casaDelCaso(nome).da_fare;
            for (let i = 1; i < cose.length; i++) {
                const [a, b] = [cose[i - 1], cose[i]];
                expect(ORDINE[a.tipo] <= ORDINE[b.tipo], `${nome}: ${a.id} prima di ${b.id}`).toBe(true);
                if (a.tipo === 'rata' && b.tipo === 'rata') {
                    expect(a.giorno! <= b.giorno!, `${nome}: ${a.id} prima di ${b.id}`).toBe(true);
                }
            }
        }
        expect(casaDelCaso('due_palazzi').da_fare.map((c) => c.id).slice(0, 3)).toEqual(['rata-990200', 'rata-990203', 'rata-990104']);
    });

    test('la rata da rivedere ha «Segnala di nuovo» come azione nera; le altre rate «Ho fatto il bonifico»; il testo non ripete la data del badge', () => {
        let daRivedere = 0;
        for (const nome of CASI) {
            for (const cosa of casaDelCaso(nome).da_fare.filter((c) => c.tipo === 'rata')) {
                const nera = cosa.azioni.find((a) => a.principale)!;
                expect(nera.etichetta, cosa.id).toBe(cosa.stato === 'da_rivedere' ? 'portale.rate.segnala_di_nuovo' : 'portale.rate.segnala');
                expect(nera.promemoria, cosa.id).not.toBeNull();
                if (cosa.stato !== 'da_rivedere') {
                    expect(cosa.testo, cosa.id).not.toMatch(/\d{2}\/\d{2}/);
                }
                daRivedere += cosa.stato === 'da_rivedere' ? 1 : 0;
            }
        }
        expect(daRivedere).toBeGreaterThan(0);
    });

    test('ci sono tutti gli stati: scaduta, da rivedere, da pagare, la delega, la conferma, il verbale senza badge', () => {
        const stati = new Set(CASI.flatMap((nome) => casaDelCaso(nome).da_fare.map((c) => String(c.stato))));

        expect([...stati].sort()).toEqual(['da_confermare', 'da_pagare', 'da_rivedere', 'entro', 'null', 'scaduta']);
    });

    test('la linea del tempo: prima le rate passate, poi le altre; il giorno del pagamento solo per le pagate, mai dopo oggi', () => {
        let conOggiInMezzo = 0;
        for (const id of PALAZZI) {
            const rate = casaDelPalazzo(id).rate_grafico;
            const passate = rate.map((r) => r.passata);
            expect(passate, String(id)).toEqual([...passate].sort((a, b) => Number(b) - Number(a)));
            for (const rata of rate) {
                expect(rata.pagata_il !== null, `${id} ${rata.etichetta}`).toBe(rata.stato === 'pagata');
                if (rata.pagata_il !== null) {
                    expect(rata.pagata_il <= OGGI).toBe(true);
                }
            }
            conOggiInMezzo += passate.includes(true) && passate.includes(false) ? 1 : 0;
        }
        expect(conOggiInMezzo).toBeGreaterThan(0);
        expect(PALAZZI.some((id) => casaDelPalazzo(id).rate_grafico.length > 0 && casaDelPalazzo(id).rate_grafico.every((r) => !r.passata))).toBe(true);
    });
});

describe('la Bacheca (compito 4, decisioni 700 e 724): forma, coerenza, letture e collegamenti dalla Casa', () => {
    const CAMPI_BACHECA = {
        // Senza `altro_palazzo`: la riga dell'altro palazzo nel vuoto non c'è più (decisione 1538 (8), tappa 16).
        paginaBacheca: ['palazzi', 'scelto', 'registra_aperture', 'filtro', 'cerca', 'priorita', 'ordine', 'conteggi', 'comunicazioni', 'precedenti_url', 'avvisi_href', 'nuova_href', 'conteggi_menu'],
        riga: ['id', 'titolo', 'giorno', 'mese', 'in_evidenza', 'priorita', 'da_confermare', 'nuova', 'solo_per_te', 'palazzi', 'allegati', 'commenti', 'href'],
        paginaComunicazione: ['comunicazione', 'allegati', 'chiedi_presa_visione', 'lettura', 'presa_visione_url', 'destinatari', 'registra_aperture', 'discussione', 'bacheca_href', 'modifica_href', 'oggi', 'conteggi_menu'],
        comunicazione: ['id', 'titolo', 'testo', 'giorno', 'ora', 'palazzo', 'in_evidenza', 'priorita', 'solo_per_te'],
        allegato: ['id', 'nome', 'tipo', 'peso', 'scarica_url'],
        lettura: ['apertura', 'puo_confermare', 'presa_visione'],
        commento: ['id', 'autore', 'sigla', 'dello_studio', 'tuo', 'giorno', 'ora', 'testo', 'in_attesa', 'modifica_url', 'elimina_url'],
        discussione: ['tipo', 'aperta', 'moderata', 'commenti', 'manda_url'],
    };
    const ordinati = (o: object) => Object.keys(o).sort();
    const attesiBacheca = (k: keyof typeof CAMPI_BACHECA) => [...CAMPI_BACHECA[k]].sort();

    test('gli stessi nove casi e gli stessi palazzi di «La mia posizione»; oggi è il 22/11/2026', () => {
        expect(OGGI_DELLA_BACHECA).toBe('2026-11-22');
        expect(Object.keys(datiDellaBacheca.casi)).toEqual(CASI);
        for (const nome of CASI) {
            const pagina = bachecaDelCaso(nome);
            const posizione = paginaDelCaso(nome);

            expect(ordinati(pagina), nome).toEqual(attesiBacheca('paginaBacheca'));
            expect(pagina.palazzi, nome).toEqual(posizione.palazzi);
            expect(pagina.scelto, nome).toBe(posizione.palazzi[0].id);
            expect(pagina.conteggi_menu, nome).toEqual(conteggiDelCaso(nome));
            expect(Object.keys(datiDellaBacheca.casi[nome as keyof typeof datiDellaBacheca.casi].palazzi).map(Number), nome).toEqual(posizione.palazzi.map((p) => p.id));
        }
    });

    test('solo palazzi della persona (Coda 668), ordine (in evidenza poi dalla più recente), conteggi uguali all\'elenco e letture coerenti', () => {
        for (const nome of CASI) {
            const nomiPalazzi = paginaDelCaso(nome).palazzi.map((p) => p.nome);
            for (const palazzo of paginaDelCaso(nome).palazzi) {
                const pagina = bachecaDelCaso(nome, { condominio: palazzo.id, pagina: 5 });
                expect(pagina.conteggi.tutte, `${nome} ${palazzo.id}`).toBe(pagina.comunicazioni.length);
                expect(pagina.conteggi.da_confermare, `${nome} ${palazzo.id}`).toBe(pagina.comunicazioni.filter((c) => c.da_confermare).length);
                if (pagina.registra_aperture) {
                    expect(pagina.conteggi.nuove, `${nome} ${palazzo.id}`).toBe(pagina.comunicazioni.filter((c) => c.nuova === true).length);
                } else {
                    expect(pagina.conteggi.nuove, `${nome} ${palazzo.id}`).toBeNull();
                }

                for (let i = 0; i < pagina.comunicazioni.length; i++) {
                    const riga = pagina.comunicazioni[i];
                    expect(ordinati(riga), `${nome} ${riga.id}`).toEqual(attesiBacheca('riga'));
                    expect(riga.id >= 991001, String(riga.id)).toBe(true);
                    expect(riga.href, String(riga.id)).toBe(`/user/comunicazioni/${riga.id}`);
                    expect(riga.mese, String(riga.id)).toBe(riga.giorno.slice(0, 7));
                    expect([null, 'importante', 'urgente'], String(riga.id)).toContain(riga.priorita);
                    expect(riga.nuova === null, `${nome} ${riga.id}`).toBe(!pagina.registra_aperture);
                    expect(riga.palazzi.length, `${nome} ${riga.id}`).toBeGreaterThan(0);
                    for (const p of riga.palazzi) {
                        expect(nomiPalazzi, `${nome} ${riga.id}`).toContain(p);
                    }
                    if (i > 0) {
                        const prima = pagina.comunicazioni[i - 1];
                        if (prima.in_evidenza === riga.in_evidenza) {
                            expect(prima.giorno >= riga.giorno, `${nome}: ${prima.id} prima di ${riga.id}`).toBe(true);
                        } else {
                            expect(prima.in_evidenza && !riga.in_evidenza, `${nome}: ${prima.id} prima di ${riga.id}`).toBe(true);
                        }
                    }

                    const scheda = comunicazioneDelCaso(nome, riga.id);
                    expect(ordinati(scheda), `${nome} scheda ${riga.id}`).toEqual(attesiBacheca('paginaComunicazione'));
                    expect(ordinati(scheda.comunicazione), `${nome} com ${riga.id}`).toEqual(attesiBacheca('comunicazione'));
                    expect(ordinati(scheda.lettura), `${nome} lettura ${riga.id}`).toEqual(attesiBacheca('lettura'));
                    expect(nomiPalazzi, `${nome} palazzo scheda ${riga.id}`).toContain(scheda.comunicazione.palazzo);
                    for (const p of scheda.destinatari.palazzi) {
                        expect(nomiPalazzi, `${nome} dest ${riga.id}`).toContain(p);
                    }
                    // Niente puo_confermare dove c'è già la presa visione o senza chiedi_presa_visione.
                    if (scheda.lettura.presa_visione !== null || !scheda.chiedi_presa_visione) {
                        expect(scheda.lettura.puo_confermare, `${nome} ${riga.id}`).toBe(false);
                        expect(scheda.presa_visione_url, `${nome} ${riga.id}`).toBeNull();
                    }
                    if (scheda.lettura.puo_confermare) {
                        expect(scheda.presa_visione_url, `${nome} ${riga.id}`).toBe(`/user/comunicazioni/${riga.id}/presa-visione`);
                    }
                    for (const allegato of scheda.allegati) {
                        expect(ordinati(allegato), `${riga.id} allegato ${allegato.id}`).toEqual(attesiBacheca('allegato'));
                        expect(allegato.id >= 991301, String(allegato.id)).toBe(true);
                        expect(['pdf', 'immagine']).toContain(allegato.tipo);
                    }
                    if (scheda.discussione !== null) {
                        expect(ordinati(scheda.discussione), `${riga.id} discussione`).toEqual(attesiBacheca('discussione'));
                        expect(scheda.discussione.aperta ? scheda.discussione.manda_url !== null : scheda.discussione.manda_url === null).toBe(true);
                        for (const commento of scheda.discussione.commenti) {
                            expect(ordinati(commento), `${riga.id} commento ${commento.id}`).toEqual(attesiBacheca('commento'));
                            expect(commento.id >= 991201, String(commento.id)).toBe(true);
                            if (commento.in_attesa) {
                                expect(commento.tuo, String(commento.id)).toBe(true);
                            }
                        }
                    }
                }
            }
        }
    });

    test('i casi della bozza: Mario (14, 1 da confermare, 2 nuove, precedenti), confermata, due palazzi senza aperture, palazzo vuoto con altro palazzo, vuoto singolo', () => {
        const mario = bachecaDelCaso('con_assemblea');
        expect(mario.registra_aperture).toBe(true);
        expect(mario.conteggi).toEqual({ tutte: 14, da_confermare: 1, nuove: 2, urgenti: 1 });
        expect(mario.comunicazioni).toHaveLength(10);
        expect(mario.precedenti_url).not.toBeNull();
        expect(bachecaDelCaso('con_assemblea', { pagina: 2 }).comunicazioni).toHaveLength(14);
        expect(bachecaDelCaso('con_assemblea', { pagina: 2 }).precedenti_url).toBeNull();
        expect(mario.comunicazioni[0]).toMatchObject({ id: 991001, in_evidenza: true, da_confermare: true, priorita: 'importante', allegati: 2, commenti: 3 });
        expect(bachecaDelCaso('con_assemblea', { cerca: 'cancello' }).comunicazioni).toHaveLength(0);

        const confermata = comunicazioneDelCaso('niente_da_fare', 991001);
        expect(confermata.lettura.presa_visione).toEqual({ il: '22/11/2026', alle: '18:40' });
        expect(confermata.lettura.puo_confermare).toBe(false);
        expect(bachecaDelCaso('niente_da_fare', { filtro: 'da_confermare' }).comunicazioni).toHaveLength(0);

        const due = bachecaDelCaso('due_palazzi');
        expect(due.registra_aperture).toBe(false);
        expect(due.conteggi.nuove).toBeNull();
        expect(due.comunicazioni[0]).toMatchObject({ id: 991011, palazzi: ['Condominio dei Tigli', 'Condominio delle Magnolie'], nuova: null });

        const tutti = bachecaDelCaso('tutti');
        expect(tutti.comunicazioni).toHaveLength(0);
        expect(tutti).not.toHaveProperty('altro_palazzo');

        const vuoto = bachecaDelCaso('in_regola');
        expect(vuoto.comunicazioni).toHaveLength(0);
        expect(vuoto).not.toHaveProperty('altro_palazzo');
    });

    test('i collegamenti della Casa portano a schede della Bacheca che esistono nel caso, con gli stessi titoli', () => {
        for (const nome of CASI) {
            const casa = casaDelCaso(nome);
            for (const cosa of casa.da_fare.filter((c) => c.tipo === 'conferma')) {
                const href = cosa.azioni[0].href!;
                const match = href.match(/^\/user\/comunicazioni\/(\d+)$/);
                expect(match, `${nome} ${cosa.id}`).not.toBeNull();
                const id = Number(match![1]);
                expect(ID_DELLE_COMUNICAZIONI, `${nome} ${id}`).toContain(id);
                const scheda = comunicazioneDelCaso(nome, id);
                expect(scheda.comunicazione.titolo, `${nome} ${id}`).toBe(cosa.titolo);
                expect(scheda.chiedi_presa_visione, `${nome} ${id}`).toBe(true);
            }
            for (const palazzo of casa.palazzi) {
                const righeCasa = casaDelPalazzo(palazzo.id).bacheca ?? [];
                for (const riga of righeCasa) {
                    const scheda = comunicazioneDelCaso(nome, riga.id);
                    expect(riga.href, `${nome} ${riga.id}`).toBe(`/user/comunicazioni/${riga.id}`);
                    expect(scheda.comunicazione.titolo, `${nome} ${riga.id}`).toBe(riga.titolo);
                }
            }
        }
        expect(casaDelCaso('con_assemblea').da_fare.find((c) => c.tipo === 'conferma')!.azioni[0].href).toBe('/user/comunicazioni/991001');
    });
});
