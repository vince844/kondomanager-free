<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * S2 — Riconoscimento: cosa credo che sia ciascun file, e cosa ne ricavo.
 *
 * Tre scelte di disegno, tutte con un motivo:
 *
 * 1. **Il punteggio è un suggerimento, non un verdetto.** Su ogni riga c'è il menu del tipo: quando il
 *    sistema sbaglia, l'ultima parola è dell'amministratore. Le alternative sono ordinate per
 *    probabilità, così non deve cercare il secondo classificato in un elenco alfabetico.
 * 2. **Cosa manca resta sempre esplicito.** Chi migra ha paura di perdere pezzi, non di averne
 *    troppi.
 * 3. **Le colonne ignorate si mostrano sempre**, anche quando è tutto verde: è l'unica risposta
 *    possibile a «ma le mie note dove sono finite?».
 */
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowRight, ChevronDown, CircleAlert, CircleCheck, CircleHelp, FileSpreadsheet, X } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import Alert from '@/components/Alert.vue';
import BadgeElenco from '@/components/BadgeElenco.vue';
import MenuFiltroSelect from '@/components/MenuFiltroSelect.vue';
import ImportGuide from '@/components/guides/ImportGuide.vue';
import BarraImportazione from '@/components/import/BarraImportazione.vue';
import StradaImportazione from '@/components/import/StradaImportazione.vue';
import TestaImportazione from '@/components/import/TestaImportazione.vue';
import { PULSANTE_CHIARO, PULSANTE_NERO, RIQUADRO, TESTA_RIQUADRO } from '@/components/impostazioni/caselle/classi';
import type { Flash } from '@/types/flash';

interface FileRiconosciuto {
    id: number;
    nome: string;
    dimensione_kb: number;
    tipo: string | null;
    tipo_etichetta: string | null;
    produce: string | null;
    importabile: boolean;
    confidenza: number | null;
    fiducia: 'alta' | 'media' | 'nessuna';
    forzato: boolean;
    foglio: string | null;
    colonne_riconosciute: string[];
    colonne_ignorate: string[];
    errore: string | null;
}

const props = defineProps<{
    lotto: { uuid: string; stato: string };
    file: FileRiconosciuto[];
    tipi: { valore: string; etichetta: string; produce: string; importabile: boolean }[];
    mancanti: { cosa: string; serve_per: string; bloccante: boolean }[];
}>();

const GRIGLIA = 'grid-cols-[minmax(0,1fr)_auto] gap-x-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_116px_96px]';

// Il flash si legge dai props di pagina: `<Alert />` senza props rende una scatola vuota
// con la sua × — un avviso che avvisa di niente, e in cima alla schermata più delicata.
const page = usePage<{ flash: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash.message);

const mostraGuida = ref(false);
const colonneAperte = ref<Record<number, boolean>>({});

const opzioniTipi = computed(() => props.tipi.map((t) => ({ value: t.valore, label: t.etichetta })));
const riconosciuti = computed(() => props.file.filter((f) => f.tipo).length);

// Il colore è il verdetto, il numero è il dettaglio: un 96% nero e un 72% nero non dicono
// niente di diverso, e il riconoscimento è proprio la cosa su cui l'utente deve poter esitare.
const tonoFiducia = (f: FileRiconosciuto['fiducia']): 'verde' | 'ambra' | 'neutro' =>
    f === 'alta' ? 'verde' : f === 'media' ? 'ambra' : 'neutro';

function cambiaTipo(file: FileRiconosciuto, valore: string) {
    router.put(route('import.file.tipo', [props.lotto.uuid, file.id]), { report_type: valore }, {
        preserveScroll: true,
    });
}

/**
 * La tendina ha scelto un tipo.
 *
 * ⚠️ **Il `null` si ignora invece di essere spedito.** Il menu può emettere `null` quando la
 * selezione si svuota, e mandarlo al server significherebbe chiedergli di dimenticare il tipo di
 * un file — cioè il contrario di quello che l'utente sta facendo. La tendina è `:clearable="false"`
 * proprio per non offrire quel gesto, e questa guardia è la seconda rete: la prima è una prop, e
 * una prop si toglie senza accorgersene.
 */
function tipoScelto(file: FileRiconosciuto, valore: string | null) {
    if (valore === null) {
        return;
    }

    cambiaTipo(file, valore);
}

function escludi(file: FileRiconosciuto) {
    router.delete(route('import.file.escludi', [props.lotto.uuid, file.id]), { preserveScroll: true });
}

