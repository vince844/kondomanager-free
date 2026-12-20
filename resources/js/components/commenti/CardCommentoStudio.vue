<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Un commento nella pagina «Commenti» dello studio (decisione 940), sul modello della card dell'allegato.
 *
 * - In testa chi l'ha scritto e dove, «nella comunicazione …» o «nella segnalazione …» (il titolo apre la scheda; niente badge
 *   del tipo, decisione 1002), poi il testo; un testo lungo si apre con
 *   «Mostra tutto».
 * - Lo stato: «In attesa», «Pubblicato» o «Nascosto», in alto a destra accanto a «…». «Approva» se aspetta, altrimenti
 *   «Rispondi», a destra nel piede (decisione 997: in alto solo i badge e «…»).
 * - «Rispondi» apre la risposta dentro la card, nella stessa discussione del commento: la rotta e i campi sono quelli
 *   che il server manda (`rispondi`), gli stessi della scheda, così le notifiche sono quelle.
 * - Il menu «…»: ogni voce c'è se il server dice che chi guarda la può fare (`puo_*`, le regole della scheda).
 * - La striscia: il condominio in un badge, il giorno e l'ora di Roma scritti dal server, la persona della discussione,
 *   «Modificato»; a destra l'azione. Sul telefono la striscia sta in un cassetto che si apre con «Dettagli», come nelle card
 *   di comunicazioni e segnalazioni; lo stato, l'azione e «Dettagli» stanno in fondo alla card (11/12/2026).
 */
