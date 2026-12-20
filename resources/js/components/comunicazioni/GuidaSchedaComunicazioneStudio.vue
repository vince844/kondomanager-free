<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { BookOpen, Eye, Megaphone, MessageSquare } from 'lucide-vue-next';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';

defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" data-guida-scheda-comunicazione>
            <div class="px-6 pt-8">
                <SheetHeader class="mb-7">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950">
                            <BookOpen class="size-5" aria-hidden="true" />
                        </div>
                        <SheetTitle class="text-xl font-bold tracking-tight">Guida: la comunicazione</SheetTitle>
                    </div>
                    <SheetDescription class="text-sm text-muted-foreground">
                        Stato, destinatari, discussione e letture in una sola scheda.
                    </SheetDescription>
                </SheetHeader>
            </div>

            <div class="space-y-3.5 px-6 pb-8 text-sm">
                <section class="rounded-xl border border-border bg-muted/30 p-3.5">
                    <h3 class="flex items-center gap-2 text-[13px] font-semibold text-foreground">
                        <Megaphone class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <span>Stato, priorità e destinatari</span>
                    </h3>
                    <p class="mt-1.5 text-xs leading-relaxed text-muted-foreground">
                        Nella colonna destra vedi subito se l'avviso è pubblicato, programmato, in bozza o in attesa di approvazione. Quando i destinatari sono più di uno, clicca il riquadro per aprire l'elenco completo con ricerca.
                    </p>
                </section>

                <section class="rounded-xl border border-border bg-muted/30 p-3.5">
                    <h3 class="flex items-center gap-2 text-[13px] font-semibold text-foreground">
                        <MessageSquare class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <span>Commenti e allegati</span>
                    </h3>
                    <p class="mt-1.5 text-xs leading-relaxed text-muted-foreground">
                        Le schede sotto al testo raccolgono commenti, allegati e letture senza ricaricare la pagina. Un pallino ambra segnala elementi in attesa di moderazione.
                    </p>
                </section>

                <section class="rounded-xl border border-border bg-muted/30 p-3.5">
                    <h3 class="flex items-center gap-2 text-[13px] font-semibold text-foreground">
                        <Eye class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <span>Letture e prese visione</span>
                    </h3>
                    <p class="mt-1.5 text-xs leading-relaxed text-muted-foreground">
                        Puoi cliccare i riquadri di riepilogo per filtrare rapidamente chi ha aperto o confermato la lettura. Il registro serve allo studio per orientarsi e non ha valore legale.
                    </p>
                </section>
            </div>
        </SheetContent>
    </Sheet>
</template>
