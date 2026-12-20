<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * S3 — Verifica: i quattro contatori, che filtrano l'elenco, e i rilievi che li spiegano (§10.2, §14.1).
 *
 * Quattro scelte che non sono estetiche:
 *
 * 1. **Quattro contatori, non cinque.** Gli avvisi non ne hanno uno: una riga con un avviso è
 *    una riga **valida**, e dargli un riquadro accanto agli errori la farebbe sembrare un
 *    problema — in una schermata che esiste per distinguere il grave dal trascurabile.
 * 2. **Ogni errore porta il suo rimedio.** «Riga 14: ruolo non valido» è una diagnosi; senza il
 *    «cosa fare», l'unica strada che resta all'amministratore è rinunciare.
 * 3. **Il colore lo usa solo lo stato.** La palette è neutra apposta: se tutta la pagina è
 *    colorata, il rosso non si vede più.
 * 4. **I cassetti partono chiusi, gli errori no.** Le decisioni si prendono nella pagina dopo; qui si ferma solo chi ha un errore. Aperto,
 *    un cassetto mostra tutto: ciò che ha lo stesso rimedio sta in un riquadro solo, e il rimedio si legge una volta.
 */
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    Building2,
    CalendarDays,
    CircleAlert,
    CircleCheck,
    CircleHelp,
    FileSpreadsheet,
    Info,
    Minus,
    Rows3,
} from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import Alert from '@/components/Alert.vue';
import MenuFiltroSelect from '@/components/MenuFiltroSelect.vue';
import ImportGuide from '@/components/guides/ImportGuide.vue';
import BarraImportazione from '@/components/import/BarraImportazione.vue';
import CassettoImportazione from '@/components/import/CassettoImportazione.vue';
import StradaImportazione from '@/components/import/StradaImportazione.vue';
import TestaImportazione from '@/components/import/TestaImportazione.vue';
import CardNumeriElenco, { type CardNumero } from '@/components/moderazione/CardNumeriElenco.vue';
import { PULSANTE_CHIARO, PULSANTE_NERO, RIQUADRO, TESTA_RIQUADRO } from '@/components/impostazioni/caselle/classi';
import type { TonoBadge } from '@/lib/cardElenco';
import type { Flash } from '@/types/flash';

interface RilievoUI {
    severita: string;
    codice: string;
    messaggio: string;
    rimedio: string | null;
    riga: number | null;
    colonna: string | null;
    /**
     * Il foglio, quando il file ne ha più d'uno — il modello compilabile a mano.
     *
     * Senza, «Riga 14» su un file a cinque fogli esiste cinque volte: il numero sembra preciso ed è
     * ambiguo, che è precisamente il difetto che la regola sul numero di riga esiste per impedire.
     */
    foglio: string | null;
    /** Quale decisione aspetta: la stessa su più righe del file è una decisione sola. */
    chiave_decisione?: string | null;
}

interface LivelloUI {
    chiave: string;
    etichetta: string;
    contatori: { totali: number; valide: number; da_decidere: number; errori: number };
    confermabile: boolean;
    errori: RilievoUI[];
    da_decidere: RilievoUI[];
    avvisi: RilievoUI[];
}

/** Un rilievo come si legge nel cassetto, con tutte le righe del file in cui torna. */
interface VoceUI extends RilievoUI {
    righe: number[];
}

const props = defineProps<{
    lotto: { uuid: string; stato: string };
    livelli: LivelloUI[];
    letture: { file: string; tipo: string; righe: number }[];
    confermabile: boolean;
    senza_errori: boolean;
    passi: { chiave: string; etichetta: string; stato: 'pronto' | 'errori' | 'assente' }[];
    // `null` quando i file dichiarano da soli il condominio: in quel caso non c'è niente da
    // scegliere, e la testata della stampa vince comunque sulla scelta a mano.
    destinazione: {
        condomini: { id: number; nome: string; codice_fiscale: string | null }[];
        // L'esercizio **aperto** di ciascun condominio, per id: è un fatto da dichiarare, non una
        // scelta da offrire. Manca la voce per i condomini che non ne hanno uno aperto.
        esercizio_aperto: Record<string, { nome: string; periodo: string }>;
        scelto_condominio: number | null;
        // Vero quando all'utente manca «Modifica condomini»: l'elenco arriva vuoto apposta, e la
        // ragione va detta — altrimenti sembra che non ci siano condomini in archivio.
        senza_permesso: boolean;
    } | null;
}>();

