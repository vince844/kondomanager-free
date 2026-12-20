<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra dei permessi di un utente o di un ruolo (decisione 950), che prende il posto del vecchio `PermissionsDialog.vue`
 * nella grafica nuova: la apre il numero dei permessi nella striscia della card («21 permessi»), e li mostra divisi per
 * area, con la descrizione di ognuno.
 *
 * È comandata da fuori (`v-model:open`): la card ha un solo pulsante, il numero, e la finestra non porta un suo
 * pulsante come faceva la vecchia.
 */
import { computed } from 'vue';
import { Check } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { permessiPerArea, type PermessoConNome } from '@/lib/utenti/permessiPerArea';

const props = withDefaults(
    defineProps<{
        open: boolean;
        titolo: string;
        sottotitolo?: string | null;
        permessi: PermessoConNome[];
        /** Le etichette sotto il titolo: i ruoli dell'utente, o il numero degli utenti del ruolo. */
        etichette?: string[];
    }>(),
    { sottotitolo: null, etichette: () => [] },
);

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

const aree = computed(() => permessiPerArea(props.permessi));
const conto = computed(() => (props.permessi.length === 1 ? '1 permesso' : `${props.permessi.length} permessi`));
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-2xl" data-finestra-permessi>
            <DialogHeader class="text-left">
                <DialogTitle>{{ titolo }}</DialogTitle>
                <DialogDescription v-if="sottotitolo">{{ sottotitolo }}</DialogDescription>
                <div class="flex flex-wrap items-center gap-1.5 pt-1">
                    <BadgeElenco
                        tono="neutro" class="tabular-nums"
                        data-conto-permessi
                    >
                        {{ conto }}
                    </BadgeElenco>
                    <BadgeElenco
                        v-for="etichetta in etichette"
                        :key="etichetta"
                        class="border-border bg-card text-foreground/90"
                    >
                        {{ etichetta }}
                    </BadgeElenco>
                </div>
            </DialogHeader>

            <p v-if="permessi.length === 0" class="py-6 text-center text-[13px] text-muted-foreground">Nessun permesso.</p>

            <div v-else class="space-y-3">
                <section v-for="area in aree" :key="area.chiave" :data-area-permessi="area.chiave">
                    <h3 class="mb-1 text-xs font-semibold text-muted-foreground">{{ area.titolo }}</h3>
                    <ul class="divide-y divide-border/60 rounded-lg border border-border">
                        <li v-for="permesso in area.permessi" :key="permesso.name" class="flex items-start gap-2 px-3 py-2">
                            <Check class="mt-0.5 size-3.5 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                            <div class="min-w-0">
                                <div class="text-[13px] font-semibold text-foreground">{{ permesso.name }}</div>
                                <p v-if="permesso.description" class="text-xs text-muted-foreground">{{ permesso.description }}</p>
                            </div>
                        </li>
                    </ul>
                </section>
            </div>
        </DialogContent>
    </Dialog>
</template>
