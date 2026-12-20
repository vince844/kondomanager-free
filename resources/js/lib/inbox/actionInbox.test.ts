// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
/**
 * I calcoli e le frasi dell'Action inbox, fuori dalla pagina e senza Chart.js: le frasi delle card, i giorni della riga, le schede, l'ordine, i gruppi
 * dell'elenco con «e altri N» e «Mostrati N di M», i filtri attivi, i dati e le opzioni dei due grafici, le descrizioni per chi non vede i grafici, la card
 * «Sei mesi» mentre i condomini arrivano.
 */
import { describe, expect, test } from 'vitest';
import {
    FASCE_DEL_GRAFICO, FASCE_IN_ARRIVO_DEL_GRAFICO, TIPI_SENZA_SCADENZA, conLUltimoClic, filtriInContrasto, FASCE_SCADUTE_DEL_GRAFICO, ORDINI, RIGHE_SENZA_SCADENZA, SCALA_DELLE_FASCE, SCHEDE, aspettoDelTipo, chiaveSenzaScadenza, datiEta, datiTipi, descrizioneEta, descrizioneTipi, filtriAttivi, opzioniEta, opzioniTipi, pluginCifre,
    parametri, righeConIGruppi, senzaIlCompito, testoDellaData, testoEAltri, testoMostrati, testoSottoIlGrafico, testoQuando,
    titoloDelGruppo,
    type Grafici, type RigaCompito,
} from './actionInbox';

const fasce = { oltre_90: 'rgb(153, 27, 27)', da_31_a_90: 'rgb(220, 38, 38)', ultimi_30: 'rgb(248, 113, 113)', prossimi_7: 'rgb(3, 105, 161)', fra_8_e_30: 'rgb(56, 189, 248)' };
const colori = { fasce, barre: 'rgba(15, 23, 42, 0.72)',
    testo: 'rgb(100, 116, 139)', griglia: 'rgb(226, 232, 240)', cifre: 'rgb(15, 23, 42)', grigio: 'rgb(148, 163, 184)', fondo: 'rgb(255, 255, 255)' };

const grafici: Grafici = {
    eta: [
        { chiave: 'oltre_90', etichetta: 'oltre 90 giorni fa', valore: 52, scaduti: true },
        { chiave: 'da_31_a_90', etichetta: 'da 31 a 90 giorni', valore: 47, scaduti: true },
        { chiave: 'ultimi_30', etichetta: 'ultimi 30 giorni', valore: 8, scaduti: true },
        { chiave: 'prossimi_7', etichetta: 'prossimi 7 giorni', valore: 0, scaduti: false },
        { chiave: 'fra_8_e_30', etichetta: 'fra 8 e 30 giorni', valore: 6, scaduti: false },
    ],
    tipi: [
        { tipo: 'controllo_incassi', etichetta: 'Verifica incassi', valore: 51 },
        { tipo: 'emissione_rata', etichetta: 'Emissione rate', valore: 33 },
        { tipo: 'versamento_ritenuta', etichetta: 'F24', valore: 10 },
    ],
    fuori: { bonifici: 0, oltre_30: 0 },
};

describe('le frasi della riga', () => {
    test('i giorni della riga: «da 322 giorni», «da ieri», «oggi», «domani», «fra 12 giorni»', () => {
        expect(testoQuando(-322)).toBe('da 322 giorni');
        expect(testoQuando(-1)).toBe('da ieri');
        expect(testoQuando(0)).toBe('oggi');
        expect(testoQuando(1)).toBe('domani');
        expect(testoQuando(12)).toBe('fra 12 giorni');
    });

    test('la data di una segnalazione dice quando è stata aperta: non ha una scadenza', () => {
        expect(testoDellaData({ gruppo: 'segnalazioni', giorno: '2026-02-22' })).toBe('aperta il 22/02/2026');
        expect(testoDellaData({ gruppo: 'scaduti', giorno: '2025-12-29' })).toBe('29/12/2025');
    });

    test('ogni tipo ha l\'icona e il colore; un tipo che non c\'è ha quelli di serie', () => {
        expect(aspettoDelTipo('emissione_rata').icona).toBe('emissione');
        expect(aspettoDelTipo('controllo_incassi').icona).toBe('incassi');
        expect(aspettoDelTipo('qualcosa').icona).toBe('scadenza');
        // L'avviso di un errore (1.12.0-beta.14): l'icona dell'errore, in rosso.
        expect(aspettoDelTipo('errore_avvisato').icona).toBe('errore');
        expect(aspettoDelTipo('errore_avvisato').colore).toContain('rose');
        expect(aspettoDelTipo('qualcosa').colore).toContain('dark:');
    });
});

