<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il badge delle card nella grafica nuova (decisione 997): uno solo in tutte le pagine, alto 22 px, peso 500.
 *
 * `tono` dà i colori comuni (`lib/cardElenco.ts`); uno stato con i colori suoi (lo stato di una segnalazione, la
 * priorità) passa le classi dei colori con `class`, e `cn` le mette insieme senza doppioni. `as` lo fa diventare un
 * altro elemento, per esempio un `Link` per il condominio che si apre.
 */
import { computed, useAttrs, type Component } from 'vue';
import { CLASSE_BADGE, TONI_BADGE, type TonoBadge } from '@/lib/cardElenco';
import { cn } from '@/lib/utils';

defineOptions({ inheritAttrs: false });

const props = defineProps<{
    tono?: TonoBadge;
    as?: string | Component;
}>();

const attrs = useAttrs();

const classe = computed(() => cn(CLASSE_BADGE, props.tono ? TONI_BADGE[props.tono] : '', attrs.class as string | undefined));

const altri = computed(() => {
    // eslint-disable-next-line @typescript-eslint/no-unused-vars
    const { class: _classe, ...resto } = attrs;
    return resto;
});
</script>

<template>
    <component :is="as ?? 'span'" v-bind="altri" :class="classe">
        <slot />
    </component>
</template>