const utilizzabili = () => props.file.filter((f) => f.tipo && f.importabile).length;
// Il conto e che cosa resta da fare, nella barra accanto al pulsante.
const tuttiRiconosciuti = computed(() => props.file.length > 0 && riconosciuti.value === props.file.length);
const esito = computed(() => {
    const tot = props.file.length;
    const ignoti = tot - riconosciuti.value;
    const conto = `Ho riconosciuto ${riconosciuti.value} file su ${tot}`;

    if (tot === 0) {
        return 'Non resta nessun file: torna a «Importa dati» e caricane altri.';
    }
    if (tot === 1 && ignoti === 1) {
        return 'Non ho riconosciuto il file: scegli tu il tipo, oppure escludilo.';
    }
    if (ignoti > 0) {
        return ignoti === 1
            ? `${conto}: per l'altro scegli tu il tipo, oppure escludilo.`
            : `${conto}: per gli altri scegli tu il tipo, oppure escludili.`;
    }
    if (utilizzabili() < tot) {
        return `${conto}, ma ne uso ${utilizzabili()}: nell'elenco c'è scritto perché.`;
    }

    return tot === 1 ? 'Ho riconosciuto il file e lo uso.' : `${conto} e li uso tutti.`;
});

const haColonne = (f: FileRiconosciuto) => f.colonne_riconosciute.length > 0 || f.colonne_ignorate.length > 0;

function toggleColonne(id: number) {
    colonneAperte.value[id] = !colonneAperte.value[id];
}

function etichettaColonne(f: FileRiconosciuto): string {
    const lette = f.colonne_riconosciute.length;
    const ignorate = f.colonne_ignorate.length;

    return `${lette} ${lette === 1 ? 'colonna letta' : 'colonne lette'}, ${ignorate} ${ignorate === 1 ? 'ignorata' : 'ignorate'}`;
}

// Coda 759 (1), 1.12.0-beta.14: «Puoi proseguire lo stesso» vale solo per i file che non fermano niente. Quello che ferma — l'Elenco
// unità, quando ci sono i saldi del riparto — sta sopra, in rosso; gli altri sotto, «quando vuoi, anche dopo» (la bozza approvata,
// scena 1). Prima la card diceva le due cose insieme, e la seconda era falsa per il primo file.
const bloccanti = computed(() => props.mancanti.filter((m) => m.bloccante));
const facoltativi = computed(() => props.mancanti.filter((m) => !m.bloccante));
</script>

