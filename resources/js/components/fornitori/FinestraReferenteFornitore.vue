<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra «Aggiungi un referente» della scheda del fornitore (decisione 947 (2)): prende il posto della pagina
 * «Associa rappresentante». Una persona della rubrica e il suo ruolo; la persona resta com'è, si aggiunge il legame.
 *
 * Le persone che si possono scegliere arrivano quando la finestra si apre (`anagrafiche` è facoltativa sul server, tranne
 * quando si arriva dall'indirizzo vecchio `/anagrafiche/create`): finché non ci sono, la tendina dice «Un momento…».
 */
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Check, X } from 'lucide-vue-next';
import vSelect from 'vue-select';
import 'vue-select/dist/vue-select.css';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { usePermission } from '@/composables/permissions';
import {
    AIUTO,
    CONTENUTO,
    CORPO,
    GRUPPO,
    menuFuoriDallaFinestra,
    PIEDE,
    PULSANTI,
    restaSeNelMenu,
    RIEPILOGO,
    TESTA,
    TITOLO_GRUPPO,
} from '@/components/assemblee/verbale/finestra';

export interface PersonaDellaFinestra {
    id: number;
    nome: string;
    indirizzo: string | null;
}

export interface RuoloDellaFinestra {
    id: string;
    label: string;
}

const props = defineProps<{
    open: boolean;
    fornitoreId: number | string;
    ragioneSociale: string;
    /** `undefined` finché il server non le manda. */
    anagrafiche?: PersonaDellaFinestra[];
    ruoli: RuoloDellaFinestra[];
}>();

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

const { generateRoute } = usePermission();

const form = useForm({
    anagrafica_id: null as number | null,
    ruolo: null as string | null,
});

watch(
    () => props.open,
    (aperta) => {
        if (!aperta) return;
        form.reset();
        form.clearErrors();
    },
    { immediate: true },
);

const caricamento = computed(() => props.anagrafiche === undefined);
const elencoRuoli = computed(() => props.ruoli.map((r) => r.label).join(', ').toLowerCase());
const puoAggiungere = computed(() => !form.processing && form.anagrafica_id !== null && form.ruolo !== null);

function chiudi(): void {
    emit('update:open', false);
}

function aggiungi(): void {
    if (!puoAggiungere.value) return;
    form.post(route(generateRoute('fornitori.anagrafiche.store'), { fornitore: props.fornitoreId }), {
        preserveScroll: true,
        onSuccess: () => chiudi(),
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent :class="[CONTENUTO, 'sm:max-w-[520px]']" data-finestra-referente @open-auto-focus.prevent @interact-outside="restaSeNelMenu">
            <DialogHeader :class="TESTA">
                <DialogTitle>Aggiungi un referente</DialogTitle>
                <DialogDescription>Una persona della rubrica che lavora per {{ ragioneSociale }}, con il suo ruolo.</DialogDescription>
            </DialogHeader>

            <form id="modulo-referente" :class="[CORPO, 'min-w-0']" novalidate @submit.prevent="aggiungi">
                <div :class="GRUPPO">
                    <p :class="TITOLO_GRUPPO">Chi</p>
                    <div class="menu-campo w-full min-w-0" data-campo="persona-referente">
                        <v-select
                            v-model="form.anagrafica_id"
                            append-to-body
                            :calculate-position="menuFuoriDallaFinestra"
                            :options="anagrafiche ?? []"
                            label="nome"
                            :reduce="(p: PersonaDellaFinestra) => p.id"
                            :clearable="false"
                            :placeholder="caricamento ? 'Un momento…' : 'Cerca nella rubrica'"
                            :disabled="caricamento"
                            class="w-full min-w-0 [&_.vs__selected]:truncate"
                        >
                            <template #option="{ nome, indirizzo }">
                                <span class="flex flex-col py-0.5">
                                    <span class="text-sm font-medium">{{ nome }}</span>
                                    <span v-if="indirizzo" class="text-xs opacity-70">{{ indirizzo }}</span>
                                </span>
                            </template>
                            <template #no-options>Nessuna persona con questo nome.</template>
                        </v-select>
                    </div>
                    <p v-if="form.errors.anagrafica_id" class="text-sm text-red-600 dark:text-red-500">{{ form.errors.anagrafica_id }}</p>
                    <p v-else :class="AIUTO">Se non c’è, creala prima in «Anagrafiche». Chi è già referente non compare.</p>
                </div>

                <div :class="GRUPPO">
                    <p :class="TITOLO_GRUPPO">Ruolo</p>
                    <div class="menu-campo w-full min-w-0 sm:max-w-[260px]" data-campo="ruolo-referente">
                        <v-select
                            v-model="form.ruolo"
                            append-to-body
                            :calculate-position="menuFuoriDallaFinestra"
                            :options="ruoli"
                            label="label"
                            :reduce="(r: RuoloDellaFinestra) => r.id"
                            :clearable="false"
                            :searchable="false"
                            placeholder="Scegli il ruolo"
                            class="w-full min-w-0"
                        />
                    </div>
                    <p v-if="form.errors.ruolo" class="text-sm text-red-600 dark:text-red-500">{{ form.errors.ruolo }}</p>
                    <p v-else :class="AIUTO">Uno fra: {{ elencoRuoli }}.</p>
                </div>
            </form>

            <div :class="PIEDE">
                <p :class="RIEPILOGO">La persona resta com’è: si aggiunge solo il legame.</p>
                <div :class="PULSANTI">
                    <button
                        type="submit"
                        form="modulo-referente"
                        data-azione="salva-referente"
                        :disabled="!puoAggiungere"
                        class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                    >
                        <Check class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ form.processing ? 'Un momento…' : 'Aggiungi' }}</span>
                    </button>
                    <button
                        type="button"
                        class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-3 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                        @click="chiudi"
                    >
                        <X class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Annulla</span>
                    </button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
