<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * I due campi della convocazione nei moduli dell'anagrafica: «Come si convoca», il mezzo dell'art. 66 disp. att. (PEC, Raccomandata, A mano, Fax; vuoto,
 * il programma lo propone dai dati: la PEC se c'è, altrimenti la raccomandata all'indirizzo), e «PEC comunicata dalla persona il», il giorno in cui la persona ha
 * dato la sua PEC (una PEC non comunicata si propone con un avviso). L'email semplice non è un mezzo di convocazione, e la «i» lo dice con l'esempio.
 */
import CampoGiorno from '@/components/CampoGiorno.vue';
import InputError from '@/components/InputError.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import { Label } from '@/components/ui/label';
import type { MezzoConvocazione } from '@/types/assemblee';
import SuggerimentoDellaI from './SuggerimentoDellaI.vue';


defineProps<{ mezzo: MezzoConvocazione | null | undefined; pecComunicataIl: string | null | undefined; erroreMezzo?: string; errorePec?: string }>();
const emit = defineEmits<{ (e: 'update:mezzo', v: MezzoConvocazione | null): void; (e: 'update:pecComunicataIl', v: string | null): void }>();

const MEZZI: OpzioneFiltroSelect[] = [
    { value: 'pec', label: 'PEC' },
    { value: 'raccomandata', label: 'Raccomandata' },
    { value: 'a_mano', label: 'A mano' },
    { value: 'fax', label: 'Fax' },
];
</script>

<template>
    <div class="space-y-1.5 sm:col-span-3">
        <div class="flex min-h-[20px] items-center gap-1.5">
            <Label for="mezzo_convocazione" class="text-xs font-semibold text-foreground">Come si convoca</Label>
            <SuggerimentoDellaI testo="L'email semplice non vale come convocazione (art. 66 c. 3). Esempio: Mario Rossi ti ha dato per scritto la sua PEC il 02/03/2026: scegli PEC e scrivi quella data.">
                <p>L'email semplice non vale come convocazione (art. 66 c. 3).</p>
                <p>Esempio: Mario Rossi ti ha dato per scritto la sua PEC il 02/03/2026: scegli PEC e scrivi quella data.</p>
            </SuggerimentoDellaI>
        </div>
        <MenuFiltroSelect
            id="mezzo_convocazione"
            :model-value="mezzo ?? null"
            :options="MEZZI"
            placeholder="Lo propone il programma dai dati"
            :searchable="false"
            clearable
            :errore="Boolean(erroreMezzo)"
            @update:model-value="(v: string | null) => emit('update:mezzo', (v as MezzoConvocazione | null) ?? null)"
        />
        <InputError :message="erroreMezzo" />
    </div>
    <div class="space-y-1.5 sm:col-span-3">
        <div class="flex min-h-[20px] items-center"><Label for="pec_comunicata_il" class="text-xs font-semibold text-foreground">PEC comunicata dalla persona il</Label></div>
        <CampoGiorno
            id="pec_comunicata_il"
            class="h-9 text-sm"
            svuotabile
            :model-value="pecComunicataIl ?? ''"
            @update:model-value="(v: string) => emit('update:pecComunicataIl', v || null)"
        />
        <InputError :message="errorePec" />
    </div>
</template>
