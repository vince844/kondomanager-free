<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La cornice delle pagine d'ingresso nella grafica nuova, sul modello della pagina del codice all'accesso approvata con il
 * portale (compito 8, scena 5): lo sfondo grigio delle pagine nuove, il logo sopra, una card stretta con il titolo di 18 px e
 * la riga sotto, il modulo, e in fondo alla card la striscia per l'altra strada («Non hai un account?», «Torna all'accesso»).
 * Sotto la card la riga della licenza, come prima.
 *
 * - `title` e `description` sono la testa della card; senza nessuno dei due la testa non c'è (la riga del compito 8).
 * - Lo slot `piede` è la striscia in fondo alla card: c'è solo se la pagina la riempie.
 * - Sopra la card il logo dello studio, se l'ha caricato in Impostazioni › Generali (decisione 1341); altrimenti il «Km» di KondoManager.
 */
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import NotaDiLicenza from '@/components/NotaDiLicenza.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

defineProps<{
    title?: string;
    description?: string;
}>();

/** Il logo dello studio di Impostazioni › Generali, se c'è; altrimenti il «Km». Uno che il browser non apre lascia il posto al «Km». */
const page = usePage();
const logo = computed(() => (page.props as { logo_online?: { logo?: string | null } }).logo_online?.logo ?? null);
const logoNonSiApre = ref(false);
watch(logo, () => {
    logoNonSiApre.value = false;
});
</script>

<template>
    <div data-pagina-ingresso class="flex min-h-svh flex-col items-center justify-center bg-slate-50 px-4 py-10 dark:bg-zinc-950">
        <div class="flex w-full max-w-[400px] flex-col gap-5">
            <Link :href="route('home')" :aria-label="logo ? 'Pagina iniziale' : 'KondoManager'" class="self-center">
                <!-- Il logo dello studio (decisione 1341): alto al massimo 48 pixel e largo 260, senza deformarlo; nel tema scuro su un fondo bianco. -->
                <img
                    v-if="logo && !logoNonSiApre"
                    :src="logo"
                    alt=""
                    data-logo-studio
                    class="max-h-12 max-w-[260px] object-contain dark:rounded-lg dark:bg-white dark:px-2 dark:py-1.5"
                    @error="logoNonSiApre = true"
                />
                <div v-else data-logo-km class="flex size-9 items-center justify-center rounded-lg bg-neutral-950 text-white dark:bg-white dark:text-neutral-950">
                    <AppLogoIcon class="size-5 fill-current" />
                </div>
            </Link>

            <div data-card-ingresso class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                <div v-if="title || description" data-testa-ingresso class="px-[18px] pt-5 text-center">
                    <h1 class="text-[18px] font-semibold tracking-tight text-foreground">{{ title }}</h1>
                    <p v-if="description" class="mt-0.5 text-[13px] text-muted-foreground">{{ description }}</p>
                </div>

                <div class="px-[18px] py-4">
                    <slot />
                </div>

                <div
                    v-if="$slots.piede"
                    data-piede-ingresso
                    class="flex flex-wrap items-center justify-center gap-x-1 border-t border-slate-100 px-[18px] py-2.5 text-center text-xs text-muted-foreground dark:border-slate-800"
                >
                    <slot name="piede" />
                </div>
            </div>

            <NotaDiLicenza />
        </div>
    </div>
</template>
