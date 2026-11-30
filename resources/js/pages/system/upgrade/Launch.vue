<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup>
import { onMounted, ref } from 'vue';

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
    <div class="flex min-h-screen items-center justify-center bg-muted/40 p-4">
        <div class="w-full max-w-[560px] overflow-hidden rounded-[14px] border bg-card text-card-foreground shadow-xl">
            <div class="px-[22px] py-[34px] text-center">
                <div class="mx-auto size-14 animate-spin rounded-full border-[3px] border-border border-t-foreground" aria-hidden="true"></div>

                <h1 class="mt-4 mb-1 text-lg font-semibold">Avvio dell'aggiornamento {{ version }}</h1>
                <p class="text-[13px] text-muted-foreground">
                    Passo il controllo all'installatore.
                    L'aggiornamento richiede qualche minuto: non chiudere la pagina.
                </p>
            </div>

            <form ref="launchForm" :action="actionUrl" method="POST" class="hidden">
                <input type="hidden" name="token" :value="token">
                <input type="hidden" name="mode" value="update">
            </form>
        </div>
    </div>
</template>