const page = usePage<{ flash: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash.message);

const mostraGuida = ref(false);

type Filtro = 'valide' | 'da-decidere' | 'errori';
const FILTRI: Filtro[] = ['valide', 'da-decidere', 'errori'];
const dallIndirizzo = new URLSearchParams(page.url.split('?')[1] ?? '').get('mostra') as Filtro | null;
const filtro = ref<Filtro | null>(dallIndirizzo && FILTRI.includes(dallIndirizzo) ? dallIndirizzo : null);

/** Il filtro sta nell'indirizzo, ma non chiama il server: ogni richiesta rileggerebbe da capo tutti i file. */
function filtra(quale: string) {
    filtro.value = quale === 'tutte' || quale === filtro.value ? null : (quale as Filtro);
    aperti.value = {};
    router.replace({
        url: page.url.split('?')[0] + (filtro.value ? `?mostra=${filtro.value}` : ''),
        preserveScroll: true,
        preserveState: true,
    });
}

/** I cassetti toccati a mano, per livello. Gli altri seguono `aperto()`. */
const aperti = ref<Record<string, boolean>>({});

/** La stessa decisione su più righe del file è una voce sola, con tutte le sue righe: si prende una volta, e il server la conta una volta. */
function voci(rilievi: RilievoUI[]): VoceUI[] {
    const tutte: VoceUI[] = [];
    for (const r of rilievi) {
        const gia = r.chiave_decisione ? tutte.find((v) => v.chiave_decisione === r.chiave_decisione && v.codice === r.codice) : undefined;
        if (!gia) tutte.push({ ...r, righe: r.riga ? [r.riga] : [] });
        else if (r.riga) gia.righe.push(r.riga);
    }

    return tutte;
}

type Gruppo = { chiave: 'errori' | 'decidere' | 'avvisi'; etichetta: string; voci: VoceUI[] };

/** Che cosa c'è da leggere in un livello, secondo la card accesa. Gli avvisi stanno con le valide: una riga con un avviso è valida. */
function gruppi(l: LivelloUI): Gruppo[] {
    const errori = voci(l.errori);
    const decidere = voci(l.da_decidere);
    const avvisi = voci(l.avvisi);
    const tutti: (Gruppo & { filtro: Filtro })[] = [
        { chiave: 'errori', filtro: 'errori', etichetta: errori.length === 1 ? '1 errore' : `${errori.length} errori`, voci: errori },
        { chiave: 'decidere', filtro: 'da-decidere', etichetta: `${decidere.length} da decidere`, voci: decidere },
        { chiave: 'avvisi', filtro: 'valide', etichetta: avvisi.length === 1 ? '1 avviso' : `${avvisi.length} avvisi`, voci: avvisi },
    ];

    return tutti.filter((g) => g.voci.length && (!filtro.value || g.filtro === filtro.value));
}

type Stato = 'errori' | 'decidere' | 'pronto';
const stato = (l: LivelloUI): Stato => (l.errori.length ? 'errori' : l.da_decidere.length ? 'decidere' : 'pronto');

// Prima ciò che è da correggere, poi ciò che è da decidere, poi il resto; a parità, l'ordine in cui le cose entrano in archivio.
const ORDINE = ['condominio', 'esercizi', 'capitoli', 'soggetti', 'unita', 'titolarita', 'tabelle', 'saldi'];
const PESO: Record<Stato, number> = { errori: 0, decidere: 1, pronto: 2 };
const posto = (l: LivelloUI) => (ORDINE.includes(l.chiave) ? ORDINE.indexOf(l.chiave) : -1);
const livelliVisibili = computed(() => props.livelli
    .filter((l) => !filtro.value
        || (filtro.value === 'valide' && l.contatori.valide > 0)
        || (filtro.value === 'da-decidere' && l.da_decidere.length > 0)
        || (filtro.value === 'errori' && l.errori.length > 0))
    .sort((a, b) => PESO[stato(a)] - PESO[stato(b)] || posto(a) - posto(b)));
