<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Riapri i lavori» (Coda 1037, decisione 1348): la fine si toglie e i lavori tornano in corso. Prima del clic la finestra dice il conguaglio che non si
 * propone più e in quale rendiconto era; con l'anno della fine approvato il server lo rifiuta, e il pulsante resta spento.
 */
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { router } from '@inertiajs/vue3';
import { AlertCircle, AlertTriangle, LoaderCircle, Undo2 } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { usePermission } from '@/composables/permissions';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { giornoItaliano } from '@/lib/giorno';
import { fraseDellaRiapertura, type AnteprimaDeiLavori } from '@/lib/gestionale/gestioni/lavori';

const props = defineProps<{ open: boolean; condominioId: number; esercizioId: number; gestioneId: number; nome?: string }>();
const emit = defineEmits<{ 'update:open': [boolean] }>();

const { generateRoute } = usePermission();
const { euro } = useCurrencyFormatter();

const anteprima = ref<AnteprimaDeiLavori | null>(null);
const leggo = ref(false);
const riapro = ref(false);

const parametri = computed(() => ({ condominio: props.condominioId, esercizio: props.esercizioId, gestione: props.gestioneId }));

watch(() => props.open, async (aperta) => {
    if (!aperta) return;
    anteprima.value = null;
    leggo.value = true;
    try {
        anteprima.value = (await axios.get(route(generateRoute('gestionale.esercizi.gestioni.lavori'), parametri.value), { params: { riapri: 1 } })).data as AnteprimaDeiLavori;
    } catch {
        anteprima.value = { nome: props.nome ?? '', rifiuto: 'Non si legge adesso: riprova fra poco.' };
    } finally {
        leggo.value = false;
    }
}, { immediate: true });

const nome = computed(() => anteprima.value?.nome || props.nome || '');
const pronta = computed(() => !leggo.value && !!anteprima.value && !anteprima.value.rifiuto);

function riapri() {
    if (!pronta.value || riapro.value) return;
    riapro.value = true;
    router.post(route(generateRoute('gestionale.esercizi.gestioni.riapri-i-lavori'), parametri.value), {}, {
        preserveScroll: true,
        onSuccess: (page: any) => {
            const m = page.props?.flash?.message;
            if (m?.type === 'error') anteprima.value = { ...(anteprima.value ?? { nome: nome.value }), rifiuto: m.message };
            else emit('update:open', false);
        },
        onFinish: () => { riapro.value = false; },
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-[520px]" data-test="riapri-lavori-finestra">
            <DialogHeader>
                <DialogTitle>Riapri i lavori · {{ nome }}</DialogTitle>
                <DialogDescription class="sr-only">I lavori tornano in corso e la fine si toglie.</DialogDescription>
            </DialogHeader>

            <div class="grid gap-3">
                <div v-if="anteprima?.rifiuto" class="flex items-start gap-2 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300"
                    role="alert" data-test="riapri-lavori-rifiuto">
                    <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" /><span>{{ anteprima.rifiuto }}</span>
                </div>
                <p v-else-if="anteprima" class="text-sm text-slate-700 dark:text-slate-300" data-test="riapri-lavori-testo">{{ fraseDellaRiapertura(anteprima, euro) }}</p>
                <div v-for="(a, i) in (anteprima?.rifiuto ? [] : anteprima?.avvisi ?? [])" :key="i"
                    class="flex items-start gap-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200" data-test="riapri-lavori-avviso">
                    <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0" /><span>{{ a }}</span>
                </div>
            </div>

            <DialogFooter class="items-center gap-2 sm:justify-between">
                <span class="mr-auto inline-flex items-center gap-1.5 text-sm text-slate-500 dark:text-slate-400">
                    <LoaderCircle v-if="leggo" class="h-3.5 w-3.5 animate-spin" />
                    <span v-if="anteprima?.fine">Finiti il {{ giornoItaliano(anteprima.fine) }}</span>
                </span>
                <div class="flex gap-2">
                    <Button type="button" variant="outline" class="h-[30px]" :disabled="riapro" @click="emit('update:open', false)">Annulla</Button>
                    <Button type="button" class="h-[30px] gap-1.5 bg-neutral-950 text-white hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                        :disabled="!pronta || riapro" data-test="riapri-lavori-conferma" @click="riapri">
                        <LoaderCircle v-if="riapro" class="h-4 w-4 animate-spin" /><Undo2 v-else class="h-4 w-4" />
                        Riapri i lavori
                    </Button>
                </div>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
