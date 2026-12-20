<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le sei caselle del codice dell'app, per la pagina del codice all'accesso e per la finestra dei due passaggi del profilo
 * del portale: una sola copia (decisione 961 (2)). Una cifra per casella, il fuoco che va avanti da solo, il codice
 * incollato che si distribuisce, e con l'ultima cifra l'evento `completo`.
 */
import { nextTick, ref, watch } from 'vue';
import { trans } from 'laravel-vue-i18n';

/** Le sole cifre del testo, al più sei: quello che si scrive o si incolla nelle caselle. */
function soloCifre(testo: string): string {
    return testo.replace(/\D+/g, '').slice(0, 6);
}

defineOptions({
    name: 'CifreDelCodice',
});

const props = withDefaults(
    defineProps<{
        modelValue: string;
        disabled?: boolean;
    }>(),
    {
        disabled: false,
    },
);

const emit = defineEmits<{
    (e: 'update:modelValue', value: string): void;
    (e: 'completo', value: string): void;
}>();

const caselle = ref<string[]>(['', '', '', '', '', '']);
const campi = ref<(HTMLInputElement | null)[]>([]);

function assegnaCampo(el: unknown, indice: number): void {
    campi.value[indice] = el instanceof HTMLInputElement ? el : null;
}

function sincronizzaDaModello(valore: string): void {
    const pulito = soloCifre(valore);
    if (pulito === caselle.value.join('')) {
        return;
    }

    caselle.value = Array.from({ length: 6 }, (_, i) => pulito[i] ?? '');
}

watch(
    () => props.modelValue,
    (valore) => {
        sincronizzaDaModello(valore);
    },
    { immediate: true },
);

function codiceCorrente(): string {
    return caselle.value.join('');
}

function emettiStato(): void {
    const codice = codiceCorrente();
    emit('update:modelValue', codice);
    if (caselle.value.every((c) => c !== '') && codice.length === 6) {
        emit('completo', codice);
    }
}

function mettiFuoco(indice: number): void {
    const posizione = Math.max(0, Math.min(5, indice));
    nextTick(() => {
        campi.value[posizione]?.focus();
    });
}

function distribuisci(cifre: string, daIndice: number): void {
    const partenza = cifre.length >= 6 ? 0 : daIndice;
    const nuove = [...caselle.value];
    let ultima = partenza;

    for (let k = 0; k < cifre.length && partenza + k < 6; k++) {
        nuove[partenza + k] = cifre[k];
        ultima = partenza + k;
    }

    caselle.value = nuove;
    emettiStato();
    mettiFuoco(Math.min(5, ultima + 1));
}

function onInput(indice: number, evento: Event): void {
    const bersaglio = evento.target as HTMLInputElement;
    const cifre = soloCifre(bersaglio.value);

    if (cifre.length === 0) {
        caselle.value[indice] = '';
        bersaglio.value = '';
        emettiStato();
        return;
    }

    if (cifre.length === 1) {
        caselle.value[indice] = cifre;
        bersaglio.value = cifre;
        emettiStato();
        if (indice < 5) {
            mettiFuoco(indice + 1);
        }
        return;
    }

    const precedente = caselle.value[indice];
    if (cifre.length === 2 && precedente !== '') {
        const scelta = cifre[0] === precedente ? cifre[1] : cifre[0];
        caselle.value[indice] = scelta;
        bersaglio.value = scelta;
        emettiStato();
        if (indice < 5) {
            mettiFuoco(indice + 1);
        }
        return;
    }

    distribuisci(cifre, indice);
}

function onPaste(indice: number, evento: ClipboardEvent): void {
    evento.preventDefault();
    const testo = evento.clipboardData?.getData('text') ?? '';
    const cifre = soloCifre(testo);
    if (!cifre) {
        return;
    }

    distribuisci(cifre, indice);
}

function onKeydown(indice: number, evento: KeyboardEvent): void {
    if (evento.key === 'Backspace' && caselle.value[indice] === '' && indice > 0) {
        evento.preventDefault();
        caselle.value[indice - 1] = '';
        emettiStato();
        mettiFuoco(indice - 1);
        return;
    }

    if (evento.key === 'ArrowLeft' && indice > 0) {
        evento.preventDefault();
        mettiFuoco(indice - 1);
        return;
    }

    if (evento.key === 'ArrowRight' && indice < 5) {
        evento.preventDefault();
        mettiFuoco(indice + 1);
    }
}

defineExpose({
    mettiFuoco: () => mettiFuoco(0),
});
</script>

<template>
    <div data-cifre class="flex justify-center gap-2">
        <input
            v-for="(cifra, indice) in caselle"
            :key="indice"
            :ref="(el) => assegnaCampo(el, indice)"
            type="text"
            inputmode="numeric"
            pattern="[0-9]*"
            maxlength="6"
            :autocomplete="indice === 0 ? 'one-time-code' : 'off'"
            :data-cifra="indice"
            :aria-label="trans('auth.codice.cifra', { numero: indice + 1 })"
            :value="cifra"
            :disabled="disabled"
            placeholder="·"
            class="h-12 w-10 rounded-[10px] border border-border bg-card text-center text-[20px] font-bold text-foreground tabular-nums transition-colors placeholder:text-slate-400 focus:border-foreground focus:ring-3 focus:ring-foreground/10 focus:outline-none disabled:cursor-not-allowed disabled:opacity-50 sm:h-[52px] sm:w-[44px] sm:text-[22px] dark:placeholder:text-slate-500"
            @input="onInput(indice, $event)"
            @paste="onPaste(indice, $event)"
            @keydown="onKeydown(indice, $event)"
        />
    </div>
</template>
