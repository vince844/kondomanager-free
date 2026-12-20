<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * I due grafici dell'Action inbox con Chart.js, caricati solo qui (import dinamico dalla pagina): «Da quanto aspettano», a barre per età con la cifra sopra, e
 * «Per tipo», a barre orizzontali con la cifra accanto. Si registrano solo i pezzi che servono (le barre e le due scale;
 * nessuna legenda e nessun riquadro al passaggio del mouse, che copriva le barre vicine e rendeva difficile il clic: la 1007 del registro). I colori si leggono dal tema quando si disegna, e il grafico si ridisegna quando il tema passa fra chiaro e scuro, come il saldo previsto
 * della tesoreria. Un clic su una barra la sceglie: la pagina filtra l'elenco. I dati e le opzioni vengono da `resources/js/lib/inbox/actionInbox.ts`.
 */
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Bar } from 'vue-chartjs';
import { BarController, BarElement, CategoryScale, Chart, LinearScale } from 'chart.js';
import {
    FASCE_DEL_GRAFICO, RIGHE_SENZA_SCADENZA, SCALA_DELLE_FASCE, chiaveSenzaScadenza, conAlfa, datiEta, datiTipi, opzioniEta, opzioniTipi, pluginCifre,
    type ColoriDeiGrafici, type Grafici,
} from '@/lib/inbox/actionInbox';

Chart.register(BarController, BarElement, CategoryScale, LinearScale);

const props = defineProps<{
    grafico: 'eta' | 'tipi';
    grafici: Grafici;
    /** La barra scelta come filtro (la fascia o il tipo), o nessuna. */
    scelta: string | null;
}>();
const emit = defineEmits<{ (e: 'scegli', chiave: string): void }>();

const scuro = () => typeof document !== 'undefined' && document.documentElement.classList.contains('dark');

/** Il colore di una variabile del tema, come lo risolve il browser («rgb(…)»); senza, il colore di riserva. */
function coloreDelTema(variabile: string, riserva: string): string {
    if (typeof document === 'undefined' || typeof getComputedStyle === 'undefined') return riserva;
    const prova = document.createElement('span');
    prova.style.display = 'none';
    prova.style.color = `var(${variabile})`;
    document.body.appendChild(prova);
    const colore = getComputedStyle(prova).color;
    prova.remove();

    return /^rgba?\(/.test(colore) ? colore : riserva;
}

/**
 * Le righe oblique del pezzo dei compiti senza scadenza (la 984 del registro delle decisioni): un quadrato di 8 pixel ripetuto, con il fondo e una riga a
 * 45 gradi; attenuato, con meno opacità. Senza la tela del browser, il grigio pieno della riga.
 */
function righe(buio: boolean, alfa = 1): string | CanvasPattern {
    const { fondo, riga } = RIGHE_SENZA_SCADENZA[buio ? 'scuro' : 'chiaro'];
    // Dove la tela non disegna (le prove, senza il disegno del browser), nemmeno la si chiede.
    const tela = typeof document === 'undefined' || typeof CanvasPattern === 'undefined' ? null : document.createElement('canvas');
    const ctx = tela?.getContext?.('2d') ?? null;
    if (!tela || !ctx) return alfa < 1 ? conAlfa(riga, alfa) : riga;
    tela.width = 8;
    tela.height = 8;
    ctx.globalAlpha = alfa;
    ctx.fillStyle = fondo;
    ctx.fillRect(0, 0, 8, 8);
    ctx.strokeStyle = riga;
    ctx.lineWidth = 2;
    ctx.beginPath();
    ctx.moveTo(0, 8); ctx.lineTo(8, 0);
    ctx.moveTo(-2, 2); ctx.lineTo(2, -2);
    ctx.moveTo(6, 10); ctx.lineTo(10, 6);
    ctx.stroke();

    return ctx.createPattern(tela, 'repeat') ?? riga;
}

function colori(): ColoriDeiGrafici {
    const buio = scuro();
    const testo = coloreDelTema('--foreground', buio ? 'rgb(226, 232, 240)' : 'rgb(15, 23, 42)');

    return {
        // Il rosso degli scaduti e l'azzurro di ciò che arriva, più scuro dove è più urgente; nel tema scuro il più urgente è il più chiaro (la 984 del registro
        // delle decisioni). I tipi nel colore del testo un po' trasparente (la 976).
        fasce: SCALA_DELLE_FASCE[buio ? 'scuro' : 'chiaro'],
        barre: conAlfa(testo, 0.72),
        testo: coloreDelTema('--muted-foreground', buio ? 'rgb(148, 163, 184)' : 'rgb(100, 116, 139)'),
        griglia: coloreDelTema('--border', buio ? 'rgb(51, 65, 85)' : 'rgb(226, 232, 240)'),
        cifre: testo,
        // I compiti senza scadenza (la 982 del registro delle decisioni): righe grigie oblique (la 984), staccate dal rosso con il fondo della card.
        grigio: righe(buio),
        grigioAttenuato: righe(buio, 0.3),
        fondo: coloreDelTema('--card', buio ? 'rgb(15, 23, 42)' : 'rgb(255, 255, 255)'),
    };
}

// Il tema del momento: cambia quando la pagina passa fra chiaro e scuro, e con lui la chiave del grafico, che si ridisegna con i colori nuovi.
const tema = ref(0);
let ultimo = scuro();
let osservatore: MutationObserver | null = null;
onMounted(() => {
    if (typeof MutationObserver === 'undefined') return;
    osservatore = new MutationObserver(() => {
        if (scuro() !== ultimo) {
            ultimo = scuro();
            tema.value++;
        }
    });
    osservatore.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
});
onUnmounted(() => osservatore?.disconnect());

const tavolozza = computed(() => {
    void tema.value;

    return colori();
});

/** La chiave del pezzo: la fascia per età (o il suo grigio, la serie 1, per i compiti senza scadenza: la 982), il tipo per tipo. */
function chiaveDi(indice: number, serie = 0): string | null {
    if (props.grafico !== 'eta') return props.grafici.tipi[indice]?.tipo ?? null;
    const fascia = FASCE_DEL_GRAFICO[indice];

    return fascia ? (serie === 1 ? chiaveSenzaScadenza(fascia) : fascia) : null;
}
const scegli = (indice: number, serie = 0) => {
    const chiave = chiaveDi(indice, serie);
    if (chiave) emit('scegli', chiave);
};

const dati = computed(() => (props.grafico === 'eta' ? datiEta(props.grafici, tavolozza.value, props.scelta) : datiTipi(props.grafici, tavolozza.value, props.scelta)));
const opzioni = computed(() => (props.grafico === 'eta' ? opzioniEta(props.grafici, tavolozza.value, scegli) : opzioniTipi(props.grafici, tavolozza.value, scegli)));
const plugins = computed(() => [pluginCifre(props.grafico === 'tipi', tavolozza.value.cifre)]);
</script>

<template>
    <Bar :key="tema" :data="dati as any" :options="opzioni as any" :plugins="plugins as any" aria-hidden="true" class="cursor-pointer" />
</template>
