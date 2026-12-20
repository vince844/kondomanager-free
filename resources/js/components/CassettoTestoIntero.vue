<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il cassetto con un testo intero, che si apre da una riga tagliata con «…» (decisioni 1449 e 1452), come quello dei condomìni di una card
 * (`CassettoCondomini`).
 *
 * - In testa il titolo (che cosa è il testo: «Descrizione», «Dato cambiato: Descrizione») e, sotto, il nome dell'elemento.
 * - Sotto, i testi interi, ognuno nel suo riquadro, con il suo nome piccolo sopra quando ne ha uno («Prima», «Dopo»). Il testo va a capo e tiene
 *   gli a capo con cui è stato scritto.
 */
import { AlignLeft } from 'lucide-vue-next';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';

export interface TestoDelCassetto {
    chiave: string;
    /** Il nome piccolo sopra il riquadro; senza, il riquadro da solo. */
    etichetta?: string | null;
    testo: string;
    /** Il valore vuoto, in corsivo grigio come nel registro. */
    vuoto?: boolean;
}

defineProps<{
    open: boolean;
    titolo: string;
    sottotitolo?: string | null;
    testi: TestoDelCassetto[];
}>();

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent data-cassetto-testo-intero class="flex w-full flex-col gap-0 overflow-hidden p-0 sm:max-w-[440px]">
            <div class="shrink-0 border-b border-border px-5 py-5 pr-12">
                <SheetHeader class="p-0 text-left">
                    <div class="flex items-center gap-2.5">
                        <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-neutral-950 text-white dark:bg-white dark:text-neutral-950">
                            <AlignLeft class="size-4" aria-hidden="true" />
                        </div>
                        <div class="min-w-0">
                            <SheetTitle class="text-base font-bold tracking-tight text-foreground">{{ titolo }}</SheetTitle>
                            <SheetDescription class="truncate text-xs text-muted-foreground">{{ sottotitolo }}</SheetDescription>
                        </div>
                    </div>
                </SheetHeader>
            </div>

            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto px-5 py-4 text-sm">
                <section v-for="voce in testi" :key="voce.chiave" :data-testo-intero="voce.chiave">
                    <h3 v-if="voce.etichetta" class="mb-2 text-xs font-semibold text-muted-foreground">{{ voce.etichetta }}</h3>
                    <p
                        class="rounded-xl border border-border bg-card px-3.5 py-3 text-[13px] leading-relaxed break-words whitespace-pre-line"
                        :class="voce.vuoto ? 'text-muted-foreground italic' : 'text-foreground'"
                    >{{ voce.testo }}</p>
                </section>
            </div>
        </SheetContent>
    </Sheet>
</template>
