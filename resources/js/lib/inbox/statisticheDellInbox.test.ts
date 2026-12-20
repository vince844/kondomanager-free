// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
/**
 * Il cassetto «Statistiche» dell'Action inbox fuori dal componente: i giorni per chiudere, la parte in tempo, le date del periodo e di una colonna, le
 * tessere, le descrizioni dei riquadri, le legende con i totali, le barre per tipo, e i dati e le opzioni dei grafici (le date una ogni due o quattro, il
 * suggerimento, i trattini delle colonne vuote, il disegno sulla linea dell'arretrato).
 */
import { describe, expect, test, vi } from 'vitest';
import {
    DESCRIZIONE, NOTA, PERIODI, RIQUADRI, TINTE, TITOLO, velato, colonneDeiNumeri, coloriDelleStatistiche, datiArretrato, datiArrivatiEChiusi, datiInTempo,
    descrizioneDelRiquadro, descrizioneDellArretrato, giorniTesto, larghezzaDelTipo, legenda, opzioniArretrato, opzioniBarre, passoDelleDate,
    percentualeInTempo, pluginArretrato, quandoDellaColonna, suggerimentoDelTipo, tessere, testoDelPeriodo,
    type ColonnaDelleStatistiche, type StatisticheDellInbox,
} from './statisticheDellInbox';

const tema = { testo: 'rgb(115, 115, 115)', griglia: 'rgb(237, 237, 237)', cifre: 'rgb(10, 10, 10)', sfondo: 'rgb(255, 255, 255)' };
const colori = coloriDelleStatistiche(false, tema);

const colonna = (etichetta: string, da: string, a: string, n: Partial<ColonnaDelleStatistiche> = {}): ColonnaDelleStatistiche => ({
    etichetta, da, a, arrivati: 0, chiusi: 0, inTempo: 0, inRitardo: 0, arretrato: 0, ...n,
});

/** Le ultime tre settimane di un periodo di 3 mesi (le prime dieci vuote), come le manda il server il 04/12/2026. */
function statistiche(n: Partial<StatisticheDellInbox> = {}): StatisticheDellInbox {
    const vuote = Array.from({ length: 10 }, (_, i) => colonna(`${i + 1} set`, `0${i % 9 + 1}/09/2026`, `0${i % 9 + 1}/09/2026`));

    return {
        periodo: '3m', oggi: '04/12/2026', aperti: 138, scaduti: 111, da: '07/09/2026', a: '04/12/2026',
        arrivati: 106, chiusi: 17, conScadenza: 14, inTempo: 11, mediana: 0,
        colonne: [
            ...vuote,
            colonna('16 nov', '16/11/2026', '22/11/2026', { arrivati: 24, chiusi: 3, inTempo: 2, inRitardo: 1, arretrato: 130 }),
            colonna('23 nov', '23/11/2026', '29/11/2026', { arrivati: 0, chiusi: 4, inTempo: 0, inRitardo: 0, arretrato: 126 }),
            colonna('30 nov', '30/11/2026', '04/12/2026', { arrivati: 12, chiusi: 0, arretrato: 138 }),
        ],
        tipi: [{ tipo: 'controllo_incassi', nome: 'Verifica incassi', chiusi: 1, mediana: 5 }, { tipo: 'da_moderare', nome: 'Da moderare', chiusi: 3, mediana: 0 }],
        condomini: [{ id: 3, nome: 'Condominio Via dei Tigli 51', aperti: 24, scaduti: 23, chiusi: 0, mediana: null }],
        ...n,
    };
}

