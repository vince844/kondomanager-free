<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { ref, watch, onMounted } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import { ChevronDown, CirclePlus, CircleX, Loader2, Settings2, ArrowRight, X } from 'lucide-vue-next';
import { cn } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { usePermission } from '@/composables/permissions';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
    CommandSeparator,
} from '@/components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import type { Building } from '@/types/buildings';

interface CondominioBreve {
    id: number;
    nome: string;
}

const props = withDefaults(
    defineProps<{
        /** Quando passato (anche `null`), il selettore lavora in modalità controllata come filtro. */
        modelValue?: number | null;
        /** Elenco iniziale fornito dal server, evita il lampeggio al primo caricamento. */
        items?: CondominioBreve[];
        /** Etichetta quando nessun condominio è selezionato. */
        placeholder?: string;
        /**
         * Da `xl` in su la scelta del condominio riempie lo spazio che resta nella riga, che oggi è meno dei 260 px di sempre (circa 243 px con
         * «Gestione», «Da fare» e «Azioni» accanto): la riga in alto della dashboard dello studio, larga quanto la card sotto (decisione 1470),
         * dove la pagina allarga il menu con le sue classi. Sotto `xl` non cambia niente.
         */
        riempieDaXl?: boolean;
    }>(),
    {
        modelValue: undefined,
        items: undefined,
        placeholder: 'Scegli un condominio',
        riempieDaXl: false,
    },
);

const emit = defineEmits<{
    (e: 'select', id: number | null): void;
}>();

const condomini = ref<CondominioBreve[]>(props.items ? [...props.items] : []);
const selectedCondominio = ref<CondominioBreve | null>(null);
const open = ref(false);
const showError = ref(false);
const loading = ref(false);

const { generateRoute } = usePermission();

const isControlled = () => props.modelValue !== undefined;

const syncFromModelValue = () => {
    if (!isControlled()) {
        return;
    }
    if (props.modelValue === null) {
        selectedCondominio.value = null;
        return;
    }
    const found = condomini.value.find((c) => c.id === props.modelValue) ?? null;
    selectedCondominio.value = found;
};

watch(
    () => props.items,
    (next) => {
        if (next) {
            condomini.value = [...next];
            syncFromModelValue();
        }
    },
    { immediate: true },
);

watch(
    () => props.modelValue,
    () => {
        syncFromModelValue();
    },
    { immediate: true },
);

const fetchCondomini = async () => {
    if (props.items && props.items.length > 0) {
        syncFromModelValue();
        return;
    }
    loading.value = true;
    try {
        const response = await axios.get('/fetch-condomini');
        condomini.value = response.data;

        if (isControlled()) {
            syncFromModelValue();
        } else {
            const storedId = localStorage.getItem('selectedCondominioId');
            if (storedId) {
                const found = response.data.find((c: Building) => c.id === Number(storedId));
                if (found) {
                    selectedCondominio.value = found;
                }
            }
        }
    } catch (error) {
        console.error('Errore nel recupero dei condomini:', error);
    } finally {
        loading.value = false;
    }
};

onMounted(() => {
    fetchCondomini();
});

const selectCondominio = (condominio: CondominioBreve) => {
    selectedCondominio.value = condominio;
    if (!isControlled()) {
        localStorage.setItem('selectedCondominioId', String(condominio.id));
    }
    open.value = false;
    showError.value = false;
    emit('select', condominio.id);
};

const resetCondominio = () => {
    selectedCondominio.value = null;
    if (!isControlled()) {
        localStorage.removeItem('selectedCondominioId');
    }
    showError.value = false;
    open.value = false;
    emit('select', null);
};

const goToGestionale = (e: Event) => {
    e.preventDefault();
    e.stopPropagation();

    if (!selectedCondominio.value) {
        showError.value = true;
        open.value = true;
        return;
    }

    const url = route(generateRoute('gestionale.index'), { condominio: selectedCondominio.value.id });
    router.visit(url);
};

const goToCreateCondominio = () => {
    router.visit(route('condomini.create'));
};
</script>

