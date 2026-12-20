<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La testa delle due pagine «Aggiornamenti» che si aprono dalle impostazioni (`system/upgrade/Index.vue` e `Disabled.vue`), come le altre pagine
 * delle impostazioni nella grafica nuova: «‹ Impostazioni» a sinistra e «Guida» nera a destra; sotto, le card con il solo dato.
 *
 * - `installata`: la versione di questa installazione.
 * - `nuova`: la versione nuova; `null` quando il programma sa che non ce n'è («Nessuna», in grigio), assente quando non lo sa (la card non c'è).
 * - `come`: come si aggiorna questa installazione («Dal pannello», «Dal terminale»…), con la sua icona.
 */
import { computed, type Component } from 'vue';
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { BookOpen, ChevronLeft, CircleArrowUp, Tag } from 'lucide-vue-next';
import { PULSANTE_CHIARO, PULSANTE_NERO, RIQUADRO } from '@/components/impostazioni/caselle/classi';

const props = defineProps<{
    installata: string;
    nuova?: string | null;
    come: string;
    iconaDelCome: Component;
}>();

defineEmits<{ guida: [] }>();

const CARD = [RIQUADRO, 'min-w-0 px-4 py-3.5'];
const ETICHETTA_CARD = 'flex items-center gap-1.5 text-xs font-medium text-muted-foreground';

const conLaNuova = computed(() => props.nuova !== undefined);
</script>

<template>
    <h1 class="sr-only">Aggiornamenti</h1>

    <div class="flex flex-wrap items-center justify-between gap-2">
        <Link href="/impostazioni" data-azione="impostazioni" :class="PULSANTE_CHIARO">
            <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
            <span>{{ trans('impostazioni.label.settings') }}</span>
        </Link>
        <button type="button" data-azione="guida" :class="PULSANTE_NERO" @click="$emit('guida')">
            <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
            <span>Guida</span>
        </button>
    </div>

    <div class="grid grid-cols-1 gap-3" :class="conLaNuova ? 'md:grid-cols-3' : 'md:grid-cols-2'" data-testid="card-aggiornamenti">
        <div :class="CARD" data-card="installata">
            <p :class="ETICHETTA_CARD"><Tag class="size-3.5 shrink-0" aria-hidden="true" /> Versione installata</p>
            <p class="mt-1 text-lg font-semibold tabular-nums text-foreground" data-valore>{{ installata }}</p>
        </div>

        <div v-if="conLaNuova" :class="CARD" data-card="nuova">
            <p :class="ETICHETTA_CARD"><CircleArrowUp class="size-3.5 shrink-0" aria-hidden="true" /> Versione nuova</p>
            <p class="mt-1 text-lg font-semibold tabular-nums" :class="nuova ? 'text-foreground' : 'text-muted-foreground'" data-valore>{{ nuova ?? 'Nessuna' }}</p>
        </div>

        <div :class="CARD" data-card="come">
            <p :class="ETICHETTA_CARD"><component :is="iconaDelCome" class="size-3.5 shrink-0" aria-hidden="true" /> Come si aggiorna</p>
            <p class="mt-1 text-lg font-semibold text-foreground" data-valore>{{ come }}</p>
        </div>
    </div>
</template>