const niente = computed(() => ({ valide: 'Nessuna riga valida.', 'da-decidere': 'Niente da decidere.', errori: 'Nessun errore.' })[filtro.value ?? 'errori']);
const nonNeiFile = computed(() => props.passi.filter((p) => p.stato === 'assente').map((p) => p.etichetta));

const aperto = (l: LivelloUI) => aperti.value[l.chiave] ?? (filtro.value !== null || l.errori.length > 0);
const apriOChiudi = (l: LivelloUI) => (aperti.value[l.chiave] = !aperto(l));

/** Le voci con lo stesso rimedio stanno insieme, e il rimedio si legge una volta sola. */
function conLoStessoRimedio(elenco: VoceUI[]) {
    const insiemi: { rimedio: string | null; voci: VoceUI[] }[] = [];
    for (const v of elenco) {
        const gia = v.rimedio ? insiemi.find((i) => i.rimedio === v.rimedio) : undefined;
        if (gia) gia.voci.push(v);
        else insiemi.push({ rimedio: v.rimedio, voci: [v] });
    }

    return insiemi;
}

const ICONA = { errori: CircleAlert, decidere: CircleHelp, avvisi: Info };
const BADGE: Record<Stato, { testo: string; tono: TonoBadge }> = {
    errori: { testo: 'da sistemare', tono: 'rosso' }, decidere: { testo: 'da decidere', tono: 'ambra' }, pronto: { testo: 'pronto', tono: 'verde' },
};
const TINTA = { errori: 'text-rose-600 dark:text-rose-300', decidere: 'text-amber-700 dark:text-amber-300', avvisi: 'text-muted-foreground' };

const totali = computed(() => props.livelli.reduce(
    (acc, l) => ({
        totali: acc.totali + l.contatori.totali,
        valide: acc.valide + l.contatori.valide,
        da_decidere: acc.da_decidere + l.contatori.da_decidere,
        errori: acc.errori + l.contatori.errori,
    }),
    { totali: 0, valide: 0, da_decidere: 0, errori: 0 },
));

// Il piede conta per nome i rilievi della tappa 5 (1.12.0-beta.14), perché ognuno ha la sua strada: i saldi che non entrerebbero (nessuna
// persona che li porti, lo scarto con il totale del riparto, un'unità o un nome che i file non hanno) si scelgono con «Importa senza i
// saldi»; le cose che esistono già si decidono nella schermata di conferma; un permesso che manca non si corregge nel file.
const SALDI_CHE_NON_ENTRANO = ['saldi.senza_persone', 'saldi.non_quadrano', 'saldi.unita_sconosciuta', 'saldi.persona_sconosciuta'];
const COSE_CHE_ESISTONO = ['condominio.duplicato', 'esercizi.duplicato', 'soggetto.duplicato'];
const PERSONA_SENZA_PERMESSO = 'soggetto.senza_permesso';
const CONDOMINIO_SENZA_PERMESSO = 'condominio.senza_permesso';

const daDecidere = computed(() => props.livelli.flatMap((l) => voci(l.da_decidere)));
const saldiDaDecidere = computed(() => daDecidere.value.filter((r) => SALDI_CHE_NON_ENTRANO.includes(r.codice)).length);
const coseCheEsistono = computed(() => daDecidere.value.filter((r) => COSE_CHE_ESISTONO.includes(r.codice)).length);
// La persona che c'è già, senza «Modifica anagrafiche»: un avviso finché non si decide, una decisione se sul lotto c'è già «Unisci».
const personeSenzaPermesso = computed(
    () => props.livelli.flatMap((l) => [...l.da_decidere, ...l.avvisi]).filter((r) => r.codice === PERSONA_SENZA_PERMESSO).length,
);
const altreDecisioni = computed(() => daDecidere.value.filter(
    (r) => !SALDI_CHE_NON_ENTRANO.includes(r.codice) && !COSE_CHE_ESISTONO.includes(r.codice) && r.codice !== PERSONA_SENZA_PERMESSO,
).length);

