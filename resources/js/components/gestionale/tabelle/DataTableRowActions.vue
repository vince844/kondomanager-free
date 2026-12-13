<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { ref } from 'vue'
import { router, Link } from "@inertiajs/vue3"
import { Button } from '@/components/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { AlertDialog, AlertDialogAction, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Trash2, FilePenLine, MoreHorizontal, Percent, Copy } from 'lucide-vue-next'
import DuplicaTabellaDialog from '@/components/gestionale/tabelle/DuplicaTabellaDialog.vue'
import { usePermission } from "@/composables/permissions"
import { Permission } from "@/enums/Permission"
import type { Tabella } from '@/types/gestionale/tabelle'
import type { Building } from '@/types/buildings'

const { tabella, condominio } = defineProps<{ tabella: Tabella, condominio: Building }>()

const tabellaID = ref<number | null>(null)
const isAlertOpen = ref(false)
const isCannotDeleteAlertOpen = ref(false)
const isDropdownOpen = ref(false)
const isDeleting = ref(false)
const isDuplicaOpen = ref(false)

// «Duplica» (Coda 1015): il menu si chiude e si apre la finestra; con lo stesso ritardo di «Elimina», perché il menu non tolga il fuoco alla finestra.
function handleDuplica() {
  isDropdownOpen.value = false
  setTimeout(() => { isDuplicaOpen.value = true }, 200)
}

const { generateRoute, hasPermission } = usePermission()
// Palazzine, scale, tabelle e millesimi si cambiano con «Modifica condomini» (PalazzinaController, ScalaController, TabellaController, TabellaQuotaController): senza, i pulsanti non ci sono.
const puoModificare = hasPermission([Permission.EDIT_CONDOMINI])

function handleDelete(targetTabella: Tabella) {
  tabellaID.value = targetTabella.id
  isDropdownOpen.value = false
  setTimeout(() => {
    if ((targetTabella.conti_count ?? 0) > 0) {
      isCannotDeleteAlertOpen.value = true
    } else {
      isAlertOpen.value = true
    }
  }, 200)
}

function closeWarningModal() {
  isCannotDeleteAlertOpen.value = false
  tabellaID.value = null
}

function closeModal() {
  tabellaID.value = null
  isAlertOpen.value = false
  isDropdownOpen.value = false
}

function deleteTabella() {
  if (tabellaID.value === null || isDeleting.value) return

  const id = tabellaID.value
  isDeleting.value = true

  router.delete(route(generateRoute('gestionale.tabelle.destroy'), { condominio: condominio.id, tabella: id }), {
    preserveScroll: true,
    preserveState: true,
    only: ['flash', 'tabelle'],
    onSuccess: () => {
      closeModal()
    },
    onError: () => {
      console.error('Errore durante la cancellazione.')
    },
    onFinish: () => {
      isDeleting.value = false
    }
  })
}
</script>

<template>
  <DropdownMenu>
    <DropdownMenuTrigger as-child>
      <Button variant="ghost" class="w-8 h-8 p-0" aria-label="Apri menu azioni">
        <MoreHorizontal class="w-4 h-4" />
      </Button>
    </DropdownMenuTrigger>
    <DropdownMenuContent align="end">
      <DropdownMenuLabel>Azioni</DropdownMenuLabel>

        <DropdownMenuItem>
          <Link
            :href="route(generateRoute('gestionale.tabelle.quote.index'), { condominio: condominio.id, tabella: tabella.id })"
            preserve-state
            class="flex items-center gap-2"
          >
            <Percent class="w-4 h-4 text-xs" />
            Millesimi
          </Link>
        </DropdownMenuItem>


      <DropdownMenuItem v-if="puoModificare">
        <Link
          :href="route(generateRoute('gestionale.tabelle.edit'), { condominio: condominio.id, tabella: tabella.id })"
          preserve-state
          class="flex items-center gap-2"
        >
          <FilePenLine class="w-4 h-4 text-xs" />
          Modifica
        </Link>
      </DropdownMenuItem>

      <DropdownMenuItem v-if="puoModificare" data-test="duplica-voce" @click="handleDuplica">
        <Copy class="w-4 h-4 text-xs" />
        Duplica
      </DropdownMenuItem>

      <DropdownMenuItem
        v-if="puoModificare"
        @click="handleDelete(tabella)"
      >
        <Trash2 class="w-4 h-4 text-xs" />
        Elimina
      </DropdownMenuItem>
    </DropdownMenuContent>
  </DropdownMenu>

  <DuplicaTabellaDialog v-if="puoModificare" v-model:open="isDuplicaOpen" :tabella="tabella" :condominio-id="condominio.id" />

  <ConfirmDialog
    v-model:modelValue="isAlertOpen"
    title="Sei sicuro di voler eliminare questa tabella?"
    description="Questa azione non è reversibile. Eliminerà la tabella e tutti i dati ad essa associati."
    :loading="isDeleting"
    @confirm="deleteTabella"
  />

  <AlertDialog :open="isCannotDeleteAlertOpen" @update:open="isCannotDeleteAlertOpen = $event">
    <AlertDialogContent>
      <AlertDialogHeader>
        <AlertDialogTitle class="text-amber-600">Impossibile eliminare la tabella</AlertDialogTitle>
        <AlertDialogDescription class="text-sm text-slate-600">
          Questa tabella è attualmente associata a una o più voci di spesa nei preventivi o consuntivi. Non puoi eliminarla per preservare l'integrità dei dati contabili storici.
        </AlertDialogDescription>
      </AlertDialogHeader>
      
      <AlertDialogFooter>
        <AlertDialogAction class="bg-amber-600 hover:bg-amber-700 focus:ring-amber-600" @click="closeWarningModal">Ho capito</AlertDialogAction>
      </AlertDialogFooter>
    </AlertDialogContent>
  </AlertDialog>

</template>
