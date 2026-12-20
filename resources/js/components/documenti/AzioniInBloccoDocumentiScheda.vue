<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le azioni della barra della selezione nelle linguette «Documenti» della persona e del fornitore (decisione 1006), come
 * quelle dell'archivio (`AzioniInBloccoDocumenti.vue`):
 *
 * - «Scarica ZIP» dei file scelti, per chi vede la scheda;
 * - solo nella persona (`conPubblicazione`), con «Modifica anagrafiche»: «Pubblica» se almeno uno non è pubblicato,
 *   «Nascondi» se almeno uno lo è (la persona lo vede o no nella sua area riservata);
 * - «Elimina», con «Modifica anagrafiche».
 *
 * Le richieste e la conferma le fa la pagina.
 */
import { computed } from 'vue';
import { Download, Eye, EyeOff, Trash2 } from 'lucide-vue-next';
import { CLASSE_AZIONE_BLOCCO, CLASSE_AZIONE_BLOCCO_ELIMINA } from '@/composables/useSceltaElenco';
import type { Documento } from '@/types/documenti';

const props = withDefaults(
    defineProps<{
        scelte: Documento[];
        urlZip: string;
        inCorso: boolean;
        puoModificare: boolean;
        conPubblicazione?: boolean;
    }>(),
    { conPubblicazione: false },
);

const emit = defineEmits<{
    (e: 'pubblica'): void;
    (e: 'nascondi'): void;
    (e: 'elimina'): void;
}>();

const qualcunoDaPubblicare = computed(() => props.scelte.some((d) => !d.is_published));
const qualcunoPubblicato = computed(() => props.scelte.some((d) => d.is_published));
</script>

<template>
    <a :href="urlZip" data-azione-blocco="zip" :class="CLASSE_AZIONE_BLOCCO">
        <Download class="size-3.5 shrink-0" aria-hidden="true" />
        <span>Scarica ZIP</span>
    </a>

    <template v-if="puoModificare && conPubblicazione">
        <button
            v-if="qualcunoDaPubblicare"
            type="button"
            data-azione-blocco="pubblica"
            :disabled="inCorso"
            :class="CLASSE_AZIONE_BLOCCO"
            @click="emit('pubblica')"
        >
            <Eye class="size-3.5 shrink-0" aria-hidden="true" />
            <span>Pubblica</span>
        </button>
        <button
            v-if="qualcunoPubblicato"
            type="button"
            data-azione-blocco="nascondi"
            :disabled="inCorso"
            :class="CLASSE_AZIONE_BLOCCO"
            @click="emit('nascondi')"
        >
            <EyeOff class="size-3.5 shrink-0" aria-hidden="true" />
            <span>Nascondi</span>
        </button>
    </template>

    <button
        v-if="puoModificare"
        type="button"
        data-azione-blocco="elimina"
        :disabled="inCorso"
        :class="CLASSE_AZIONE_BLOCCO_ELIMINA"
        @click="emit('elimina')"
    >
        <Trash2 class="size-3.5 shrink-0" aria-hidden="true" />
        <span>Elimina</span>
    </button>
</template>
