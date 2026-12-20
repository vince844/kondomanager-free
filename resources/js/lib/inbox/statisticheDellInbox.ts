// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
/**
 * Il cassetto «Statistiche» dell'Action inbox fuori dal componente e senza Chart.js (decisioni 975 e 976): la forma dei numeri che manda il server
 * (`StatisticheDellInbox::leggi()`), i testi fissi del cassetto, le frasi delle tessere e dei riquadri, il suggerimento di una colonna, e i dati e le opzioni
 * dei tre grafici. I numeri arrivano tutti dal server: qui si scrivono.
 */
import { numero } from '@/lib/inbox/actionInbox';
import { conAlfa } from '@/lib/gestionale/tesoreria/temaDelGrafico';

/** Il periodo: «Ultimi 3 mesi», per settimana, o «Ultimi 12 mesi», per mese. */
export type Periodo = '3m' | '12m';

/** Una colonna dei grafici: una settimana o un mese. Le date sono «d/m/Y»; `a` non va oltre oggi. */
export interface ColonnaDelleStatistiche {
    etichetta: string;
    da: string;
    a: string;
    arrivati: number;
    chiusi: number;
    inTempo: number;
    inRitardo: number;
    /** I compiti arrivati prima della fine della colonna e non ancora chiusi a quel momento; per la colonna di oggi, adesso. */
    arretrato: number;
}

export interface TipoDelleStatistiche {
    tipo: string;
    nome: string;
    chiusi: number;
    /** I giorni per chiudere: la mediana (per esempio 2,5), o null. */
    mediana: number | null;
}

export interface CondominioDelleStatistiche {
    /** null per i compiti senza condominio («Generale»). */
    id: number | null;
    nome: string;
    aperti: number;
    scaduti: number;
    chiusi: number;
    mediana: number | null;
}

/** I numeri del cassetto per un periodo, come li manda il server. */
export interface StatisticheDellInbox {
    periodo: Periodo;
    oggi: string;
    /** Adesso: come la linguetta «Tutti» della pagina. */
    aperti: number;
    /** Adesso: come la linguetta «Scaduti» della pagina. */
    scaduti: number;
    da: string;
    a: string;
    arrivati: number;
    chiusi: number;
    /** I chiusi del periodo che avevano una scadenza. */
    conScadenza: number;
    inTempo: number;
    mediana: number | null;
    colonne: ColonnaDelleStatistiche[];
    /** Per tipo, dal più lento. */
    tipi: TipoDelleStatistiche[];
    /** Per condominio, dal più carico. */
    condomini: CondominioDelleStatistiche[];
}

export const TITOLO = 'Statistiche';
export const DESCRIZIONE = "I compiti di «Da fare»: quanti arrivano, quanti si chiudono e in quanto tempo.";
export const TUTTI_I_CONDOMINI = 'Tutti i condomini';
export const ETICHETTA_PERIODI = 'Il periodo';

export const PERIODI: ReadonlyArray<{ chiave: Periodo; etichetta: string }> = [
    { chiave: '3m', etichetta: 'Ultimi 3 mesi' },
    { chiave: '12m', etichetta: 'Ultimi 12 mesi' },
];

/** I titoli dei cinque riquadri. */
export const RIQUADRI = {
    arrivatiEChiusi: 'Arrivati e chiusi',
    arretrato: "L'arretrato",
    inTempo: 'In tempo o in ritardo',
    perTipo: 'Giorni per chiudere, per tipo',
    perCondominio: 'Per condominio',
} as const;

export type Riquadro = keyof typeof RIQUADRI;

/** La nota in fondo al cassetto. */
export const NOTA =
    "Contano i compiti che chiedono un'azione, come l'elenco. «In tempo» e «scaduti» valgono solo per i compiti con una scadenza: le segnalazioni, i bonifici segnalati e i compiti da moderare stanno a parte, come nell'elenco.";

export const NESSUN_CHIUSO = 'Nessun compito chiuso nel periodo.';
export const NESSUN_CONDOMINIO = 'Nessun compito aperto né chiuso nel periodo.';
export const I_NUMERI = 'I numeri';

/** Che cos'è una colonna: «settimana» o «mese». */
export const unita = (periodo: Periodo): string => (periodo === '12m' ? 'mese' : 'settimana');

