<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra «Nuova categoria» e «Modifica «…»» dell'archivio dei documenti (decisioni 927 e 933).
 *
 * La usano la pagina delle categorie e i due moduli del documento («+ Nuova» accanto alle categorie): una finestra
 * sola, così i testi, le regole e il modo di salvare non si separano.
 *
 * - Nome e descrizione sono tutti e due obbligatori (`CreateCategoriaRequest`): tutti e due con l'asterisco, e
 *   l'errore del server sotto il campo.
 * - ⚠️ **La validazione viaggia in un `errorBag` suo** (`categoriaDocumento`): nei moduli del documento ci sono un
 *   `name` e una `description` del documento, che si colorerebbero di rosso per un errore della categoria.
 * - ⚠️ **Il ricaricamento lo sceglie chi usa la finestra** (`ricarica`): la pagina delle categorie chiede l'elenco e
 *   il messaggio; un modulo chiede solo la tendina delle categorie e gli errori, perché un messaggio verde in cima
 *   direbbe «salvato» per un documento che non lo è ancora (lo stesso difetto evitato in `NuovaCategoriaFornitore`).
 * - Il nome si ripulisce una volta, e la stessa stringa va al server e all'evento `salvata`: chi ascolta cerca la
 *   categoria per nome, e con uno spazio in più non la troverebbe.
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
        /** Le prop che il server rimanda dopo il salvataggio. */
        ricarica: string[];
    }>(),
    { categoria: null },
);

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
    (e: 'salvata', nome: string): void;
}>();

const { generateRoute } = usePermission();

const form = useForm({
    name: '',
    description: '',
});

// All'apertura il modulo prende la categoria di adesso, e senza il rosso della volta prima.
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

/**
 * ⚠️ Il fuoco va messo a mano sul nome: all'apertura il dialogo lo porta sul proprio contenuto, e `autofocus` non basta
 * (misurato a video il 30/08/2026 sulla finestra dei fornitori).
 */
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
    const nome = form.name.trim();

    const opzioni = {
        preserveScroll: true,
        preserveState: true,
        only: props.ricarica,
        errorBag: 'categoriaDocumento',
        onSuccess: () => {
            emit('salvata', nome);
            chiudi();
        },
    };

    form.transform((dati) => ({ name: nome, description: dati.description.trim() }));

    if (props.categoria) {
        form.put(route(generateRoute('categorie.update'), { categoria: props.categoria.id }), opzioni);
    } else {
        form.post(route(generateRoute('categorie.store')), opzioni);
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-md" data-finestra-categoria @open-auto-focus="fuocoSulNome">
            <DialogHeader class="text-left">
                <DialogTitle>{{ categoria ? `Modifica «${categoria.name}»` : 'Nuova categoria' }}</DialogTitle>
                <DialogDescription>Le categorie sono le cartelle dell’archivio, anche nel portale.</DialogDescription>
            </DialogHeader>

            <form class="space-y-4" novalidate @submit.prevent="salva">
                <div class="space-y-1.5">
                    <label for="categoria-documento-nome" class="text-xs font-semibold text-foreground">
                        Nome <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                    </label>
                    <Input
                        id="categoria-documento-nome"
                        ref="campoNome"
                        v-model="form.name"
                        data-campo="nome-categoria"
                        autocomplete="off"
                        placeholder="Es. Regolamenti e tabelle"
                        :aria-invalid="form.errors.name ? 'true' : undefined"
                        :class="[CAMPO, form.errors.name ? CAMPO_ERRATO : '']"
                        @keydown.enter.prevent="salva"
                    />
                    <p v-if="form.errors.name" class="text-sm text-red-600 dark:text-red-500">{{ form.errors.name }}</p>
                </div>

                <div class="space-y-1.5">
                    <label for="categoria-documento-descrizione" class="text-xs font-semibold text-foreground">
                        Descrizione <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                    </label>
                    <Textarea
                        id="categoria-documento-descrizione"
                        v-model="form.description"
                        data-campo="descrizione-categoria"
                        rows="3"
                        placeholder="Che cosa ci va: la leggono anche i condòmini nel portale"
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
