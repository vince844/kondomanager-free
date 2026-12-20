<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Eliminare una categoria dell'agenda (Coda 936). Se ha degli eventi, anche passati, chiede in quale altra metterli: nessuno resta senza.
 *
 * Il numero è quello del server: se intanto un evento è stato aggiunto, il rifiuto rimanda le categorie e la finestra chiede dove metterlo.
 */
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Trash2, X } from 'lucide-vue-next';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { usePermission } from '@/composables/permissions';
import { coloreDellaCategoria } from '@/lib/eventi/coloriCategorie';
import type { CategoriaEventoConNumeri } from '@/types/categorie-eventi';

const props = defineProps<{
    /** Quella da eliminare: l'id, finché la finestra è aperta. */
    categoriaId: number | null;
    categorie: CategoriaEventoConNumeri[];
    ricarica: string[];
}>();

const emit = defineEmits<{ (e: 'chiudi'): void }>();

const { generateRoute } = usePermission();
const form = useForm({ sposta_in: null as string | null });

// La finestra si chiude con un movimento: ciò che dice resta quello di prima finché non è sparita.
const questa = ref<CategoriaEventoConNumeri | null>(null);
watch(
    () => props.categorie.find((c) => c.id === props.categoriaId) ?? null,
    (trovata) => {
        if (trovata) questa.value = trovata;
    },
    { immediate: true },
);
watch(
    () => props.categoriaId,
    (id) => {
        if (id === null) return;
        // Dopo un invio riuscito i valori di partenza sono quelli inviati: senza, la scelta dell'ultima volta sarebbe già lì.
        form.defaults({ sposta_in: null });
        form.reset();
        form.clearErrors();
    },
);

const quanti = computed(() => questa.value?.eventi_count ?? 0);
const frase = computed(() => {
    if (quanti.value === 0) return 'Nessun evento la usa. Non si può annullare.';
    if (quanti.value === 1) return 'Ha 1 evento: scegli in quale categoria metterlo.';
    return `Ha ${quanti.value} eventi, anche passati: scegli in quale categoria metterli.`;
});
const opzioni = computed<OpzioneFiltroSelect[]>(() =>
    props.categorie.filter((c) => c.id !== questa.value?.id).map((c) => ({ value: String(c.id), label: c.name, dot: coloreDellaCategoria(c).punto })),
);

function elimina(): void {
    if (!questa.value || form.processing) return;
    form.delete(route(generateRoute('eventi.categorie.destroy'), { categoriaEvento: questa.value.id }), {
        preserveScroll: true,
        preserveState: true,
        only: props.ricarica,
        errorBag: 'eliminaCategoriaEvento',
        onSuccess: () => emit('chiudi'),
    });
}
</script>

<template>
    <Dialog :open="categoriaId !== null" @update:open="$event || emit('chiudi')">
        <DialogContent class="sm:max-w-md" data-finestra-elimina-categoria>
            <DialogHeader class="text-left">
                <DialogTitle>Eliminare «{{ questa?.name }}»?</DialogTitle>
                <DialogDescription>{{ frase }}</DialogDescription>
            </DialogHeader>

            <div v-if="quanti > 0" class="min-w-0 space-y-1.5">
                <label for="categoria-evento-sposta" class="text-xs font-semibold text-foreground">Sposta gli eventi in</label>
                <MenuFiltroSelect
                    id="categoria-evento-sposta"
                    v-model="form.sposta_in"
                    :options="opzioni"
                    :clearable="false"
                    altezza-media
                    placeholder="Scegli una categoria"
                    placeholder-ricerca="Cerca categoria…"
                    testo-vuoto="Nessuna categoria trovata"
                    :errore="Boolean(form.errors.sposta_in)"
                    aria-label="La categoria in cui spostare gli eventi"
                    @update:model-value="form.clearErrors('sposta_in')"
                />
                <p v-if="form.errors.sposta_in" class="text-sm text-red-600 dark:text-red-500">{{ form.errors.sposta_in }}</p>
            </div>

            <div class="flex justify-end gap-2">
                <button
                    type="button"
                    data-azione="conferma-elimina"
                    :disabled="form.processing || (quanti > 0 && !form.sposta_in)"
                    class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg bg-red-600 px-3 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-45"
                    @click="elimina"
                >
                    <Trash2 class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ quanti > 0 ? 'Sposta ed elimina' : 'Elimina' }}</span>
                </button>
                <button
                    type="button"
                    data-azione="annulla-elimina"
                    class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-3 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                    @click="emit('chiudi')"
                >
                    <X class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>Annulla</span>
                </button>
            </div>
        </DialogContent>
    </Dialog>
</template>