<template>
    <Head title="Riconoscimento dei file" />

    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <div class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-8 sm:px-6 md:pt-6">
            <TestaImportazione titolo="Riconoscimento dei file" indietro @guida="mostraGuida = true" />
            <Alert v-if="flashMessage" :message="flashMessage.message" :type="flashMessage.type" />

            <section :class="RIQUADRO" data-testid="riconoscimento">
                <StradaImportazione :passo="1" :uuid="props.lotto.uuid" />

                <!-- L'elenco si spiega da solo: i nomi delle colonne restano per chi usa un lettore di schermo. -->
                <div role="table" aria-label="I file caricati" class="border-t border-border pt-10">
                    <div role="row" class="sr-only">
                        <span role="columnheader">File</span>
                        <span role="columnheader">Che cos'è</span>
                        <span role="columnheader">Affidabilità</span>
                        <span role="columnheader" class="text-right"><span class="sr-only">Azione</span></span>
                    </div>

                    <div
                        v-for="f in props.file"
                        :key="f.id"
                        :data-file="f.id"
                        role="rowgroup"
                        class="border-t border-border nth-2:border-t-0"
                    >
                        <div role="row" :class="[GRIGLIA, 'grid items-start gap-y-2.5 px-4 py-3.5 md:px-5']">
                            <!--
                                Su schermo largo le due righe di testo stanno alla stessa altezza di quelle accanto: il nome con il
                                testo del menu (per questo è alto quanto lui), i dati del file con «Ne ricavo».
                            -->
                            <div role="cell" class="col-span-2 flex min-w-0 items-start gap-3 lg:col-span-1 lg:items-center">
                                <span
                                    class="flex size-9 shrink-0 items-center justify-center rounded-lg border"
                                    :class="f.tipo ? 'border-border bg-muted/40' : 'border-amber-200 bg-amber-50 dark:border-amber-500/30 dark:bg-amber-500/10'"
                                >
                                    <FileSpreadsheet v-if="f.tipo" class="size-4 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                                    <CircleHelp v-else class="size-4 text-amber-700 dark:text-amber-300" aria-hidden="true" />
                                </span>
                                <div class="min-w-0">
                                    <p class="text-[13px] font-semibold break-words text-foreground lg:flex lg:min-h-8 lg:items-center" data-nome>
                                        <span class="min-w-0 break-words">{{ f.nome }}</span>
                                    </p>
                                    <div
                                        class="mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs leading-snug text-muted-foreground tabular-nums lg:mt-1"
                                        data-dati
                                    >
                                        <span>{{ f.dimensione_kb }} KB<template v-if="f.foglio"> · foglio «{{ f.foglio }}»</template></span>
                                        <!--
                                            Le colonne: **sempre**, anche quando è tutto verde — che è esattamente il caso in cui
                                            servono. È l'unica risposta possibile a «ma le mie note dove sono finite?», e una domanda
                                            che non trova risposta qui diventa un'email di assistenza. Il filtro guardava solo le
                                            ignorate, quindi su un file mappato alla perfezione il pannello spariva del tutto.
                                        -->
                                        <template v-if="haColonne(f)">
                                            <span class="hidden sm:inline" aria-hidden="true">·</span>
                                            <button
                                                type="button"
                                                class="inline-flex cursor-pointer items-center gap-1 rounded-sm font-medium text-foreground underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-3 focus-visible:outline-neutral-400"
                                                :aria-expanded="colonneAperte[f.id] ? 'true' : 'false'"
                                                @click="toggleColonne(f.id)"
                                            >
                                                {{ etichettaColonne(f) }}
                                                <ChevronDown
                                                    class="size-3.5 shrink-0 text-muted-foreground transition-transform"
                                                    :class="{ 'rotate-180': colonneAperte[f.id] }"
                                                    aria-hidden="true"
                                                />
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </div>

                            <div role="cell" class="col-span-2 min-w-0 lg:col-span-1">
                                <MenuFiltroSelect
                                    :model-value="f.tipo ?? null"
                                    :options="opzioniTipi"
                                    :clearable="false"
                                    placeholder="Scegli il tipo…"
                                    :aria-label="`Che cos'è ${f.nome}`"
                                    @update:model-value="(valore: string | null) => tipoScelto(f, valore)"
                                />
                                <p v-if="f.tipo && f.importabile && f.produce" class="mt-1 text-xs leading-snug text-muted-foreground">
                                    Ne ricavo: {{ f.produce }}
                                </p>
                                <p v-else-if="f.tipo && f.produce" class="mt-1 text-xs leading-snug text-muted-foreground">
                                    {{ f.produce }}
                                </p>
                                <p v-else-if="!f.tipo" class="mt-1 text-xs leading-snug text-amber-800 dark:text-amber-300">
                                    {{ f.produce ?? 'Non so cosa sia: scegli tu il tipo, oppure escludilo.' }}
                                </p>
                                <p v-if="f.errore" class="mt-1 text-xs text-rose-700 dark:text-rose-300">{{ f.errore }}</p>
                            </div>

                            <div role="cell" class="flex min-h-[30px] flex-wrap items-center gap-1.5 lg:min-h-8">
                                <BadgeElenco v-if="f.forzato" tono="neutro">scelto da te</BadgeElenco>
                                <BadgeElenco v-else-if="!f.tipo" tono="ambra">da scegliere</BadgeElenco>
                                <BadgeElenco v-else-if="f.confidenza !== null" :tono="tonoFiducia(f.fiducia)" class="tabular-nums">
                                    sicuro al {{ f.confidenza }}%
                                </BadgeElenco>
                                <span v-else class="text-xs text-muted-foreground">—</span>
                            </div>

                            <div role="cell" class="flex justify-end lg:min-h-8 lg:items-center">
                                <button type="button" :class="PULSANTE_CHIARO" @click="escludi(f)">
                                    <X class="size-3.5 shrink-0" aria-hidden="true" />
                                    Escludi
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="colonneAperte[f.id]"
                            class="mx-4 mb-3.5 divide-y divide-border rounded-lg border border-border bg-muted/30 md:mr-5 md:ml-17"
                            data-testid="colonne-del-file"
                        >
                            <div class="grid gap-x-4 gap-y-1.5 px-3.5 py-3 sm:grid-cols-[76px_minmax(0,1fr)]" data-colonne="lette">
                                <p class="text-xs leading-[22px] font-medium text-foreground tabular-nums">
                                    {{ f.colonne_riconosciute.length }} {{ f.colonne_riconosciute.length === 1 ? 'letta' : 'lette' }}
                                </p>
                                <div v-if="f.colonne_riconosciute.length" class="flex flex-wrap gap-1">
                                    <BadgeElenco v-for="c in f.colonne_riconosciute" :key="c" tono="bianco">{{ c }}</BadgeElenco>
                                </div>
                                <p v-else class="text-xs leading-[22px] text-muted-foreground">Di questo file non ho letto niente.</p>
                            </div>
                            <div class="grid gap-x-4 gap-y-1.5 px-3.5 py-3 sm:grid-cols-[76px_minmax(0,1fr)]" data-colonne="ignorate">
                                <p class="text-xs leading-[22px] font-medium text-foreground tabular-nums">
                                    {{ f.colonne_ignorate.length }} {{ f.colonne_ignorate.length === 1 ? 'ignorata' : 'ignorate' }}
                                </p>
                                <div v-if="f.colonne_ignorate.length" class="space-y-1.5">
                                    <div class="flex flex-wrap gap-1">
                                        <BadgeElenco v-for="c in f.colonne_ignorate" :key="c" tono="neutro">{{ c }}</BadgeElenco>
                                    </div>
                                    <p class="text-xs leading-snug text-muted-foreground">
                                        Non hanno un corrispondente nel programma. Se ti servono, scrivici.
                                    </p>
                                </div>
                                <p v-else class="text-xs leading-[22px] text-muted-foreground">Di questo file ho letto tutto.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!--
                «Niente è ancora entrato in archivio» toglie la paura a chi sta per premere un pulsante su un archivio che
                non è suo: va letta **mentre** si guarda quel pulsante, non sotto, quando la decisione è già presa.
                Il conto dei file riconosciuti sta solo qui: sopra l'elenco sarebbe la stessa frase due volte.
            -->
            <BarraImportazione>
                <div class="flex min-w-0 flex-1 items-center gap-3 text-xs leading-snug">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-muted/40">
                        <CircleCheck v-if="tuttiRiconosciuti" class="size-4 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                        <CircleHelp v-else class="size-4 text-amber-700 dark:text-amber-300" aria-hidden="true" />
                    </span>
                    <div class="min-w-0 space-y-0.5 text-muted-foreground">
                        <p class="text-[13px] font-semibold break-words text-foreground tabular-nums" data-esito>{{ esito }}</p>
                        <p><template v-if="props.file.length">Se ho sbagliato un tipo, cambialo tu nell'elenco. </template>Niente è ancora entrato in archivio.</p>
                    </div>
                </div>
                <Link v-if="props.file.length" :href="route('import.verifica', props.lotto.uuid)" :class="PULSANTE_NERO">
                    <span class="tabular-nums">{{ utilizzabili() ? `Verifica ${utilizzabili()} file` : 'Verifica i file' }}</span>
                    <ArrowRight class="size-3.5 shrink-0" aria-hidden="true" />
                </Link>
            </BarraImportazione>

            <section v-if="props.mancanti.length" :class="RIQUADRO" data-testid="file-mancanti">
                <div :class="TESTA_RIQUADRO">
                    <h2 class="text-sm font-semibold text-foreground">
                        {{ bloccanti.length ? 'Mancano dei file' : 'Cosa manca, se vuoi saperlo prima' }}
                    </h2>
                    <p v-if="!bloccanti.length" class="text-xs text-muted-foreground">
                        Puoi proseguire lo stesso e aggiungere questi file quando vuoi.
                    </p>
                </div>
                <ul v-if="bloccanti.length" data-mancanti="bloccanti">
                    <li
                        v-for="m in bloccanti"
                        :key="m.cosa"
                        class="grid gap-x-3 gap-y-1 border-t border-border px-4 py-2.5 sm:grid-cols-[92px_minmax(0,1fr)] sm:items-baseline md:px-5"
                    >
                        <span class="flex">
                            <BadgeElenco tono="rosso">
                                <CircleAlert class="size-3" aria-hidden="true" />
                                serve
                            </BadgeElenco>
                        </span>
                        <span class="text-[13px] leading-snug text-foreground">
                            Manca <strong class="font-semibold">{{ m.cosa }}</strong>: serve per {{ m.serve_per }}.
                            <span class="block text-xs text-rose-700 dark:text-rose-300">senza, persone e saldi non entrano</span>
                        </span>
                    </li>
                </ul>
                <div v-if="facoltativi.length" data-mancanti="facoltativi" :class="!bloccanti.length ? 'border-t border-border' : ''">
                    <p v-if="bloccanti.length" class="border-t border-border px-4 pt-2.5 text-xs text-muted-foreground md:px-5">
                        Questi puoi aggiungerli quando vuoi, anche dopo:
                    </p>
                    <ul>
                        <li
                            v-for="(m, idx) in facoltativi"
                            :key="m.cosa"
                            class="grid gap-x-3 gap-y-1 px-4 py-2.5 sm:grid-cols-[92px_minmax(0,1fr)] sm:items-baseline md:px-5"
                            :class="idx > 0 ? 'border-t border-border' : ''"
                        >
                            <span class="flex"><BadgeElenco tono="neutro">facoltativo</BadgeElenco></span>
                            <span class="text-[13px] leading-snug text-foreground">
                                Manca <strong class="font-semibold">{{ m.cosa }}</strong>: serve per {{ m.serve_per }}.
                            </span>
                        </li>
                    </ul>
                </div>
            </section>
        </div>

        <ImportGuide v-model:open="mostraGuida" />
    </AppLayout>
</template>