describe('i testi', () => {
    test('il titolo, la descrizione, le linguette, i riquadri e la nota, come nella bozza', () => {
        expect(TITOLO).toBe('Statistiche');
        expect(DESCRIZIONE).toBe("I compiti di «Da fare»: quanti arrivano, quanti si chiudono e in quanto tempo.");
        expect(PERIODI.map((p) => p.etichetta)).toEqual(['Ultimi 3 mesi', 'Ultimi 12 mesi']);
        expect(Object.values(RIQUADRI)).toEqual(['Arrivati e chiusi', "L'arretrato", 'In tempo o in ritardo', 'Giorni per chiudere, per tipo', 'Per condominio']);
        expect(NOTA).toContain('le segnalazioni, i bonifici segnalati e i compiti da moderare stanno a parte');
    });

    test('i giorni per chiudere: «—», «in giornata», «1 giorno», «46 giorni», «2,5 giorni», «1.250 giorni»', () => {
        expect([null, undefined, 0, 1, 46, 2.5, 1250].map(giorniTesto)).toEqual(['—', '—', 'in giornata', '1 giorno', '46 giorni', '2,5 giorni', '1.250 giorni']);
    });

    test('la parte in tempo: arrotondata, o «—» se nessun compito chiuso aveva una scadenza', () => {
        expect(percentualeInTempo(11, 14)).toBe('79%');
        expect(percentualeInTempo(33, 108)).toBe('31%');
        expect(percentualeInTempo(0, 3)).toBe('0%');
        expect(percentualeInTempo(0, 0)).toBe('—');
    });

    test('le date del periodo con il condominio, e il suggerimento di una colonna', () => {
        expect(testoDelPeriodo({ da: '07/09/2026', a: '04/12/2026' }, null)).toBe('Dal 07/09/2026 al 04/12/2026 · Tutti i condomini');
        expect(testoDelPeriodo({ da: '01/01/2026', a: '04/12/2026' }, 'Via Roma 3')).toBe('Dal 01/01/2026 al 04/12/2026 · Via Roma 3');
        expect(quandoDellaColonna(colonna('7 set', '07/09/2026', '13/09/2026'), '3m')).toBe('dal 07/09 al 13/09');
        expect(quandoDellaColonna(colonna('giu', '01/06/2026', '30/06/2026'), '12m')).toBe('Giu 2026');
        expect(quandoDellaColonna(colonna('gen 2026', '01/01/2026', '31/01/2026'), '12m')).toBe('Gen 2026');
    });

    test('le descrizioni dei riquadri seguono il periodo; l\'arretrato dice gli aperti e gli scaduti di oggi quando ci sono', () => {
        expect(descrizioneDelRiquadro('arrivatiEChiusi', '3m')).toBe("Per settimana. Quando gli arrivati superano i chiusi, l'arretrato cresce.");
        expect(descrizioneDelRiquadro('arrivatiEChiusi', '12m')).toBe("Per mese. Quando gli arrivati superano i chiusi, l'arretrato cresce.");
        expect(descrizioneDelRiquadro('arretrato', '3m', { aperti: 1380, scaduti: 111 })).toBe('I compiti aperti alla fine di ogni settimana; oggi 1.380, 111 scaduti.');
        expect(descrizioneDelRiquadro('arretrato', '12m', null)).toBe('I compiti aperti alla fine di ogni mese.');
        expect(descrizioneDelRiquadro('perCondominio', '3m')).toBe('Aperti e scaduti adesso; chiusi e giorni per chiudere nel periodo.');
    });
});

