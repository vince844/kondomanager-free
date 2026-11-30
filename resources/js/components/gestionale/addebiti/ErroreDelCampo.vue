<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/** L'errore sotto un campo delle finestre degli addebiti: una riga con l'icona, solo quando c'è. */
import { AlertCircle } from 'lucide-vue-next';

defineProps<{ testo?: string | null }>();
</script>

<template>
    <p v-if="testo" role="alert" class="flex items-start gap-1.5 text-xs text-rose-700 dark:text-rose-400">
        <AlertCircle class="mt-px h-3.5 w-3.5 shrink-0" />{{ testo }}
    </p>
</template>
