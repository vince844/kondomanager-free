<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<!-- Le date «Dal» e «Al» in fondo al menu «Filtri» (lo slot `dopo` di `MenuFiltriAGruppi`): allegati, commenti (decisione 940) e utenti. -->
<script setup lang="ts">
import CampoGiorno from '@/components/CampoGiorno.vue';

/** I giorni sono `aaaa-mm-gg`, o vuoti. */
const props = defineProps<{ titolo: string; dal: string; al: string }>();
const emit = defineEmits<{ (e: 'date', date: { dal: string; al: string }): void }>();

function cambia(quale: 'dal' | 'al', giorno: string): void {
    const prossime = { dal: props.dal, al: props.al, [quale]: giorno || '' };
    if (prossime.dal !== props.dal || prossime.al !== props.al) emit('date', prossime);
}
</script>

<template>
    <div data-filtro-date class="px-2 pt-1.5 pb-2">
        <p class="pb-1.5 text-xs font-semibold text-muted-foreground">{{ titolo }}</p>
        <!-- Uno sotto l'altro: affiancati, nel menu largo 18rem la data si leggeva tagliata. -->
        <div class="space-y-2">
            <div class="flex items-center gap-2 text-xs text-muted-foreground">
                <span class="w-5 shrink-0">Dal</span>
                <CampoGiorno
                    :model-value="dal"
                    :max="al || undefined"
                    svuotabile
                    aria-label="Dal giorno"
                    data-testid="filtro-dal"
                    class="min-w-0 flex-1"
                    @update:model-value="cambia('dal', $event)"
                />
            </div>
            <div class="flex items-center gap-2 text-xs text-muted-foreground">
                <span class="w-5 shrink-0">Al</span>
                <CampoGiorno
                    :model-value="al"
                    :min="dal || undefined"
                    svuotabile
                    aria-label="Al giorno"
                    data-testid="filtro-al"
                    class="min-w-0 flex-1"
                    @update:model-value="cambia('al', $event)"
                />
            </div>
        </div>
    </div>
</template>
