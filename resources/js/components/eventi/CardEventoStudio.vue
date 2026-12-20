<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Un evento dell'agenda dello studio (decisione 935), sul modello di `CardDocumentoStudio`.
 *
 * - **L'ora** in un riquadro a sinistra: inizio e fine, oppure «Tutto il giorno» per un evento senza ora (decisione 962 (1)).
 * - **La casella** solo sugli eventi che si scelgono (decisione 946); sugli altri resta il suo spazio, così i riquadri dell'ora
 *   stanno in colonna (decisione 962 (1)).
 * - **Il titolo** apre «Modifica» a chi può modificare; un evento che si ripete chiede prima «solo questo» o «tutta la
 *   serie» (lo fa la pagina, con `FinestraSerieEvento`).
 * - **Chi lo vede** con la regola del portale (`chiLoVede`), non con il nome della colonna: «Nel portale», «Solo alle persone
 *   scelte», «Ognuno vede la sua» per una rata raggruppata, «Solo lo studio». «Da approvare» accanto, se aspetta.
 * - **Una rata raggruppata** (i promemoria di una stessa rata, uno per condòmino) è una riga sola con il totale; il numero
 *   delle persone, in fondo alla striscia, apre il cassetto con le persone e gli importi (`CassettoPersoneRata`, che sta nella
 *   pagina, come quello delle persone del palazzo nei condomini), e il menu porta al piano rate. Accanto al titolo niente badge
 *   «N condòmini»: il numero è già nel piede (decisione 1447).
 * - **La descrizione** su una riga al computer e su due al telefono, con «…»; quando è tagliata apre il cassetto con il testo
 *   intero (`DescrizioneTagliata`, decisione 1449).
 * - **Il piede sul computer** (12/12, chiesto da Vincenzo), come nelle comunicazioni: a sinistra i condomìni (più di uno: il
 *   primo e «+N», col cassetto) e il numero delle persone scelte, che apre il cassetto con i nomi, poi gli importi; a destra la
 *   categoria e come si ripete. Nella riga in alto restano il titolo e la descrizione.
 */
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Banknote, ChevronDown, CircleCheck, EyeOff, FilePenLine, Gavel, MoreHorizontal, Repeat, Tags, Trash2, Users } from 'lucide-vue-next';
import BadgeCondomini from '@/components/BadgeCondomini.vue';
import BadgeElenco from '@/components/BadgeElenco.vue';
import DescrizioneTagliata from '@/components/DescrizioneTagliata.vue';
import CasellaScelta from '@/components/moderazione/CasellaScelta.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { chiLoVede, comeSiRipete, euroDaiCentesimi, orario } from '@/lib/eventi/agenda';
import { CLASSE_MENU_CARD } from '@/lib/cardElenco';
import type { RigaAgendaStudio } from '@/types/eventi';

const props = defineProps<{
    evento: RigaAgendaStudio;
    // Le azioni in blocco dell'elenco (decisione 946): la casella c'è solo dove la pagina sceglie.
    sceglibile?: boolean;
    scelto?: boolean;
    /** Dove non si sceglie mai niente (il calendario sul telefono, Coda 1055): neanche lo spazio della casella. */
    senzaCasella?: boolean;
}>();

const emit = defineEmits<{
    (e: 'scegli', evento: RigaAgendaStudio): void;
    (e: 'modifica', evento: RigaAgendaStudio): void;
    (e: 'elimina', evento: RigaAgendaStudio): void;
    (e: 'approvazione', evento: RigaAgendaStudio): void;
    (e: 'persone', evento: RigaAgendaStudio): void;
}>();


const gruppo = computed(() => props.evento.gruppo);
const eRata = computed(() => props.evento.meta?.type === 'scadenza_rata_condomino');
const ore = computed(() => orario(props.evento.ora, props.evento.ora_fine));
const serie = computed(() => (props.evento.recurrence_id ? comeSiRipete(props.evento.ricorrenza) : null));
const categoria = computed(() => props.evento.categoria?.name?.trim() || null);

const persone = computed(() => (gruppo.value ? gruppo.value.persone.length : (props.evento.anagrafiche ?? []).length));
const vede = computed(() => chiLoVede(props.evento.visibility, persone.value));
const testoVede = computed(() => {
    if (vede.value === 'portale') return 'Nel portale';
    if (vede.value === 'persone') return gruppo.value ? 'Ognuno vede la sua' : 'Solo alle persone scelte';
    return 'Solo lo studio';
});

