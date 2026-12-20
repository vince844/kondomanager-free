<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra «Nuova categoria» e «Modifica «…»» della pagina delle categorie dei fornitori (decisione 947), gemella di
 * `FinestraCategoriaDocumento.vue`. Il nome è obbligatorio e unico; la descrizione è facoltativa
 * (`CreateCategoriaFornitoreRequest`), come nel «+ Nuova» dei moduli del fornitore.
 *
 * Dopo il salvataggio la pagina chiede solo l'elenco e il messaggio (`only`).
 */
import { nextTick, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Check, X } from 'lucide-vue-next';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { usePermission } from '@/composables/permissions';
import { CAMPO, CAMPO_ERRATO, CAMPO_LUNGO } from '@/lib/moduli/campi';

const props = withDefaults(
    defineProps<{
        open: boolean;
        /** La categoria da modificare; senza, la finestra ne crea una nuova. */
        categoria?: { id: number; name: string; description?: string | null } | null;
    }>(),
    { categoria: null },
);

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

const { generateRoute } = usePermission();

const form = useForm({
    name: '',
    description: '',
});

watch(
    () => props.open,
    (aperta) => {
        if (!aperta) return;
        form.defaults({ name: props.categoria?.name ?? '', description: props.categoria?.description ?? '' });
        form.reset();
        form.clearErrors();
    },
    { immediate: true },
);

/** All'apertura il dialogo porta il fuoco su di sé: lo si rimette sul nome a mano (come in `FinestraCategoriaDocumento`). */
const campoNome = ref<{ $el?: HTMLElement } | HTMLInputElement | null>(null);

function fuocoSulNome(evento: Event): void {
    evento.preventDefault();
    nextTick(() => {
        const elemento = campoNome.value as { $el?: HTMLElement } | HTMLElement | null;
        const radice = (elemento && '$el' in elemento ? elemento.$el : elemento) as HTMLElement | null | undefined;
        const input = radice?.tagName === 'INPUT' ? radice : radice?.querySelector?.('input');
        (input as HTMLInputElement | null | undefined)?.focus();
    });
}

function chiudi(): void {
    emit('update:open', false);
}

function salva(): void {
    if (form.processing) return;

    const opzioni = {
        preserveScroll: true,
        preserveState: true,
        only: ['categorie', 'flash', 'errors'],
        onSuccess: () => chiudi(),
    };

    form.transform((dati) => ({ name: dati.name.trim(), description: dati.description.trim() || null }));

    if (props.categoria) {
        form.put(route(generateRoute('categorie-fornitore.update'), { categoria: props.categoria.id }), opzioni);
    } else {
        form.post(route(generateRoute('categorie-fornitore.store')), opzioni);
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-md" data-finestra-categoria-fornitore @open-auto-focus="fuocoSulNome">
            <DialogHeader class="text-left">
                <DialogTitle>{{ categoria ? `Modifica «${categoria.name}»` : 'Nuova categoria' }}</DialogTitle>
                <DialogDescription>Il mestiere dei fornitori: si sceglie nella loro scheda e filtra l’elenco.</DialogDescription>
            </DialogHeader>

            <form class="space-y-4" novalidate @submit.prevent="salva">
                <div class="space-y-1.5">
                    <label for="categoria-fornitore-nome" class="text-xs font-semibold text-foreground">
                        Nome <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                    </label>
                    <Input
                        id="categoria-fornitore-nome"
                        ref="campoNome"
                        v-model="form.name"
                        data-campo="nome-categoria"
                        autocomplete="off"
                        maxlength="255"
                        placeholder="Per esempio: vetraio"
                        :aria-invalid="form.errors.name ? 'true' : undefined"
                        :class="[CAMPO, form.errors.name ? CAMPO_ERRATO : '']"
                        @keydown.enter.prevent="salva"
                    />
                    <p v-if="form.errors.name" class="text-sm text-red-600 dark:text-red-500">{{ form.errors.name }}</p>
                </div>

                <div class="space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <label for="categoria-fornitore-descrizione" class="text-xs font-semibold text-foreground">Descrizione</label>
                        <span class="text-xs text-muted-foreground">Facoltativa</span>
                    </div>
                    <Textarea
                        id="categoria-fornitore-descrizione"
                        v-model="form.description"
                        data-campo="descrizione-categoria"
                        rows="3"
                        maxlength="255"
                        placeholder="Che tipo di fornitori raccoglie"
                        :aria-invalid="form.errors.description ? 'true' : undefined"
                        :class="[CAMPO_LUNGO, form.errors.description ? CAMPO_ERRATO : '']"
                    />
                    <p v-if="form.errors.description" class="text-sm text-red-600 dark:text-red-500">{{ form.errors.description }}</p>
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
                        class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-3 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70"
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
