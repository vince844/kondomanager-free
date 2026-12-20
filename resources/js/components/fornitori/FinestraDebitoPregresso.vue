<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra «Aggiungi un debito pregresso» della scheda del fornitore (decisione 947), nella forma dello standard delle
 * finestre (decisione 608): il condominio, che cosa e l'importo, e sotto il condominio l'esercizio in cui il debito entra.
 *
 * - I condomini arrivano quando la finestra si apre (`condomini` è facoltativa sul server): finché non ci sono, la
 *   tendina dice «Un momento…».
 * - ⚠️ L'importo parte **mascherato** («1.500,00») e lo converte il server, una volta sola, con `MoneyHelper::toCents()`.
 * - L'esercizio scritto sotto il condominio è quello che il server cerca nel salvare (il più recente fra gli aperti):
 *   senza un esercizio aperto la finestra lo dice prima, e il server comunque non salva.
 */
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Check, X } from 'lucide-vue-next';
import vSelect from 'vue-select';
import 'vue-select/dist/vue-select.css';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import MoneyInput from '@/components/MoneyInput.vue';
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
import { CAMPO, CAMPO_ERRATO } from '@/lib/moduli/campi';

export interface CondominioDellaFinestra {
    id: number;
    nome: string;
    esercizio_aperto: string | null;
}

const props = defineProps<{
    open: boolean;
    fornitoreId: number | string;
    ragioneSociale: string;
    /** `undefined` finché il server non li manda. */
    condomini?: CondominioDellaFinestra[];
}>();

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

const form = useForm({
    condominio_id: null as number | null,
    descrizione: '',
    importo: '',
});

const opzioniImporto = {
    prefix: '',
    suffix: '',
    thousands: '.',
    decimal: ',',
    precision: 2,
    disableNegative: true,
    allowBlank: true,
    masked: true,
};

watch(
    () => props.open,
    (aperta) => {
        if (!aperta) return;
        form.reset();
        form.clearErrors();
    },
);

const scelto = computed(() => props.condomini?.find((c) => c.id === form.condominio_id) ?? null);
const caricamento = computed(() => props.condomini === undefined);

/** Quanto vale l'importo scritto, in centesimi: solo per sapere se è più di zero. Al server va la stringa com'è. */
const centesimi = computed(() => {
    const pulito = String(form.importo ?? '').replace(/\./g, '').replace(',', '.');
    const n = Number(pulito);
    return Number.isFinite(n) ? Math.round(n * 100) : 0;
});

const puoAggiungere = computed(
    () => !form.processing && form.condominio_id !== null && form.descrizione.trim() !== '' && centesimi.value > 0 && scelto.value?.esercizio_aperto !== null,
);

function chiudi(): void {
    emit('update:open', false);
}

function aggiungi(): void {
    if (!puoAggiungere.value) return;
    form.transform((dati) => ({ ...dati, descrizione: dati.descrizione.trim() })).post(
        route('admin.fornitori.situazione-debitoria.store', { fornitore: props.fornitoreId }),
        {
            preserveScroll: true,
            onSuccess: () => chiudi(),
        },
    );
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent :class="[CONTENUTO, 'sm:max-w-[520px]']" data-finestra-debito @open-auto-focus.prevent @interact-outside="restaSeNelMenu">
            <DialogHeader :class="TESTA">
                <DialogTitle>Aggiungi un debito pregresso</DialogTitle>
                <DialogDescription>Un debito verso {{ ragioneSociale }} di prima dell’esercizio aperto.</DialogDescription>
            </DialogHeader>

            <form id="modulo-debito-pregresso" :class="[CORPO, 'min-w-0']" novalidate @submit.prevent="aggiungi">
                <div :class="GRUPPO">
                    <p :class="TITOLO_GRUPPO">Condominio</p>
                    <div class="menu-campo w-full min-w-0" data-campo="condominio-debito">
                        <v-select
                            v-model="form.condominio_id"
                            append-to-body
                            :calculate-position="menuFuoriDallaFinestra"
                            :options="condomini ?? []"
                            label="nome"
                            :reduce="(c: CondominioDellaFinestra) => c.id"
                            :clearable="false"
                            :placeholder="caricamento ? 'Un momento…' : 'Scegli il condominio'"
                            :disabled="caricamento"
                            class="w-full min-w-0 [&_.vs__selected]:truncate"
                        >
                            <template #no-options>Nessun condominio con questo nome.</template>
                        </v-select>
                    </div>
                    <p v-if="form.errors.condominio_id" class="text-sm text-red-600 dark:text-red-500">{{ form.errors.condominio_id }}</p>
                    <p v-if="scelto && scelto.esercizio_aperto" :class="AIUTO" data-esercizio-aperto>
                        Va nell’esercizio aperto: oggi «{{ scelto.esercizio_aperto }}», gestione ordinaria.
                    </p>
                    <p v-else-if="scelto" class="text-xs text-red-600 dark:text-red-500" data-senza-esercizio>
                        {{ scelto.nome }} non ha un esercizio aperto: il debito non si può scrivere finché non ce n’è uno.
                    </p>
                </div>

                <div :class="GRUPPO">
                    <label for="debito-descrizione" :class="TITOLO_GRUPPO">Che cosa</label>
                    <Input
                        id="debito-descrizione"
                        v-model="form.descrizione"
                        data-campo="descrizione-debito"
                        autocomplete="off"
                        maxlength="255"
                        placeholder="Per esempio: saldo delle fatture del riscaldamento 2025"
                        :aria-invalid="form.errors.descrizione ? 'true' : undefined"
                        :class="[CAMPO, form.errors.descrizione ? CAMPO_ERRATO : '']"
                    />
                    <p v-if="form.errors.descrizione" class="text-sm text-red-600 dark:text-red-500">{{ form.errors.descrizione }}</p>
                </div>

                <div :class="GRUPPO">
                    <label for="debito-importo" :class="TITOLO_GRUPPO">Importo</label>
                    <div class="relative max-w-[220px]">
                        <span class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-muted-foreground" aria-hidden="true">€</span>
                        <MoneyInput
                            id="debito-importo"
                            v-model="form.importo"
                            data-campo="importo-debito"
                            :money-options="opzioniImporto"
                            placeholder="0,00"
                            :class="[CAMPO, 'pl-7 text-right tabular-nums', form.errors.importo ? CAMPO_ERRATO : '']"
                        />
                    </div>
                    <p v-if="form.errors.importo" class="text-sm text-red-600 dark:text-red-500">{{ form.errors.importo }}</p>
                    <p v-else :class="AIUTO">Quanto resta da pagare, IVA compresa.</p>
                </div>
            </form>

            <div :class="PIEDE">
                <p :class="RIEPILOGO">Entra nello stato patrimoniale di apertura come debito verso il fornitore.</p>
                <div :class="PULSANTI">
                    <button
                        type="submit"
                        form="modulo-debito-pregresso"
                        data-azione="salva-debito"
                        :disabled="!puoAggiungere"
                        class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                    >
                        <Check class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ form.processing ? 'Un momento…' : 'Aggiungi debito' }}</span>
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
