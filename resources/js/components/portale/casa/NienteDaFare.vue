<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { Check } from 'lucide-vue-next';
import { classiDelTonoDelDaFare } from '@/lib/portale/casa';

/**
 * Lo stato di «Da fare per te» quando non c'è niente da fare (decisione 1658): una riga bassa con la spunta verde, al posto del riquadro
 * tratteggiato al centro. Occupa lo stesso posto del biglietto senza spingere in basso il resto della Casa.
 */
defineProps<{
    /** La chiave della frase: cambia con l'interruttore della posizione spento, dove la Casa non parla delle rate (D4). */
    testo: string;
}>();
</script>

<template>
    <div data-campo="niente-da-fare" class="flex items-center gap-3.5 rounded-[14px] border border-border bg-card px-5 py-4">
        <span
            aria-hidden="true"
            :class="['flex size-9 shrink-0 items-center justify-center rounded-full border', classiDelTonoDelDaFare('positivo')]"
        >
            <Check class="size-[18px]" :stroke-width="2.5" />
        </span>
        <div class="min-w-0">
            <p data-campo="titolo" class="text-[15px] font-semibold text-foreground">{{ trans('portale.casa.da_fare.niente_adesso') }}</p>
            <p data-campo="testo" class="mt-0.5 text-[13px] text-muted-foreground">{{ trans(testo) }}</p>
        </div>
    </div>
</template>
