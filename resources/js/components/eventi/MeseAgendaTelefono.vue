<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il calendario dell'agenda sul telefono (Coda 1055): il mese con i pallini delle categorie e, sotto, gli eventi del giorno toccato con la stessa card
 * dell'elenco. Niente trascinamento: un dito che scorre la pagina sposterebbe un evento.
 */
import { computed, ref, watch } from 'vue';
import CardEventoStudio from '@/components/eventi/CardEventoStudio.vue';
import { quantoManca, titoloDelGiorno } from '@/lib/eventi/agenda';
import { chiaveDellaRiga, delloStessoMese, giorniDellaGriglia, occupaIlGiorno, type RigaDelCalendario } from '@/lib/eventi/calendario';
import { coloreDellaCategoria } from '@/lib/eventi/coloriCategorie';

const props = defineProps<{
    eventi: RigaDelCalendario[];
    giorno: string;
    oggi: string;
    /** Falso mentre gli eventi del mese sono in viaggio: «Niente in questo giorno» non sarebbe vero. */
    arrivato: boolean;
}>();

const emit = defineEmits<{
    (e: 'modifica', evento: RigaDelCalendario): void;
    (e: 'elimina', evento: RigaDelCalendario): void;
    (e: 'approvazione', evento: RigaDelCalendario): void;
    (e: 'persone', evento: RigaDelCalendario): void;
    /** Il giorno toccato: «Nuovo evento» parte da lì. */
    (e: 'scelto', giorno: string): void;
}>();

const INIZIALI = [
    ['L', 'lunedì'], ['M', 'martedì'], ['M', 'mercoledì'], ['G', 'giovedì'], ['V', 'venerdì'], ['S', 'sabato'], ['D', 'domenica'],
];

const scelto = ref(props.giorno);
watch(
    () => props.giorno,
    (giorno) => {
        scelto.value = giorno;
    },
);

function scegli(giorno: string): void {
    scelto.value = giorno;
    emit('scelto', giorno);
}

const delGiorno = (giorno: string) => props.eventi.filter((riga) => occupaIlGiorno(riga, giorno));

const caselle = computed(() =>
    giorniDellaGriglia(props.giorno).map((giorno) => {
        const righe = delGiorno(giorno);
        return {
            giorno,
            numero: Number(giorno.slice(8)),
            fuori: !delloStessoMese(giorno, props.giorno),
            punti: [...new Set(righe.map((riga) => coloreDellaCategoria(riga.categoria).punto))].slice(0, 3),
            etichetta: `${titoloDelGiorno(giorno, props.oggi)}: ${righe.length === 0 ? 'niente' : righe.length === 1 ? '1 evento' : `${righe.length} eventi`}`,
        };
    }),
);

const eventiScelti = computed(() => delGiorno(scelto.value));
</script>

<template>
    <div data-calendario-telefono class="space-y-4">
        <div class="rounded-xl border border-border bg-card p-2 shadow-2xs">
            <div class="grid grid-cols-7" aria-hidden="true">
                <span v-for="([lettera, nome], i) in INIZIALI" :key="nome" class="py-1.5 text-center text-xs font-medium text-muted-foreground">
                    {{ lettera }}
                </span>
            </div>
            <div class="grid grid-cols-7 gap-y-0.5">
                <button
                    v-for="casella in caselle"
                    :key="casella.giorno"
                    type="button"
                    :data-casella="casella.giorno"
                    :aria-label="casella.etichetta"
                    :aria-pressed="casella.giorno === scelto ? 'true' : 'false'"
                    class="flex h-12 cursor-pointer flex-col items-center justify-center gap-1 rounded-lg transition-colors"
                    :class="casella.giorno === scelto ? 'bg-muted ring-[1.5px] ring-foreground ring-inset' : 'hover:bg-muted/60'"
                    @click="scegli(casella.giorno)"
                >
                    <span
                        class="inline-flex size-6 items-center justify-center rounded-md text-sm tabular-nums"
                        :class="
                            casella.giorno === oggi
                                ? 'bg-neutral-950 font-semibold text-white dark:bg-white dark:text-neutral-950'
                                : casella.fuori
                                  ? 'text-muted-foreground/50'
                                  : 'font-medium text-foreground'
                        "
                    >
                        {{ casella.numero }}
                    </span>
                    <span class="flex h-1.5 items-center gap-[3px]">
                        <span v-for="punto in casella.punti" :key="punto" class="size-1.5 rounded-full" :class="punto" />
                    </span>
                </button>
            </div>
        </div>

        <section :data-giorno-scelto="scelto" class="space-y-2.5">
            <div class="flex flex-wrap items-baseline gap-x-2 px-1">
                <h2 class="text-sm font-semibold text-foreground">{{ titoloDelGiorno(scelto, oggi) }}</h2>
                <span class="text-xs font-medium text-muted-foreground">{{ quantoManca(scelto, oggi) }}</span>
            </div>
            <CardEventoStudio
                v-for="evento in eventiScelti"
                :key="chiaveDellaRiga(evento)"
                :evento="evento"
                senza-casella
                @modifica="emit('modifica', evento)"
                @elimina="emit('elimina', evento)"
                @approvazione="emit('approvazione', evento)"
                @persone="emit('persone', evento)"
            />
            <p v-if="arrivato && eventiScelti.length === 0" data-niente class="rounded-xl border border-dashed border-border bg-card px-4 py-6 text-center text-[13px] text-muted-foreground">
                Niente in questo giorno.
            </p>
        </section>
    </div>
</template>
