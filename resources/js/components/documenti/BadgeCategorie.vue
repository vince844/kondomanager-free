<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le categorie di un documento in una card (11/12/2026, chiesto da Vincenzo): la card resta su una riga anche con molte categorie.
 *
 * - Nessuna categoria: niente (i documenti di fornitori e unità non ne hanno, di proposito).
 * - Una categoria: il suo nome, tagliato con i puntini se è lungo. Nasconderla dietro un tocco costerebbe più di quanto fa risparmiare.
 * - Due o più: il contatore, l'icona dell'etichetta e il numero, che apre il cassetto con tutte (`CassettoCategorie`), come «+N» sui condomìni. Al passaggio del
 *   mouse e al lettore di schermo dice i nomi.
 * - L'ordine è alfabetico (`cellaCategorie`), come nella tabella: la stessa coppia di categorie si legge uguale su ogni card.
 */
import { computed, ref } from 'vue';
import { Tags } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import CassettoCategorie from '@/components/documenti/CassettoCategorie.vue';
import { cellaCategorie, type CategoriaEtichetta } from '@/lib/documenti/categorie-cella';

const props = withDefaults(defineProps<{ categorie?: CategoriaEtichetta[] | null; sottotitolo?: string | null }>(), {
    categorie: null,
    sottotitolo: null,
});

const cella = computed(() => cellaCategorie((props.categorie ?? []).filter((c) => Boolean(c?.name?.trim())), 0));
const nomi = computed(() => cella.value.visibili.map((c) => c.name));
const aperto = ref(false);
</script>

<template>
    <template v-if="nomi.length > 0">
        <BadgeElenco
            v-if="nomi.length === 1"
            data-badge-categoria
            class="max-w-full min-w-0 border-border bg-card text-foreground/90"
            :title="nomi[0]"
        >
            <Tags class="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
            <span class="max-w-[180px] truncate">{{ nomi[0] }}</span>
        </BadgeElenco>
        <template v-else>
            <BadgeElenco
                as="button"
                type="button"
                data-apri-categorie
                class="shrink-0 cursor-pointer border-border bg-card text-foreground/90 transition-colors hover:border-foreground"
                :title="cella.titolo"
                :aria-label="`${nomi.length} categorie: ${cella.titolo}. Apri l'elenco`"
                @click="aperto = true"
            >
                <Tags class="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
                <span class="font-semibold tabular-nums">{{ nomi.length }}</span>
            </BadgeElenco>
            <CassettoCategorie v-model:open="aperto" :sottotitolo="sottotitolo" :nomi="nomi" />
        </template>
    </template>
</template>
