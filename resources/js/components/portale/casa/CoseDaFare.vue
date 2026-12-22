<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import { ChevronDown, ChevronUp } from 'lucide-vue-next';
import BonificoDaFare from '@/components/portale/casa/BonificoDaFare.vue';
import RigaDaFare from '@/components/portale/casa/RigaDaFare.vue';
import { disposizioneDelDaFare } from '@/lib/portale/casa';
import type { CosaDaFare } from '@/types/portale';

/**
 * «Da fare per te» in una scheda sola, il biglietto (decisione 1658, al posto delle tre schede della 724, che con una o due cose lasciavano un vuoto).
 * Il primo bonifico sta nella parte scura; le altre cose sono righe accanto, sotto sul telefono. Senza un bonifico restano le righe. Si vedono le prime
 * tre cose, le altre si aprono sotto (decisione 1534). Una riga sola accanto al nero sta al centro.
 */
const props = defineProps<{ cose: CosaDaFare[] }>();

const emit = defineEmits<{
    (e: 'promemoria', id: number): void;
}>();

const mostraTutte = ref(false);
const disposizione = computed(() => disposizioneDelDaFare(props.cose));
</script>

<template>
    <div data-biglietto class="@container min-w-0">
        <div class="overflow-hidden rounded-[14px] border border-border bg-card">
            <div
                :class="[
                    'grid grid-cols-1',
                    disposizione.bonifico && disposizione.righe.length > 0
                        ? '@min-[600px]:grid-cols-[minmax(0,5fr)_minmax(0,6fr)] @min-[900px]:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]'
                        : '',
                ]"
            >
                <BonificoDaFare
                    v-if="disposizione.bonifico"
                    :cosa="disposizione.bonifico"
                    :da-solo="disposizione.righe.length === 0"
                    @promemoria="emit('promemoria', $event)"
                />
                <div v-if="disposizione.righe.length > 0" data-parte="righe" class="flex min-w-0 flex-col">
                    <RigaDaFare
                        v-for="cosa in disposizione.righe"
                        :key="cosa.id"
                        :cosa="cosa"
                        :accanto-al-bonifico="disposizione.bonifico !== null"
                        @promemoria="emit('promemoria', $event)"
                    />
                </div>
            </div>
            <!-- Le altre si aprono sotto, larghe quanto la scheda: accanto, avrebbero allungato la parte scura con un vuoto sotto i pulsanti. -->
            <div v-if="mostraTutte && disposizione.altre.length > 0" data-parte="altre" class="flex min-w-0 flex-col border-t border-border/60">
                <RigaDaFare
                    v-for="cosa in disposizione.altre"
                    :key="cosa.id"
                    :cosa="cosa"
                    :accanto-al-bonifico="disposizione.bonifico !== null"
                    @promemoria="emit('promemoria', $event)"
                />
            </div>
            <button
                v-if="disposizione.altre.length > 0"
                type="button"
                data-azione="mostra-tutte"
                :aria-expanded="mostraTutte ? 'true' : 'false'"
                class="flex h-[38px] w-full cursor-pointer items-center justify-center gap-1.5 border-t border-border/60 text-[13px] font-medium text-muted-foreground transition-colors hover:bg-muted/40 hover:text-foreground focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring"
                @click="mostraTutte = !mostraTutte"
            >
                {{ mostraTutte ? trans('portale.casa.da_fare.mostra_meno') : transChoice('portale.casa.da_fare.altre', disposizione.altre.length) }}
                <component :is="mostraTutte ? ChevronUp : ChevronDown" class="size-3.5" aria-hidden="true" />
            </button>
        </div>
    </div>
</template>
