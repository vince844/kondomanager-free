<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { History, ClockAlert, ClockArrowUp, Clock } from 'lucide-vue-next';
import { oggiDiRoma, piuGiorni } from '@/lib/giorno';

const emit = defineEmits<{
  (e: 'setFilter', payload: { date_from: string; date_to: string }): void;
}>();

defineProps<{
  stats: {
    next_seven_days: number,
    next_fourteen_days: number,
    next_twentyeight_days: number,
    expired_last_seven_days?: number,
  }
}>();

// I giorni nel calendario di chi guarda (1.12.0-beta.3): oggi a Roma (`oggiDiRoma`, come i giorni che il server conta), e i giorni contati sui numeri della data.
const oggi = oggiDiRoma();

const displayStats = {
  // Il periodo, non uno scadenzario: conta ciò che l'elenco mostra cliccandola, anche le cose fatte. Per questo non è rossa.
  expired_last_seven_days: {
    title: 'Ultimi 7 giorni',
    icon: History,
    range: {
      date_from: piuGiorni(oggi, -7),
      date_to: oggi,
    },
    cardStyle: 'bg-slate-50/60 border-slate-200 hover:border-slate-300 dark:bg-slate-900/30 dark:border-slate-800 dark:hover:border-slate-700',
    titleColor: 'text-slate-500 dark:text-slate-400',
    numberColor: 'text-slate-700 dark:text-slate-200',
    iconColor: 'text-slate-400 dark:text-slate-500'
  },
  next_seven_days: {
    title: 'Scadenza prossimi 7 giorni',
    icon: ClockAlert,
    range: {
      date_from: oggi,
      date_to: piuGiorni(oggi, 7),
    },
    cardStyle: 'bg-amber-50/50 border-amber-100 hover:border-amber-300 dark:bg-amber-900/10 dark:border-amber-900/30 dark:hover:border-amber-800',
    titleColor: 'text-amber-600/70 dark:text-amber-500/70',
    numberColor: 'text-amber-700 dark:text-amber-400',
    iconColor: 'text-amber-500'
  },
  next_fourteen_days: {
    title: 'Scadenza prossimi 14 giorni',
    icon: ClockArrowUp,
    range: {
      date_from: oggi,
      date_to: piuGiorni(oggi, 14),
    },
    cardStyle: 'bg-blue-50/50 border-blue-100 hover:border-blue-300 dark:bg-blue-900/10 dark:border-blue-900/30 dark:hover:border-blue-800',
    titleColor: 'text-blue-600/70 dark:text-blue-500/70',
    numberColor: 'text-blue-700 dark:text-blue-400',
    iconColor: 'text-blue-500'
  },
  next_twentyeight_days: {
    title: 'Scadenza prossimi 30 giorni',
    icon: Clock,
    range: {
      date_from: oggi,
      date_to: piuGiorni(oggi, 28),
    },
    cardStyle: 'bg-emerald-50/50 border-emerald-100 hover:border-emerald-300 dark:bg-emerald-900/10 dark:border-emerald-900/30 dark:hover:border-emerald-800',
    titleColor: 'text-emerald-600/70 dark:text-emerald-500/70',
    numberColor: 'text-emerald-700 dark:text-emerald-400',
    iconColor: 'text-emerald-500'
  }
};
</script>

<template>
  <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
    <div
      v-for="(stat, key) in displayStats"
      :key="key"
      @click="emit('setFilter', stat.range)"
      :class="[
        'relative overflow-hidden rounded-2xl border p-5 shadow-sm transition-all duration-200 cursor-pointer hover:shadow-md hover:-translate-y-0.5',
        stat.cardStyle
      ]"
    >
      <div class="flex items-center justify-between mb-4">
        <h3 :class="['text-[10px] font-bold uppercase tracking-widest', stat.titleColor]">
          {{ stat.title }}
        </h3>
        <component :is="stat.icon" :class="['w-5 h-5', stat.iconColor]" />
      </div>
      <div class="flex items-baseline gap-2">
        <span :class="['text-3xl font-black', stat.numberColor]">
          {{ stats[key] || 0 }}
        </span>
      </div>
    </div>
  </div>
</template>