const puoModificare = computed(() => !gruppo.value && props.evento.puo?.modificare === true);
const puoEliminare = computed(() => !gruppo.value && props.evento.puo?.eliminare === true);
const puoApprovare = computed(
    () => !gruppo.value && props.evento.puo?.approvare === true && (!props.evento.is_approved || !eRata.value),
);
// Una riga che si cambia altrove (la seduta di un'assemblea) porta lì, con `apri` dal server.
const apri = computed(() => (!gruppo.value ? (props.evento.apri ?? null) : null));
const vociMenu = computed(() =>
    gruppo.value
        ? gruppo.value.piano_url
            ? 1
            : 0
        : [Boolean(apri.value), puoModificare.value, puoApprovare.value, puoEliminare.value].filter(Boolean).length,
);

const etichettaPersone = computed(() => (persone.value === 1 ? '1 persona' : `${persone.value} persone`));

interface VoceStriscia {
    chiave: string;
    etichetta: string;
    valore: string;
    cifre?: boolean;
}

const condominiNomi = computed(() => (props.evento.condomini ?? []).map((c) => (c as { nome?: string }).nome ?? '').filter(Boolean));

/** Gli importi del piede: il totale di una rata raggruppata, oppure la rata di un promemoria solo. */
const importi = computed<VoceStriscia[]>(() => {
    if (gruppo.value) return [{ chiave: 'totale', etichetta: 'In tutto', valore: euroDaiCentesimi(gruppo.value.totale), cifre: true }];
    const importo = Number(props.evento.meta?.importo_originale ?? 0);
    return eRata.value && importo > 0 ? [{ chiave: 'rata', etichetta: 'Rata', valore: euroDaiCentesimi(importo), cifre: true }] : [];
});

const haPersone = computed(() => persone.value > 0);
const haPiede = computed(
    () => condominiNomi.value.length > 0 || haPersone.value || importi.value.length > 0 || Boolean(categoria.value) || Boolean(serie.value),
);
const chiuso = computed(() => !haPiede.value);

/**
 * Sul telefono (11/12, chiesto da Vincenzo): in fondo il badge del condominio da solo, senza la scritta «Condominio», e «Dettagli»
 * a destra, come nelle card delle persone; nel cassetto la categoria, come si ripete, la rata o il totale e il numero delle
 * persone (dal 12/12 anche la categoria e chi lo vede: sulla card resta solo «Da approvare», che è una cosa da fare).
 */
const cassettoMobileAperto = ref(false);
/** La seduta di un'assemblea ha come descrizione il luogo (`AgendaDellAssemblea`): sul telefono va nel cassetto, come «Luogo» (12/12). */
const luogoSeduta = computed(() => (props.evento.meta?.seduta_id ? (props.evento.description ?? '').trim() || null : null));
const vociCassetto = computed<VoceStriscia[]>(() => [
    ...(luogoSeduta.value ? [{ chiave: 'luogo', etichetta: 'Luogo', valore: luogoSeduta.value }] : []),
    ...(categoria.value ? [{ chiave: 'categoria', etichetta: 'Categoria', valore: categoria.value }] : []),
    ...(serie.value ? [{ chiave: 'serie', etichetta: 'Si ripete', valore: serie.value }] : []),
    ...importi.value,
    { chiave: 'chi-lo-vede', etichetta: 'Chi lo vede', valore: testoVede.value },
]);
const haDettagli = computed(() => vociCassetto.value.length > 0 || haPersone.value);
const classeVoce = 'flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5';
</script>

