<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * I condomìni di una card, in un badge bianco col bordo, senza l'icona del palazzo (decisione 997 (5)).
 *
 * - Un condominio: il suo nome.
 * - Più condomìni, come nell'elenco delle comunicazioni (decisione 1003): un badge solo, il primo nome e «+N», che apre il cassetto
 *   con tutti i nomi (`CassettoCondomini`). `titolo` e `sottotitolo` sono la testa del cassetto.
 * - Senza nomi non mostra niente.
 */
import { computed, ref } from 'vue';
import BadgeElenco from '@/components/BadgeElenco.vue';
import CassettoCondomini from '@/components/CassettoCondomini.vue';

const props = withDefaults(defineProps<{ nomi: string[]; titolo?: string; sottotitolo?: string | null }>(), {
    titolo: 'Condomini',
    sottotitolo: null,
});

const altri = computed(() => props.nomi.length - 1);
const aperto = ref(false);
</script>

<template>
    <span v-if="nomi.length > 0" class="inline-flex max-w-full min-w-0 items-center">
        <BadgeElenco v-if="nomi.length === 1" tono="bianco" class="max-w-full min-w-0" :title="nomi[0]" data-badge-condominio>
            <span class="truncate">{{ nomi[0] }}</span>
        </BadgeElenco>
        <template v-else>
            <BadgeElenco
                as="button"
                type="button"
                tono="bianco"
                class="max-w-full min-w-0 cursor-pointer transition-colors hover:border-foreground"
                data-apri-condomini
                :aria-label="`${nomi[0]} e altri ${altri}: apri l'elenco dei condomini`"
                @click="aperto = true"
            >
                <span class="max-w-[160px] truncate" data-badge-condominio>{{ nomi[0] }}</span>
                <span class="font-semibold tabular-nums">+{{ altri }}</span>
            </BadgeElenco>
            <CassettoCondomini v-model:open="aperto" :titolo="titolo" :sottotitolo="sottotitolo" :nomi="nomi" />
        </template>
    </span>
</template>