import { computed, ref, watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { Check, ChevronDown, CircleCheck, CornerDownRight, ExternalLink, Eye, EyeOff, MoreHorizontal, Pencil, Reply, Send, Trash2, X } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { CLASSE_AZIONE_PIEDE, CLASSE_AZIONE_PIEDE_PIENA, CLASSE_MENU_CARD } from '@/lib/cardElenco';
import type { CommentoRigaPagina } from '@/types/commentiPagina';

const props = defineProps<{
    commento: CommentoRigaPagina;
    scelto: boolean;
    rispostaAperta: boolean;
    /** Le proprietà che il server rimanda dopo la risposta (una visita parziale). */
    ricarica: string[];
}>();

const emit = defineEmits<{
    (e: 'scegli', commento: CommentoRigaPagina): void;
    (e: 'rispondi', commento: CommentoRigaPagina): void;
    (e: 'chiudi-risposta'): void;
    (e: 'approva', commento: CommentoRigaPagina): void;
    (e: 'modifica', commento: CommentoRigaPagina): void;
    (e: 'nascondi', commento: CommentoRigaPagina): void;
    (e: 'mostra', commento: CommentoRigaPagina): void;
    (e: 'elimina', commento: CommentoRigaPagina): void;
}>();

const MAX_CARATTERI = 5000;
const LUNGO = 220;

const espanso = ref(false);
const lungo = computed(() => props.commento.testo.length > LUNGO && !espanso.value);
const testo = computed(() => (lungo.value ? `${props.commento.testo.slice(0, 200)}…` : props.commento.testo));

const segnalazione = computed(() => props.commento.tipo === 'segnalazioni');
// «nella comunicazione …» o «nella segnalazione …» al posto del badge del tipo (decisione 1002).
const nellElemento = computed(() => (segnalazione.value ? 'nella segnalazione' : 'nella comunicazione'));

const iniziali = computed(() =>
    props.commento.autore
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((parola) => parola[0]?.toUpperCase() ?? '')
        .join(''),
);

// Il server manda il giorno e l'ora di Roma (`aaaa-mm-gg hh:mm`): si scrivono con i soli numeri, senza passare da un
// istante, così il browser di chi guarda da un altro fuso non li sposta.
const giornoOra = computed(() => {
    const parti = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(props.commento.creato_il ?? '');
    if (!parti) return null;
    const [, anno, mese, giorno, ore, minuti] = parti;
    return { giorno: `${giorno}/${mese}/${anno}`, ora: ore ? `${ore}:${minuti}` : null };
});

const puoRispondere = computed(() => props.commento.puo_rispondere && !!props.commento.rispondi);
// Il pulsante in vista: «Approva» se aspetta, altrimenti «Rispondi» a un commento pubblicato.
/** Sul telefono la striscia è chiusa: si apre con «Dettagli» in fondo alla card. */
const cassettoMobileAperto = ref(false);

const pulsanteInVista = computed<'approva' | 'rispondi' | null>(() => {
    if (props.commento.puo_approvare) return 'approva';
    if (props.commento.stato === 'pubblicato' && puoRispondere.value && !props.rispostaAperta) return 'rispondi';
    return null;
});

const dove = computed(() => {
    if (props.commento.discussione_con) return null;
    return segnalazione.value
        ? 'sotto la segnalazione: la leggono i condòmini che la vedono.'
        : 'sotto la comunicazione: la leggono i suoi destinatari.';
});

// ── La risposta, dentro la card ──────────────────────────────────────────────────────────────────────────────────────
const risposta = useForm({ corpo: '' });
const campoRisposta = ref<HTMLTextAreaElement | null>(null);

watch(
    () => props.rispostaAperta,
    (aperta) => {
        if (aperta) {
            risposta.reset();
            risposta.clearErrors();
            setTimeout(() => campoRisposta.value?.focus(), 0);
        }
    },
);

function inviaRisposta(): void {
    const dove = props.commento.rispondi;
    if (!dove || !risposta.corpo.trim() || risposta.corpo.length > MAX_CARATTERI || risposta.processing) return;
    risposta
        .transform((dati) => ({ ...dati, ...(dove.dati ?? {}) }))
        .post(dove.url, {
            preserveScroll: true,
            preserveState: true,
            only: props.ricarica,
            onSuccess: () => {
                risposta.reset();
                emit('chiudi-risposta');
            },
        });
}

const voceMenu = 'flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5';
</script>

<template>
    <article
        :data-commento-card="commento.id"
        data-riga-commento
        :data-stato="commento.stato"
        class="rounded-xl border bg-card shadow-2xs transition-colors"
        :class="scelto ? 'border-foreground/40' : 'border-border'"
    >
        <div class="flex items-start gap-2.5 px-3.5 py-3 md:gap-4 md:px-5 md:py-3.5">
            <div class="pt-2.5 md:pt-3.5">
                <button
                    type="button"
                    data-scegli
                    :aria-pressed="scelto ? 'true' : 'false'"
                    :aria-label="`Seleziona il commento di ${commento.autore}`"
                    class="inline-flex size-4 shrink-0 cursor-pointer items-center justify-center rounded border"
                    :class="scelto ? 'border-foreground bg-foreground text-background' : 'border-border bg-card'"
                    @click="emit('scegli', commento)"
                >
                    <Check v-if="scelto" class="size-3" aria-hidden="true" />
                </button>
            </div>
            <div
                data-iniziali-autore
                class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-xs font-bold tracking-tight text-foreground md:size-11 md:text-[13px]"
                aria-hidden="true"
            >
                {{ iniziali }}
            </div>

            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[13px]">
                    <strong class="font-semibold text-foreground">{{ commento.autore }}</strong>
                    <span class="text-muted-foreground" data-dove>{{ nellElemento }}</span>
                    <Link :href="commento.url_elemento" data-link-elemento class="font-medium text-foreground underline-offset-2 hover:underline">
                        {{ commento.elemento }}
                    </Link>
                </div>
                <p
                    data-testo-commento
                    class="mt-1.5 text-sm leading-relaxed break-words whitespace-pre-line"
                    :class="commento.stato === 'nascosto' ? 'text-muted-foreground' : 'text-foreground'"
                >
                    {{ testo }}
                    <button
                        v-if="lungo"
                        type="button"
                        data-mostra-tutto
                        class="cursor-pointer text-xs font-medium text-muted-foreground hover:text-foreground hover:underline"
                        @click="espanso = true"
                    >
                        Mostra tutto
                    </button>
                </p>

                <!-- Sul telefono: lo stato, l'azione in vista e «Dettagli», come in fondo alle card di comunicazioni e segnalazioni -->
                <div class="mt-2.5 flex items-center justify-between gap-2 md:hidden">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <BadgeElenco v-if="commento.stato === 'in_attesa'" tono="ambra">In attesa</BadgeElenco>
                        <BadgeElenco v-else-if="commento.stato === 'nascosto'" tono="neutro">Nascosto</BadgeElenco>
                        <BadgeElenco v-else tono="verde">Pubblicato</BadgeElenco>
                    </div>
                    <div class="flex shrink-0 items-center gap-1">
                        <button
                            v-if="pulsanteInVista"
                            type="button"
                            :data-azione-riga-telefono="pulsanteInVista"
                            :class="CLASSE_AZIONE_PIEDE"
                            @click="pulsanteInVista === 'approva' ? emit('approva', commento) : emit('rispondi', commento)"
                        >
                            <CircleCheck v-if="pulsanteInVista === 'approva'" class="size-3.5 shrink-0" aria-hidden="true" />
                            <Reply v-else class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>{{ pulsanteInVista === 'approva' ? 'Approva' : 'Rispondi' }}</span>
                        </button>
                        <button
                            type="button"
                            data-cassetto-mobile-toggle
                            :aria-expanded="cassettoMobileAperto ? 'true' : 'false'"
                            class="inline-flex h-7 shrink-0 cursor-pointer items-center gap-1 rounded-md px-2 text-xs font-medium text-muted-foreground transition-colors hover:bg-muted/60 hover:text-foreground"
                            @click="cassettoMobileAperto = !cassettoMobileAperto"
                        >
                            <span>{{ cassettoMobileAperto ? 'Nascondi' : 'Dettagli' }}</span>
                            <ChevronDown class="size-3.5 transition-transform" :class="cassettoMobileAperto ? 'rotate-180' : ''" aria-hidden="true" />
                        </button>
                    </div>
                </div>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <BadgeElenco v-if="commento.stato === 'in_attesa'" data-stato-commento="in_attesa" tono="ambra" class="hidden md:inline-flex">In attesa</BadgeElenco>
                <BadgeElenco v-else-if="commento.stato === 'nascosto'" data-stato-commento="nascosto" tono="neutro" class="hidden md:inline-flex">
                    Nascosto
                </BadgeElenco>
                <BadgeElenco v-else data-stato-commento="pubblicato" tono="verde" class="hidden md:inline-flex">Pubblicato</BadgeElenco>
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            data-azione="menu-commento"
                            :class="CLASSE_MENU_CARD"
                            :aria-label="`Azioni per il commento di ${commento.autore}`"
                        >
                            <MoreHorizontal class="size-4" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-[215px] rounded-[10px] border-border bg-card p-1 shadow-sm">
                        <DropdownMenuItem as-child :class="voceMenu">
                            <Link :href="commento.url_commenti" data-azione-menu="apri" class="flex items-center gap-2">
                                <ExternalLink class="size-3.5 shrink-0" />
                                <span>Apri nella scheda</span>
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuItem v-if="puoRispondere" data-azione-menu="rispondi" :class="voceMenu" @click="emit('rispondi', commento)">
                            <Reply class="size-3.5 shrink-0" />
                            <span>Rispondi</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem v-if="commento.puo_modificare" data-azione-menu="modifica" :class="voceMenu" @click="emit('modifica', commento)">
                            <Pencil class="size-3.5 shrink-0" />
                            <span>Modifica</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem v-if="commento.puo_approvare" data-azione-menu="approva" :class="voceMenu" @click="emit('approva', commento)">
                            <CircleCheck class="size-3.5 shrink-0" />
                            <span>Approva</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem v-if="commento.puo_nascondere" data-azione-menu="nascondi" :class="voceMenu" @click="emit('nascondi', commento)">
                            <EyeOff class="size-3.5 shrink-0" />
                            <span>Nascondi</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem v-if="commento.puo_mostrare" data-azione-menu="mostra" :class="voceMenu" @click="emit('mostra', commento)">
                            <Eye class="size-3.5 shrink-0" />
                            <span>Mostra di nuovo</span>
                        </DropdownMenuItem>
                        <template v-if="commento.puo_eliminare">
                            <DropdownMenuSeparator class="my-1" />
                            <DropdownMenuItem
                                data-azione-menu="elimina"
                                :class="[voceMenu, 'text-destructive focus:text-destructive']"
                                @click="emit('elimina', commento)"
                            >
                                <Trash2 class="size-3.5 shrink-0" />
                                <span>Elimina</span>
                            </DropdownMenuItem>
                        </template>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </div>

        <!-- La risposta, dentro la card -->
        <form
            v-if="rispostaAperta && commento.rispondi"
            :data-risposta="commento.id"
            class="border-t border-border/60 px-3.5 py-3.5 md:px-5"
            @submit.prevent="inviaRisposta"
        >
            <p class="mb-2 flex items-start gap-1.5 text-xs text-muted-foreground">
                <CornerDownRight class="mt-px size-3.5 shrink-0" aria-hidden="true" />
                <span v-if="commento.discussione_con">
                    La risposta va nella discussione con
                    <strong class="font-medium text-foreground/90">{{ commento.discussione_con }}</strong>: la leggono solo questa persona e lo studio.
                </span>
                <span v-else>La risposta va {{ dove }}</span>
            </p>
            <textarea
                ref="campoRisposta"
                v-model="risposta.corpo"
                name="corpo"
                rows="3"
                data-testo-risposta
                placeholder="Scrivi la risposta…"
                aria-label="Testo della risposta"
                class="w-full resize-y rounded-md border border-border bg-card px-3 py-2 text-sm text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                @keydown.ctrl.enter.prevent="inviaRisposta"
                @keydown.meta.enter.prevent="inviaRisposta"
            />
            <p v-if="risposta.errors.corpo" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ risposta.errors.corpo }}</p>
            <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                <span class="text-xs tabular-nums" :class="risposta.corpo.length > MAX_CARATTERI ? 'font-semibold text-red-600 dark:text-red-400' : 'text-muted-foreground'">
                    {{ risposta.corpo.length }}/{{ MAX_CARATTERI }} · Ctrl+Invio per inviare
                </span>
                <div class="flex items-center gap-2">
                    <button
                        type="submit"
                        data-invia-risposta
                        :disabled="risposta.processing || !risposta.corpo.trim() || risposta.corpo.length > MAX_CARATTERI"
                        :class="CLASSE_AZIONE_PIEDE_PIENA"
                    >
                        <Send class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Invia la risposta</span>
                    </button>
                    <button
                        type="button"
                        data-chiudi-risposta
                        :class="CLASSE_AZIONE_PIEDE"
                        @click="emit('chiudi-risposta')"
                    >
                        <X class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Annulla</span>
                    </button>
                </div>
            </div>
        </form>

        <!-- La striscia: sul computer sempre aperta, sul telefono nel cassetto qui sotto -->
        <div
            data-striscia
            class="hidden md:flex flex-wrap items-center gap-x-2.5 gap-y-1 rounded-b-xl border-t border-border/60 bg-muted/40 px-3.5 py-2 text-xs text-muted-foreground md:px-5 dark:bg-zinc-900/50"
        >
            <BadgeElenco v-if="commento.condominio" data-striscia-voce="condominio" tono="bianco">{{ commento.condominio }}</BadgeElenco>
            <span v-if="commento.condominio && giornoOra" aria-hidden="true">·</span>
            <span v-if="giornoOra" class="inline-flex flex-wrap items-center gap-x-1.5" data-striscia-voce="scritto">
                <span>Scritto il</span>
                <strong class="font-medium text-foreground/90 tabular-nums">{{ giornoOra.giorno }}</strong>
                <template v-if="giornoOra.ora">
                    <span>alle</span>
                    <strong class="font-medium text-foreground/90 tabular-nums">{{ giornoOra.ora }}</strong>
                </template>
            </span>
            <template v-if="commento.discussione_con">
                <span aria-hidden="true">·</span>
                <span class="inline-flex flex-wrap items-center gap-x-1.5" data-discussione-con>
                    <span>Discussione con</span>
                    <strong class="font-medium text-foreground/90">{{ commento.discussione_con }}</strong>
                </span>
            </template>
            <template v-if="commento.modificato">
                <span aria-hidden="true">·</span>
                <span class="font-medium text-foreground/90" data-striscia-voce="modificato">Modificato</span>
            </template>
            <button
                v-if="pulsanteInVista"
                type="button"
                :data-azione-riga="pulsanteInVista"
                :class="[CLASSE_AZIONE_PIEDE, 'ml-auto']"
                @click="pulsanteInVista === 'approva' ? emit('approva', commento) : emit('rispondi', commento)"
            >
                <CircleCheck v-if="pulsanteInVista === 'approva'" class="size-3.5 shrink-0" aria-hidden="true" />
                <Reply v-else class="size-3.5 shrink-0" aria-hidden="true" />
                <span>{{ pulsanteInVista === 'approva' ? 'Approva' : 'Rispondi' }}</span>
            </button>
        </div>

        <!-- Cassetto mobile aperto -->
        <div v-if="cassettoMobileAperto" data-cassetto-mobile-contenuto class="md:hidden rounded-b-xl border-t border-border/60 bg-slate-50/70 px-3.5 py-3 text-xs text-muted-foreground dark:bg-zinc-900/50">
            <dl class="space-y-1.5">
                <div v-if="commento.condominio" class="flex items-center justify-between gap-3" data-cassetto-voce="condominio">
                    <dt class="shrink-0">Condominio</dt>
                    <dd class="min-w-0 text-right"><BadgeElenco tono="bianco">{{ commento.condominio }}</BadgeElenco></dd>
                </div>
                <div v-if="giornoOra" class="flex items-center justify-between gap-3" data-cassetto-voce="scritto">
                    <dt class="shrink-0">Scritto il</dt>
                    <dd class="min-w-0 text-right tabular-nums">
                        <strong class="font-medium text-foreground/90">{{ giornoOra.giorno }}</strong>
                        <template v-if="giornoOra.ora"> alle <strong class="font-medium text-foreground/90">{{ giornoOra.ora }}</strong></template>
                    </dd>
                </div>
                <div v-if="commento.discussione_con" class="flex items-center justify-between gap-3" data-cassetto-voce="discussione">
                    <dt class="shrink-0">Discussione con</dt>
                    <dd class="min-w-0 text-right font-medium text-foreground/90">{{ commento.discussione_con }}</dd>
                </div>
                <div v-if="commento.modificato" class="flex items-center justify-between gap-3" data-cassetto-voce="modificato">
                    <dt class="shrink-0">Testo</dt>
                    <dd class="min-w-0 text-right font-medium text-foreground/90">Modificato</dd>
                </div>
            </dl>
        </div>
    </article>
</template>
