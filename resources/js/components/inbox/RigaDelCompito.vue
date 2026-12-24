<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Una riga dell'elenco dell'Action inbox. Da `xl` le colonne fisse «Compito», «Scadenza», «Prossima azione» e il menu «⋯» (la stessa griglia
 * dell'intestazione in `GruppoDellInbox`); sotto, una riga sotto l'altra: il titolo, la data, la prossima azione con il menu accanto.
 *
 * Il titolo è quello salvato senza il nome del condominio ripetuto. Quando la riga sotto è l'inizio della descrizione (l'incipit, per esempio di una segnalazione),
 * sta subito sotto il titolo, su una riga sua, prima di quella del condominio (le 978 e 981 del registro delle decisioni); altrimenti la rata, la cifra o la
 * fattura (dal server) stanno nella riga del condominio. Per una segnalazione, chi la segue (la 487 del registro delle decisioni: «assegnata a te», il nome, o in
 * grigio «non assegnata»); la priorità di una
 * segnalazione in un cartellino («Urgente», «Alta»). Il condominio non ha una colonna (la 977 del registro delle decisioni): è il primo pezzo della riga
 * sotto il titolo, in un riquadrino come nel piede delle card di segnalazioni e comunicazioni; con un condominio scelto nel filtro non c'è, perché sarebbe
 * uguale in tutte le righe. La data è rossa per gli scaduti, con «da N giorni»; per una segnalazione
 * «aperta il …», con i giorni in grigio: non ha una scadenza. La prossima azione è quella del tipo (dal server, `TipiDeiCompiti`): un collegamento alla sua pagina, o «Segna come fatto», che apre
 * la risposta «Fatto» del menu. Il menu «⋯» è quello di sempre (`MenuDelCompito`); senza «Modifica scadenza in agenda» non c'è, e «Segna come fatto» è spento.
 */
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
    ArrowDownToLine, ArrowRight, ArrowUpFromLine, Banknote, Bug, CalendarDays, Check, ChartPie, Landmark, Mail, MessageSquare, Paperclip, Receipt, TrendingDown,
    Users, Wrench,
} from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import MenuDelCompito from '@/components/inbox/MenuDelCompito.vue';
import { FRASE_NON_ATTIVO, aspettoDelTipo, eDelSito, siApreNellaFinestra, testoAssegnata, testoDellaData, testoQuando, type RigaCompito } from '@/lib/inbox/actionInbox';
import type { VoceDelCompito } from '@/lib/inbox/risposteDelCompito';

const props = defineProps<{
    riga: RigaCompito;
    puoChiudere: boolean;
    /** Un condominio è scelto nel filtro: il riquadrino del condominio non serve. */
    senzaCondominio?: boolean;
}>();
const emit = defineEmits<{ (e: 'rispondi', voce: VoceDelCompito): void; (e: 'apri-finestra'): void }>();

const ICONE = {
    emissione: ArrowUpFromLine, incassi: ArrowDownToLine, bonifico: Banknote, fattura: Receipt, f24: Landmark, quote: ChartPie, deficit: TrendingDown,
    assemblea: Users, segnalazione: Wrench, commento: MessageSquare, allegato: Paperclip, scadenza: CalendarDays, errore: Bug, email: Mail,
} as const;

const aspetto = computed(() => aspettoDelTipo(props.riga.type));
const icona = computed(() => ICONE[aspetto.value.icona as keyof typeof ICONE] ?? CalendarDays);
const scaduto = computed(() => props.riga.gruppo === 'scaduti');
const segnalazione = computed(() => props.riga.gruppo === 'segnalazioni');
const conCondominio = computed(() => !props.senzaCondominio && !!props.riga.condominio);
// L'inizio della descrizione ha una riga sua, sotto il titolo (le 978 e 981 del registro delle decisioni); la rata o la cifra del tipo resta accanto al condominio.
const incipit = computed(() => !!props.riga.sotto_dalla_descrizione && !!props.riga.sotto);
const sottoInRiga = computed(() => !incipit.value && !!props.riga.sotto);
// La grafica nuova (la 976 del registro delle decisioni): la riga come quella di una tabella, il riquadro dell'icona neutro, il pulsante come quelli dell'agenda.
// Nel tema scuro il pulsante ha il grigio di quelli della dashboard: con il nero della card si vedeva solo il bordo.
const PULSANTE = 'inline-flex h-[30px] min-w-0 flex-1 items-center justify-center gap-1.5 whitespace-nowrap rounded-lg border border-neutral-300 bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors xl:w-full dark:border-neutral-700 dark:bg-neutral-800';
</script>

