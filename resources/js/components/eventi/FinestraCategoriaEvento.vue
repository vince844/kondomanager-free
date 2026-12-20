<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra «Nuova categoria», «Modifica «…»» e «Colore di «…»» dell'agenda (Coda 936).
 *
 * La usano la pagina «Categorie» e il modulo di un evento («+ Nuova» accanto alla categoria), come `FinestraCategoriaDocumento`.
 *
 * - Di una categoria di serie si cambia solo il colore.
 * - Il colore proposto per una nuova è il primo che nessuna usa.
 * - Gli errori viaggiano in un `errorBag` loro, e chi usa la finestra dice che cosa il server rimanda (`ricarica`): nel modulo di un evento non devono
 *   colorarsi i suoi campi, né comparire un «salvato» per un evento che non lo è ancora.
 */
import { computed, nextTick, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Check, Lock, X } from 'lucide-vue-next';
import SceltaColoreCategoria from '@/components/eventi/SceltaColoreCategoria.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { usePermission } from '@/composables/permissions';
import { colore, coloreLibero } from '@/lib/eventi/coloriCategorie';
import type { CategoriaEvento } from '@/types/categorie-eventi';
import { CAMPO, CAMPO_ERRATO, CAMPO_LUNGO } from '@/lib/moduli/campi';

const props = withDefaults(
    defineProps<{
        open: boolean;
        /** Tutte le categorie: dicono quale colore è già usato, e da chi. */
        categorie: CategoriaEvento[];
        /** Quella da modificare; senza, se ne aggiunge una. */
        categoria?: CategoriaEvento | null;
        ricarica: string[];
    }>(),
    { categoria: null },
);

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
    (e: 'salvata', nome: string): void;
}>();

const { generateRoute } = usePermission();
const form = useForm({ name: '', description: '', colore: 'grigio' });

// La finestra si chiude con un movimento: titolo e campi restano quelli di prima finché non è sparita.
const questa = ref<CategoriaEvento | null>(null);
const diSerie = computed(() => Boolean(questa.value?.di_serie));
const altre = computed(() => props.categorie.filter((c) => c.id !== questa.value?.id));

watch(
    () => props.open,
    (aperta) => {
        if (!aperta) return;
        questa.value = props.categoria;
        form.defaults({
            name: props.categoria?.name ?? '',
            description: props.categoria?.description ?? '',
            // Chi non ne ha ancora uno si vede grigio.
            colore: props.categoria ? colore(props.categoria.colore).chiave : coloreLibero(props.categorie),
        });
        form.reset();
        form.clearErrors();
    },
    { immediate: true },
);

const titolo = computed(() => {
    if (!questa.value) return 'Nuova categoria';
    return diSerie.value ? `Colore di «${questa.value.name}»` : `Modifica «${questa.value.name}»`;
});

/** All'apertura il cursore va sul nome, o sul colore scelto se il nome non si cambia: il dialogo da solo lo porta sul proprio contenuto. */
const contenuto = ref<HTMLElement | null>(null);
function fuoco(evento: Event): void {
    evento.preventDefault();
    nextTick(() => contenuto.value?.querySelector<HTMLElement>(diSerie.value ? '[role="radio"][aria-checked="true"]' : '#categoria-evento-nome')?.focus());
}

function chiudi(): void {
    emit('update:open', false);
}

function salva(): void {
    if (form.processing) return;
    const nome = form.name.trim().replace(/\s+/g, ' ');

    const opzioni = {
        preserveScroll: true,
        preserveState: true,
        only: props.ricarica,
        errorBag: 'categoriaEvento',
        onSuccess: () => {
            emit('salvata', nome);
            chiudi();
        },
    };

    form.transform((dati) => ({ ...dati, name: nome }));
    if (questa.value) {
        form.put(route(generateRoute('eventi.categorie.update'), { categoriaEvento: questa.value.id }), opzioni);
    } else {
        form.post(route(generateRoute('eventi.categorie.store')), opzioni);
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-md" data-finestra-categoria @open-auto-focus="fuoco">
            <DialogHeader class="text-left">
                <DialogTitle>{{ titolo }}</DialogTitle>
                <DialogDescription>{{ diSerie ? 'È una categoria di serie: si cambia solo il colore.' : 'La trovi negli eventi, nei filtri e nel calendario.' }}</DialogDescription>
            </DialogHeader>

            <form ref="contenuto" class="min-w-0 space-y-4" novalidate @submit.prevent="salva">
                <template v-if="!diSerie">
                    <div class="space-y-1.5">
                        <label for="categoria-evento-nome" class="text-xs font-semibold text-foreground">
                            Nome <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                        </label>
                        <Input
                            id="categoria-evento-nome"
                            v-model="form.name"
                            data-campo="nome-categoria"
                            autocomplete="off"
                            maxlength="60"
                            placeholder="Es. Ascensore"
                            :aria-invalid="form.errors.name ? 'true' : undefined"
                            :class="[CAMPO, form.errors.name ? CAMPO_ERRATO : '']"
                        />
                        <p v-if="form.errors.name" class="text-sm text-red-600 dark:text-red-500">{{ form.errors.name }}</p>
                    </div>

                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between">
                            <label for="categoria-evento-descrizione" class="text-xs font-semibold text-foreground">Descrizione</label>
                            <span class="text-xs text-muted-foreground">Facoltativa</span>
                        </div>
                        <Textarea
                            id="categoria-evento-descrizione"
                            v-model="form.description"
                            data-campo="descrizione-categoria"
                            rows="2"
                            maxlength="255"
                            placeholder="Che cosa ci va"
                            :aria-invalid="form.errors.description ? 'true' : undefined"
                            :class="[CAMPO_LUNGO, form.errors.description ? CAMPO_ERRATO : '']"
                        />
                        <p v-if="form.errors.description" class="text-sm text-red-600 dark:text-red-500">{{ form.errors.description }}</p>
                    </div>
                </template>
                <p
                    v-else-if="questa?.description"
                    class="flex items-center gap-2 rounded-lg border border-border bg-muted/40 px-3 py-2 text-[13px] text-muted-foreground"
                >
                    <Lock class="size-3.5 shrink-0" aria-hidden="true" />
                    <span class="min-w-0 break-words">{{ questa.description }}</span>
                </p>

                <div class="space-y-2">
                    <span id="categoria-evento-colore" class="block text-xs font-semibold text-foreground">Colore</span>
                    <SceltaColoreCategoria v-model="form.colore" :altre="altre" etichetta-id="categoria-evento-colore" />
                    <p v-if="form.errors.colore" class="text-sm text-red-600 dark:text-red-500">{{ form.errors.colore }}</p>
                </div>

                <div data-nel-calendario class="space-y-1.5">
                    <span class="block text-xs font-semibold text-foreground">Nel calendario</span>
                    <div class="rounded-lg border border-border bg-card p-2" aria-hidden="true">
                        <div class="h-5 max-w-[230px] rounded-[5px] text-xs" :class="colore(form.colore).evento">
                            <div class="flex h-full items-center gap-1.5 px-1.5">
                                <span class="shrink-0 font-semibold tabular-nums">10:00</span>
                                <span class="truncate">{{ form.name.trim() || 'Nome dell’evento' }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-2">
                    <button
                        type="submit"
                        data-azione="salva-categoria"
                        :disabled="form.processing"
                        class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                    >
                        <Check class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Salva</span>
                    </button>
                    <button
                        type="button"
                        data-azione="annulla-categoria"
                        class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-3 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                        @click="chiudi"
                    >
                        <X class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Annulla</span>
                    </button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
