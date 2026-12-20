<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup>
/**
 * Il passaggio all'installatore: un secondo e mezzo, poi il modulo parte da solo. A sé, nella forma della pagina di conferma
 * (`Confirm.vue`): il logo sopra e la card stretta; senza la nota di licenza, come prima.
 */
import { onMounted, ref } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

const props = defineProps({
    actionUrl: String, // http://tuosito.com/index.php
    token: String,     // Token di sicurezza
    version: String
});

const launchForm = ref(null);

onMounted(() => {
    // Submit automatico dopo breve delay per UX
    setTimeout(() => {
        if (launchForm.value) {
            launchForm.value.submit();
        }
    }, 1500);
});
</script>

<template>
    <div class="flex min-h-svh flex-col items-center justify-center bg-slate-50 px-4 py-10 dark:bg-zinc-950">
        <div class="flex w-full max-w-lg flex-col gap-5">
            <span class="flex size-9 items-center justify-center self-center rounded-lg bg-neutral-950 text-white dark:bg-white dark:text-neutral-950" aria-hidden="true">
                <AppLogoIcon class="size-5 fill-current" />
            </span>

            <div class="rounded-xl border border-border bg-card px-5 py-8 text-center shadow-2xs sm:px-7">
                <div class="mx-auto size-11 animate-spin rounded-full border-[3px] border-border border-t-foreground" aria-hidden="true"></div>

                <h1 class="mt-4 mb-1 text-xl font-semibold tracking-tight text-foreground">Avvio dell'aggiornamento {{ version }}</h1>
                <p class="text-sm leading-relaxed text-muted-foreground">
                    Passo il controllo all'installatore.
                    L'aggiornamento richiede qualche minuto: non chiudere la pagina.
                </p>

                <form ref="launchForm" :action="actionUrl" method="POST" class="hidden">
                    <input type="hidden" name="token" :value="token">
                    <input type="hidden" name="mode" value="update">
                </form>
            </div>
        </div>
    </div>
</template>