<template>
    <div data-testid="riga-compito"
        class="group grid grid-cols-[2.25rem_minmax(0,1fr)] items-center gap-x-3 gap-y-2 border-b border-border/60 px-5 py-3 last:border-b-0 hover:bg-muted/35 xl:grid-cols-[2.25rem_minmax(0,1fr)_7.5rem_11.5rem_2rem]">
        <div class="flex size-9 items-center justify-center rounded-lg border border-border bg-background text-muted-foreground">
            <component :is="icona" class="size-4" />
        </div>

        <!-- Il titolo, la priorità, la riga sotto (il condominio, chi segue la segnalazione, la rata o la descrizione), perché il compito è tornato. -->
        <!-- Sul telefono il suggerimento non si può aprire: il titolo e chi segue la segnalazione vanno a capo e si leggono per intero; resta su una riga l'inizio di una descrizione, non la frase delle email ferme. -->
        <div class="min-w-0">
            <div class="flex min-w-0 items-center gap-2 max-md:items-start">
                <!-- Il titolo porta dove porta la prossima azione; fuori dalla tastiera, che la trova nel pulsante. Le email ferme: la finestra, come il pulsante. -->
                <button v-if="siApreNellaFinestra(riga)" type="button" tabindex="-1" :title="riga.title"
                    class="min-w-0 cursor-pointer truncate text-left text-sm font-semibold text-foreground underline-offset-2 hover:underline max-md:break-words max-md:whitespace-normal" @click="emit('apri-finestra')">{{ riga.titolo }}</button>
                <component :is="eDelSito(riga.azione.url) ? Link : 'a'" v-else-if="riga.azione.url" :href="riga.azione.url" tabindex="-1" :title="riga.title"
                    class="min-w-0 truncate text-sm font-semibold text-foreground underline-offset-2 hover:underline max-md:break-words max-md:whitespace-normal">{{ riga.titolo }}</component>
                <p v-else class="min-w-0 truncate text-sm font-semibold text-foreground max-md:break-words max-md:whitespace-normal" :title="riga.title">{{ riga.titolo }}</p>
                <BadgeElenco v-if="riga.priorita" data-testid="priorita"
                    :class="riga.priorita === 'urgente'
                        ? 'border-red-200 bg-red-50 text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300'
                        : 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800/50 dark:bg-amber-500/15 dark:text-amber-300'">
                    {{ riga.priorita.charAt(0).toUpperCase() + riga.priorita.slice(1) }}
                </BadgeElenco>
            </div>
            <!-- L'incipit subito sotto il titolo, su una riga sua (le 978 e 981 del registro delle decisioni): accanto al condominio e a chi segue la
                 segnalazione ne restavano poche parole. Il suggerimento ha il testo intero: `sotto` è solo la prima riga, già accorciata dal server. -->
            <p v-if="incipit" data-testid="incipit" class="mt-0.5 truncate text-xs text-muted-foreground" :class="siApreNellaFinestra(riga) ? 'max-md:whitespace-normal' : ''" :title="riga.description || riga.sotto">{{ riga.sotto }}</p>
            <!-- Dal tablet in su una riga sola: il riquadrino del condominio e chi segue la segnalazione restano interi, la rata si accorcia per ultima. -->
            <p v-if="conCondominio || riga.assegnata || sottoInRiga" data-testid="sotto" class="mt-1 flex min-w-0 items-center gap-x-2 text-xs text-muted-foreground max-md:flex-wrap max-md:gap-y-1">
                <!-- Gli spazi fra i pezzi stanno sulla stessa riga del sorgente: nel testo (il lettore dello schermo, le prove) restano, nella fila no. Chi segue la
                     segnalazione (la 487 del registro delle decisioni): «assegnata a te», il nome, o in grigio «non assegnata»; chi non può più riceverla lo dice. -->
                <BadgeElenco v-if="conCondominio" data-testid="condominio" :title="riga.condominio"
                    tono="bianco" class="max-w-[195px] max-md:max-w-full"><span
                    class="truncate">{{ riga.condominio }}</span></BadgeElenco> <span v-if="riga.assegnata" class="shrink-0 whitespace-nowrap max-md:shrink max-md:whitespace-normal"><span data-testid="assegnata"
                    :class="riga.assegnata.nome === null ? 'text-muted-foreground' : riga.assegnata.te ? 'font-semibold text-foreground' : 'font-medium text-foreground'">{{
                    testoAssegnata(riga.assegnata) }}</span><span v-if="!riga.assegnata.attivo" data-testid="assegnata-non-attiva" class="text-amber-700 dark:text-amber-400">
                    ({{ FRASE_NON_ATTIVO }})</span></span> <span v-if="sottoInRiga" class="min-w-0 truncate max-md:whitespace-normal" :title="riga.sotto">{{ riga.sotto }}</span>
            </p>
            <p v-if="riga.risposta?.tornato" class="mt-0.5 text-xs text-foreground/80">{{ riga.risposta.tornato }}</p>
        </div>

        <div class="col-start-2 flex items-baseline gap-2 xl:col-start-auto xl:block">
            <!-- Una segnalazione non ha una scadenza: il giorno in cui è stata aperta, e i giorni in grigio (l'allarme lo dà la priorità). -->
            <p data-testid="data" class="tabular-nums" :class="[segnalazione ? 'text-xs font-medium' : 'text-[13px] font-semibold',
                scaduto ? 'text-red-600 dark:text-red-400' : 'text-foreground']">{{ testoDellaData(riga) }}</p>
            <p class="text-xs" :class="scaduto ? 'text-red-600 dark:text-red-400' : 'text-muted-foreground'">{{ testoQuando(riga.giorni) }}</p>
        </div>

        <!-- La prossima azione e il menu: al telefono in fila sotto il titolo, da xl nelle loro colonne. -->
        <div class="col-start-2 flex items-center gap-2 xl:contents">
            <!-- La prossima azione è il collegamento più usato: con Inertia e il prefetch; un indirizzo di un'altra origine resta un collegamento normale. -->
            <!-- Le email ferme non portano a una pagina: «Scegli quali mandare» apre la finestra con l'elenco, nell'Action inbox. -->
            <button v-if="siApreNellaFinestra(riga)" type="button" data-testid="prossima-azione" :class="PULSANTE" class="cursor-pointer hover:bg-muted/70"
                @click="emit('apri-finestra')">
                <span class="truncate">{{ riga.azione.testo }}</span>
                <ArrowRight class="size-3.5 shrink-0" />
            </button>
            <component :is="eDelSito(riga.azione.url) ? Link : 'a'" v-else-if="riga.azione.url" :href="riga.azione.url" v-bind="eDelSito(riga.azione.url) ? { prefetch: true } : {}"
                data-testid="prossima-azione" :class="PULSANTE" class="hover:bg-muted/70">
                <span class="truncate">{{ riga.azione.testo }}</span>
                <ArrowRight class="size-3.5 shrink-0" />
            </component>
            <button v-else type="button" data-testid="prossima-azione" :disabled="!puoChiudere" :class="PULSANTE"
                :title="puoChiudere ? undefined : 'Serve il permesso «Modifica scadenza in agenda».'"
                class="cursor-pointer enabled:hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-60"
                @click="emit('rispondi', 'fatto')">
                <Check class="size-3.5 shrink-0" />
                <span class="truncate">{{ riga.azione.testo }}</span>
            </button>
            <div class="flex shrink-0 justify-end">
                <MenuDelCompito v-if="puoChiudere" :compito="riga" grande @scegli="(v) => emit('rispondi', v)" />
                <span v-else class="hidden w-8 xl:block"></span>
            </div>
        </div>
    </div>
</template>
