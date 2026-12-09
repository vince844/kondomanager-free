<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida a cassetto di «Apri gli esercizi» (1.13.0-beta.2; tappa 4b, Coda 990, decisione 1195), con le tre schede della bozza approvata
 * (`docs/design/apri_gli_esercizi_fila_dei_wizard_bozza.html`):
 *
 * - **La fila:** che cosa c'è nella tabella (i condomini con l'esercizio in corso già finito, «Controlli», «Aperto oggi») e perché si apre uno alla volta;
 * - **Il wizard:** «Apri il prossimo» e «Apri col wizard», in alto gli aperti oggi come nella fila (decisione 1200), «‹ Torna alla fila»;
 * - **Dopo il clic:** si torna alla fila, con il riepilogo e «Crea il piano rate» nella riga.
 *
 * Ogni frase dice ciò che la pagina e il wizard fanno oggi. Se uno di quei comportamenti cambia, la guida si corregge insieme (e la sua prova).
 */
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { CalendarPlus, CircleCheck, DoorOpen, ListChecks, ListOrdered } from 'lucide-vue-next';

defineProps<{ open: boolean }>();
defineEmits(['update:open']);

interface Sezione { titolo: string; icona: unknown; frasi: string[] }

const SCHEDE: Array<{ chiave: 'fila' | 'wizard' | 'dopo'; nome: string; sezioni: Sezione[] }> = [
    {
        chiave: 'fila',
        nome: 'La fila',
        sezioni: [
            { titolo: 'Che cosa c\'è', icona: ListChecks, frasi: [
                'Un condominio per riga: quelli con l\'esercizio in corso già finito, per nome.',
                '«Controlli»: quanti sono da guardare nel primo passo del wizard. Nessuno ferma l\'apertura.',
                '«Aperto oggi»: aperto con il wizard oggi, con il riepilogo e il piano rate.',
                'Una riga con un avviso, per esempio due esercizi in corso, non è mai il prossimo.',
            ] },
            { titolo: 'Perché uno alla volta', icona: CircleCheck, frasi: [
                'Ogni condominio ha i suoi controlli, le sue date, le sue gestioni e il suo preventivo: il wizard li fa rileggere tutti prima del clic.',
            ] },
        ],
    },
    {
        chiave: 'wizard',
        nome: 'Il wizard',
        sezioni: [
            { titolo: 'Dalla fila', icona: CalendarPlus, frasi: [
                '«Apri il prossimo» apre il wizard del primo da aprire; «Apri col wizard» quello della riga.',
                'In alto, accanto al condominio, quanti ne sono aperti oggi, come nella fila: «aperti oggi: 1 di 6».',
                '«‹ Torna alla fila» esce senza aprire niente.',
            ] },
        ],
    },
    {
        chiave: 'dopo',
        nome: 'Dopo il clic',
        sezioni: [
            { titolo: 'Che cosa trovi', icona: DoorOpen, frasi: [
                'Si torna alla fila: la riga del condominio è «Aperto oggi», con «Scarica il riepilogo» e «Crea il piano rate»; il prossimo è nella barra in fondo.',
                'Il piano rate si può creare anche dopo, dagli esercizi del condominio.',
                'Un anno di prima aperto in ritardo, già finito, resta «Da aprire» per l\'anno dopo: il riepilogo è negli esercizi del condominio.',
            ] },
        ],
    },
];
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[460px] sm:max-w-[460px]" data-testid="guida-apri-gli-esercizi">
            <div class="px-5 py-7">
                <SheetHeader class="mb-5">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-emerald-100 p-2 text-emerald-700 dark:bg-emerald-900 dark:text-emerald-300">
                            <ListOrdered class="h-5 w-5" />
                        </div>
                        <SheetTitle class="text-lg font-bold tracking-tight">Guida: apri gli esercizi</SheetTitle>
                    </div>
                    <SheetDescription class="text-[13px] text-slate-600 dark:text-slate-400">
                        Come si apre l'anno nuovo di più condomini, uno alla volta.
                    </SheetDescription>
                </SheetHeader>

                <Tabs default-value="fila" class="w-full">
                    <TabsList class="mb-4 grid h-auto w-full grid-cols-3">
                        <TabsTrigger v-for="s in SCHEDE" :key="s.chiave" :value="s.chiave">{{ s.nome }}</TabsTrigger>
                    </TabsList>

                    <TabsContent v-for="s in SCHEDE" :key="s.chiave" :value="s.chiave" class="space-y-3 text-[13px] text-slate-700 dark:text-slate-300" :data-scheda="s.chiave">
                        <section v-for="z in s.sezioni" :key="z.titolo" class="rounded-lg border border-slate-200 p-3 dark:border-slate-800" :data-sezione="z.titolo">
                            <h3 class="mb-1.5 flex items-center gap-2 text-xs font-semibold text-slate-600 dark:text-slate-400">
                                <component :is="z.icona" class="h-3.5 w-3.5 text-emerald-600" aria-hidden="true" />{{ z.titolo }}
                            </h3>
                            <ul class="ml-4 list-disc space-y-1">
                                <li v-for="(f, i) in z.frasi" :key="i" class="leading-snug">{{ f }}</li>
                            </ul>
                        </section>
                    </TabsContent>
                </Tabs>
            </div>
        </SheetContent>
    </Sheet>
</template>