/** La descrizione di un riquadro; quella dell'arretrato dice gli aperti e gli scaduti di oggi, quando ci sono. */
export function descrizioneDelRiquadro(riquadro: Riquadro, periodo: Periodo, oggi?: Pick<StatisticheDellInbox, 'aperti' | 'scaduti'> | null): string {
    switch (riquadro) {
        case 'arrivatiEChiusi':
            return `Per ${unita(periodo)}. Quando gli arrivati superano i chiusi, l'arretrato cresce.`;
        case 'arretrato':
            return `I compiti aperti alla fine di ogni ${unita(periodo)}` + (oggi ? `; oggi ${numero(oggi.aperti)}, ${numero(oggi.scaduti)} scaduti.` : '.');
        case 'inTempo':
            return 'I compiti chiusi che avevano una scadenza: chiusi entro quel giorno o dopo.';
        case 'perTipo':
            return "Dall'arrivo alla chiusura: la metà dei compiti chiusi di quel tipo ci ha messo al massimo questi giorni.";
        default:
            return 'Aperti e scaduti adesso; chiusi e giorni per chiudere nel periodo.';
    }
}

/** I giorni per chiudere: «—» senza un numero, «in giornata», «1 giorno», «46 giorni», «2,5 giorni». */
export function giorniTesto(mediana: number | null | undefined): string {
    if (mediana === null || mediana === undefined) return '—';
    if (mediana === 0) return 'in giornata';

    return mediana === 1 ? '1 giorno' : `${numero(mediana)} giorni`;
}

/** La parte dei compiti con una scadenza chiusi in tempo: «79%», o «—» se nessuno ne aveva una. */
export function percentualeInTempo(inTempo: number, conScadenza: number): string {
    return conScadenza > 0 ? `${Math.round((inTempo / conScadenza) * 100)}%` : '—';
}

/** Sopra i grafici, a destra delle linguette: «Dal 07/09/2026 al 04/12/2026 · Tutti i condomini». */
export function testoDelPeriodo(s: Pick<StatisticheDellInbox, 'da' | 'a'>, condominio: string | null): string {
    return `Dal ${s.da} al ${s.a} · ${condominio || TUTTI_I_CONDOMINI}`;
}

/** Il titolo del suggerimento di una colonna e la sua riga nella tabella: «dal 07/09 al 13/09» per una settimana, «Giu 2026» per un mese. */
export function quandoDellaColonna(c: Pick<ColonnaDelleStatistiche, 'etichetta' | 'da' | 'a'>, periodo: Periodo): string {
    if (periodo === '3m') return `dal ${c.da.slice(0, 5)} al ${c.a.slice(0, 5)}`;
    const mese = c.etichetta.split(' ')[0];

    return `${mese.charAt(0).toUpperCase()}${mese.slice(1)} ${c.da.slice(6)}`;
}

export interface Tessera {
    chiave: 'arrivati' | 'chiusi' | 'inTempo' | 'perChiudere';
    titolo: string;
    valore: string;
    sotto: string;
}

/** Le quattro tessere in testa: «Arrivati», «Chiusi», «Chiusi in tempo», «Per chiudere». */
export function tessere(s: StatisticheDellInbox): Tessera[] {
    return [
        { chiave: 'arrivati', titolo: 'Arrivati', valore: numero(s.arrivati), sotto: 'compiti nuovi' },
        { chiave: 'chiusi', titolo: 'Chiusi', valore: numero(s.chiusi), sotto: 'compiti chiusi' },
        {
            chiave: 'inTempo',
            titolo: 'Chiusi in tempo',
            valore: percentualeInTempo(s.inTempo, s.conScadenza),
            sotto: s.conScadenza > 0 ? `${numero(s.inTempo)} su ${numero(s.conScadenza)} con una scadenza` : 'nessuno con una scadenza',
        },
        // Nella tessera il numero va da solo: «0 giorni», non «in giornata».
        { chiave: 'perChiudere', titolo: 'Per chiudere', valore: s.mediana === 0 ? '0 giorni' : giorniTesto(s.mediana), sotto: 'la metà dei compiti' },
    ];
}

/** Le voci della legenda di un grafico a barre, con il totale del periodo. */
export function legenda(s: StatisticheDellInbox, grafico: 'arrivatiEChiusi' | 'inTempo'): Array<{ chiave: 'blu' | 'arancio' | 'rosso'; testo: string; totale: number }> {
    if (grafico === 'arrivatiEChiusi') {
        return [
            { chiave: 'blu', testo: 'Arrivati', totale: s.arrivati },
            { chiave: 'arancio', testo: 'Chiusi', totale: s.chiusi },
        ];
    }

    return [
        { chiave: 'blu', testo: 'In tempo', totale: s.inTempo },
        { chiave: 'rosso', testo: 'In ritardo', totale: s.conScadenza - s.inTempo },
    ];
}