describe('le tessere, le legende e le barre per tipo', () => {
    test('le quattro tessere: il numero da solo «0 giorni», la parte in tempo con il «su»', () => {
        expect(tessere(statistiche()).map((t) => [t.titolo, t.valore, t.sotto])).toEqual([
            ['Arrivati', '106', 'compiti nuovi'],
            ['Chiusi', '17', 'compiti chiusi'],
            ['Chiusi in tempo', '79%', '11 su 14 con una scadenza'],
            ['Per chiudere', '0 giorni', 'la metà dei compiti'],
        ]);
        expect(tessere(statistiche({ conScadenza: 0, inTempo: 0, mediana: null })).slice(2).map((t) => [t.valore, t.sotto]))
            .toEqual([['—', 'nessuno con una scadenza'], ['—', 'la metà dei compiti']]);
        expect(tessere(statistiche({ mediana: 46 }))[3].valore).toBe('46 giorni');
    });

    test('le legende con i totali del periodo; in ritardo sono quelli con una scadenza non chiusi in tempo', () => {
        expect(legenda(statistiche(), 'arrivatiEChiusi')).toEqual([{ chiave: 'blu', testo: 'Arrivati', totale: 106 }, { chiave: 'arancio', testo: 'Chiusi', totale: 17 }]);
        expect(legenda(statistiche(), 'inTempo')).toEqual([{ chiave: 'blu', testo: 'In tempo', totale: 11 }, { chiave: 'rosso', testo: 'In ritardo', totale: 3 }]);
        expect(colonneDeiNumeri('inTempo').map((c) => c.testo)).toEqual(['In tempo', 'In ritardo']);
    });

    test('la barra di un tipo, in parte del più lento: almeno 3 se c\'è, niente in giornata; il suggerimento', () => {
        const tipi = [{ mediana: 46 }, { mediana: 23 }, { mediana: 0.5 }, { mediana: 0 }, { mediana: null }];
        expect(tipi.map((t) => larghezzaDelTipo(t, tipi))).toEqual([100, 50, 3, 0, 0]);
        expect(suggerimentoDelTipo({ tipo: 'controllo_incassi', nome: 'Verifica incassi', chiusi: 2, mediana: 7.5 })).toBe('Verifica incassi: 2 chiusi, la metà entro 7,5 giorni');
        expect(suggerimentoDelTipo({ tipo: 'da_moderare', nome: 'Da moderare', chiusi: 1, mediana: 0 })).toBe('Da moderare: 1 chiuso, la metà in giornata');
    });
});

