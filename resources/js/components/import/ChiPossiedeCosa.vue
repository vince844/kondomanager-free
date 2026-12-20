<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Chi possiede cosa» nella schermata di conferma: una riga per unità, con le sue persone. Le unità che resterebbero senza nessuno sono le
 * prime, e il riquadro dice che cosa comporta: è l'unica cosa di questo elenco che chiede di fare qualcosa.
 */
import { computed } from 'vue';
import { Users } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';

type Titolarita = { unita: string; persona: string; ruolo: string; nota: string | null };

const props = defineProps<{
    titolarita: { unita_senza_titolare: string[]; elenco: Titolarita[] };
    unita: { chiave: string; nome: string }[];
}>();

const nomi = computed(() => new Map(props.unita.map((u) => [u.chiave, u.nome])));
const senza = computed(() => props.titolarita.unita_senza_titolare);

const righe = computed(() => {
    const perUnita = new Map<string, Titolarita[]>(senza.value.map((u) => [u, []]));
    for (const t of props.titolarita.elenco) perUnita.set(t.unita, [...(perUnita.get(t.unita) ?? []), t]);

    return [...perUnita].map(([unita, persone]) => ({ unita, persone }));
});
</script>

<template>
    <div v-if="senza.length" class="mb-2 flex gap-2 rounded-md border border-border bg-muted/30 px-3 py-2 text-[13px] leading-snug" data-senza-nessuno>
        <Users class="mt-0.5 size-3.5 shrink-0 text-amber-700 dark:text-amber-300" aria-hidden="true" />
        <div class="min-w-0 break-words">
            <p class="font-medium text-foreground">{{ senza.length === 1 ? '1 unità resterebbe senza nessuno.' : `${senza.length} unità resterebbero senza nessuno.` }}</p>
            <p class="mt-0.5 text-xs text-muted-foreground">
                Senza titolare un'unità non riceve rate e non entra nei riparti. Puoi importare lo stesso e assegnarlo dopo, prima del primo piano rate.
            </p>
        </div>
    </div>
    <div role="table" aria-label="Chi possiede cosa" class="rounded-lg border border-border">
        <div role="row" class="sr-only"><span role="columnheader">Unità</span><span role="columnheader">Persone</span></div>
        <div
            v-for="r in righe"
            :key="r.unita"
            role="row"
            class="grid items-start gap-x-4 gap-y-1 border-b border-border px-3.5 py-2 text-[13px] leading-snug last:border-b-0 sm:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]"
            :data-unita="r.unita"
        >
            <p role="cell" class="min-w-0 break-words text-foreground sm:leading-[22px]">
                <template v-if="nomi.get(r.unita)">{{ nomi.get(r.unita) }} <span class="text-xs whitespace-nowrap text-muted-foreground tabular-nums">{{ r.unita }}</span></template>
                <template v-else>{{ r.unita }}</template>
            </p>
            <div role="cell" class="min-w-0 space-y-1">
                <p v-if="!r.persone.length" class="text-amber-800 sm:leading-[22px] dark:text-amber-300">nessuno</p>
                <div v-for="(p, n) in r.persone" :key="n" class="flex items-start justify-between gap-3">
                    <span class="min-w-0 break-words sm:leading-[22px]">
                        <span class="font-medium text-foreground">{{ p.persona }}</span>
                        <span v-if="p.nota" class="block text-xs text-muted-foreground">{{ p.nota }}</span>
                    </span>
                    <BadgeElenco tono="neutro">{{ p.ruolo }}</BadgeElenco>
                </div>
            </div>
        </div>
    </div>
</template>
