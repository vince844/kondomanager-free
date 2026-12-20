<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestrella del calendario dell'agenda (Coda 1055), accanto a ciò che si è toccato.
 *
 * - **Un evento:** il titolo, quando, chi lo vede, la categoria e i condomini, e ciò che si può fare, con le stesse regole del menu della card
 *   (`CardEventoStudio`). Una rata raggruppata mostra il totale, le persone e il piano rate; la seduta di un'assemblea porta all'assemblea.
 * - **Un posto vuoto:** «Nuovo evento» con il giorno e le ore scelti. Si apre il modulo solo da qui, così un clic a caso non porta via dal calendario.
 */
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { PopoverAnchor } from 'reka-ui';
import { Banknote, CircleCheck, Clock, EyeOff, FilePenLine, Gavel, Plus, Repeat, Trash2, Users, X } from 'lucide-vue-next';
import BadgeCondomini from '@/components/BadgeCondomini.vue';
import BadgeElenco from '@/components/BadgeElenco.vue';
import { Popover, PopoverContent } from '@/components/ui/popover';
import { chiLoVede, comeSiRipete, euroDaiCentesimi } from '@/lib/eventi/agenda';
import { momentoDellaRiga, quandoInFrase, type Momento, type RigaDelCalendario } from '@/lib/eventi/calendario';
import { coloreDellaCategoria } from '@/lib/eventi/coloriCategorie';

export type ContenutoScheda = { riga: RigaDelCalendario } | { nuovo: Momento };

const props = defineProps<{
    open: boolean;
    contenuto: ContenutoScheda | null;
    ancora: DOMRect | null;
    oggi: string;
}>();

const emit = defineEmits<{
    (e: 'update:open', aperta: boolean): void;
    (e: 'modifica', riga: RigaDelCalendario): void;
    (e: 'elimina', riga: RigaDelCalendario): void;
    (e: 'approvazione', riga: RigaDelCalendario): void;
    (e: 'persone', riga: RigaDelCalendario): void;
    (e: 'nuovo', momento: Momento): void;
}>();

/** Il fuoco va sul riquadro, non sul primo pulsante: aperto con un clic, «Modifica» col bordo acceso sembrerebbe già scelto. */
function fuocoSulRiquadro(evento: Event): void {
    evento.preventDefault();
    (evento.target as HTMLElement | null)?.focus();
}

const riga = computed(() => (props.contenuto && 'riga' in props.contenuto ? props.contenuto.riga : null));
const nuovo = computed(() => (props.contenuto && 'nuovo' in props.contenuto ? props.contenuto.nuovo : null));
const riferimento = computed(() => ({ getBoundingClientRect: () => props.ancora ?? new DOMRect() }));

const gruppo = computed(() => riga.value?.gruppo ?? null);
const quando = computed(() => {
    if (nuovo.value) return quandoInFrase(nuovo.value, props.oggi);
    return riga.value ? quandoInFrase(momentoDellaRiga(riga.value), props.oggi) : '';
});
const serie = computed(() => (riga.value?.recurrence_id ? comeSiRipete(riga.value.ricorrenza) : null));
const condomini = computed(() => (riga.value?.condomini ?? []).map((c) => (c as { nome?: string }).nome ?? '').filter(Boolean));
const persone = computed(() => (gruppo.value ? gruppo.value.persone.length : (riga.value?.anagrafiche ?? []).length));
const vede = computed(() => {
    switch (chiLoVede(riga.value?.visibility, persone.value)) {
        case 'portale':
            return 'Nel portale';
        case 'persone':
            return gruppo.value ? 'Ognuno vede la sua' : 'Solo alle persone scelte';
        default:
            return 'Solo lo studio';
    }
});

const eRata = computed(() => riga.value?.meta?.type === 'scadenza_rata_condomino');
const puoModificare = computed(() => !gruppo.value && riga.value?.puo.modificare === true);
const puoEliminare = computed(() => !gruppo.value && riga.value?.puo.eliminare === true);
const puoApprovare = computed(() => !gruppo.value && riga.value?.puo.approvare === true && (!riga.value.is_approved || !eRata.value));
const apri = computed(() => (gruppo.value ? null : (riga.value?.apri ?? null)));
const haAzioni = computed(() => Boolean(puoModificare.value || puoEliminare.value || puoApprovare.value || apri.value || gruppo.value));

function fai(azione: 'modifica' | 'elimina' | 'approvazione' | 'persone'): void {
    const scelta = riga.value;
    if (!scelta) return;
    emit('update:open', false);
    if (azione === 'modifica') emit('modifica', scelta);
    else if (azione === 'elimina') emit('elimina', scelta);
    else if (azione === 'approvazione') emit('approvazione', scelta);
    else emit('persone', scelta);
}

const PULSANTE =
    'inline-flex h-[30px] cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700';
const PULSANTE_PIENO =
    'inline-flex h-[30px] cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';
</script>

