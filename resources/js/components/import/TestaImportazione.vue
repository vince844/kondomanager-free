<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { BookOpen, ChevronLeft } from 'lucide-vue-next';
import { PULSANTE_CHIARO, PULSANTE_NERO } from '@/components/impostazioni/caselle/classi';

defineProps<{ titolo: string; indietro?: boolean; condominio?: string | null }>();
defineEmits<{ guida: [] }>();
</script>

<template>
    <h1 class="sr-only">{{ titolo }}</h1>
    <div class="sm:min-h-[38px] flex items-center gap-2" :class="indietro ? 'justify-between' : 'justify-end'">
        <Link v-if="indietro" :href="route('import.index')" :class="PULSANTE_CHIARO" data-azione="importa-dati">
            <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
            <span>Importa dati</span>
        </Link>
        <div class="flex min-w-0 items-center gap-2">
            <span v-if="condominio" class="truncate text-xs text-muted-foreground" data-testid="nome-condominio">{{ condominio }}</span>
            <button type="button" :class="PULSANTE_NERO" data-azione="guida" @click="$emit('guida')">
                <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                <span>Guida</span>
            </button>
        </div>
    </div>
</template>
