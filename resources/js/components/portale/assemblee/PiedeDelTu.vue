<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Tu: …» a destra nel piede di una scheda di assemblea (tappa 15): com'è la persona. Prima della riunione lo stato della delega («Tu: non hai ancora
 * dato la delega»), dopo com'era dal verbale («Tu: per delega a Lucia Bianchi», il nome in grassetto). Senza `tu` non c'è niente.
 */
import { computed } from 'vue';
import { pezziDelTu } from '@/lib/portale/assemblee';
import type { TuNellAssemblea } from '@/types/portale';

defineOptions({ name: 'PiedeDelTu' });

const props = defineProps<{ tu: TuNellAssemblea }>();

const pezzi = computed(() => pezziDelTu(props.tu));
</script>

<template>
    <span data-campo="tu" :data-tu="tu.come">
        <template v-for="(pezzo, i) in pezzi" :key="i">
            <strong v-if="pezzo.grassetto" class="font-semibold text-foreground">{{ pezzo.testo }}</strong>
            <template v-else>{{ pezzo.testo }}</template>
        </template>
    </span>
</template>
