<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La pagina della posizione di un condominio senza cifre: lo studio non ha attivato la consultazione, o non ci sono ancora rate. È lo stesso vuoto delle altre
 * pagine del portale (`VuotoNellaScheda` nella cornice bianca della scheda, decisioni 1532 e 1673); prima era una frase sola in un riquadro.
 */
import { trans } from 'laravel-vue-i18n';
import { EyeOff, Wallet } from 'lucide-vue-next';
import VuotoNellaScheda from '@/components/portale/VuotoNellaScheda.vue';
import { chiaveDelMotivo } from '@/lib/portale/posizione';
import type { MotivoSenzaCifre } from '@/types/portale';

defineOptions({
    name: 'PosizioneNonDisponibile',
});

interface Props {
    motivo: MotivoSenzaCifre;
}

defineProps<Props>();
</script>

<template>
    <div :data-stato-pagina="motivo" class="flex rounded-xl border border-border bg-card">
        <VuotoNellaScheda
            :icona="motivo === 'spenta' ? EyeOff : Wallet"
            :titolo="trans(`portale.non_disponibile.titoli.${motivo}`)"
            :testo="trans(chiaveDelMotivo(motivo))"
        />
    </div>
</template>
