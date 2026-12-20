<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il numero del campo, al centro. Con `unita` («giorni», «mm») l'unità sta dentro il campo, a destra del numero, in grigio; chi legge lo schermo sente il
 * numero con l'unità («30 giorni»). Gli attributi (`data-testid`, `aria-label`, `placeholder`) vanno al campo.
 *
 * **Il punto.** reka-ui controlla ogni inserimento su `beforeinput` e rifiuta il punto, che in italiano non separa i decimali. Qui il punto si volta in
 * virgola prima che arrivi a quel controllo, in ogni campo: sull'incolla (`paste`, che viene prima di `beforeinput`) e sui tasti (`beforeinput`).
 * L'inserimento del browser si annulla e il testo con la virgola si scrive nel campo, se reka-ui lo accetta; se no il campo resta com'è. Un testo
 * incollato con il punto delle migliaia («1.250») non cambia il valore: `conLaVirgola()` in `puntoDecimale.ts`.
 */
import type { HTMLAttributes } from 'vue';
import { computed } from 'vue';
import { injectNumberFieldRootContext, NumberFieldInput } from 'reka-ui';
import { cn } from '@/lib/utils';
import { conLaVirgola } from './puntoDecimale';

defineOptions({ inheritAttrs: false });

const props = defineProps<{ class?: HTMLAttributes['class']; unita?: string }>();

const contesto = injectNumberFieldRootContext();
const testoPerLaVoce = computed(() => (props.unita && contesto.textValue.value ? `${contesto.textValue.value} ${props.unita}` : undefined));

/** Scrive `testo` al posto della selezione con il punto voltato in virgola, e lo dice a reka-ui con `input`. Se il testo non va, il campo resta com'è. */
function scriviConLaVirgola(campo: HTMLInputElement, testo: string, unTasto: boolean, inputType: string): void {
    const inizio = campo.selectionStart ?? campo.value.length;
    const fine = campo.selectionEnd ?? campo.value.length;
    const nuovo = conLaVirgola(campo.value.slice(0, inizio) + testo + campo.value.slice(fine), unTasto);
    if (nuovo === null || !contesto.validate(nuovo)) return;

    const cursore = Math.max(0, nuovo.length - (campo.value.length - fine));
    campo.value = nuovo;
    campo.setSelectionRange(cursore, cursore);
    campo.dispatchEvent(new InputEvent('input', { bubbles: true, inputType, data: testo.replace('.', ',') }));
}

function allIncolla(evento: ClipboardEvent): void {
    const testo = evento.clipboardData?.getData('text/plain') ?? '';
    if (!testo.includes('.')) return;
    evento.preventDefault();
    scriviConLaVirgola(evento.target as HTMLInputElement, testo.replace(/[\r\n]+/g, '').trim(), false, 'insertFromPaste');
}

function primaDellInserimento(evento: InputEvent): void {
    const testo = evento.data;
    if (evento.isComposing || !evento.inputType.startsWith('insert') || !testo?.includes('.')) return;
    evento.preventDefault();
    scriviConLaVirgola(evento.target as HTMLInputElement, testo, testo === '.', evento.inputType);
}
</script>

<template>
    <NumberFieldInput
        v-bind="$attrs"
        data-slot="input"
        aria-roledescription="campo numerico"
        :aria-valuetext="testoPerLaVoce"
        @paste="allIncolla"
        @beforeinput="primaDellInserimento"
        :class="
            cn(
                'h-full w-full min-w-0 flex-1 bg-transparent px-1 text-center text-sm text-foreground tabular-nums outline-none placeholder:text-muted-foreground disabled:cursor-not-allowed disabled:opacity-50',
                props.class,
            )
        "
    />
    <span v-if="unita" data-slot="unita" aria-hidden="true" class="flex shrink-0 items-center pr-2 text-xs text-muted-foreground">{{ unita }}</span>
</template>
