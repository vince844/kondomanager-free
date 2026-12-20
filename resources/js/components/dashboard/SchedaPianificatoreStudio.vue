<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La scheda «Pianificatore» della dashboard dello studio (decisione 1053, bozza `docs/design/dashboard_pianificatore_*.jpg`): il riquadro del rimedio
 * quando è fermo o i lavori non partono (al posto dell'avviso in cima alla pagina), quattro cifre, la mappa dei giri degli ultimi 7 giorni, l'anello
 * degli esiti dei lavori a orario e i lavori uno per uno. I dati: `SchedaDelPianificatore` (prop differita); il riquadro del rimedio: l'avviso della
 * pagina (`AvvisoDelPianificatore`), che arriva subito. I pulsanti del rimedio e i collegamenti solo a chi gestisce le impostazioni generali.
 */
import { computed, onBeforeUnmount, onMounted, ref, type Component } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Activity, ArrowRight, Clock, Mail, RotateCw } from 'lucide-vue-next';
import AttesaDellaScheda from '@/components/dashboard/AttesaDellaScheda.vue';
import PianificatoreFermoGuide from '@/components/guides/PianificatoreFermoGuide.vue';
import { daQuandoFermo } from '@/lib/pianificatore/schedaDelPianificatore';
import { testiDellAvviso, tonoDellAvviso, type AvvisoPianificatore, type TonoDellAvviso } from '@/lib/pianificatore/avvisoDelPianificatore';
import {
    anelloDegliEsiti,
    BADGE_DEGLI_ESITI,
    cifreDellaScheda,
    fraseDellAnello,
    fraseDellaMappa,
    mappaDeiGiri,
    notaDeiLavori,
    righeDeiLavori,
    sottotitoloDellAnello,
    type Cifra,
    type DatiSchedaPianificatore,
    type StatoDellOra,
} from '@/lib/pianificatore/schedaDelPianificatore';

const props = defineProps<{
    scheda?: DatiSchedaPianificatore;
    avviso?: AvvisoPianificatore | null;
}>();

// Le frasi «40 secondi fa» si rileggono ogni 30 secondi; i dati restano quelli caricati con la pagina.
const adesso = ref(new Date());
let orologio: ReturnType<typeof setInterval> | null = null;
onMounted(() => {
    orologio = setInterval(() => (adesso.value = new Date()), 30_000);
});
onBeforeUnmount(() => {
    if (orologio) clearInterval(orologio);
});

const guidaAperta = ref(false);

const rimedio = computed(() => {
    if (!props.avviso) return null;
    const testi = testiDellAvviso(props.avviso, adesso.value);
    const fermo = props.avviso.tipo === 'fermo';
    const dal = props.avviso.dal ? new Date(props.avviso.dal) : null;

    return {
        fermo,
        tono: tonoDellAvviso(props.avviso),
        titolo: fermo ? `Il pianificatore è fermo${dal ? ` ${daQuandoFermo(dal, adesso.value)}` : ''}` : testi.titolo,
        testo: testi.testo,
        pulsante: props.avviso.puo_cambiare ? testi.pulsante : null,
    };
});

const cifre = computed(() => (props.scheda ? cifreDellaScheda(props.scheda, adesso.value) : null));
const mappa = computed(() => (props.scheda ? mappaDeiGiri(props.scheda, adesso.value) : null));
const fraseMappa = computed(() => (props.scheda && mappa.value ? fraseDellaMappa(props.scheda, mappa.value, adesso.value) : ''));
const anello = computed(() => (props.scheda ? anelloDegliEsiti(props.scheda.esiti) : null));
const righe = computed(() => (props.scheda ? righeDeiLavori(props.scheda, adesso.value) : []));
const nota = computed(() => notaDeiLavori(righe.value));