/** Le frasi del piede quando non ci sono errori ma la conferma piena è chiusa: una per strada. */
const frasiDaDecidere = computed(() => {
    const frasi: string[] = [];
    const cose = coseCheEsistono.value;
    const persone = personeSenzaPermesso.value;
    const altre = altreDecisioni.value;

    if (cose > 0) {
        frasi.push(cose === 1
            ? '1 cosa esiste già in archivio: la decidi nella schermata di conferma.'
            : `${cose} cose esistono già in archivio: le decidi nella schermata di conferma.`);
    }
    if (persone > 0) {
        frasi.push(persone === 1
            ? 'Per unire la persona che c\'è già in archivio serve il permesso «Modifica anagrafiche»: senza, nella schermata di conferma la lasci com\'è.'
            : `Per unire le ${persone} persone che ci sono già in archivio serve il permesso «Modifica anagrafiche»: senza, nella schermata di conferma le lasci come sono.`);
    }
    if (saldiDaDecidere.value > 0) {
        frasi.push('I saldi non entrerebbero: nella schermata di conferma scegli se correggere il file o importare il resto senza i saldi.');
    }
    if (frasi.length === 0) {
        const n = totali.value.da_decidere;
        frasi.push(`${n === 1 ? 'Resta 1 decisione' : `Restano ${n} decisioni`} da prendere nella schermata di conferma, dove vedi anche cosa cambia.`);
    } else if (altre > 0) {
        // La schermata di conferma l'ha già nominata la frase di prima.
        frasi.push(`Lì ${altre === 1 ? 'resta anche 1 decisione' : `restano anche ${altre} decisioni`} da prendere.`);
    }

    return frasi.join(' ');
});

// Il condominio che c'è già, senza «Modifica condomini»: non si corregge nel file, si chiede il permesso.
const condominioSenzaPermesso = computed(
    () => props.livelli.flatMap((l) => l.errori).find((r) => r.codice === CONDOMINIO_SENZA_PERMESSO) ?? null,
);
const altriErrori = computed(() => props.livelli.some((l) => l.errori.some((r) => r.codice !== CONDOMINIO_SENZA_PERMESSO)));

const avvisiTotali = computed(() => props.livelli.reduce((n, l) => n + l.avvisi.length, 0));

/**
 * «In quale condominio vanno questi dati?»
 *
 * Serve a chi ha esportato da Danea con «Import/Export tramite Excel» invece che dalle stampe:
 * quegli export sono elenchi senza testata, quindi nessun file dice a chi appartengono le unità
 * e le persone che contengono. Senza questa tendina l'unica strada era tornare in Danea e
 * rifare l'esportazione in un altro modo — e chi non ha consuntivi non può nemmeno farlo.
 *
 * La tendina tiene una **stringa**: è quello che il componente restituisce, e convertire in
 * fondo, una volta sola, evita di avere in giro un valore che a volte è numero e a volte no.
 */

/**
 * «In quale condominio vanno questi dati?»
 *
 * ⚠️ **L'esercizio non si sceglie.** Per una manciata di ore è stato una seconda tendina, ed era
 * la superficie d'errore peggiore dell'intero importatore: la data di inizio dell'esercizio
 * diventa la `data_inizio` di ogni titolarità scritta, quindi puntare all'anno sbagliato non dà
 * nessun errore e nessun avviso — scrive numeri giusti nel periodo sbagliato, e ci si accorge al
 * primo riparto. La tendina elencava per giunta anche gli esercizi chiusi. Ora il programma usa
 * quello **aperto**, come fa ovunque, e qui lo dichiara.
 */
const sceltoCondominio = ref(props.destinazione?.scelto_condominio?.toString() ?? '');

