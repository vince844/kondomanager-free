<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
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
    <div
        :data-stato-pagina="motivo"
        class="rounded-md border bg-white dark:bg-neutral-900 p-6 text-center text-sm text-slate-500 dark:text-neutral-400"
    >
        {{ trans(chiaveDelMotivo(motivo)) }}
    </div>
</template>