// Il riquadro del rimedio nei tre toni della decisione 1207: rosso fermo, ambra con i lavori in attesa, grigio con il pianificatore interno.
const TONI_DEL_RIMEDIO: Record<TonoDellAvviso, { riquadro: string; titolo: string; testo: string }> = {
    rosso: {
        riquadro: 'border-rose-200 bg-rose-50 dark:border-rose-900 dark:bg-rose-950/30',
        titolo: 'text-rose-800 dark:text-rose-200',
        testo: 'text-rose-800/90 dark:text-rose-200/90',
    },
    ambra: {
        riquadro: 'border-amber-200 bg-amber-50 dark:border-amber-900 dark:bg-amber-950/30',
        titolo: 'text-amber-900 dark:text-amber-200',
        testo: 'text-amber-900/90 dark:text-amber-200/90',
    },
    neutro: { riquadro: 'border-border bg-muted/40', titolo: 'text-foreground', testo: 'text-muted-foreground' },
};

const CIRCONFERENZA = 2 * Math.PI * 64;

const COLORE_DEL_VALORE: Record<Cifra['tono'], string> = {
    verde: 'text-foreground',
    rosso: 'text-rose-600 dark:text-rose-400',
    grigio: 'text-muted-foreground',
    normale: 'text-foreground',
};

const STILE_DELL_ORA: Record<StatoDellOra, string> = {
    pieno: 'background:#10b981',
    parte: 'background:#6ee7b7',
    fermo: 'background:#fda4af',
    // Con il pianificatore interno, l'ora a programma chiuso: grigio, non rosa (decisione 1208).
    chiuso: 'background:#e2e8f0',
    futuro: 'background:transparent;outline:1px dashed var(--border);outline-offset:-1px',
    prima: 'background:var(--muted)',
};

/** Il piede della card «Stato»: il rimedio quando è fermo, «Automazione cloud» quando gira; solo a chi gestisce le impostazioni. */
const piedeDelloStato = computed<{ testo: string; link: string | null; guida: boolean } | null>(() => {
    if (!props.scheda?.puo_cambiare) return null;
    if (rimedio.value?.fermo && props.avviso) {
        if (!rimedio.value.pulsante) return null;
        return { testo: rimedio.value.pulsante, link: props.avviso.link, guida: props.avviso.rimedio === 'seconda_riga' };
    }

    return props.scheda.link_automazione ? { testo: 'Automazione cloud', link: props.scheda.link_automazione, guida: false } : null;
});

const icone: Record<'stato' | 'ultimoGiro' | 'lavori' | 'email', Component> = { stato: Activity, ultimoGiro: Clock, lavori: RotateCw, email: Mail };
const TITOLI = { stato: 'Stato', ultimoGiro: "L'ultimo giro", lavori: 'Lavori in attesa', email: 'Email ferme' } as const;
const ORDINE = ['stato', 'ultimoGiro', 'lavori', 'email'] as const;

const ASSI = [0, 6, 12, 18, 23];
</script>