describe('le schede, l\'ordine e i gruppi dell\'elenco', () => {
    const riga = (id: number, gruppo: RigaCompito['gruppo']) => ({ id, gruppo }) as RigaCompito;

    test('le schede «Tutti / Scaduti / In arrivo» con il loro filtro per data; l\'ordine con i suoi nomi', () => {
        expect(SCHEDE.map((s) => [s.chiave, s.etichetta, s.quando])).toEqual([['tutti', 'Tutti', null], ['scaduti', 'Scaduti', 'scaduti'], ['in_arrivo', 'In arrivo', 'in_arrivo']]);
        expect(ORDINI.map((o) => o.etichetta)).toEqual(['I più vecchi prima', 'I più recenti prima', 'Per condominio']);
        expect(ORDINI[0].valore).toBe('vecchi');
    });

    test('la testata del gruppo davanti alla sua prima riga, con il numero del server', () => {
        const voci = righeConIGruppi([riga(2, 'scaduti'), riga(3, 'scaduti'), riga(5, 'segnalazioni'), riga(1, 'bonifici'), riga(4, 'avanti')],
            { scaduti: 107, segnalazioni: 7, bonifici: 1, avanti: 6 });

        expect(voci.map((v) => (v.tipo === 'gruppo' ? `${v.gruppo}:${v.numero}` : v.riga.id))).toEqual(['scaduti:107', 2, 3, 'segnalazioni:7', 5, 'bonifici:1', 1, 'avanti:6', 4]);
        expect(titoloDelGruppo('scaduti')).toBe('Scaduti');
        expect(titoloDelGruppo('segnalazioni')).toBe('Segnalazioni aperte');
        expect(titoloDelGruppo('bonifici')).toBe('Bonifici da verificare');
        expect(titoloDelGruppo('avanti')).toBe('Più avanti');
    });

    test('«e altri 100 scaduti», «e un altro scaduto»; «Mostrati 9 di 113»', () => {
        expect(testoEAltri('scaduti', 100)).toBe('e altri 100 scaduti');
        expect(testoEAltri('scaduti', 1)).toBe('e un altro scaduto');
        expect(testoEAltri('avanti', 4)).toBe('e altri 4 più avanti');
        expect(testoEAltri('bonifici', 3)).toBe('e altri 3 bonifici da verificare');
        expect(testoEAltri('bonifici', 1)).toBe('e un altro bonifico da verificare');
        expect(testoEAltri('segnalazioni', 4)).toBe('e altre 4 segnalazioni aperte');
        expect(testoEAltri('segnalazioni', 1)).toBe('e un\'altra segnalazione aperta');
        expect(testoMostrati(9, 113)).toBe('Mostrati 9 di 113');
        expect(testoMostrati(1, 1)).toBe('Mostrato 1 di 1');
    });

    test('i parametri dell\'indirizzo senza i vuoti e senza l\'ordine di serie', () => {
        expect(parametri({ quando: 'scaduti', tipo: null, cerca: null, ordine: 'vecchi', condominio_id: 4 })).toEqual({ quando: 'scaduti', condominio_id: 4 });
        expect(parametri({ quando: null, tipo: 'emissione_rata', cerca: 'rossi', ordine: 'recenti', condominio_id: null })).toEqual({ tipo: 'emissione_rata', cerca: 'rossi', ordine: 'recenti' });
    });
});

describe('i filtri attivi', () => {
    test('dicono che cosa filtra dentro la scheda, nelle parole delle barre e dei tipi; la scheda e la ricerca si vedono da sé', () => {
        expect(filtriAttivi({ quando: 'scaduti', tipo: 'emissione_rata', cerca: 'rossi' }, grafici)).toEqual([{ chiave: 'tipo', testo: 'Emissione rate' }]);
        // Il nome del tipo arriva dal server, anche quando il grafico non ha il tipo.
        expect(filtriAttivi({ quando: 'da_31_a_90', tipo: 'verifica_pagamento', tipo_nome: 'Bonifici segnalati', cerca: null }, grafici)).toEqual([
            { chiave: 'quando', testo: 'Da 31 a 90 giorni' }, { chiave: 'tipo', testo: 'Bonifici segnalati' },
        ]);
        expect(filtriAttivi({ quando: 'prossimi_7', tipo: 'segnalazione_guasto', tipo_nome: 'Segnalazioni', cerca: null }, grafici)).toEqual([
            { chiave: 'quando', testo: 'Prossimi 7 giorni' }, { chiave: 'tipo', testo: 'Segnalazioni' },
        ]);
        expect(filtriAttivi({ quando: null, tipo: null, cerca: null }, grafici)).toEqual([]);
    });
});