const opzioniCondomini = computed(() =>
    (props.destinazione?.condomini ?? []).map((c) => ({ value: c.id.toString(), label: c.nome })),
);

const esercizioDelCondominio = computed(() =>
    sceltoCondominio.value === '' ? null : (props.destinazione?.esercizio_aperto[sceltoCondominio.value] ?? null),
);

function condominioScelto(valore: string | null) {
    sceltoCondominio.value = valore ?? '';
}

// Il piede della pagina deve dire «sceglilo qui sopra» **solo** se non manca altro: con anche
// un file illeggibile, quel messaggio manderebbe a cercare la soluzione nel posto sbagliato.
const mancaSoloIlCondominio = computed(
    () =>
        props.destinazione !== null &&
        // Se non c'è niente da scegliere, «sceglilo qui sopra» è un rimando a un vicolo cieco: due
        // frasi che si contraddicono a due righe di distanza.
        props.destinazione.condomini.length > 0 &&
        props.livelli.every((l) => l.errori.every((r) => r.codice === 'condominio.nessun_file_lo_dichiara')),
);

const salvataggioInCorso = ref(false);

function salvaDestinazione() {
    if (sceltoCondominio.value === '') return;

    router.put(
        route('import.destinazione', props.lotto.uuid),
        { condominio_id: Number(sceltoCondominio.value) },
        {
            preserveScroll: true,
            onStart: () => (salvataggioInCorso.value = true),
            onFinish: () => (salvataggioInCorso.value = false),
        },
    );
}

const IN_FILA = new Intl.ListFormat('it', { type: 'conjunction' });

/** Dove sta nel file, come lo si cerca in Excel: «Riga 7», «Righe 7, 9 e 12», «Foglio «1 unità», riga 12, colonna «Sigla»». */
function dove(v: VoceUI, conColonna: boolean): string {
    const righe = v.righe.length > 1 ? `righe ${IN_FILA.format(v.righe.map(String))}` : v.righe.length ? `riga ${v.righe[0]}` : '';
    if (!v.foglio && !righe) return '';
    const base = v.foglio ? `Foglio «${v.foglio}»${righe ? `, ${righe}` : ''}` : righe.charAt(0).toUpperCase() + righe.slice(1);

    return conColonna && v.colonna ? `${base}, colonna «${v.colonna}»` : base;
}

/** I quattro contatori, che sono anche i filtri. Non cinque: l'avviso non toglie validità a una riga. */
const card = computed<CardNumero[]>(() => [
    { chiave: 'tutte', etichetta: 'Righe lette', numero: totali.value.totali, attiva: filtro.value === null, senzaCroce: true, icona: Rows3 },
    { chiave: 'valide', etichetta: 'Valide', numero: totali.value.valide, attiva: filtro.value === 'valide', icona: CircleCheck, colore: 'text-emerald-700 dark:text-emerald-400' },
    { chiave: 'da-decidere', etichetta: 'Da decidere', numero: totali.value.da_decidere, attiva: filtro.value === 'da-decidere', icona: CircleHelp, colore: 'text-amber-700 dark:text-amber-400' },
    { chiave: 'errori', etichetta: 'Errori', numero: totali.value.errori, attiva: filtro.value === 'errori', icona: CircleAlert, colore: 'text-rose-700 dark:text-rose-400' },
]);