/** Le colonne della tabella «I numeri» sotto un grafico a barre. */
export function colonneDeiNumeri(grafico: 'arrivatiEChiusi' | 'inTempo'): Array<{ chiave: 'arrivati' | 'chiusi' | 'inTempo' | 'inRitardo'; testo: string }> {
    return grafico === 'arrivatiEChiusi'
        ? [{ chiave: 'arrivati', testo: 'Arrivati' }, { chiave: 'chiusi', testo: 'Chiusi' }]
        : [{ chiave: 'inTempo', testo: 'In tempo' }, { chiave: 'inRitardo', testo: 'In ritardo' }];
}

/** La barra di un tipo, in percentuale del più lento; al minimo 3 perché si veda, 0 in giornata o senza un numero. */
export function larghezzaDelTipo(t: Pick<TipoDelleStatistiche, 'mediana'>, tipi: ReadonlyArray<Pick<TipoDelleStatistiche, 'mediana'>>): number {
    const massimo = Math.max(1, ...tipi.map((x) => x.mediana ?? 0));

    return t.mediana ? Math.max(3, Math.round((t.mediana / massimo) * 100)) : 0;
}

/** Il suggerimento di una riga «per tipo»: «Verifica incassi: 2 chiusi, la metà entro 7,5 giorni». */
export function suggerimentoDelTipo(t: TipoDelleStatistiche): string {
    const meta = t.mediana === null ? '' : t.mediana === 0 ? ', la metà in giornata' : `, la metà entro ${giorniTesto(t.mediana)}`;

    return `${t.nome}: ${numero(t.chiusi)} ${t.chiusi === 1 ? 'chiuso' : 'chiusi'}${meta}`;
}

/** Per chi non vede la linea dell'arretrato: «L'arretrato alla fine di ogni settimana: 23 feb 0, 2 mar 1, …». */
export function descrizioneDellArretrato(colonne: ReadonlyArray<ColonnaDelleStatistiche>, periodo: Periodo): string {
    return `L'arretrato alla fine di ogni ${unita(periodo)}: ${colonne.map((c) => `${c.etichetta} ${numero(c.arretrato)}`).join(', ')}.`;
}

// I grafici.

/** Le tinte dei grafici, provate con il validatore dei colori (la 975 del registro delle decisioni): la prima per il tema chiaro, la seconda per lo scuro. */
export const TINTE = {
    blu: ['#257de0', '#338ced'],
    arancio: ['#f47230', '#e76624'],
    rosso: ['#ec4647', '#eb6263'],
} as const;

/**
 * Un colore con la trasparenza. Le tinte sono esadecimali («#257de0»), che `conAlfa` lascia piene: il velo sotto la linea dell'arretrato usciva blu pieno
 * (visto a video il 04/12/2026). I colori del tema, in rgb, passano da `conAlfa`.
 */
