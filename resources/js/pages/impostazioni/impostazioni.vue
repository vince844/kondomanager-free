<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

/**
 * L'elenco delle impostazioni dello studio, nella grafica nuova (decisione 1029): la ricerca in una barra, una card per impostazione con la
 * striscia in fondo (lo stato a sinistra, «Gestisci» a destra), la card di Patreon in bianco e nero e la guida a cassetto.
 *
 * Quali card ci sono lo decide il server (`ImpostazioniController::SCHEDE`, prop `schede`); qui cambia solo l'aspetto.
 */
import { Head, Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue'
import ImpostazioniStudioGuide from '@/components/guides/ImpostazioniStudioGuide.vue'
import { ref, computed, type Component } from 'vue'
import { Users, Settings, DatabaseBackup, RefreshCw, Timer, Mail, Activity, Printer, Heart, Server, History, Gavel, BookOpen, ChevronRight, ExternalLink, Search, X } from 'lucide-vue-next'
import { trans } from 'laravel-vue-i18n';

interface SystemUpdateData {
  available?: boolean;
  new_version?: string;
}

const page = usePage()

// I backup possono essere disabilitati a livello di installazione
// (BACKUP_ENABLED=false: demo pubblica, installazioni gestite)
const backupsEnabled = computed(() => (page.props as any).backups_enabled !== false)

// Un backup in corso viene segnalato sulla card con un badge animato
const backupRunning = computed(() => (page.props as any).backup_running === true)

const updateAvailable = computed(() => {
  const updateInfo = page.props.system_update as SystemUpdateData | undefined;
  return updateInfo?.available || false;
})

const newVersion = computed(() => {
  const updateInfo = page.props.system_update as SystemUpdateData | undefined;
  return updateInfo?.new_version || '';
})

// Dove l'aggiornamento automatico è spento e resta il solo controllo (l'immagine Docker): la versione nuova, che si installa cambiando
// l'immagine. La scheda lo dice, e il pulsante porta alla pagina che spiega come, non a un aggiornamento che lì non c'è.
const avvisoVersione = computed(() => ((page.props as any).avviso_versione ?? null) as { versione: string } | null)

// Le schede che chi guarda può aprire: le sceglie il server, con lo stesso controllo delle loro rotte (`ImpostazioniController::SCHEDE`).
const schede = computed<string[]>(() => ((page.props as any).schede ?? []) as string[])
const mostra = (chiave: string) => schede.value.includes(chiave)

const searchTerm = ref("")

const guidaAperta = ref(false)

const normalize = (value: string) => value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')

interface VoceImpostazioni {
  name: string;
  logo: Component;
  desc: string;
  href: string;
  disabled?: boolean;
  running?: boolean;
  highlight?: boolean;
  isExternal?: boolean;
  actionLabel?: string;
  /** La descrizione arriva già scritta (la card degli aggiornamenti), non come chiave da tradurre. */
  descScritta?: boolean;
  /** La versione nuova, per il badge della striscia. */
  versione?: string;
}

// La descrizione che si legge: la stessa per la card e per la ricerca (prima la card di Patreon si cercava con la chiave, non con la frase).
const descrizione = (app: VoceImpostazioni) => (app.descScritta ? app.desc : trans(app.desc))

const filteredApps = computed(() => {
  const term = normalize(searchTerm.value)

  return apps.value.filter(app => {
    const name = normalize(trans(app.name))
    const desc = normalize(descrizione(app))

    return name.includes(term) || desc.includes(term)
  })
})

const etichettaConteggio = computed(() => (filteredApps.value.length === 1 ? '1 impostazione' : `${filteredApps.value.length} impostazioni`))

const etichettaPulsante = (app: VoceImpostazioni) =>
  app.actionLabel ? trans(app.actionLabel) : (app.highlight ? trans('impostazioni.label.update_now') : trans('impostazioni.label.manage'))

const apps = computed<VoceImpostazioni[]>(() => [
  ...(mostra('generali') ? [{
    name: 'impostazioni.dialogs.general_settings_title',
    logo: Settings,
    desc: 'impostazioni.dialogs.general_settings_description',
    href: "/impostazioni/generali", 
  }] : []),
  ...(mostra('registro') ? [{
    name: 'impostazioni.dialogs.registro_modifiche_title',
    logo: History,
    desc: 'impostazioni.dialogs.registro_modifiche_description',
    href: "/impostazioni/registro-modifiche",
  }] : []),
  ...(mostra('stampe') ? [{
    name: 'impostazioni.dialogs.print_settings_title',
    logo: Printer,
    desc: 'impostazioni.dialogs.print_settings_description',
    href: "/impostazioni/stampe",
  }] : []),
  // Le assemblee (1.12.0-beta.13): i giorni di posta, la delega oltre il quinto, il voto discorde. Solo l'amministratore, come la rotta.
  ...(mostra('assemblee') ? [{
    name: 'impostazioni.dialogs.assemblee_title',
    logo: Gavel,
    desc: 'impostazioni.dialogs.assemblee_description',
    href: "/impostazioni/assemblee",
  }] : []),
  ...(mostra('utenti') ? [{
    name: 'impostazioni.dialogs.users_settings_title',
    logo: Users,
    desc: 'impostazioni.dialogs.users_settings_description',
    href: "/utenti",
  }] : []),
  ...(mostra('posta') ? [{
    name: 'impostazioni.dialogs.mail_settings_title', 
    logo: Mail,
    desc: 'impostazioni.dialogs.mail_settings_description',
    href: "/impostazioni/mail", 
  }] : []),
  ...(mostra('cron') ? [{
    name: 'impostazioni.dialogs.cron_settings_title', 
    logo: Timer,
    desc: 'impostazioni.dialogs.cron_settings_description',
    href: "/impostazioni/cron", 
  }] : []),
  ...(mostra('errori') ? [{
    name: 'impostazioni.dialogs.logs_settings_title',
    logo: Activity,
    desc: 'impostazioni.dialogs.logs_settings_description',
    href: "/logs", 
  }] : []),
  ...(mostra('backup') ? [{
    name: 'impostazioni.dialogs.backups_settings_title',
    logo: DatabaseBackup,
    desc: 'impostazioni.dialogs.backups_settings_description',
    href: "/impostazioni/backups",
    disabled: !backupsEnabled.value,
    running: backupRunning.value,
  }] : []),
  ...(mostra('installazione') ? [{
    name: 'impostazioni.dialogs.installazione_title',
    logo: Server,
    desc: 'impostazioni.dialogs.installazione_description',
    href: "/impostazioni/installazione",
  }] : []),
  ...(mostra('aggiornamento') ? [{
    name: 'impostazioni.dialogs.updates_title',
    logo: RefreshCw,
    desc: avvisoVersione.value
        ? `È uscita la ${avvisoVersione.value.versione}: aggiorna l'immagine`
        : updateAvailable.value
        ? trans('impostazioni.dialogs.updates_desc_available', { version: newVersion.value })
        : trans('impostazioni.dialogs.updates_desc_latest'),
    href: '/system/upgrade',
    descScritta: true,
    highlight: updateAvailable.value || avvisoVersione.value !== null,
    versione: avvisoVersione.value?.versione ?? (updateAvailable.value ? newVersion.value : undefined),
    ...(avvisoVersione.value ? { actionLabel: 'impostazioni.aggiornamenti.come_aggiornare' } : {}),
  }] : []),
  {
    name: 'impostazioni.dialogs.patreon_title',
    logo: Heart,
    desc: 'impostazioni.dialogs.patreon_desc',
    href: 'https://www.patreon.com/KondoManager',
    isExternal: true,
    actionLabel: 'impostazioni.label.discover_patreon'
  }
])

</script>

<template>
  <AppLayout :breadcrumbs="[]" sfondo="grigio">
    <Head :title="trans('impostazioni.header.settings_head')" />

    <div class="mx-auto w-full max-w-7xl space-y-5 px-4 py-6 sm:px-6">
      <h1 class="sr-only">{{ trans('impostazioni.header.settings_title') }}</h1>

      <div class="sm:min-h-[38px] flex flex-wrap items-center justify-end gap-2">
        <button
          type="button"
          data-azione="guida"
          class="inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
          @click="guidaAperta = true"
        >
          <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
          <span>Guida</span>
        </button>
      </div>

      <!-- La barra: la ricerca e il conto -->
      <div data-card-ricerca class="rounded-xl border border-border bg-card px-3.5 py-2.5 shadow-2xs">
        <div class="flex items-center justify-between gap-3">
          <div class="relative min-w-0 flex-1 sm:max-w-[290px]">
            <Search class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
            <input
              v-model="searchTerm"
              type="text"
              autocomplete="off"
              data-campo="filtra-impostazioni"
              :placeholder="trans('impostazioni.placeholder.search_settings')"
              aria-label="Filtra le impostazioni"
              class="h-8 w-full rounded-md border border-border bg-card pr-8 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
            />
            <button
              v-if="searchTerm"
              type="button"
              data-azione="azzera-ricerca"
              title="Azzera ricerca"
              aria-label="Azzera ricerca"
              class="absolute top-1/2 right-1.5 inline-flex size-5 -translate-y-1/2 cursor-pointer items-center justify-center rounded text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
              @click="searchTerm = ''"
            >
              <X class="size-3.5" aria-hidden="true" />
            </button>
          </div>
          <span data-conteggio-impostazioni class="text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums">
            {{ etichettaConteggio }}
          </span>
        </div>
      </div>

      <!-- Le card: in alto icona, titolo e descrizione; nella striscia lo stato a sinistra e il pulsante a destra -->
      <div v-if="filteredApps.length > 0" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <div
          v-for="app in filteredApps"
          :key="app.name"
          data-card-impostazione
          :data-href="app.href"
          class="flex flex-col rounded-xl border border-border bg-card shadow-2xs"
        >
          <div class="flex flex-1 items-start gap-3.5 px-4 py-3.5">
            <div
              class="flex size-11 shrink-0 items-center justify-center rounded-lg"
              :class="app.isExternal ? 'bg-neutral-950 text-white dark:bg-white dark:text-neutral-950' : 'border border-border bg-background text-foreground'"
              aria-hidden="true"
            >
              <component :is="app.logo" class="size-[18px]" />
            </div>
            <div class="min-w-0 flex-1">
              <h2 class="text-sm font-semibold text-foreground">{{ trans(app.name) }}</h2>
              <p class="mt-0.5 text-[13px] leading-snug text-muted-foreground">{{ descrizione(app) }}</p>
            </div>
          </div>

          <div class="flex min-h-[46px] items-center justify-between gap-3 rounded-b-xl border-t border-border/60 bg-slate-50/70 px-4 py-2 dark:bg-zinc-900/50">
            <div class="min-w-0">
              <span
                v-if="app.disabled"
                data-stato="disabilitati"
                class="inline-flex items-center rounded-md border border-red-200 bg-red-50 px-2 py-0.5 text-xs font-medium whitespace-nowrap text-red-700 dark:border-red-900/60 dark:bg-red-950/35 dark:text-red-300"
              >
                {{ trans('impostazioni.label.backups_disabled_badge') }}
              </span>
              <span
                v-else-if="app.running"
                data-stato="in-corso"
                class="inline-flex items-center gap-1.5 rounded-md bg-neutral-950 px-2 py-0.5 text-xs font-medium whitespace-nowrap text-white dark:bg-white dark:text-neutral-950"
              >
                <span class="size-1.5 shrink-0 animate-pulse rounded-full bg-emerald-400" aria-hidden="true" />
                {{ trans('impostazioni.label.backup_running_badge') }}
              </span>
              <span
                v-else-if="app.versione"
                data-stato="versione"
                class="inline-flex items-center rounded-md bg-neutral-950 px-2 py-0.5 text-xs font-medium whitespace-nowrap text-white dark:bg-white dark:text-neutral-950"
              >
                Versione {{ app.versione }}
              </span>
            </div>

            <button
              v-if="app.disabled"
              type="button"
              disabled
              data-azione="gestisci"
              class="inline-flex h-[30px] shrink-0 cursor-not-allowed items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground opacity-50 shadow-2xs dark:border-neutral-700 dark:bg-neutral-800"
            >
              <span>{{ trans('impostazioni.label.manage') }}</span>
              <ChevronRight class="size-3.5 shrink-0" aria-hidden="true" />
            </button>
            <a
              v-else-if="app.isExternal"
              :href="app.href"
              target="_blank"
              rel="noopener noreferrer"
              data-azione="gestisci"
              class="inline-flex h-[30px] shrink-0 items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
            >
              <span>{{ etichettaPulsante(app) }}</span>
              <ExternalLink class="size-3.5 shrink-0" aria-hidden="true" />
            </a>
            <Link
              v-else
              :href="app.href"
              data-azione="gestisci"
              class="inline-flex h-[30px] shrink-0 items-center justify-center gap-1.5 rounded-lg px-2.5 text-xs font-semibold whitespace-nowrap shadow-2xs transition-colors"
              :class="
                app.highlight
                  ? 'bg-neutral-950 text-white hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200'
                  : 'border border-neutral-300 bg-card text-foreground hover:bg-muted/70 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700'
              "
            >
              <span>{{ etichettaPulsante(app) }}</span>
              <ChevronRight class="size-3.5 shrink-0" aria-hidden="true" />
            </Link>
          </div>
        </div>
      </div>

      <div v-else data-stato-vuoto class="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center shadow-2xs">
        <div class="mx-auto mb-3 flex size-11 items-center justify-center rounded-xl bg-muted text-muted-foreground">
          <Search class="size-5" aria-hidden="true" />
        </div>
        <h2 class="text-sm font-semibold text-foreground">Nessuna impostazione trovata con questa ricerca</h2>
        <p class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">
          Prova con un'altra parola, per esempio «posta», «stampe» o «backup».
        </p>
      </div>
    </div>

    <ImpostazioniStudioGuide :open="guidaAperta" @update:open="guidaAperta = $event" />
  </AppLayout>
</template>
