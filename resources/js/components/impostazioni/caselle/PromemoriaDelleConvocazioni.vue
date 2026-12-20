<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «I promemoria per email», sotto le caselle dello studio: «Promemoria per email delle convocazioni da spedire», acceso di serie. Va a chi ha preparato
 * l'assemblea, due giorni lavorativi prima del giorno limite del compito «Spedire la convocazione entro il …» e la mattina di quel giorno, se restano avvisi
 * da spedire. L'interruttore si cambia da solo, al clic, senza salvare la casella; la riga «Adesso» arriva dal server, che dice anche quando senza un server
 * di posta il promemoria non parte.
 */
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { Switch } from '@/components/ui/switch';
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue';
import { ADESSO, RIGA, RIQUADRO, SOPRA_INTERRUTTORE, SPIEGAZIONE_RIGA, TESTA_RIQUADRO, TITOLO_RIGA } from './classi';
import type { PromemoriaDelleConvocazioni } from './tipi';

const ESEMPIO = 'Esempio: con le raccomandate da spedire entro giovedì 03/12, l\'email arriva martedì 01/12 e giovedì 03/12, la mattina.';

const props = defineProps<{ promemoria: PromemoriaDelleConvocazioni }>();

const acceso = ref(props.promemoria.acceso);
watch(() => props.promemoria.acceso, (v) => { acceso.value = v; });

function cambia(v: boolean) {
    acceso.value = v;
    router.post(route('admin.settings.mail.promemoria'), { acceso: v }, {
        preserveScroll: true,
        only: ['promemoria'],
        // Non è andato: l'interruttore torna com'era.
        onError: () => { acceso.value = props.promemoria.acceso; },
    });
}
</script>

<template>
    <section :class="RIQUADRO" data-testid="promemoria-convocazioni">
        <div :class="TESTA_RIQUADRO">
            <h2 class="text-sm font-semibold text-foreground">I promemoria per email</h2>
            <p class="text-xs text-muted-foreground">Il programma ti ricorda per email ciò che hai da fare entro un giorno; il compito resta in «Da fare».</p>
        </div>
        <div class="border-t border-border" :class="RIGA">
            <div :class="SOPRA_INTERRUTTORE">
                <div class="min-w-0 flex-1">
                    <div class="mb-1 flex items-center gap-1.5">
                        <label for="interruttore-promemoria" :class="TITOLO_RIGA">Promemoria per email delle convocazioni da spedire</label>
                        <SuggerimentoDellaI :testo="ESEMPIO" testid="info-promemoria" />
                    </div>
                    <p :class="SPIEGAZIONE_RIGA">Si salva da solo, appena lo muovi: non serve «Salva».</p>
                </div>
                <Switch id="interruttore-promemoria" :model-value="acceso" size="sm" class="mt-0.5 shrink-0" data-testid="interruttore-promemoria"
                    @update:model-value="(v: boolean) => cambia(v)" />
            </div>
            <p :class="ADESSO" data-testid="adesso-promemoria">{{ promemoria.adesso }}</p>
        </div>
    </section>
</template>
