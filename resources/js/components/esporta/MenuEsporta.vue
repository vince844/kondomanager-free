<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Esporta» in testa agli elenchi dello studio: condomini, anagrafiche e fornitori (decisione 1466). Vale per tutto l'elenco, con i filtri e la
 * ricerca di ora e tutte le pagine. Excel e CSV scaricano subito (gli indirizzi li prepara la pagina); «Stampa» chiede alla pagina di aprire la
 * finestra delle colonne. Sotto `md` lo stesso menu sale dal basso, con le voci alte da toccare col dito.
 *
 * Sotto i 640 pixel il pulsante ha la sola icona, 30 pixel per 30, e sta dopo il pulsante principale e gli altri pulsanti corti della riga
 * (`max-sm:order-3`; decisione 1482): il nome resta per il lettore di schermo (`sr-only`) e nel suggerimento.
 */
import { computed, ref, type Component } from 'vue';
import { useMediaQuery } from '@vueuse/core';
import { ChevronDown, Download, FileSpreadsheet, FileText, Printer } from 'lucide-vue-next';
import SuggerimentoDellIconaSola from '@/components/SuggerimentoDellIconaSola.vue';
import { Drawer, DrawerContent, DrawerDescription, DrawerHeader, DrawerTitle } from '@/components/ui/drawer';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';

const props = defineProps<{
    /** Le righe di tutto l'elenco, già scritte: «620 anagrafiche». */
    conteggio: string;
    urlExcel: string;
    urlCsv: string;
    /** La riga sotto «Excel (.xlsx)»: che cosa resta com'è in questo elenco. */
    rigaExcel: string;
}>();

const emit = defineEmits<{ (e: 'stampa'): void }>();

const telefono = useMediaQuery('(max-width: 767px)');
const cassettoAperto = ref(false);

interface Voce {
    chiave: 'xlsx' | 'csv' | 'stampa';
    icona: Component;
    titolo: string;
    riga: string;
    href: string | null;
}

const voci = computed<Voce[]>(() => [
    { chiave: 'xlsx', icona: FileSpreadsheet, titolo: 'Excel (.xlsx)', riga: props.rigaExcel, href: props.urlExcel },
    { chiave: 'csv', icona: FileText, titolo: 'CSV', riga: 'Per un altro programma: punto e virgola, accenti giusti', href: props.urlCsv },
    { chiave: 'stampa', icona: Printer, titolo: 'Stampa', riga: 'Scegli le colonne e il foglio, con lo studio in testa', href: null },
]);

function stampa() {
    cassettoAperto.value = false;
    emit('stampa');
}

// Sotto i 640 pixel la sola icona (decisione 1482): la classe vale solo per il pulsante del telefono, perché da `md` in su c'è il menu.
const ICONA_SOLA = 'max-sm:order-3 max-sm:w-[30px] max-sm:gap-0 max-sm:px-0';
const PULSANTE = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700';
const VOCE = 'flex w-full cursor-pointer items-start gap-2.5 rounded-md px-2.5 text-left text-foreground no-underline transition-colors';
</script>

<template>
    <DropdownMenu v-if="!telefono">
        <DropdownMenuTrigger as-child>
            <button type="button" data-azione="esporta" :class="PULSANTE">
                <Download class="size-3.5 shrink-0" aria-hidden="true" />
                <span>Esporta</span>
                <ChevronDown class="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
            </button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="z-50 w-[300px] p-1.5" data-menu-esporta>
            <div class="px-2.5 pt-1.5 pb-2">
                <p class="text-[13px] font-semibold text-foreground" data-testid="intestazione-esporta">Tutto l'elenco: {{ conteggio }}</p>
                <p class="text-xs text-muted-foreground">con i filtri e la ricerca di ora, tutte le pagine</p>
            </div>
            <template v-for="voce in voci" :key="voce.chiave">
                <DropdownMenuItem v-if="voce.href" as-child :class="[VOCE, 'py-2']">
                    <a :href="voce.href" :data-voce-esporta="voce.chiave">
                        <component :is="voce.icona" class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <span class="min-w-0">
                            <span class="block text-[13px] font-semibold">{{ voce.titolo }}</span>
                            <span class="block text-xs leading-snug text-muted-foreground">{{ voce.riga }}</span>
                        </span>
                    </a>
                </DropdownMenuItem>
                <DropdownMenuItem v-else :class="[VOCE, 'py-2']" :data-voce-esporta="voce.chiave" @select="stampa">
                    <component :is="voce.icona" class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <span class="min-w-0">
                        <span class="block text-[13px] font-semibold">{{ voce.titolo }}</span>
                        <span class="block text-xs leading-snug text-muted-foreground">{{ voce.riga }}</span>
                    </span>
                </DropdownMenuItem>
            </template>
        </DropdownMenuContent>
    </DropdownMenu>

    <template v-else>
        <SuggerimentoDellIconaSola testo="Esporta">
            <button type="button" data-azione="esporta" :class="[PULSANTE, ICONA_SOLA]" @click="cassettoAperto = true">
                <Download class="size-3.5 shrink-0" aria-hidden="true" />
                <span class="max-sm:sr-only">Esporta</span>
                <ChevronDown class="size-3 shrink-0 text-muted-foreground max-sm:hidden" aria-hidden="true" />
            </button>
        </SuggerimentoDellIconaSola>
        <Drawer v-model:open="cassettoAperto">
            <DrawerContent class="z-50 pb-[max(1rem,env(safe-area-inset-bottom))]">
                <!-- Gli attributi vanno su un elemento dentro: `DrawerContent` comincia con il portale, che non li porta. -->
                <div data-cassetto-esporta>
                    <DrawerHeader class="px-5 pt-4 pb-2 text-left">
                        <DrawerTitle class="text-base" data-testid="intestazione-esporta">Tutto l'elenco: {{ conteggio }}</DrawerTitle>
                        <DrawerDescription>con i filtri e la ricerca di ora, tutte le pagine</DrawerDescription>
                    </DrawerHeader>
                    <div class="space-y-1 px-3 pb-2">
                        <template v-for="voce in voci" :key="voce.chiave">
                            <a v-if="voce.href" :href="voce.href" :data-voce-esporta="voce.chiave" :class="[VOCE, 'min-h-14 py-3 hover:bg-muted active:bg-muted']" @click="cassettoAperto = false">
                                <component :is="voce.icona" class="mt-0.5 size-5 shrink-0 text-muted-foreground" aria-hidden="true" />
                                <span class="min-w-0">
                                    <span class="block text-[15px] font-semibold">{{ voce.titolo }}</span>
                                    <span class="block text-[13px] leading-snug text-muted-foreground">{{ voce.riga }}</span>
                                </span>
                            </a>
                            <button v-else type="button" :data-voce-esporta="voce.chiave" :class="[VOCE, 'min-h-14 py-3 hover:bg-muted active:bg-muted']" @click="stampa">
                                <component :is="voce.icona" class="mt-0.5 size-5 shrink-0 text-muted-foreground" aria-hidden="true" />
                                <span class="min-w-0">
                                    <span class="block text-[15px] font-semibold">{{ voce.titolo }}</span>
                                    <span class="block text-[13px] leading-snug text-muted-foreground">{{ voce.riga }}</span>
                                </span>
                            </button>
                        </template>
                    </div>
                </div>
            </DrawerContent>
        </Drawer>
    </template>
</template>
