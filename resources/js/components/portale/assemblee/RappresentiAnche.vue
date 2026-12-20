<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Rappresenti anche» (tappa 15): le deleghe che la persona ha ricevuto per l'assemblea, con il nome di chi gliel'ha data e la scala, mai altro dei terzi.
 * Per ognuna i punti, da quando vale e, se è firmata a mano, il file da portare in sala.
 */
import { trans, transChoice } from 'laravel-vue-i18n';
import { Download } from 'lucide-vue-next';
import RiquadroLaterale from '@/components/portale/dettaglio/RiquadroLaterale.vue';
import { puntiDellaDelega } from '@/lib/portale/assemblee';
import { CLASSE_AZIONE_DEL_PIEDE } from '@/lib/portale/elenco';
import { giornoInItaliano } from '@/lib/portale/posizione';
import type { DelegaRicevuta } from '@/types/portale';

defineOptions({ name: 'RappresentiAnche' });

defineProps<{
    deleghe: DelegaRicevuta[];
    punti: number;
}>();
</script>

<template>
    <RiquadroLaterale :titolo="trans('portale.delega.rappresenti.titolo')" riquadro="rappresenti-anche">
        <template #accanto>
            <span data-campo="quante" class="text-xs text-muted-foreground tabular-nums">{{ transChoice('portale.delega.rappresenti.deleghe', deleghe.length, { count: deleghe.length }) }}</span>
        </template>

        <p class="text-xs text-muted-foreground">{{ trans('portale.delega.rappresenti.testo') }}</p>

        <ul class="-mx-4 divide-y divide-border/60 border-t border-border/60">
            <li v-for="delega in deleghe" :key="delega.id" :data-delega="delega.id" class="flex items-start justify-between gap-3 px-4 py-2.5">
                <div class="min-w-0">
                    <p class="text-sm font-medium text-foreground">
                        <span data-campo="delegante">{{ delega.delegante }}</span>
                        <span v-if="delega.scala" class="ml-1.5 text-xs font-normal text-muted-foreground">{{ delega.scala }}</span>
                    </p>
                    <p class="mt-px text-[13px] text-muted-foreground">
                        {{ puntiDellaDelega(delega.punti, punti) }} · {{ trans(`portale.delega.firme.${delega.firma}`) }} ·
                        {{ trans('portale.delega.rappresenti.dal', { giorno: giornoInItaliano(delega.dal) }) }}
                    </p>
                </div>
                <a v-if="delega.delega_url" :href="delega.delega_url" data-azione="scarica-ricevuta" :class="CLASSE_AZIONE_DEL_PIEDE">
                    <Download class="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <span>{{ trans('portale.delega.rappresenti.scarica') }}</span>
                </a>
            </li>
        </ul>

        <p v-if="deleghe.some((d) => d.firma === 'mano')" data-campo="nota" class="text-xs text-muted-foreground">{{ trans('portale.delega.rappresenti.nota') }}</p>
    </RiquadroLaterale>
</template>
