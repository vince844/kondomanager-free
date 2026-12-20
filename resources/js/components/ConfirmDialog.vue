<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup>
/**
 * La finestra di conferma di tutto il programma, nella forma delle altre finestre (Coda 1070): il titolo nero, i pulsanti piccoli in fondo a destra,
 * prima l'azione e poi «Annulla». Il colore lo porta il pulsante: rosso se toglie qualcosa, arancio se chiede attenzione. All'apertura il fuoco resta
 * su «Annulla»: Invio non conferma niente per sbaglio.
 */
import { computed } from 'vue'
import { AlertDialogAction, AlertDialogCancel } from 'reka-ui'
import { Check, LoaderCircle, Trash2, X } from 'lucide-vue-next'
import {
  AlertDialog,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog'
import { FILA_PULSANTI, ICONA, PULSANTE_AMBRA, PULSANTE_CHIARO, PULSANTE_ROSSO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti'
import { cn } from '@/lib/utils'

const props = defineProps({
  modelValue: {
    type: Boolean,
    required: true
  },
  title: {
    type: String,
    required: true
  },
  // [MODIFICA 1] Tolto 'required: true'. Default stringa vuota.
  // Serve per supportare l'uso dello slot senza passare questa prop.
  description: {
    type: String,
    default: ''
  },
  confirmText: {
    type: String,
    default: 'Continua'
  },
  cancelText: {
    type: String,
    default: 'Annulla'
  },
  loading: {
    type: Boolean,
    default: false
  },
  loadingText: {
    type: String,
    default: 'Attendi...'
  },
  // [NUOVA PROP] Blocca il tasto conferma senza mostrare spinner (es. selezione vuota)
  disabled: {
    type: Boolean,
    default: false
  },
  // [NUOVA PROP] Gestione stili: 'default' (Nero), 'destructive' (Rosso), 'warning' (Ambra)
  variant: {
    type: String,
    default: 'default',
    validator: (value) => ['default', 'destructive', 'warning'].includes(value)
  },
  // [NUOVA PROP] Larghezza modale: 'sm' (max-w-sm), 'md' (max-w-lg, default), 'lg' (max-w-2xl), 'xl' (max-w-3xl)
  size: {
    type: String,
    default: 'md',
    validator: (value) => ['sm', 'md', 'lg', 'xl'].includes(value)
  }
})

const sizeClass = {
  sm: 'max-w-sm',
  md: 'max-w-lg',
  lg: 'max-w-2xl',
  xl: 'max-w-3xl',
}

const pulsante = computed(() => ({ destructive: PULSANTE_ROSSO, warning: PULSANTE_AMBRA }[props.variant] ?? PULSANTE_SCURO))

/** Il cestino per chi elimina, la spunta per chi conferma; le altre azioni rosse (uno storno, un annullamento) non hanno icona. */
const icona = computed(() => {
  if (props.variant !== 'destructive') return Check
  return /^(Sì, )?(elimin|togli|rimuov)/i.test(props.confirmText) ? Trash2 : null
})

const emit = defineEmits(['update:modelValue', 'confirm', 'cancel'])

const confirm = () => {
  emit('confirm')
}

const cancel = () => {
  emit('cancel')
  emit('update:modelValue', false)
}

const onOpenChange = (open) => {
  emit('update:modelValue', open)
}
</script>

<template>
  <AlertDialog :open="modelValue" @update:open="onOpenChange">
    <AlertDialogContent :class="cn('w-[calc(100%-2rem)] rounded-lg', sizeClass[size])">
      <AlertDialogHeader class="text-left">
        <AlertDialogTitle>{{ title }}</AlertDialogTitle>

        <AlertDialogDescription>
          <slot>
            {{ description }}
          </slot>
        </AlertDialogDescription>
      </AlertDialogHeader>

      <div :class="FILA_PULSANTI" data-pulsanti-conferma>
        <AlertDialogAction :class="pulsante" :disabled="loading || disabled" data-azione="conferma" @click="confirm">
          <LoaderCircle v-if="loading" :class="[ICONA, 'animate-spin']" aria-hidden="true" />
          <component :is="icona" v-else-if="icona" :class="ICONA" aria-hidden="true" />
          <span>{{ loading ? loadingText : confirmText }}</span>
        </AlertDialogAction>
        <AlertDialogCancel :class="PULSANTE_CHIARO" data-azione="annulla-conferma" @click="cancel">
          <X :class="ICONA" aria-hidden="true" />
          <span>{{ cancelText }}</span>
        </AlertDialogCancel>
      </div>
    </AlertDialogContent>
  </AlertDialog>
</template>
