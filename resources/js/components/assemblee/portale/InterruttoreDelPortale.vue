<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Una riga del portale dei condòmini nelle pagine dello studio (tappa 15, decisione 684): un interruttore, il suo titolo e «Adesso: …» che dice che cosa
 * succede. Accendere è un clic; spegnere o togliere apre la finestra del motivo (obbligatorio, resta nel registro), sul modello delle altre finestre dello
 * studio. Il gesto è un PATCH con `acceso` e, spegnendo, `motivo`; `ricarica` dice quali parti della pagina si ricaricano.
 */
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import type { StatoDelPortale } from '@/types/assemblee';

const props = defineProps<{
    titolo: string;
    stato: StatoDelPortale;
    /** Il titolo della finestra del motivo, per esempio «Togli l'assemblea dal portale». */
    togliere: string;
    /** Che cosa succede ai condòmini quando si toglie, sotto il titolo della finestra. */
    conseguenza: string;
    ricarica: string[];
    prova: string;
}>();

const finestra = ref(false);
const motivo = ref('');
const errore = ref<string | null>(null);
const inCorso = ref(false);

watch(finestra, (aperta) => {
    if (!aperta) return;
    motivo.value = '';
    errore.value = null;
});

function manda(corpo: Record<string, unknown>, alla: () => void = () => {}) {
    errore.value = null;
    inCorso.value = true;
    router.patch(props.stato.rotta, corpo, {
        preserveScroll: true,
        preserveState: true,
        only: props.ricarica,
        onSuccess: alla,
        onError: (e) => { errore.value = Object.values(e as Record<string, string>).join(' '); },
        onFinish: () => { inCorso.value = false; },
    });
}

function cambia(si: boolean) {
    if (!props.stato.si_puo || si === props.stato.acceso) return;
    if (si) manda({ acceso: true });
    else finestra.value = true;
}

function conferma() {
    if (motivo.value.trim() === '') {
        errore.value = 'Scrivi perché lo togli: resta nel registro.';
        return;
    }
    manda({ acceso: false, motivo: motivo.value.trim() }, () => { finestra.value = false; });
}
</script>

<template>
    <div class="flex items-start gap-3" :data-testid="prova">
        <Switch :model-value="stato.acceso" :disabled="!stato.si_puo || inCorso" :aria-label="titolo" class="mt-0.5" :data-testid="`${prova}-interruttore`"
            @update:model-value="(v: boolean) => cambia(v)" />
        <div class="min-w-0 flex-1 space-y-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
            <p class="text-sm font-medium text-slate-900 dark:text-slate-100">{{ titolo }}</p>
            <p :data-testid="`${prova}-adesso`">Adesso: {{ stato.adesso }}</p>
            <p v-if="!stato.si_puo && stato.perche">{{ stato.perche }}</p>
            <p v-if="errore && !finestra" class="text-rose-700 dark:text-rose-300" :data-testid="`${prova}-errore`">{{ errore }}</p>
        </div>

        <Dialog v-model:open="finestra">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-md" :data-testid="`${prova}-finestra`" @open-auto-focus.prevent>
                <DialogHeader>
                    <DialogTitle>{{ togliere }}</DialogTitle>
                    <DialogDescription>{{ conseguenza }}</DialogDescription>
                </DialogHeader>
                <div class="space-y-1.5 text-sm">
                    <Label :for="`${prova}-motivo`" class="text-xs">Perché lo togli</Label>
                    <Textarea :id="`${prova}-motivo`" v-model="motivo" rows="2" class="min-h-[60px] resize-none text-sm" :data-testid="`${prova}-motivo`" />
                    <p class="text-xs text-slate-500 dark:text-slate-400">Il motivo resta nel registro delle modifiche, accanto al gesto.</p>
                    <p v-if="errore" class="text-xs text-rose-700 dark:text-rose-300" :data-testid="`${prova}-errore-finestra`">{{ errore }}</p>
                </div>
                <DialogFooter class="gap-2">
                    <Button variant="outline" size="sm" @click="finestra = false">Annulla</Button>
                    <Button size="sm" :disabled="inCorso" :data-testid="`${prova}-conferma`" @click="conferma">Togli</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