/** La barra in fondo: in grassetto come sta l'importazione, sotto che cosa fare. */
const barra = computed(() => {
    const verde = { icona: CircleCheck, tinta: 'text-emerald-600 dark:text-emerald-400' };
    const ambra = { icona: CircleHelp, tinta: 'text-amber-700 dark:text-amber-300' };
    const rosso = { icona: CircleAlert, tinta: 'text-rose-700 dark:text-rose-300' };

    if (props.confermabile) {
        const n = avvisiTotali.value;

        return { ...verde, titolo: 'Tutto pronto: niente da sistemare e niente da decidere.', sotto: n ? `${n} ${n === 1 ? 'avviso' : 'avvisi'} da leggere.` : '' };
    }
    if (props.senza_errori) {
        // «Nessun errore» stona quando i saldi non entrerebbero: la conferma piena è chiusa, e la scelta è fra correggere il file e importare il
        // resto senza i saldi.
        return { ...ambra, titolo: saldiDaDecidere.value ? 'Restano delle cose da decidere.' : 'Nessun errore, ma restano delle cose da decidere.', sotto: frasiDaDecidere.value };
    }
    if (mancaSoloIlCondominio.value) {
        // Non si corregge nel file e non si ricarica niente: si risponde qui sopra, scegliendo il condominio. Mandare a rifare
        // l'esportazione chi non ha consuntivi da esportare è un vicolo cieco.
        return { ...ambra, titolo: 'Manca solo il condominio di destinazione.', sotto: 'Sceglilo qui sopra.' };
    }
    if (condominioSenzaPermesso.value && !altriErrori.value) {
        return { ...rosso, titolo: condominioSenzaPermesso.value.messaggio, sotto: 'Chiedilo a chi amministra lo studio, oppure chiedigli di fare lui l\'importazione.' };
    }

    return { ...rosso, titolo: 'Ci sono errori da correggere nei file.', sotto: ['Sistemali e ricarica.', condominioSenzaPermesso.value?.messaggio].filter(Boolean).join(' ') };
});
</script>