<template>
    <div class="space-y-5" data-scheda-pianificatore>
        <!-- Il rimedio: al posto dell'avviso in cima alla dashboard. -->
        <div
            v-if="rimedio"
            data-rimedio-pianificatore
            :data-tipo="rimedio.fermo ? 'fermo' : 'arretrato'"
            :data-tono="rimedio.tono"
            class="flex flex-wrap items-center justify-between gap-3 rounded-xl border px-5 py-3.5"
            :class="TONI_DEL_RIMEDIO[rimedio.tono].riquadro"
            role="status"
        >
            <!-- Il testo si allarga e lascia i pulsanti a destra anche quando va a capo; sul telefono i pulsanti scendono sotto. -->
            <div class="min-w-0 flex-1 basis-80" data-rimedio-testo>
                <p class="text-[15px] font-semibold" :class="TONI_DEL_RIMEDIO[rimedio.tono].titolo" data-rimedio-titolo>
                    {{ rimedio.titolo }}
                </p>
                <p class="mt-0.5 text-[13px]" :class="TONI_DEL_RIMEDIO[rimedio.tono].testo">
                    {{ rimedio.testo }}
                </p>
            </div>
            <div v-if="avviso?.puo_cambiare" class="flex shrink-0 flex-wrap items-center gap-2">
                <button
                    type="button"
                    data-azione="che-cosa-vuol-dire"
                    class="inline-flex h-[30px] cursor-pointer items-center rounded-md border border-neutral-300 bg-card px-3 text-xs font-medium text-foreground transition-colors hover:bg-muted dark:border-neutral-700 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                    @click="guidaAperta = true"
                >
                    Che cosa vuol dire
                </button>
                <button
                    v-if="rimedio.pulsante && avviso.rimedio === 'seconda_riga'"
                    type="button"
                    data-azione="rimedio-pianificatore"
                    class="inline-flex h-[30px] cursor-pointer items-center rounded-md bg-neutral-950 px-3 text-xs font-semibold text-white transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                    @click="guidaAperta = true"
                >
                    {{ rimedio.pulsante }}
                </button>
                <Link
                    v-else-if="rimedio.pulsante && avviso.link"
                    :href="avviso.link"
                    data-azione="rimedio-pianificatore"
                    class="inline-flex h-[30px] items-center rounded-md bg-neutral-950 px-3 text-xs font-semibold text-white transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                >
                    {{ rimedio.pulsante }}
                </Link>
            </div>
        </div>

        <!-- Il registro non ancora arrivato: l'icona degli elenchi, nello spazio che avrà la scheda (decisione 1446). -->
        <template v-if="!scheda">
            <AttesaDellaScheda data-caricamento-pianificatore frase="Carico il registro dei giri…">
                <div class="space-y-5">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div v-for="n in 4" :key="n" class="h-36" />
                    </div>
                    <div class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)]">
                        <div class="h-80" />
                        <div class="h-80" />
                    </div>
                    <div class="h-64" />
                </div>
            </AttesaDellaScheda>
        </template>

        <template v-else-if="cifre && mappa && anello">
            <!-- Le quattro cifre. -->
            <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div
                    v-for="chiave in ORDINE"
                    :key="chiave"
                    :data-cifra="chiave"
                    class="flex flex-col overflow-hidden rounded-xl border border-border bg-card shadow-2xs"
                >
                    <div class="flex-1 px-4 pt-4 pb-3">
                        <div class="flex items-center justify-between text-[13px] text-muted-foreground">
                            <span>{{ TITOLI[chiave] }}</span>
                            <component :is="icone[chiave]" class="size-4" />
                        </div>
                        <div class="mt-2 text-[28px] leading-9 font-bold tracking-tight tabular-nums" :class="COLORE_DEL_VALORE[cifre[chiave].tono]" data-valore>
                            <span v-if="chiave === 'stato'" class="inline-flex items-center gap-2">
                                <span class="size-2.5 rounded-full" :class="scheda.stato.fermo ? 'bg-rose-500' : 'bg-emerald-500'" data-pallino-stato />
                                {{ cifre[chiave].valore }}
                            </span>
                            <template v-else>{{ cifre[chiave].valore }}</template>
                        </div>
                        <div class="text-xs text-muted-foreground" data-sotto>{{ cifre[chiave].sotto }}</div>
                    </div>
                    <template v-if="chiave === 'stato' && piedeDelloStato">
                        <button
                            v-if="piedeDelloStato.guida || !piedeDelloStato.link"
                            type="button"
                            data-piede="stato"
                            class="flex cursor-pointer items-center justify-between border-t border-border/60 px-4 py-2.5 text-[13px] font-medium text-foreground transition-colors hover:bg-muted/40"
                            @click="guidaAperta = true"
                        >
                            <span>{{ piedeDelloStato.testo }}</span>
                            <ArrowRight class="size-3.5 text-muted-foreground" />
                        </button>
                        <Link
                            v-else
                            :href="piedeDelloStato.link"
                            data-piede="stato"
                            class="flex items-center justify-between border-t border-border/60 px-4 py-2.5 text-[13px] font-medium text-foreground transition-colors hover:bg-muted/40"
                        >
                            <span>{{ piedeDelloStato.testo }}</span>
                            <ArrowRight class="size-3.5 text-muted-foreground" />
                        </Link>
                    </template>
                    <Link
                        v-if="chiave === 'email' && scheda.link_registri && scheda.stato.email_ferme > 0"
                        :href="scheda.link_registri"
                        data-piede="email"
                        class="flex items-center justify-between border-t border-border/60 px-4 py-2.5 text-[13px] font-medium text-foreground transition-colors hover:bg-muted/40"
                    >
                        <span>Registri</span>
                        <ArrowRight class="size-3.5 text-muted-foreground" />
                    </Link>
                </div>
            </section>

            <section class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)]">
                <!-- La mappa dei giri. -->
                <div class="flex flex-col overflow-hidden rounded-xl border border-border bg-card shadow-2xs" data-mappa-giri>
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border/60 px-5 py-3.5">
                        <div class="min-w-0">
                            <h3 class="text-[15px] font-semibold text-foreground">I giri degli ultimi 7 giorni</h3>
                            <p class="mt-0.5 text-xs text-muted-foreground" data-sottotitolo-mappa>
                                {{ mappa.allaRichieste ? 'Un quadretto per ora: verde quando il programma era aperto' : 'Un quadretto per ora: verde se il pianificatore ha girato' }}
                            </p>
                        </div>
                        <span class="text-xs text-muted-foreground tabular-nums" data-ore-con-giri>
                            {{ mappa.allaRichieste ? `${mappa.oreConGiri} ore con il programma aperto` : `${mappa.oreConGiri} ore su ${mappa.oreContate}` }}
                        </span>
                    </div>
                    <div class="flex-1 space-y-1.5 overflow-x-auto px-5 py-4">
                        <div v-for="giorno in mappa.giorni" :key="giorno.etichetta" class="flex items-center gap-3" data-giorno>
                            <span class="w-16 shrink-0 text-xs text-muted-foreground tabular-nums">{{ giorno.etichetta }}</span>
                            <div class="flex gap-[3px]">
                                <span
                                    v-for="cella in giorno.celle"
                                    :key="cella.ora"
                                    :title="cella.titolo"
                                    :data-ora="cella.stato"
                                    class="block size-5 shrink-0 rounded-[4px]"
                                    :style="STILE_DELL_ORA[cella.stato]"
                                />
                            </div>
                        </div>
                        <div class="flex items-center gap-3">
                            <span class="w-16 shrink-0" />
                            <div class="relative h-4 shrink-0" :style="{ width: `${24 * 23 - 3}px` }">
                                <span v-for="h in ASSI" :key="h" class="absolute text-xs text-muted-foreground tabular-nums" :style="{ left: `${h * 23}px` }">
                                    {{ String(h).padStart(2, '0') }}
                                </span>
                            </div>
                        </div>
                        <div v-if="mappa.allaRichieste" class="flex flex-wrap items-center gap-4 pt-2 text-xs text-muted-foreground" data-legenda-mappa="alle-richieste">
                            <span class="inline-flex items-center gap-1.5"><span class="block size-2.5 rounded-[3px]" style="background: #10b981" />Programma aperto</span>
                            <span class="inline-flex items-center gap-1.5"><span class="block size-2.5 rounded-[3px]" style="background: #e2e8f0" />Programma chiuso</span>
                        </div>
                        <div v-else class="flex flex-wrap items-center gap-4 pt-2 text-xs text-muted-foreground" data-legenda-mappa="cron">
                            <span class="inline-flex items-center gap-1.5"><span class="block size-2.5 rounded-[3px]" style="background: #10b981" />Ha girato</span>
                            <span class="inline-flex items-center gap-1.5"><span class="block size-2.5 rounded-[3px]" style="background: #6ee7b7" />Solo una parte dell'ora</span>
                            <span class="inline-flex items-center gap-1.5"><span class="block size-2.5 rounded-[3px]" style="background: #fda4af" />Fermo</span>
                        </div>
                    </div>
                    <div class="border-t border-border/60 bg-muted/30 px-5 py-2.5 text-xs text-muted-foreground" data-frase-mappa>{{ fraseMappa }}</div>
                </div>

                <!-- L'anello degli esiti. -->
                <div class="flex flex-col overflow-hidden rounded-xl border border-border bg-card shadow-2xs" data-anello-esiti>
                    <div class="border-b border-border/60 px-5 py-3.5">
                        <h3 class="text-[15px] font-semibold text-foreground">Gli esiti dei lavori a orario</h3>
                        <p class="mt-0.5 text-xs text-muted-foreground">{{ sottotitoloDellAnello(scheda, adesso) }}</p>
                    </div>
                    <div class="flex flex-1 items-center justify-center gap-6 px-5 py-5">
                        <div class="relative size-36 shrink-0">
                            <svg viewBox="0 0 160 160" class="size-full -rotate-90" aria-hidden="true">
                                <circle cx="80" cy="80" r="64" fill="none" stroke-width="13" class="stroke-muted" />
                                <circle
                                    v-for="arco in anello.archi"
                                    :key="arco.chiave"
                                    :data-arco="arco.chiave"
                                    cx="80"
                                    cy="80"
                                    r="64"
                                    fill="none"
                                    stroke-width="13"
                                    :stroke="arco.colore"
                                    :stroke-dasharray="`${arco.lunghezza} ${CIRCONFERENZA - arco.lunghezza}`"
                                    :stroke-dashoffset="-arco.spostamento"
                                />
                            </svg>
                            <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center tabular-nums">
                                <span class="text-2xl font-bold tracking-tight text-foreground" data-riusciti>{{ anello.riusciti === null ? '—' : `${anello.riusciti}%` }}</span>
                                <span class="text-xs text-muted-foreground">riusciti</span>
                            </div>
                        </div>
                        <div class="min-w-0 flex-1 space-y-1 text-xs">
                            <div v-for="voce in anello.voci" :key="voce.chiave" :data-voce-esito="voce.chiave" class="flex items-center justify-between gap-2 rounded-md px-2 py-1">
                                <span class="flex items-center gap-2 font-medium text-foreground">
                                    <span class="size-2 shrink-0 rounded-full" :style="{ background: voce.colore }" />{{ voce.etichetta }}
                                </span>
                                <span class="text-foreground tabular-nums">
                                    <b>{{ voce.quanti }}</b> <span class="text-muted-foreground">({{ voce.percentuale }}%)</span>
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="border-t border-border/60 bg-muted/30 px-5 py-2.5 text-xs text-muted-foreground" data-frase-anello>{{ fraseDellAnello(scheda) }}</div>
                </div>
            </section>

            <!-- I lavori, uno per uno. -->
            <div class="flex flex-col overflow-hidden rounded-xl border border-border bg-card shadow-2xs" data-tabella-lavori>
                <div class="border-b border-border/60 px-5 py-3.5">
                    <h3 class="text-[15px] font-semibold text-foreground">I lavori, uno per uno</h3>
                    <p class="mt-0.5 text-xs text-muted-foreground">Quando girano, l'ultima volta e com'è andata</p>
                </div>
                <div class="overflow-x-auto">
                    <div class="min-w-[640px]">
                        <div
                            class="grid items-center gap-3 border-b border-border/60 bg-muted/30 px-5 py-2 text-xs font-medium text-muted-foreground"
                            style="grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr) minmax(0, 1fr) minmax(0, 1fr) 110px"
                        >
                            <span>Lavoro</span><span>Quando</span><span>L'ultima volta</span><span>La prossima</span><span class="text-right">Esito</span>
                        </div>
                        <div class="divide-y divide-border/60">
                            <div
                                v-for="riga in righe"
                                :key="riga.chiave"
                                :data-lavoro="riga.chiave"
                                class="grid items-center gap-3 px-5 py-2.5 text-[13px]"
                                style="grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr) minmax(0, 1fr) minmax(0, 1fr) 110px"
                            >
                                <span class="font-medium text-foreground">{{ riga.nome }}</span>
                                <span class="text-muted-foreground">{{ riga.quando }}</span>
                                <span class="text-foreground tabular-nums">{{ riga.ultima }}</span>
                                <span class="text-muted-foreground tabular-nums">{{ riga.prossima }}</span>
                                <span class="text-right">
                                    <span
                                        v-if="riga.esito"
                                        data-esito
                                        class="inline-flex items-center rounded-md border px-1.5 py-0.5 text-xs font-medium"
                                        :class="BADGE_DEGLI_ESITI[riga.esito].classi"
                                        >{{ BADGE_DEGLI_ESITI[riga.esito].testo }}</span
                                    >
                                    <span v-else class="text-muted-foreground">—</span>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                <div v-if="nota" class="border-t border-border/60 bg-muted/30 px-5 py-2.5 text-xs text-muted-foreground" data-nota-lavori>{{ nota }}</div>
            </div>
        </template>
    </div>

    <PianificatoreFermoGuide v-if="avviso" v-model:open="guidaAperta" :comando="avviso.comando" :rimedio="avviso.rimedio" />
</template>