<template>
    <Popover :open="open" @update:open="(v: boolean) => emit('update:open', v)">
        <PopoverAnchor :reference="riferimento" />
        <PopoverContent
            v-if="contenuto"
            :side="nuovo ? 'bottom' : 'right'"
            align="start"
            :side-offset="8"
            :collision-padding="12"
            data-scheda-calendario
            class="rounded-xl border-border bg-card p-0 text-foreground shadow-lg"
            :class="nuovo ? 'w-[320px]' : 'w-[340px]'"
            @open-auto-focus="fuocoSulRiquadro"
        >
            <!-- Un posto vuoto -->
            <div v-if="nuovo" class="space-y-3 p-3.5">
                <p data-quando class="flex items-start gap-2 pr-6 text-[13px] font-medium">
                    <Clock class="mt-0.5 size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <span>{{ quando }}</span>
                </p>
                <button type="button" data-azione="nuovo-qui" :class="[PULSANTE_PIENO, 'w-full']" @click="emit('nuovo', nuovo)">
                    <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>Nuovo evento</span>
                </button>
            </div>

            <!-- Un evento -->
            <template v-else-if="riga">
                <div class="space-y-2.5 p-3.5">
                    <div class="flex items-start gap-2.5 pr-6">
                        <span class="mt-[5px] size-2.5 shrink-0 rounded-full" :class="coloreDellaCategoria(riga.categoria).punto" aria-hidden="true" />
                        <h3 data-titolo-scheda class="text-sm leading-snug font-semibold break-words">{{ riga.title }}</h3>
                    </div>
                    <p data-quando class="flex items-start gap-2 text-[13px]">
                        <Clock class="mt-[3px] size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <span>{{ quando }}</span>
                    </p>
                    <p v-if="serie" class="flex items-start gap-2 text-[13px] text-muted-foreground">
                        <Repeat class="mt-[3px] size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ serie }}</span>
                    </p>
                    <p v-if="riga.description && !gruppo" class="line-clamp-3 text-[13px] leading-snug break-words text-muted-foreground">{{ riga.description }}</p>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <BadgeElenco v-if="!riga.is_approved" tono="ambra" data-da-approvare>Da approvare</BadgeElenco>
                        <BadgeElenco v-if="riga.categoria?.name" tono="neutro">{{ riga.categoria.name }}</BadgeElenco>
                        <BadgeElenco tono="neutro" data-chi-lo-vede>{{ vede }}</BadgeElenco>
                        <BadgeCondomini v-if="condomini.length > 0" :nomi="condomini" titolo="Condomini dell'evento" :sottotitolo="riga.title" />
                    </div>
                    <p v-if="gruppo" class="text-[13px] text-muted-foreground">
                        In tutto <strong class="font-semibold text-foreground tabular-nums">{{ euroDaiCentesimi(gruppo.totale) }}</strong>
                    </p>
                </div>

                <div v-if="haAzioni" class="flex flex-wrap items-center gap-1.5 border-t border-border/70 bg-muted/40 px-3.5 py-2.5">
                    <template v-if="gruppo">
                        <button type="button" data-azione="persone" :class="PULSANTE" @click="fai('persone')">
                            <Users class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>{{ persone === 1 ? '1 persona' : `${persone} persone` }}</span>
                        </button>
                        <Link v-if="gruppo.piano_url" :href="gruppo.piano_url" data-azione="piano-rate" :class="PULSANTE">
                            <Banknote class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Apri il piano rate</span>
                        </Link>
                    </template>
                    <Link v-if="apri" :href="apri.url" data-azione="apri" :class="PULSANTE">
                        <Gavel class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ apri.etichetta }}</span>
                    </Link>
                    <button v-if="puoModificare" type="button" data-azione="modifica" :class="PULSANTE" @click="fai('modifica')">
                        <FilePenLine class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Modifica</span>
                    </button>
                    <button v-if="puoApprovare" type="button" data-azione="approvazione" :class="PULSANTE" @click="fai('approvazione')">
                        <EyeOff v-if="riga.is_approved" class="size-3.5 shrink-0" aria-hidden="true" />
                        <CircleCheck v-else class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ riga.is_approved ? 'Togli approvazione' : 'Approva' }}</span>
                    </button>
                    <button
                        v-if="puoEliminare"
                        type="button"
                        data-azione="elimina"
                        title="Elimina"
                        aria-label="Elimina"
                        :class="[PULSANTE, 'ml-auto w-[30px] px-0 text-destructive hover:text-destructive']"
                        @click="fai('elimina')"
                    >
                        <Trash2 class="size-3.5 shrink-0" aria-hidden="true" />
                    </button>
                </div>
            </template>

            <button
                type="button"
                data-azione="chiudi-scheda"
                aria-label="Chiudi"
                class="absolute top-2.5 right-2.5 inline-flex size-6 cursor-pointer items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                @click="emit('update:open', false)"
            >
                <X class="size-3.5" aria-hidden="true" />
            </button>
        </PopoverContent>
    </Popover>
</template>