<template>
    <Head title="Verifica dei file" />

    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <div class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-8 sm:px-6 md:pt-6">
            <TestaImportazione titolo="Verifica dei file" indietro @guida="mostraGuida = true" />
            <Alert v-if="flashMessage" :message="flashMessage.message" :type="flashMessage.type" />

            <section :class="RIQUADRO"><StradaImportazione :passo="2" :uuid="props.lotto.uuid" /></section>

            <!--
                «In quale condominio vanno questi dati?» — compare solo quando nessun file
                lo dichiara, fuori dal riquadro del condominio così resta visibile anche dopo
                aver scelto la destinazione se l'utente vuole correggere la scelta.
            -->
            <section v-if="props.destinazione" :class="RIQUADRO" data-testid="destinazione">
                <div class="flex items-start gap-3 px-4 py-3.5 md:px-5">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                        <Building2 class="size-4" aria-hidden="true" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <h2 class="text-sm font-semibold text-foreground">In quale condominio vanno questi dati?</h2>

                        <p v-if="props.destinazione.senza_permesso" class="mt-1 max-w-3xl text-[13px] leading-snug text-muted-foreground">
                            Importare dentro un condominio che esiste già significa modificarlo, e a te manca il
                            permesso «Modifica condomini»: chiedilo a chi amministra lo studio, oppure carica una
                            stampa che porti la testata — quella dice da sé a quale condominio appartengono i dati.
                        </p>

                        <p v-else-if="!props.destinazione.condomini.length" class="mt-1 max-w-3xl text-[13px] leading-snug text-muted-foreground">
                            Non hai ancora nessun condominio in archivio, quindi non c'è niente da scegliere. Creane
                            uno — <strong class="font-semibold text-foreground">con il suo esercizio</strong> — dall'elenco condomini e torna qui: i file
                            caricati restano dove sono. Oppure carica una stampa che porti la testata, e
                            l'importazione crea da sé sia il condominio sia l'esercizio.
                        </p>

                        <template v-else>
                            <p class="mt-0.5 max-w-3xl text-[13px] leading-snug text-muted-foreground">
                                I tuoi file non lo dicono. Scegli un condominio già in archivio, con un esercizio aperto: le unità, le persone e le tabelle entrano lì.
                            </p>
                            <div class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center">
                                <div class="w-full sm:w-80">
                                    <MenuFiltroSelect
                                        :model-value="sceltoCondominio || null"
                                        :options="opzioniCondomini"
                                        :clearable="false"
                                        placeholder="Scegli il condominio"
                                        aria-label="Condominio"
                                        @update:model-value="condominioScelto"
                                    />
                                </div>
                                <button
                                    type="button"
                                    :class="PULSANTE_NERO"
                                    :disabled="!sceltoCondominio || salvataggioInCorso"
                                    @click="salvaDestinazione"
                                >
                                    Usa questo condominio
                                </button>
                            </div>
                            <!--
                                L'esercizio si **dichiara**, non si sceglie. La sua data di inizio diventa la data di
                                inizio di ogni titolarità scritta: una tendina qui sarebbe stata un modo di sbagliare
                                l'anno senza ricevere nessun segnale. Il programma usa quello aperto, come ovunque.
                            -->
                            <p
                                v-if="sceltoCondominio"
                                class="mt-2 flex items-start gap-1.5 text-xs leading-snug"
                                :class="esercizioDelCondominio ? 'text-muted-foreground' : 'text-rose-700 dark:text-rose-300'"
                            >
                                <CalendarDays class="mt-px size-3.5 shrink-0" aria-hidden="true" />
                                <span v-if="esercizioDelCondominio">
                                    Esercizio <strong class="font-semibold text-foreground">{{ esercizioDelCondominio.nome }}</strong>
                                    ({{ esercizioDelCondominio.periodo }}): è quello aperto di questo condominio. Qui vanno chi possiede cosa e i saldi di apertura.
                                </span>
                                <!--
                                    ⚠️ **Qui c'era scritto «unità, persone e tabelle entrerebbero lo stesso»: è falso.**
                                    `ImportRunner::esegui()` si ferma al primo livello che non passa, ed «Esercizi» è il
                                    secondo: cadendo lì, i cinque livelli dopo non vengono nemmeno tentati. Misurato:
                                    zero unità scritte. Una schermata che promette metà importazione e ne consegna zero
                                    è peggio di una che dice di no.
                                -->
                                <span v-else>
                                    Questo condominio non ha un esercizio aperto, e senza non entra <strong class="font-semibold">niente</strong>:
                                    ogni unità, persona e tabella vive dentro un esercizio. Aprine uno dal condominio e
                                    torna qui — i file caricati restano dove sono.
                                </span>
                            </p>
                        </template>
                    </div>
                </div>
            </section>

            <CardNumeriElenco :card="card" nome="verifica" aria-label="Mostra solo" @scegli="filtra" />

            <div class="grid items-start gap-5" :class="props.letture.length ? 'lg:grid-cols-[minmax(0,1fr)_320px]' : ''">
                <section :class="[RIQUADRO, 'divide-y divide-border']" data-testid="livelli">
                    <h2 class="sr-only">Che cosa ho controllato</h2>
                    <p v-if="!livelliVisibili.length" class="px-4 py-6 text-center text-[13px] text-muted-foreground md:px-5">{{ niente }}</p>

                    <!--
                        Tre stati e non due: un nome doppio da dividere non è un errore, e un «da sistemare» rosso accanto a zero errori
                        diceva di fermarsi a chi poteva proseguire.
                    -->
                    <CassettoImportazione
                        v-for="livello in livelliVisibili"
                        :key="livello.chiave"
                        :nome="livello.chiave"
                        :data-livello="livello.chiave"
                        :stato="stato(livello)"
                        :titolo="livello.etichetta"
                        :prima="`${livello.contatori.valide} ${livello.contatori.valide === 1 ? 'valida' : 'valide'} su ${livello.contatori.totali}`"
                        :conto="gruppi(livello).map((g) => g.etichetta).join(', ')"
                        :badge="BADGE[stato(livello)].testo"
                        :tono="BADGE[stato(livello)].tono"
                        :aperto="aperto(livello)"
                        @apri="apriOChiudi(livello)"
                    >
                        <!-- Ogni cosa con la riga come la si vede in Excel, e il rimedio -->
                        <div class="space-y-1.5">
                            <template v-for="g in gruppi(livello)" :key="g.chiave">
                                <div
                                    v-for="(insieme, n) in conLoStessoRimedio(g.voci)"
                                    :key="g.chiave + n"
                                    class="flex gap-2 rounded-md border border-border bg-muted/30 px-3 py-2 text-[13px] leading-snug"
                                    :data-riquadro="g.chiave"
                                >
                                    <component :is="ICONA[g.chiave]" class="mt-0.5 size-3.5 shrink-0" :class="TINTA[g.chiave]" aria-hidden="true" />
                                    <div class="min-w-0 break-words">
                                        <!-- Sul telefono le voci vanno a capo: un po' d'aria dice dove ne comincia un'altra. -->
                                        <ul class="space-y-1 sm:space-y-0">
                                            <li v-for="(v, i) in insieme.voci" :key="i" class="font-medium text-foreground">
                                                <span v-if="dove(v, g.chiave === 'errori')" class="font-normal text-muted-foreground">{{ dove(v, g.chiave === 'errori') }}<span class="mx-0.5">{{ ' · ' }}</span></span>{{ v.messaggio }}
                                            </li>
                                        </ul>
                                        <p v-if="insieme.rimedio" class="mt-0.5 text-xs text-muted-foreground" data-rimedio>{{ insieme.rimedio }}</p>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </CassettoImportazione>

                    <div v-if="nonNeiFile.length && !filtro" class="flex items-center gap-3 px-4 py-3 md:px-5" data-testid="non-nei-file">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-muted/40 text-muted-foreground"><Minus class="size-4" aria-hidden="true" /></span>
                        <div class="min-w-0 flex-1">
                            <h3 class="text-[13px] font-semibold text-muted-foreground">Non nei file</h3>
                            <p class="mt-0.5 text-xs leading-snug text-muted-foreground">{{ nonNeiFile.join(', ') }}</p>
                        </div>
                    </div>
                </section>

                <!-- Cosa ho letto da quale file: risponde a «ha visto tutto?» prima che lo chieda -->
                <section v-if="props.letture.length" :class="RIQUADRO" data-testid="cosa-ho-letto">
                    <div :class="TESTA_RIQUADRO"><h2 class="text-sm font-semibold text-foreground">Cosa ho letto</h2></div>
                    <ul>
                        <li v-for="l in props.letture" :key="l.file + l.tipo" class="flex items-start gap-2.5 border-t border-border px-4 py-2.5 md:px-5">
                            <FileSpreadsheet class="mt-0.5 size-4 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                            <span class="min-w-0 flex-1">
                                <span class="block text-[13px] font-medium break-words text-foreground">{{ l.file }}</span>
                                <span class="block text-xs text-muted-foreground">{{ l.tipo }}</span>
                            </span>
                            <span class="shrink-0 text-xs text-muted-foreground tabular-nums">{{ l.righe }} {{ l.righe === 1 ? 'riga' : 'righe' }}</span>
                        </li>
                    </ul>
                </section>
            </div>

            <BarraImportazione>
                <div class="flex min-w-0 flex-1 items-center gap-3 text-xs leading-snug" data-piede>
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-muted/40"><component :is="barra.icona" class="size-4" :class="barra.tinta" aria-hidden="true" /></span>
                    <div class="min-w-0 space-y-0.5 text-muted-foreground">
                        <p class="text-[13px] font-semibold break-words text-foreground">{{ barra.titolo }}</p>
                        <p>{{ barra.sotto }} Niente è ancora entrato in archivio.</p>
                    </div>
                </div>
                <div class="flex shrink-0 flex-wrap gap-2">
                    <Link :href="route('import.riconoscimento', props.lotto.uuid)" :class="PULSANTE_CHIARO">Indietro</Link>
                    <Link v-if="props.senza_errori" :href="route('import.anteprima', props.lotto.uuid)" :class="PULSANTE_NERO">
                        Vedi cosa entrerà
                        <ArrowRight class="size-3.5 shrink-0" aria-hidden="true" />
                    </Link>
                    <button v-else type="button" :class="PULSANTE_NERO" disabled>
                        Vedi cosa entrerà
                        <ArrowRight class="size-3.5 shrink-0" aria-hidden="true" />
                    </button>
                </div>
            </BarraImportazione>
        </div>

        <ImportGuide v-model:open="mostraGuida" />
    </AppLayout>
</template>
