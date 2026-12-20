<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * L'avviso in cima alla dashboard del pannello: il pianificatore fermo, o i lavori in attesa che non partono, con il rimedio secondo
 * l'installazione. I dati li decide il server (`AvvisoDelPianificatore`); le frasi `testiDellAvviso`. Chi non gestisce le impostazioni
 * legge la frase senza pulsanti.
 */
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Info, TriangleAlert } from 'lucide-vue-next';
import PianificatoreFermoGuide from '@/components/guides/PianificatoreFermoGuide.vue';
import { testiDellAvviso, tonoDellAvviso, type AvvisoPianificatore } from '@/lib/pianificatore/avvisoDelPianificatore';

const props = defineProps<{ avviso: AvvisoPianificatore }>();

const testi = computed(() => testiDellAvviso(props.avviso));
// Con il pianificatore interno non c'è niente da fare: grigio, senza allarme (decisione 1207).
const neutro = computed(() => tonoDellAvviso(props.avviso) === 'neutro');
const guidaAperta = ref(false);
</script>

<template>
    <div
        class="flex items-start gap-3 rounded-[10px] border px-3 py-2.5 text-[13px]"
        :class="
            neutro
                ? 'border-border bg-muted/40 text-foreground'
                : 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200'
        "
        :data-tono="neutro ? 'neutro' : 'ambra'"
        role="status"
        data-testid="avviso-pianificatore"
    >
        <component :is="neutro ? Info : TriangleAlert" class="mt-0.5 h-4 w-4 shrink-0" />
        <div class="min-w-0">
            <p class="font-semibold" data-testid="avviso-pianificatore-titolo">{{ testi.titolo }}</p>
            <p>{{ testi.testo }}</p>
            <div v-if="avviso.puo_cambiare" class="mt-2.5 flex flex-wrap gap-2">
                <Button v-if="testi.pulsante && avviso.rimedio === 'seconda_riga'" size="sm" class="h-7 text-xs" data-testid="avviso-pianificatore-rimedio" @click="guidaAperta = true">
                    {{ testi.pulsante }}
                </Button>
                <Button v-else-if="testi.pulsante && avviso.link" as-child size="sm" class="h-7 text-xs" data-testid="avviso-pianificatore-rimedio">
                    <Link :href="avviso.link">{{ testi.pulsante }}</Link>
                </Button>
                <Button variant="outline" size="sm" class="h-7 bg-white text-xs text-slate-700 dark:bg-slate-900 dark:text-slate-200" data-testid="avviso-pianificatore-guida" @click="guidaAperta = true">
                    Che cosa vuol dire
                </Button>
            </div>
        </div>
    </div>

    <PianificatoreFermoGuide v-model:open="guidaAperta" :comando="avviso.comando" :rimedio="avviso.rimedio" />
</template>
