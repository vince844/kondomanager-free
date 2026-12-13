<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Le stampe della chiusura (n)», sotto il nome dell'anno approvato nell'elenco degli esercizi (decisioni 1185, 1263, 1350): un menu con un gruppo per ogni
 * approvazione, la più recente prima. Ogni stampa è un collegamento che apre il PDF in una scheda nuova. I gruppi di un'approvazione annullata restano, in grigio:
 * sono la traccia di ciò che era stato approvato. `n` conta le stampe del gruppo più recente.
 */
import { computed } from 'vue';
import { ChevronDown, FileDown, FileText } from 'lucide-vue-next';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';

export interface StampaDellaChiusura { chiave: 'riepilogo' | 'riporto' | 'fascicolo' | 'rate_non_pagate'; nome: string; sotto: string; href: string }
export interface GruppoDelleStampe { titolo: string; annullata: boolean; stampe: StampaDellaChiusura[] }

const props = defineProps<{ gruppi: GruppoDelleStampe[] }>();

const quante = computed(() => props.gruppi[0]?.stampe.length ?? 0);
</script>

<template>
    <DropdownMenu v-if="gruppi.length">
        <DropdownMenuTrigger as-child>
            <button type="button" data-stampe-chiusura
                class="inline-flex cursor-pointer items-center gap-1 text-xs font-semibold text-indigo-700 underline underline-offset-2 dark:text-indigo-300">
                <FileDown class="size-3.5 shrink-0" aria-hidden="true" />Le stampe della chiusura ({{ quante }})<ChevronDown class="size-3.5 shrink-0" aria-hidden="true" />
            </button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start" class="w-[min(20rem,calc(100vw-2rem))] p-1">
            <template v-for="(g, i) in gruppi" :key="i">
                <DropdownMenuSeparator v-if="i > 0" />
                <DropdownMenuLabel class="px-2 pb-0.5 pt-1.5 text-[11px] font-normal text-muted-foreground" :data-gruppo="g.annullata ? 'annullato' : 'attuale'">{{ g.titolo }}</DropdownMenuLabel>
                <DropdownMenuItem v-for="s in g.stampe" :key="s.chiave" as-child>
                    <a :href="s.href" target="_blank" rel="noopener" class="flex cursor-pointer items-start gap-2 text-[13px]" :class="g.annullata ? 'opacity-60' : ''" :data-stampa="s.chiave">
                        <FileText class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                        <span class="min-w-0"><span class="block">{{ s.nome }}</span><span class="block text-[11.5px] text-muted-foreground">{{ s.sotto }}</span></span>
                    </a>
                </DropdownMenuItem>
            </template>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