<template>
    <article
        :data-evento-card="evento.id"
        :data-giorno="evento.giorno"
        :data-gruppo="gruppo ? 'rata' : undefined"
        class="rounded-xl border bg-card shadow-2xs transition-colors"
        :class="scelto ? 'border-foreground/40' : 'border-border hover:border-border/80'"
    >
        <!-- DESKTOP (md+) -->
        <div class="hidden md:block">
            <div class="flex items-center gap-4 px-5 py-3.5" :class="chiuso ? 'rounded-xl' : 'rounded-t-xl'">
                <CasellaScelta
                    v-if="sceglibile"
                    :scelto="Boolean(scelto)"
                    :etichetta="evento.title"
                    @scegli="emit('scegli', evento)"
                />
                <span v-else-if="!senzaCasella" data-senza-casella class="size-4 shrink-0" aria-hidden="true" />

                <div
                    data-orario
                    class="flex min-h-11 w-[68px] shrink-0 flex-col items-center justify-center rounded-lg border border-border bg-background px-1 py-1.5 text-center"
                >
                    <span v-if="ore.inGiornata" class="text-[11px] leading-tight font-medium text-muted-foreground">Tutto il giorno</span>
                    <template v-else>
                        <span class="text-sm font-semibold text-foreground tabular-nums">{{ ore.inizio }}</span>
                        <span v-if="ore.fine" class="text-[11px] text-muted-foreground tabular-nums">{{ ore.fine }}</span>
                    </template>
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            v-if="puoModificare"
                            type="button"
                            data-titolo-evento
                            class="cursor-pointer text-left text-sm font-semibold break-words text-foreground underline-offset-2 hover:underline"
                            @click="emit('modifica', evento)"
                        >
                            {{ evento.title }}
                        </button>
                        <span v-else data-titolo-evento class="text-sm font-semibold break-words text-foreground">{{ evento.title }}</span>
                    </div>
                    <DescrizioneTagliata
                        v-if="evento.description && !gruppo"
                        data-descrizione-evento
                        class="mt-1"
                        :testo="evento.description"
                        :sottotitolo="evento.title"
                    />
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <BadgeElenco
                        v-if="!evento.is_approved"
                        data-da-approvare
                        class="border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800/50 dark:bg-amber-500/15 dark:text-amber-300"
                    >
                        Da approvare
                    </BadgeElenco>
                    <BadgeElenco
                        :data-chi-lo-vede="vede"
                        :class="{
                            'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800/70 dark:bg-emerald-950/35 dark:text-emerald-300': vede === 'portale',
                            'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-800 dark:bg-sky-950/35 dark:text-sky-300': vede === 'persone',
                            'border-border bg-muted text-muted-foreground': vede === 'studio' || vede === 'nessuno',
                        }"
                    >
                        {{ testoVede }}
                    </BadgeElenco>

                    <DropdownMenu v-if="vociMenu > 0">
                        <DropdownMenuTrigger as-child>
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                data-azione="menu-evento"
                                :class="CLASSE_MENU_CARD"
                                :aria-label="`Azioni per ${evento.title}`"
                            >
                                <MoreHorizontal class="size-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-[195px] rounded-[10px] border-border bg-card p-1 shadow-sm">
                            <DropdownMenuItem v-if="gruppo && gruppo.piano_url" as-child :class="classeVoce">
                                <Link :href="gruppo.piano_url" data-azione-menu="piano-rate" class="flex items-center gap-2">
                                    <Banknote class="size-3.5 shrink-0" />
                                    <span>Apri il piano rate</span>
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem v-if="apri" as-child :class="classeVoce">
                                <Link :href="apri.url" data-azione-menu="apri" class="flex items-center gap-2">
                                    <Gavel class="size-3.5 shrink-0" />
                                    <span>{{ apri.etichetta }}</span>
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem v-if="puoModificare" data-azione-menu="modifica" :class="classeVoce" @click="emit('modifica', evento)">
                                <FilePenLine class="size-3.5 shrink-0" />
                                <span>Modifica</span>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                v-if="puoApprovare"
                                :data-azione-menu="evento.is_approved ? 'togli-approvazione' : 'approva'"
                                :class="classeVoce"
                                @click="emit('approvazione', evento)"
                            >
                                <EyeOff v-if="evento.is_approved" class="size-3.5 shrink-0" />
                                <CircleCheck v-else class="size-3.5 shrink-0" />
                                <span>{{ evento.is_approved ? 'Togli l’approvazione' : 'Approva' }}</span>
                            </DropdownMenuItem>
                            <template v-if="puoEliminare">
                                <DropdownMenuSeparator v-if="puoModificare || puoApprovare" class="my-1" />
                                <DropdownMenuItem
                                    data-azione-menu="elimina"
                                    :class="[classeVoce, 'text-destructive focus:text-destructive']"
                                    @click="emit('elimina', evento)"
                                >
                                    <Trash2 class="size-3.5 shrink-0" />
                                    <span>Elimina</span>
                                </DropdownMenuItem>
                            </template>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>

            <!-- Il piede, come nelle comunicazioni: condomìni, persone e importi a sinistra | categoria e come si ripete a destra -->
            <div
                v-if="haPiede"
                data-striscia-desktop
                class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1.5 rounded-b-xl border-t border-border/60 bg-slate-50/70 px-5 py-2 text-xs text-muted-foreground dark:bg-zinc-900/50"
            >
                <div class="flex min-w-0 flex-wrap items-center gap-x-2.5 gap-y-1">
                    <BadgeCondomini
                        v-if="condominiNomi.length > 0"
                        :nomi="condominiNomi"
                        titolo="Condomini dell'evento"
                        :sottotitolo="evento.title"
                        data-striscia-voce="condomini"
                    />
                    <button
                        v-if="haPersone"
                        type="button"
                        data-apri-persone
                        class="inline-flex cursor-pointer items-center gap-1.5 font-medium text-foreground/80 underline decoration-dotted underline-offset-2 tabular-nums hover:text-foreground"
                        :aria-label="`${etichettaPersone}: apri l'elenco`"
                        @click="emit('persone', evento)"
                    >
                        <Users class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ etichettaPersone }}</span>
                    </button>
                    <template v-for="(voce, indice) in importi" :key="voce.chiave">
                        <span v-if="indice > 0 || condominiNomi.length > 0 || haPersone" aria-hidden="true">·</span>
                        <span class="inline-flex flex-wrap items-center gap-x-1.5" :data-striscia-voce="voce.chiave">
                            <span>{{ voce.etichetta }}</span>
                            <strong class="font-medium text-foreground/90" :class="voce.cifre ? 'tabular-nums' : ''">{{ voce.valore }}</strong>
                        </span>
                    </template>
                </div>

                <div v-if="categoria || serie" data-piede-destra class="flex flex-wrap items-center gap-x-3.5 gap-y-1">
                    <span v-if="categoria" data-badge-categoria class="inline-flex items-center gap-1">
                        <Tags class="size-3.5 shrink-0" aria-hidden="true" />
                        <span class="font-medium text-foreground/85">{{ categoria }}</span>
                    </span>
                    <span v-if="serie" data-badge-serie class="inline-flex items-center gap-1">
                        <Repeat class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ serie }}</span>
                    </span>
                </div>
            </div>
        </div>

        <!-- MOBILE (< md) -->
        <div class="md:hidden">
            <div class="px-3.5 py-3" :class="cassettoMobileAperto && haDettagli ? 'rounded-t-xl' : 'rounded-xl'">
                <div class="flex items-start gap-2.5">
                    <div v-if="sceglibile" class="pt-2.5">
                        <CasellaScelta :scelto="Boolean(scelto)" :etichetta="evento.title" @scegli="emit('scegli', evento)" />
                    </div>
                    <span v-else-if="!senzaCasella" data-senza-casella class="size-4 shrink-0" aria-hidden="true" />
                    <div
                        class="flex min-h-10 w-[52px] shrink-0 flex-col items-center justify-center rounded-lg border border-border bg-background px-1 py-1 text-center"
                    >
                        <span v-if="ore.inGiornata" class="text-[11px] leading-tight font-medium text-muted-foreground">Tutto il giorno</span>
                        <template v-else>
                            <span class="text-sm font-semibold text-foreground tabular-nums">{{ ore.inizio }}</span>
                            <span v-if="ore.fine" class="text-[11px] text-muted-foreground tabular-nums">–{{ ore.fine }}</span>
                        </template>
                    </div>

                    <div class="min-w-0 flex-1 self-center">
                        <div class="leading-snug">
                            <button
                                v-if="puoModificare"
                                type="button"
                                class="cursor-pointer text-left text-sm font-semibold break-words text-foreground underline-offset-2 hover:underline"
                                @click="emit('modifica', evento)"
                            >
                                {{ evento.title }}
                            </button>
                            <span v-else class="text-sm font-semibold break-words text-foreground">{{ evento.title }}</span>
                        </div>
                    </div>

                    <DropdownMenu v-if="vociMenu > 0">
                        <DropdownMenuTrigger as-child>
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                class="size-8 shrink-0 cursor-pointer"
                                :aria-label="`Azioni per ${evento.title}`"
                            >
                                <MoreHorizontal class="size-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-[195px] rounded-[10px] border-border bg-card p-1 shadow-sm">
                            <DropdownMenuItem v-if="gruppo && gruppo.piano_url" as-child :class="classeVoce">
                                <Link :href="gruppo.piano_url" class="flex items-center gap-2">
                                    <Banknote class="size-3.5 shrink-0" />
                                    <span>Apri il piano rate</span>
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem v-if="apri" as-child :class="classeVoce">
                                <Link :href="apri.url" class="flex items-center gap-2">
                                    <Gavel class="size-3.5 shrink-0" />
                                    <span>{{ apri.etichetta }}</span>
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem v-if="puoModificare" :class="classeVoce" @click="emit('modifica', evento)">
                                <FilePenLine class="size-3.5 shrink-0" />
                                <span>Modifica</span>
                            </DropdownMenuItem>
                            <DropdownMenuItem v-if="puoApprovare" :class="classeVoce" @click="emit('approvazione', evento)">
                                <EyeOff v-if="evento.is_approved" class="size-3.5 shrink-0" />
                                <CircleCheck v-else class="size-3.5 shrink-0" />
                                <span>{{ evento.is_approved ? 'Togli l’approvazione' : 'Approva' }}</span>
                            </DropdownMenuItem>
                            <template v-if="puoEliminare">
                                <DropdownMenuSeparator v-if="puoModificare || puoApprovare" class="my-1" />
                                <DropdownMenuItem :class="[classeVoce, 'text-destructive focus:text-destructive']" @click="emit('elimina', evento)">
                                    <Trash2 class="size-3.5 shrink-0" />
                                    <span>Elimina</span>
                                </DropdownMenuItem>
                            </template>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>

                <!--
                    Sotto l'ora e il titolo, a tutta larghezza (12/12): resta solo «Da approvare»; chi lo vede, la categoria, la ripetizione
                    e il numero delle persone stanno nel cassetto «Dettagli».
                -->
                <div v-if="!evento.is_approved" data-badge-telefono class="mt-2.5 flex flex-wrap items-center gap-1.5">
                    <BadgeElenco
                        class="border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800/50 dark:bg-amber-500/15 dark:text-amber-300"
                    >
                        Da approvare
                    </BadgeElenco>
                </div>
                <DescrizioneTagliata
                    v-if="evento.description && !gruppo && !luogoSeduta"
                    class="mt-2"
                    :testo="evento.description"
                    :sottotitolo="evento.title"
                    :righe="2"
                />

                <!-- In fondo il condominio, solo il badge, e «Dettagli» a destra, come nelle card delle persone. -->
                <div v-if="condominiNomi.length > 0 || haDettagli" data-riga-telefono class="mt-2.5 flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <BadgeCondomini
                            v-if="condominiNomi.length > 0"
                            :nomi="condominiNomi"
                            titolo="Condomini dell'evento"
                            :sottotitolo="evento.title"
                        />
                    </div>
                    <button
                        v-if="haDettagli"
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

            <!-- Cassetto aperto, come nelle card di documenti e persone -->
            <div
                v-if="cassettoMobileAperto && haDettagli"
                data-striscia-mobile
                data-cassetto-mobile-contenuto
                class="rounded-b-xl border-t border-border/60 bg-slate-50/70 px-3.5 py-3 text-xs text-muted-foreground dark:bg-zinc-900/50"
            >
                <dl class="space-y-1.5">
                    <div v-for="voce in vociCassetto" :key="voce.chiave" class="flex items-start justify-between gap-3" :data-cassetto-voce="voce.chiave">
                        <dt class="shrink-0">{{ voce.etichetta }}</dt>
                        <dd class="min-w-0 text-right break-words">
                            <strong class="font-medium text-foreground/90" :class="voce.cifre ? 'tabular-nums' : ''">{{ voce.valore }}</strong>
                        </dd>
                    </div>
                    <div v-if="haPersone" class="flex items-start justify-between gap-3" data-cassetto-voce="persone">
                        <dt class="shrink-0">Persone</dt>
                        <dd class="min-w-0 text-right">
                            <button
                                type="button"
                                data-apri-persone-mobile
                                class="cursor-pointer font-medium text-foreground underline decoration-dotted underline-offset-2 tabular-nums"
                                @click="emit('persone', evento)"
                            >
                                {{ etichettaPersone }}
                            </button>
                        </dd>
                    </div>
                </dl>
            </div>
        </div>

    </article>
</template>