<template>
    <div class="group flex w-full items-center rounded-lg shadow-2xs sm:w-auto">
        <div class="relative flex flex-1 items-center sm:flex-initial" :class="riempieDaXl ? 'xl:min-w-0 xl:flex-1' : ''">
            <Popover v-model:open="open">
                <PopoverTrigger as-child>
                    <Button
                        variant="outline"
                        role="combobox"
                        :aria-expanded="open"
                        aria-label="Seleziona condominio"
                        :class="
                            cn(
                                'relative h-[30px] flex-1 justify-between rounded-r-none border-r-0 bg-card px-3 text-[13px] font-medium transition-colors focus:z-10 sm:w-[260px]',
                                riempieDaXl ? 'xl:w-auto xl:min-w-0' : '',
                                showError
                                    ? 'z-20 border-rose-500 ring-1 ring-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/30'
                                    : selectedCondominio
                                      ? 'border-foreground/40 ring-1 ring-foreground/10 hover:bg-muted/60'
                                      : 'hover:bg-muted/60',
                            )
                        "
                    >
                        <span
                            class="flex min-w-0 items-center gap-2"
                            :class="selectedCondominio ? 'pr-6' : ''"
                        >
                            <span
                                v-if="selectedCondominio"
                                data-indicatore-filtro
                                class="size-1.5 shrink-0 rounded-full bg-foreground"
                                aria-hidden="true"
                            />
                            <span class="truncate" :class="showError ? 'text-rose-600 dark:text-rose-400' : ''">
                                {{ selectedCondominio?.nome || placeholder }}
                            </span>
                        </span>
                        <ChevronDown
                            class="ml-2 size-4 shrink-0 opacity-50"
                            :class="showError ? 'text-rose-500' : ''"
                        />
                    </Button>
                </PopoverTrigger>

                <PopoverContent class="w-[280px] p-0" align="start">
                    <div v-if="loading && condomini.length === 0" class="flex items-center justify-center py-6">
                        <Loader2 class="size-5 animate-spin text-muted-foreground" />
                        <span class="ml-2 text-sm text-muted-foreground">Caricamento...</span>
                    </div>
                    <Command v-else>
                        <CommandInput placeholder="Cerca condominio…" />
                        <CommandEmpty>Nessun condominio trovato.</CommandEmpty>

                        <CommandList>
                            <CommandGroup>
                                <CommandItem
                                    v-for="condominio in condomini"
                                    :key="condominio.id"
                                    :value="condominio.nome"
                                    @select="() => selectCondominio(condominio)"
                                >
                                    <!-- Senza la spunta (decisione 1459): i nomi partono dal bordo; il condominio scelto è quello scritto nel pulsante. -->
                                    <span data-nome-condominio class="truncate">{{ condominio.nome }}</span>
                                </CommandItem>
                            </CommandGroup>
                        </CommandList>

                        <CommandSeparator />

                        <CommandList>
                            <CommandGroup>
                                <CommandItem
                                    value="create-condominio"
                                    @select="
                                        () => {
                                            open = false;
                                            goToCreateCondominio();
                                        }
                                    "
                                >
                                    <CirclePlus class="mr-2 size-4" />
                                    Nuovo condominio
                                </CommandItem>

                                <CommandItem
                                    v-if="selectedCondominio"
                                    value="reset-condominio"
                                    @select="() => resetCondominio()"
                                >
                                    <CircleX class="mr-2 size-4 text-rose-600 dark:text-rose-400" />
                                    Tutti i condomini
                                </CommandItem>
                            </CommandGroup>
                        </CommandList>
                    </Command>
                </PopoverContent>
            </Popover>

            <button
                v-if="selectedCondominio"
                type="button"
                data-azione="azzera-condominio"
                aria-label="Mostra tutti i condomini"
                title="Mostra tutti i condomini"
                class="absolute top-1/2 right-8 z-10 inline-flex size-5 -translate-y-1/2 cursor-pointer items-center justify-center rounded-sm text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                @click.stop="resetCondominio"
            >
                <X class="size-3.5" />
            </button>
        </div>

        <Button
            data-azione="apri-gestionale"
            :class="
                cn(
                    'h-[30px] rounded-l-none px-3.5 text-[13px] font-medium transition-colors',
                    selectedCondominio
                        ? 'border border-primary bg-primary text-primary-foreground hover:bg-primary/90 hover:text-primary-foreground'
                        : 'border border-border bg-card text-foreground hover:bg-muted/60 hover:text-foreground',
                )
            "
            :variant="selectedCondominio ? 'default' : 'outline'"
            :title="
                selectedCondominio
                    ? `Apri il gestionale di ${selectedCondominio.nome}`
                    : 'Seleziona un condominio per aprire il gestionale'
            "
            @click="goToGestionale"
        >
            <span>Gestione</span>
            <ArrowRight v-if="selectedCondominio" class="ml-1.5 size-3.5 shrink-0" />
            <Settings2 v-else class="ml-1.5 size-3.5 shrink-0 opacity-65" />
        </Button>
    </div>
</template>