describe('il grafico «Da quanto aspettano»', () => {
    test('cinque barre, rosse gli scaduti e azzurre quelle in arrivo, più scure dove è più urgente (la 984); con una barra scelta le altre si attenuano', () => {
        expect(FASCE_DEL_GRAFICO).toEqual(['oltre_90', 'da_31_a_90', 'ultimi_30', 'prossimi_7', 'fra_8_e_30']);
        const d = datiEta(grafici, colori, null);
        // Le etichette su due righe, senza abbreviazioni.
        expect(d.labels).toEqual([['oltre 90', 'giorni fa'], ['da 31 a 90', 'giorni fa'], ['ultimi', '30 giorni'], ['prossimi', '7 giorni'], ['fra 8 e', '30 giorni']]);
        // Due serie impilate: gli scaduti o in arrivo, e le righe dei compiti senza scadenza (qui nessuno).
        expect(d.datasets).toHaveLength(2);
        expect(d.datasets.map((x) => x.stack)).toEqual(['eta', 'eta']);
        expect(d.datasets[0].data).toEqual([52, 47, 8, 0, 6]);
        expect(d.datasets[0].backgroundColor).toEqual([fasce.oltre_90, fasce.da_31_a_90, fasce.ultimi_30, fasce.prossimi_7, fasce.fra_8_e_30]);
        expect(d.datasets[1].data).toEqual([0, 0, 0, 0, 0]);
        // Senza righe sopra, ogni barra ha gli angoli tondi in cima.
        expect((d.datasets[0].borderRadius as Array<{ topLeft: number }>).map((r) => r.topLeft)).toEqual([6, 6, 6, 6, 6]);

        const scelta = datiEta(grafici, colori, 'da_31_a_90').datasets[0].backgroundColor as string[];
        expect(scelta[1]).toBe(fasce.da_31_a_90);
        expect(scelta[0]).toMatch(/^rgba\(153, 27, 27, 0\.3/);
    });

    test('più scuro, più urgente (la 984): nel tema chiaro il rosso più vecchio e l\'azzurro più vicino sono i più scuri; nel tema scuro la scala si rovescia', () => {
        const luce = (c: string) => c.match(/\d+/g)!.map(Number).reduce((a, b) => a + b, 0);
        const scala = (tema: 'chiaro' | 'scuro', fasce: readonly string[]) => fasce.map((f) => luce(SCALA_DELLE_FASCE[tema][f]));
        const cresce = (v: number[]) => v.every((x, i) => i === 0 || x > v[i - 1]);
        expect(SCALA_DELLE_FASCE.chiaro).toEqual(fasce);
        expect([...FASCE_SCADUTE_DEL_GRAFICO, ...FASCE_IN_ARRIVO_DEL_GRAFICO]).toEqual(FASCE_DEL_GRAFICO);
        expect(cresce(scala('chiaro', FASCE_SCADUTE_DEL_GRAFICO))).toBe(true);
        expect(cresce(scala('chiaro', FASCE_IN_ARRIVO_DEL_GRAFICO))).toBe(true);
        expect(cresce(scala('scuro', FASCE_SCADUTE_DEL_GRAFICO).reverse())).toBe(true);
        expect(cresce(scala('scuro', FASCE_IN_ARRIVO_DEL_GRAFICO).reverse())).toBe(true);
        // Le righe: la riga si stacca dal fondo in tutti e due i temi.
        expect(luce(RIGHE_SENZA_SCADENZA.chiaro.riga)).toBeLessThan(luce(RIGHE_SENZA_SCADENZA.chiaro.fondo));
        expect(luce(RIGHE_SENZA_SCADENZA.scuro.riga)).toBeGreaterThan(luce(RIGHE_SENZA_SCADENZA.scuro.fondo));
    });

    test('le opzioni: nessuna legenda, la cifra sopra ogni barra, cifre italiane, scritte di 12 px, un clic sceglie la barra', () => {
        let scelta: number | null = null;
        const o = opzioniEta(grafici, colori, (i) => { scelta = i; });
        expect(o.plugins.legend.display).toBe(false);
        expect(o.scales.y.ticks.font.size).toBeGreaterThanOrEqual(11);
        expect(o.scales.x.ticks.font.size).toBeGreaterThanOrEqual(11);
        expect(o.scales.x.ticks.maxRotation).toBe(0);
        expect(o.scales.x.ticks.autoSkip).toBe(false);
        expect(o.scales.y.ticks.callback(1200)).toBe('1.200');
        // Niente riquadro al passaggio del mouse (la 1007 del registro): copriva le barre vicine e rendeva difficile il clic.
        expect(o.plugins.tooltip.enabled).toBe(false);
        o.onClick({} as never, [{ index: 3 }] as never);
        expect(scelta).toBe(3);
        o.onClick({} as never, [] as never);
        expect(scelta).toBe(3);
        // Le righe stanno impilate sul rosso.
        expect(o.scales.x.stacked).toBe(true);
        expect(o.scales.y.stacked).toBe(true);
    });

    test('la descrizione dice ogni barra, con le parole; la riga sotto il grafico dice che cosa è a righe, con la parola della chiave, e i compiti più avanti, che restano fuori', () => {
        expect(descrizioneEta(grafici)).toBe('Compiti per data: 52 scaduti da oltre 90 giorni, 47 da 31 a 90 giorni, 8 negli ultimi 30 giorni, nessuno nei prossimi 7 giorni, 6 fra 8 e 30 giorni.');
        expect(testoSottoIlGrafico({ bonifici: 0, oltre_30: 0 })).toBe('');
        expect(testoSottoIlGrafico({ segnalazioni: 7, bonifici: 3, oltre_30: 12 })).toBe('Senza scadenza: 7 segnalazioni e 3 bonifici; fuori dal grafico, 12 compiti fra più di 30 giorni.');
        expect(testoSottoIlGrafico({ bonifici: 1, oltre_30: 0 })).toBe('Senza scadenza: 1 bonifico.');
        expect(testoSottoIlGrafico({ segnalazioni: 1, bonifici: 0, oltre_30: 4 })).toBe('Senza scadenza: 1 segnalazione; fuori dal grafico, 4 compiti fra più di 30 giorni.');
        expect(testoSottoIlGrafico({ bonifici: 0, oltre_30: 1 })).toBe('Non è nel grafico: 1 compito fra più di 30 giorni.');
        expect(testoSottoIlGrafico({ bonifici: 0, oltre_30: 5 })).toBe('Non sono nel grafico: 5 compiti fra più di 30 giorni.');
    });
});

describe('i compiti senza scadenza nel grafico «Da quanto aspettano» (la 982 del registro delle decisioni)', () => {
    const conIGrigi: Grafici = {
        ...grafici,
        eta: grafici.eta.map((b, i) => ({ ...b, senza_scadenza: [5, 3, 16, 0, 0][i] })),
        fuori: { segnalazioni: 13, bonifici: 0, da_moderare: 11, oltre_30: 0 },
    };

    test('le righe stanno sopra il rosso, staccate di 2 pixel nel colore della card; gli angoli tondi passano al pezzo più alto', () => {
        const d = datiEta(conIGrigi, colori, null);
        expect(d.datasets[1].data).toEqual([5, 3, 16, 0, 0]);
        expect(d.datasets[1].backgroundColor).toEqual([colori.grigio, colori.grigio, colori.grigio, colori.grigio, colori.grigio]);
        expect(d.datasets[1].borderWidth).toEqual({ top: 0, right: 0, left: 0, bottom: 2 });
        expect(d.datasets[1].borderColor).toBe(colori.fondo);
        // Il rosso sotto le righe è piatto in cima; senza righe sopra resta tondo.
        expect((d.datasets[0].borderRadius as Array<{ topLeft: number }>).map((r) => r.topLeft)).toEqual([0, 0, 0, 6, 6]);
    });

    test('scelto un pezzo a righe, il rosso e gli altri pezzi a righe si attenuano; scelta una fascia, le righe si attenuano', () => {
        const grigio = datiEta(conIGrigi, colori, chiaveSenzaScadenza('ultimi_30'));
        expect((grigio.datasets[1].backgroundColor as string[])[2]).toBe(colori.grigio);
        expect((grigio.datasets[1].backgroundColor as string[])[0]).toMatch(/^rgba\(148, 163, 184, 0\.3/);
        expect((grigio.datasets[0].backgroundColor as string[])[2]).toMatch(/^rgba\(248, 113, 113, 0\.3/);

        const rosso = datiEta(conIGrigi, colori, 'ultimi_30');
        expect((rosso.datasets[0].backgroundColor as string[])[2]).toBe(fasce.ultimi_30);
        expect((rosso.datasets[1].backgroundColor as string[])[2]).toMatch(/^rgba\(148, 163, 184, 0\.3/);
    });

    test('un clic sulle righe dà la serie 1', () => {
        const scelte: Array<[number, number]> = [];
        const o = opzioniEta(conIGrigi, colori, (i, s) => { scelte.push([i, s]); });
        o.onClick({} as never, [{ index: 2, datasetIndex: 1 }] as never);
        o.onClick({} as never, [{ index: 0, datasetIndex: 0 }] as never);
        expect(scelte).toEqual([[2, 1], [0, 0]]);
        expect(chiaveSenzaScadenza('oltre_90')).toBe('senza_scadenza_oltre_90');
    });

    test('la descrizione per chi non vede il grafico dice anche le righe; il filtro ha il suo nome sopra l\'elenco', () => {
        expect(descrizioneEta(conIGrigi)).toBe('Compiti per data: 52 scaduti da oltre 90 giorni, 47 da 31 a 90 giorni, 8 negli ultimi 30 giorni, nessuno nei prossimi 7 giorni, '
            + '6 fra 8 e 30 giorni. Senza scadenza: 5 arrivati oltre 90 giorni fa, 3 arrivati da 31 a 90 giorni fa, 16 arrivati negli ultimi 30 giorni.');
        expect(testoSottoIlGrafico(conIGrigi.fuori)).toBe('Senza scadenza: 13 segnalazioni e 11 da moderare.');
        expect(filtriAttivi({ quando: 'senza_scadenza_ultimi_30', tipo: null, cerca: null }, conIGrigi)).toEqual([{ chiave: 'quando', testo: 'Senza scadenza, ultimi 30 giorni' }]);
    });

    test('le righe vere del grafico (un disegno della tela) e le loro attenuate si usano come sono; senza le attenuate, il disegno resta pieno', () => {
        const righe = { disegno: 'pieno' } as unknown as CanvasPattern;
        const tenui = { disegno: 'tenue' } as unknown as CanvasPattern;
        const scelta = chiaveSenzaScadenza('ultimi_30');
        expect((datiEta(conIGrigi, { ...colori, grigio: righe, grigioAttenuato: tenui }, scelta).datasets[1].backgroundColor as unknown[]).slice(0, 3)).toEqual([tenui, tenui, righe]);
        expect((datiEta(conIGrigi, { ...colori, grigio: righe }, scelta).datasets[1].backgroundColor as unknown[])[0]).toBe(righe);
    });

    test('nessun riquadro al passaggio del mouse, in nessuno dei due grafici (la 1007 del registro, che toglie quello della 984)', () => {
        expect(opzioniEta(conIGrigi, colori, () => undefined).plugins.tooltip).toEqual({ enabled: false });
        expect(opzioniTipi(conIGrigi, colori, () => undefined).plugins.tooltip).toEqual({ enabled: false });
    });

    test('la cifra sopra la barra è il totale, sopra il pezzo più alto', () => {
        const scritte: Array<[string, number, number]> = [];
        const ctx = { save: () => undefined, restore: () => undefined, fillText: (t: string, x: number, y: number) => { scritte.push([t, x, y]); } } as unknown as CanvasRenderingContext2D;
        const meta = [
            { data: [{ x: 10, y: 100 }, { x: 20, y: 150 }] },
            { data: [{ x: 10, y: 60 }, { x: 20, y: 150 }] },
        ];
        pluginCifre(false, 'rgb(0, 0, 0)').afterDatasetsDraw({ ctx, data: { datasets: [{ data: [40, 7] }, { data: [12, 0] }] }, getDatasetMeta: (i) => meta[i] });
        expect(scritte).toEqual([['52', 10, 56], ['7', 20, 146]]);
    });
});

describe('il grafico «Per tipo»', () => {
    test('le barre orizzontali nel colore del testo, i tipi con più compiti prima; la scelta piena, le altre attenuate; la descrizione', () => {
        const d = datiTipi(grafici, colori, null);
        expect(d.labels).toEqual(['Verifica incassi', 'Emissione rate', 'F24']);
        expect(d.datasets[0].data).toEqual([51, 33, 10]);
        expect(d.datasets[0].backgroundColor).toEqual([colori.barre, colori.barre, colori.barre]);
        const scelta = datiTipi(grafici, colori, 'emissione_rata').datasets[0].backgroundColor as string[];
        expect(scelta[1]).toBe(colori.cifre);
        expect(scelta[0]).toBe('rgba(15, 23, 42, 0.3)');

        const o = opzioniTipi(grafici, colori, () => undefined);
        expect(o.indexAxis).toBe('y');
        expect(o.plugins.legend.display).toBe(false);
        expect(descrizioneTipi(grafici)).toBe('Compiti per tipo: Verifica incassi 51, Emissione rate 33, F24 10.');
    });
});

describe('il gruppo «Da moderare»', () => {
    test('il titolo del gruppo, «e altri N», la data «dal …»', () => {
        expect(titoloDelGruppo('da_moderare')).toBe('Da moderare');
        expect(testoEAltri('da_moderare', 1)).toBe('e un altro da moderare');
        expect(testoEAltri('da_moderare', 4)).toBe('e altri 4 da moderare');
        expect(testoDellaData({ gruppo: 'da_moderare', giorno: '2026-11-16' })).toBe('dal 16/11/2026');
    });

    test('le righe con le testate: il gruppo nuovo ha la sua, con il numero del server', () => {
        const r = (id: number, gruppo: string) => ({ id, gruppo }) as unknown as RigaCompito;
        const voci = righeConIGruppi([r(1, 'bonifici'), r(2, 'da_moderare'), r(3, 'da_moderare'), r(4, 'avanti')],
            { scaduti: 0, segnalazioni: 0, bonifici: 2, da_moderare: 5, avanti: 1 });

        expect(voci.filter((v) => v.tipo === 'gruppo').map((v) => (v as { titolo: string; numero: number }).titolo + ' ' + (v as { numero: number }).numero))
            .toEqual(['Bonifici da verificare 2', 'Da moderare 5', 'Più avanti 1']);
    });

    test('sotto il grafico dice anche i compiti da moderare, che sono a righe', () => {
        expect(testoSottoIlGrafico({ segnalazioni: 8, bonifici: 0, da_moderare: 3, oltre_30: 0 })).toBe('Senza scadenza: 8 segnalazioni e 3 da moderare.');
        expect(testoSottoIlGrafico({ bonifici: 0, da_moderare: 1, oltre_30: 0 })).toBe('Senza scadenza: 1 da moderare.');
    });

    test('il tipo ha la sua icona', () => {
        expect(aspettoDelTipo('da_moderare').icona).toBe('commento');
    });
});

describe('la risposta che toglie subito il compito (l\'aggiornamento ottimistico)', () => {
    const r = (id: number, gruppo: RigaCompito['gruppo']) => ({ id, gruppo }) as RigaCompito;
    const pagina = {
        tasks: { data: [r(1, 'scaduti'), r(2, 'scaduti'), r(3, 'avanti')], total: 40 },
        anteprima: [{ gruppo: 'scaduti' as const, numero: 30, righe: [r(1, 'scaduti'), r(2, 'scaduti')] }, { gruppo: 'avanti' as const, numero: 1, righe: [r(3, 'avanti')] }],
        gruppi: { scaduti: 30, segnalazioni: 0, bonifici: 0, da_moderare: 0, avanti: 10 },
    };

    test('via dalle righe e dall\'anteprima, con un numero in meno nel suo gruppo e nel totale', () => {
        const dopo = senzaIlCompito(pagina, 2);
        expect(dopo.tasks).toEqual({ data: [r(1, 'scaduti'), r(3, 'avanti')], total: 39 });
        expect(dopo.anteprima!.map((g) => [g.gruppo, g.numero, g.righe.map((x) => x.id)])).toEqual([['scaduti', 29, [1]], ['avanti', 1, [3]]]);
        expect(dopo.gruppi).toMatchObject({ scaduti: 29, avanti: 10 });
        // La pagina di prima non cambia: Inertia la rimette se il server rifiuta.
        expect(pagina.tasks.data).toHaveLength(3);
    });

    test('un gruppo dell\'anteprima che resta senza compiti sparisce; un compito che non c\'è non cambia niente', () => {
        expect(senzaIlCompito(pagina, 3).anteprima!.map((g) => g.gruppo)).toEqual(['scaduti']);
        expect(senzaIlCompito(pagina, 99)).toEqual({});
        // Nelle schede l'anteprima è vuota: resta vuota, e il compito esce dalle righe.
        expect(senzaIlCompito({ ...pagina, anteprima: [] }, 1)).toMatchObject({ anteprima: [], tasks: { total: 39 } });
    });
});

describe('due filtri che non possono stare insieme (la 985 del registro delle decisioni)', () => {
    test('una data con un tipo senza scadenza, o un pezzo a righe con un tipo che una scadenza ce l\'ha, non trovano mai niente', () => {
        expect(TIPI_SENZA_SCADENZA).toEqual(['email_ferme', 'segnalazione_guasto', 'verifica_pagamento', 'da_moderare']);
        for (const quando of ['scaduti', 'in_arrivo', 'oltre_90', 'da_31_a_90', 'ultimi_30', 'prossimi_7', 'fra_8_e_30']) {
            for (const tipo of TIPI_SENZA_SCADENZA) expect(filtriInContrasto(quando, tipo)).toBe(true);
            expect(filtriInContrasto(quando, 'controllo_incassi')).toBe(false);
        }
        expect(filtriInContrasto('senza_scadenza_ultimi_30', 'controllo_incassi')).toBe(true);
        expect(filtriInContrasto('senza_scadenza_ultimi_30', 'da_moderare')).toBe(false);
        expect(filtriInContrasto(null, 'da_moderare')).toBe(false);
        expect(filtriInContrasto('scaduti', null)).toBe(false);
    });

    test('vince l\'ultimo clic: un tipo spegne la data, una data spegne il tipo; il resto passa com\'è', () => {
        expect(conLUltimoClic({ quando: 'prossimi_7', tipo: null }, { tipo: 'da_moderare' })).toEqual({ tipo: 'da_moderare', quando: null });
        expect(conLUltimoClic({ quando: null, tipo: 'segnalazione_guasto' }, { quando: 'scaduti' })).toEqual({ quando: 'scaduti', tipo: null });
        expect(conLUltimoClic({ quando: 'senza_scadenza_oltre_90', tipo: null }, { tipo: 'controllo_incassi' })).toEqual({ tipo: 'controllo_incassi', quando: null });
        expect(conLUltimoClic({ quando: 'da_moderare_x', tipo: 'controllo_incassi' }, { cerca: 'rossi' })).toEqual({ cerca: 'rossi' });
        // Le combinazioni possibili restano, e così lo spegnere un filtro.
        expect(conLUltimoClic({ quando: null, tipo: 'controllo_incassi' }, { quando: 'prossimi_7' })).toEqual({ quando: 'prossimi_7' });
        expect(conLUltimoClic({ quando: 'senza_scadenza_ultimi_30', tipo: null }, { tipo: 'segnalazione_guasto' })).toEqual({ tipo: 'segnalazione_guasto' });
        expect(conLUltimoClic({ quando: 'prossimi_7', tipo: 'controllo_incassi' }, { tipo: null })).toEqual({ tipo: null });
    });
});

describe('il gruppo «Da decidere»', () => {
    test('il titolo del gruppo, «e altri N», la data «dal …»', () => {
        expect(titoloDelGruppo('da_decidere')).toBe('Da decidere');
        expect(testoEAltri('da_decidere', 1)).toBe('e un altro da decidere');
        expect(testoEAltri('da_decidere', 4)).toBe('e altri 4 da decidere');
        expect(testoDellaData({ gruppo: 'da_decidere', giorno: '2026-11-28' })).toBe('dal 28/11/2026');
    });

    test('sotto il grafico dice anche i compiti da decidere, a righe come gli altri senza scadenza, per primi', () => {
        expect(testoSottoIlGrafico({ da_decidere: 1, bonifici: 0, oltre_30: 0 })).toBe('Senza scadenza: 1 da decidere.');
        expect(testoSottoIlGrafico({ da_decidere: 2, segnalazioni: 1, bonifici: 0, oltre_30: 0 })).toBe('Senza scadenza: 2 da decidere e 1 segnalazione.');
    });
});
