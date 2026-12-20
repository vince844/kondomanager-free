<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * L'icona del menu (decisione 1341): quella dello studio, se l'ha caricata in Impostazioni › Generali, altrimenti il «Km» di KondoManager.
 *
 * - `classe` è il riquadro del «Km» di quel menu (misura, angoli, colori); l'icona dello studio prende la stessa misura e gli stessi angoli, su un
 *   fondo bianco con un filo, così si legge anche nel tema scuro.
 * - Un'icona che il browser non riesce ad aprire (il file non c'è più) lascia il posto al «Km».
 */
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { cn } from '@/lib/utils';
import { usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

defineOptions({ inheritAttrs: false });

const props = withDefaults(defineProps<{ classe: string; classeKm?: string }>(), { classeKm: 'size-5 fill-current' });

const page = usePage();
const url = computed(() => (page.props as { logo_online?: { icona?: string | null } }).logo_online?.icona ?? null);
const nonSiApre = ref(false);
watch(url, () => {
    nonSiApre.value = false;
});
const classeImmagine = computed(() => cn(props.classe, 'bg-white object-contain p-0.5 ring-1 ring-black/10 dark:bg-white dark:ring-white/15'));
</script>

<template>
    <img v-if="url && !nonSiApre" v-bind="$attrs" :src="url" alt="" data-icona-studio :class="classeImmagine" @error="nonSiApre = true" />
    <div v-else v-bind="$attrs" data-icona-km :class="classe">
        <AppLogoIcon :class="classeKm" />
    </div>
</template>
