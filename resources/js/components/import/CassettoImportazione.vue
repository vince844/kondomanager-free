<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Una riga degli elenchi dell'importazione (la verifica, la conferma): l'icona dello stato, il nome, sotto i conti con la freccia che apre il
 * cassetto, e l'etichetta a destra. Senza `conto` non c'è niente da aprire.
 */
import { CircleAlert, CircleCheck, CircleHelp, ChevronDown, TriangleAlert } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import type { TonoBadge } from '@/lib/cardElenco';

export type StatoCassetto = 'errori' | 'decidere' | 'avviso' | 'pronto';

defineProps<{
    /** Il nome del cassetto, per il collegamento fra la freccia e ciò che apre. */
    nome: string;
    stato: StatoCassetto;
    titolo: string;
    /** Ciò che si legge prima dei conti, e che non apre niente. */
    prima?: string;
    /** I conti, che aprono il cassetto. */
    conto?: string;
    badge?: string;
    tono?: TonoBadge;
    aperto: boolean;
}>();

defineEmits<{ (e: 'apri'): void }>();

const ICONA = { errori: CircleAlert, decidere: CircleHelp, avviso: TriangleAlert, pronto: CircleCheck };
const AMBRA = 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300';
const CASELLA: Record<StatoCassetto, string> = {
    errori: 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300',
    decidere: AMBRA,
    avviso: AMBRA,
    pronto: 'border-border bg-muted/40 text-emerald-600 dark:text-emerald-400',
};
</script>

<template>
    <div>
        <div class="flex items-center gap-3 px-4 py-3 md:px-5">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-lg border" :class="CASELLA[stato]">
                <component :is="ICONA[stato]" class="size-4" aria-hidden="true" />
            </span>
            <div class="min-w-0 flex-1">
                <h3 class="text-[13px] font-semibold break-words text-foreground">{{ titolo }}</h3>
                <p class="mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs leading-snug text-muted-foreground tabular-nums">
                    <span v-if="prima">{{ prima }}</span>
                    <template v-if="conto">
                        <span v-if="prima" class="hidden sm:inline" aria-hidden="true">·</span>
                        <button
                            type="button"
                            class="inline-flex cursor-pointer items-center gap-1 rounded-sm text-left font-medium text-foreground underline-offset-2 hover:underline"
                            :aria-expanded="aperto ? 'true' : 'false'"
                            :aria-controls="`dentro-${nome}`"
                            @click="$emit('apri')"
                        >
                            {{ conto }}
                            <ChevronDown class="size-3.5 shrink-0 text-muted-foreground transition-transform" :class="{ 'rotate-180': aperto }" aria-hidden="true" />
                        </button>
                    </template>
                </p>
            </div>
            <BadgeElenco v-if="badge" :tono="tono">{{ badge }}</BadgeElenco>
        </div>
        <div v-if="conto && aperto" :id="`dentro-${nome}`" class="px-4 pb-3.5 md:pr-5 md:pl-17" data-cassetto><slot /></div>
    </div>
</template>