describe('i grafici', () => {
    test('le tinte provate, chiare e scure', () => {
        expect(TINTE).toEqual({ blu: ['#257de0', '#338ced'], arancio: ['#f47230', '#e76624'], rosso: ['#ec4647', '#eb6263'] });
        expect(coloriDelleStatistiche(true, tema)).toMatchObject({ blu: '#338ced', arancio: '#e76624', rosso: '#eb6263', vuoto: 'rgba(115, 115, 115, 0.35)' });
    });

    test('arrivati e chiusi: due serie affiancate, e un trattino grigio dove non c\'è niente', () => {
        const s = statistiche();
        const dati = datiArrivatiEChiusi(s.colonne, colori);
        expect(dati.labels.slice(-3)).toEqual(['16 nov', '23 nov', '30 nov']);
        expect(dati.datasets.map((d) => d.label)).toEqual(['Arrivati', 'Chiusi']);
        expect(dati.datasets[0].data.slice(-3)).toEqual([24, 0, 12]);
        expect(dati.datasets[0].backgroundColor.slice(-3)).toEqual(['#257de0', colori.vuoto, '#257de0']);
        expect(dati.datasets[1].backgroundColor.slice(-3)).toEqual(['#f47230', '#f47230', colori.vuoto]);
        expect(dati.datasets[0].minBarLength).toBe(2);
    });

    test('in tempo o in ritardo: impilate, blu sotto e rosso sopra; il trattino solo dove nessun compito aveva una scadenza', () => {
        const dati = datiInTempo(statistiche().colonne, colori);
        expect(dati.datasets.map((d) => d.label)).toEqual(['In tempo', 'In ritardo', '']);
        expect(dati.datasets.map((d) => d.backgroundColor)).toEqual(['#257de0', '#ec4647', colori.vuoto]);
        expect(dati.datasets[2].data.slice(-3)).toEqual([null, 0, 0]);
        expect(new Set(dati.datasets.map((d) => d.stack))).toEqual(new Set(['chiusi']));
    });

    test('le date sotto i grafici: tutte fino a 8 colonne, poi una ogni due, al telefono una ogni quattro', () => {
        expect(passoDelleDate(6, false)).toBe(1);
        expect(passoDelleDate(13, false)).toBe(2);
        expect(passoDelleDate(13, true)).toBe(4);
        const s = statistiche();
        const date = opzioniBarre(s.colonne, '3m', colori, false).scales.x.ticks.callback;
        const scala = (larghezza: number) => ({ chart: { width: larghezza }, getLabelForValue: (v: number) => s.colonne[v].etichetta });
        const scritte = (larghezza: number) => s.colonne.map((_, i) => date.call(scala(larghezza), i, i)).filter(Boolean);
        expect(scritte(680)).toEqual(['1 set', '3 set', '5 set', '7 set', '9 set', '16 nov', '30 nov']);
        expect(scritte(310)).toEqual(['1 set', '5 set', '9 set', '30 nov']);
    });

    test('il suggerimento di una colonna: il periodo nel titolo, i numeri nelle righe; il trattino non c\'è', () => {
        const s = statistiche();
        const suggerimento = opzioniBarre(s.colonne, '3m', colori, true).plugins.tooltip;
        expect(suggerimento.callbacks.title([{ dataIndex: 10 }])).toBe('dal 16/11 al 22/11');
        expect(suggerimento.callbacks.label({ raw: 24, dataset: { label: 'Arrivati' } })).toBe('24 arrivati');
        expect(suggerimento.callbacks.label({ raw: 1, dataset: { label: 'In ritardo' } })).toBe('1 in ritardo');
        expect([0, 1, 2].map((datasetIndex) => suggerimento.filter({ datasetIndex }))).toEqual([true, true, false]);
        expect(opzioniBarre(s.colonne, '3m', colori, true).scales.y).toMatchObject({ stacked: true, display: false });
        const mesi = [colonna('dic 2025', '01/12/2025', '31/12/2025'), colonna('gen 2026', '01/01/2026', '31/01/2026'), colonna('feb', '01/02/2026', '28/02/2026')];
        expect(opzioniBarre(mesi, '12m', colori, false).plugins.tooltip.callbacks.title([{ dataIndex: 2 }])).toBe('Feb 2026');
    });

    test('l\'arretrato: la linea con il punto solo sull\'ultima colonna, «aperti adesso» nell\'ultima e «alla fine» nelle altre', () => {
        const s = statistiche();
        const dati = datiArretrato(s.colonne, colori);
        expect(dati.datasets[0].data.slice(-3)).toEqual([130, 126, 138]);
        expect(dati.datasets[0].pointRadius.filter((r) => r > 0)).toEqual([4]);
        expect(dati.datasets[0].pointRadius.at(-1)).toBe(4);
        // Il velo sotto la linea è la tinta con la trasparenza: la tinta esadecimale non resta piena (visto a video il 04/12/2026).
        expect(dati.datasets[0].backgroundColor).toBe('rgba(37, 125, 224, 0.08)');
        expect(velato('rgb(10, 10, 10)', 0.5)).toBe('rgba(10, 10, 10, 0.5)');
        const etichetta = opzioniArretrato(s.colonne, '3m', colori).plugins.tooltip.callbacks.label;
        expect(etichetta({ dataIndex: 12, raw: 138 })).toBe('138 aperti adesso');
        expect(etichetta({ dataIndex: 11, raw: 126 })).toBe('126 aperti alla fine');
        expect(descrizioneDellArretrato(s.colonne.slice(-2), '3m')).toBe("L'arretrato alla fine di ogni settimana: 23 nov 126, 30 nov 138.");
    });

    test('sulla linea: il massimo tratteggiato con la sua cifra, e «N aperti» sopra l\'ultimo punto', () => {
        const scritte: string[] = [];
        const ctx = { save: vi.fn(), restore: vi.fn(), beginPath: vi.fn(), moveTo: vi.fn(), lineTo: vi.fn(), stroke: vi.fn(), setLineDash: vi.fn(),
            fillText: (t: string) => scritte.push(t) } as unknown as CanvasRenderingContext2D;
        const grafico = { ctx, chartArea: { left: 0, right: 600, top: 24, bottom: 140 }, data: { datasets: [{ data: [3, 1380, 12] }] },
            scales: { y: { getPixelForValue: () => 24 } }, getDatasetMeta: () => ({ data: [{ x: 0, y: 130 }, { x: 300, y: 24 }, { x: 600, y: 138 }] }) };
        const disegno = pluginArretrato(() => colori);
        disegno.beforeDatasetsDraw(grafico);
        disegno.afterDatasetsDraw(grafico);
        expect(scritte).toEqual(['1.380', '12 aperti']);
        expect(ctx.setLineDash).toHaveBeenCalledWith([3, 3]);
    });
});
