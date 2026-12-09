<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { ref, computed } from 'vue';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Button } from '@/components/ui/button'
import { MoreHorizontal, Eye, RotateCcw, Download, BookOpen, Edit } from 'lucide-vue-next'
import { router } from '@inertiajs/vue3'
import { usePermission } from '@/composables/permissions'
import StornoPagamentoDialog from '@/components/gestionale/movimenti/pagamenti/StornoPagamentoDialog.vue'

const props = defineProps<{
    pagamento: any,
    condominioId: number
}>()

const { generateRoute } = usePermission()

const isModificabile = computed(() =>
  !props.pagamento.pagamento_padre_id &&
  props.pagamento.stato !== 'stornato'
);

// ── Storno: la finestra comune con la natura (decisione 1099; 1.13.0-beta.2) ──
const isStornoModalOpen = ref(false);

const openStornoModal = () => {
    isStornoModalOpen.value = true;
};

// ── Download distinta ───────────────────────────────────────────────────────
const downloadDistinta = () => {
    window.open(
        route(generateRoute('gestionale.pagamenti-fornitori.distinta'), {
            condominio: props.condominioId,
            pagamento: props.pagamento.id,
        }),
        '_blank'
    );
};

// ── Navigazione dettaglio pagamento (beta.9) ────────────────────────────────
const goToPagamento = () => {
    router.visit(route(generateRoute('gestionale.pagamenti-fornitori.show'), {
        condominio: props.condominioId,
        pagamento: props.pagamento.id,
    }));
};

// ── Navigazione dettaglio scrittura (beta.7) ────────────────────────────────
const goToScrittura = () => {
    if (!props.pagamento.scrittura_contabile_id) return;
    router.visit(route(generateRoute('gestionale.scritture.show'), {
        condominio: props.condominioId,
        scrittura: props.pagamento.scrittura_contabile_id,
    }));
};
</script>

<template>
  <!-- Trigger dropdown -->
  <DropdownMenu>
    <DropdownMenuTrigger as-child>
      <Button variant="ghost" class="h-8 w-8 p-0">
        <span class="sr-only">Apri menu</span>
        <MoreHorizontal class="h-4 w-4" />
      </Button>
    </DropdownMenuTrigger>
    <DropdownMenuContent align="end" class="w-[200px]">
      
      <!-- Dettaglio pagamento (beta.9) -->
      <DropdownMenuItem @click="goToPagamento">
        <Eye class="mr-2 h-4 w-4" />
        Vedi dettaglio
      </DropdownMenuItem>

      <!-- Modifica pagamento -->
      <DropdownMenuItem 
        v-if="isModificabile"
        @click="router.visit(route(generateRoute('gestionale.pagamenti-fornitori.edit'), { condominio: condominioId, pagamento: pagamento.id }))"
        class="cursor-pointer"
      >
        <Edit class="mr-2 h-4 w-4" />
        Modifica
      </DropdownMenuItem>

      <!-- Dettaglio scrittura contabile (beta.7) -->
      <DropdownMenuItem @click="goToScrittura" :disabled="!pagamento.scrittura_contabile_id">
        <BookOpen class="mr-2 h-4 w-4" />
        Dettaglio scrittura contabile
      </DropdownMenuItem>

      <DropdownMenuItem @click="downloadDistinta" :disabled="pagamento.is_storno || pagamento.stato === 'stornato'">
        <Download class="mr-2 h-4 w-4" />
        <span>Scarica distinta</span>
      </DropdownMenuItem>
      
      <DropdownMenuSeparator v-if="pagamento.stato === 'confermato' && !pagamento.is_storno" />
      
      <DropdownMenuItem 
        v-if="pagamento.stato === 'confermato' && !pagamento.is_storno" 
        @click="openStornoModal" 
        class="text-rose-600 focus:text-rose-700 cursor-pointer"
      >
        <RotateCcw class="mr-2 h-4 w-4" />
        Storna pagamento
      </DropdownMenuItem>

      <!-- Badge stornato o record di storno (solo visivo, non cliccabile) -->
      <div v-if="pagamento.stato === 'stornato' || pagamento.is_storno" class="px-2 py-1.5">
        <span class="inline-flex items-center gap-1 text-[10px] font-bold text-slate-400 uppercase tracking-wider">
          <RotateCcw class="w-3 h-3" /> {{ pagamento.is_storno ? 'Operazione di storno' : 'Già stornato' }}
        </span>
      </div>

    </DropdownMenuContent>
  </DropdownMenu>

  <!-- Modale conferma storno: la finestra comune con la natura -->
  <StornoPagamentoDialog v-model:open="isStornoModalOpen" :pagamento="pagamento" :condominio-id="condominioId" />
</template>