export function velato(colore: string, alfa: number): string {
    const esa = colore.match(/^#([0-9a-f]{6})$/i)?.[1];
    if (!esa) return conAlfa(colore, alfa);
    const [r, g, b] = [0, 2, 4].map((i) => parseInt(esa.slice(i, i + 2), 16));

    return `rgba(${r}, ${g}, ${b}, ${alfa})`;
}

/** I colori di un disegno: le tre tinte nel tema del momento e i colori del tema, letti quando si disegna. */
export interface ColoriDelleStatistiche {
    blu: string;
    arancio: string;
    rosso: string;
    /** Le colonne vuote: un trattino grigio. */
    vuoto: string;
    testo: string;
    griglia: string;
    cifre: string;
    sfondo: string;
}

/** Le tinte del tema chiaro o scuro, con i colori del tema. */
export function coloriDelleStatistiche(scuro: boolean, tema: { testo: string; griglia: string; cifre: string; sfondo: string }): ColoriDelleStatistiche {
    const i = scuro ? 1 : 0;

    return { blu: TINTE.blu[i], arancio: TINTE.arancio[i], rosso: TINTE.rosso[i], vuoto: conAlfa(tema.testo, 0.35), ...tema };
}

/** Le scritte dei grafici: 12 pixel. */
export const PIXEL = 12;

/** Sotto questa larghezza il grafico è al telefono. */
export const LARGHEZZA_STRETTA = 480;

/** Ogni quante colonne si scrive la data sotto i grafici: con più di 8 colonne una ogni due, e al telefono una ogni quattro. */
export const passoDelleDate = (colonne: number, stretto: boolean): number => (colonne > 8 ? (stretto ? 4 : 2) : 1);

type Scala = { chart: { width: number }; getLabelForValue: (valore: number) => string };

/** Le date sotto il grafico, intere e diritte, una ogni `passoDelleDate`; il passo segue la larghezza del grafico. */
function datePerPasso(colonne: number) {
    return function (this: Scala, valore: number | string, indice: number): string {
        return indice % passoDelleDate(colonne, this.chart.width < LARGHEZZA_STRETTA) === 0 ? this.getLabelForValue(Number(valore)) : '';
    };
}

type VoceDelSuggerimento = { dataIndex: number; datasetIndex: number; raw: unknown; dataset: { label?: string } };

/** Una riga del suggerimento: «24 arrivati», «3 in ritardo». */
export const rigaDelSuggerimento = (voce: Pick<VoceDelSuggerimento, 'raw' | 'dataset'>): string => `${numero(Number(voce.raw))} ${(voce.dataset.label ?? '').toLowerCase()}`;

const barra = { borderRadius: 4, borderSkipped: 'start' as const };

/** «Arrivati e chiusi»: barre affiancate, blu e arancio; una colonna vuota ha un trattino grigio. */
export function datiArrivatiEChiusi(colonne: ReadonlyArray<ColonnaDelleStatistiche>, colori: ColoriDelleStatistiche) {
    const serie = (label: string, chiave: 'arrivati' | 'chiusi', colore: string) => ({
        label,
        data: colonne.map((c) => c[chiave]),
        backgroundColor: colonne.map((c) => (c[chiave] ? colore : colori.vuoto)),
        ...barra,
        maxBarThickness: 14,
        minBarLength: 2,
        categoryPercentage: 0.7,
        barPercentage: 0.9,
    });

    return { labels: colonne.map((c) => c.etichetta), datasets: [serie('Arrivati', 'arrivati', colori.blu), serie('Chiusi', 'chiusi', colori.arancio)] };
}

/** «In tempo o in ritardo»: barre impilate, blu sotto e rosso sopra; una colonna senza compiti con una scadenza ha un trattino grigio. */
export function datiInTempo(colonne: ReadonlyArray<ColonnaDelleStatistiche>, colori: ColoriDelleStatistiche) {
    const serie = (label: string, chiave: 'inTempo' | 'inRitardo', colore: string) => ({
        label, data: colonne.map((c) => c[chiave]), backgroundColor: colore, ...barra, maxBarThickness: 22, stack: 'chiusi',
    });

    return {
        labels: colonne.map((c) => c.etichetta),
        datasets: [
            serie('In tempo', 'inTempo', colori.blu),
            serie('In ritardo', 'inRitardo', colori.rosso),
            // Il trattino delle colonne vuote: non è un numero, e il suggerimento non lo dice.
            { label: '', data: colonne.map((c) => (c.inTempo + c.inRitardo ? null : 0)), backgroundColor: colori.vuoto, ...barra, maxBarThickness: 22, minBarLength: 2, stack: 'chiusi' },
        ],
    };
}

/** Le opzioni dei due grafici a barre: niente legenda (è sopra, con i totali), niente asse dei valori, il suggerimento su tutta la colonna. */
export function opzioniBarre(colonne: ReadonlyArray<ColonnaDelleStatistiche>, periodo: Periodo, colori: ColoriDelleStatistiche, impilate: boolean) {
    return {
        responsive: true,
        maintainAspectRatio: false,
        animation: false as const,
        interaction: { mode: 'index' as const, intersect: false },
        plugins: {
            legend: { display: false },
            tooltip: {
                titleFont: { size: PIXEL },
                bodyFont: { size: PIXEL },
                filter: (voce: Pick<VoceDelSuggerimento, 'datasetIndex'>) => voce.datasetIndex < 2,
                callbacks: {
                    title: (voci: Array<Pick<VoceDelSuggerimento, 'dataIndex'>>) => (voci.length ? quandoDellaColonna(colonne[voci[0].dataIndex], periodo) : ''),
                    label: rigaDelSuggerimento,
                },
            },
        },
        scales: {
            x: {
                stacked: impilate,
                grid: { display: false },
                border: { color: colori.griglia },
                ticks: { color: colori.testo, font: { size: PIXEL }, maxRotation: 0, autoSkip: false, callback: datePerPasso(colonne.length) },
            },
            y: { stacked: impilate, display: false, beginAtZero: true },
        },
    };
}

/** «L'arretrato»: una linea blu con l'area chiara sotto e il punto solo sull'ultima colonna. */
export function datiArretrato(colonne: ReadonlyArray<ColonnaDelleStatistiche>, colori: ColoriDelleStatistiche) {
    const ultimo = colonne.length - 1;

    return {
        labels: colonne.map((c) => c.etichetta),
        datasets: [{
            label: 'Aperti',
            data: colonne.map((c) => c.arretrato),
            borderColor: colori.blu,
            backgroundColor: velato(colori.blu, 0.08),
            fill: 'origin' as const,
            borderWidth: 2,
            tension: 0,
            pointRadius: colonne.map((_, i) => (i === ultimo ? 4 : 0)),
            pointHoverRadius: 4,
            pointBackgroundColor: colori.blu,
            pointBorderColor: colori.sfondo,
            pointBorderWidth: 2,
        }],
    };
}

/** Le opzioni della linea: niente asse dei valori (il massimo lo scrive `pluginArretrato`), lo spazio sopra per «N aperti». */
export function opzioniArretrato(colonne: ReadonlyArray<ColonnaDelleStatistiche>, periodo: Periodo, colori: ColoriDelleStatistiche) {
    const ultimo = colonne.length - 1;

    return {
        responsive: true,
        maintainAspectRatio: false,
        animation: false as const,
        layout: { padding: { top: 24, right: 6, left: 2 } },
        interaction: { mode: 'index' as const, intersect: false },
        plugins: {
            legend: { display: false },
            tooltip: {
                titleFont: { size: PIXEL },
                bodyFont: { size: PIXEL },
                displayColors: false,
                callbacks: {
                    title: (voci: Array<Pick<VoceDelSuggerimento, 'dataIndex'>>) => (voci.length ? quandoDellaColonna(colonne[voci[0].dataIndex], periodo) : ''),
                    label: (voce: Pick<VoceDelSuggerimento, 'dataIndex' | 'raw'>) => `${numero(Number(voce.raw))} aperti ${voce.dataIndex === ultimo ? 'adesso' : 'alla fine'}`,
                },
            },
        },
        scales: {
            x: {
                grid: { display: false },
                border: { color: colori.griglia },
                ticks: { color: colori.testo, font: { size: PIXEL }, maxRotation: 0, autoSkip: false, callback: datePerPasso(colonne.length) },
            },
            y: { display: false, beginAtZero: true },
        },
    };
}

type GraficoDisegnato = {
    ctx: CanvasRenderingContext2D;
    chartArea: { left: number; right: number; top: number; bottom: number };
    data: { datasets: Array<{ data: unknown[] }> };
    scales: { y: { getPixelForValue: (valore: number) => number } };
    getDatasetMeta: (i: number) => { data: Array<{ x: number; y: number }> };
};

/** Sulla linea dell'arretrato: il massimo, con la riga tratteggiata e la cifra a sinistra, e «N aperti» sopra l'ultimo punto. */
export function pluginArretrato(colori: () => ColoriDelleStatistiche) {
    const valori = (chart: GraficoDisegnato): number[] => (chart.data.datasets[0]?.data ?? []).map((v) => Number(v) || 0);

    return {
        id: 'arretrato',
        beforeDatasetsDraw(chart: GraficoDisegnato) {
            const v = valori(chart);
            const massimo = v.length ? Math.max(...v) : 0;
            if (massimo <= 0) return;
            const { ctx, chartArea: area } = chart;
            const y = chart.scales.y.getPixelForValue(massimo);
            ctx.save();
            ctx.strokeStyle = colori().griglia;
            ctx.lineWidth = 1;
            ctx.setLineDash([3, 3]);
            ctx.beginPath();
            ctx.moveTo(area.left, y);
            ctx.lineTo(area.right, y);
            ctx.stroke();
            ctx.setLineDash([]);
            ctx.font = `${PIXEL}px system-ui, sans-serif`;
            ctx.fillStyle = colori().testo;
            ctx.textAlign = 'left';
            ctx.textBaseline = 'bottom';
            ctx.fillText(numero(massimo), area.left, y - 3);
            ctx.restore();
        },
        afterDatasetsDraw(chart: GraficoDisegnato) {
            const v = valori(chart);
            const punto = chart.getDatasetMeta(0).data[v.length - 1];
            if (!v.length || !punto) return;
            const { ctx, chartArea: area } = chart;
            ctx.save();
            ctx.font = `600 ${PIXEL}px system-ui, sans-serif`;
            ctx.fillStyle = colori().cifre;
            ctx.textAlign = 'right';
            ctx.textBaseline = 'bottom';
            ctx.fillText(`${numero(v[v.length - 1])} aperti`, Math.min(area.right + 4, punto.x + 4), punto.y - 8);
            ctx.restore();
        },
    };
}
