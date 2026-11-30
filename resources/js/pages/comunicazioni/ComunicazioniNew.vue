<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { ref, watch, computed, nextTick } from 'vue';
import { Head, useForm, Link } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';
import { Checkbox } from '@/components/ui/checkbox';
import InputError from '@/components/InputError.vue';
import { Textarea } from '@/components/ui/textarea';
import { LoaderCircle, Plus, Info, Megaphone, Users, BellRing, Clock } from 'lucide-vue-next';
import vSelect from "vue-select";
import { Card, CardHeader, CardTitle, CardDescription, CardContent } from '@/components/ui/card';
import { priorityConstants, publishedConstants } from '@/lib/comunicazioni/constants';
import { HoverCard, HoverCardContent, HoverCardTrigger } from '@/components/ui/hover-card';
import { usePermission } from "@/composables/permissions";
import { Permission } from '@/enums/Permission';
import RigaDelPortaleSpento, { type StatoDelPortale } from '@/components/portale/RigaDelPortaleSpento.vue';
import AllegatiCampoModuli from '@/components/allegati/AllegatiCampoModuli.vue';
import '@vuepic/vue-datepicker/dist/main.css';
import axios from 'axios';
import { trans } from 'laravel-vue-i18n';
import type { BreadcrumbItem } from '@/types';
import type { Building } from '@/types/buildings';
import type { Anagrafica } from '@/types/anagrafiche';
import type { PriorityType, PublishedType } from '@/types/comunicazioni';

const { generatePath, generateRoute, hasPermission } = usePermission();
const puoCaricareAllegati = computed(() => hasPermission([Permission.CREATE_ATTACHMENTS_COMUNICAZIONI]));

interface ProgrammazioneProp {
  puo_programmare: boolean;
  fuso: string;
  pianificatore_attivo: boolean;
  adesso: string;
}

const props = defineProps<{
  condomini: Building[];
  anagrafiche: Anagrafica[];
  allegati_massimo?: number;
  // Coda 683 (1): il limite vero di un file e i formati, dal server.
  allegati_limite_file?: string;
  allegati_formati?: string[];
  commenti_moderati_di_serie?: boolean;
  // «Commenti in moderazione» la sceglie solo chi può approvare i commenti: per gli altri vale il di serie, e la casella non c'è.
  puo_scegliere_moderazione?: boolean;
  programmazione?: ProgrammazioneProp | null;
  // Il portale dei condòmini spento: la comunicazione si salva come bozza, senza programmazione né avvisi, e la riga dice perché (decisione 332).
  portale?: StatoDelPortale | null;
  // «Avviso anche in bacheca» dalla convocazione di un'assemblea: il testo già scritto, con le frasi pubbliche dei punti.
  // Con un punto senza la frase per la bacheca, `manca_la_frase` lo dice: in bacheca va solo la materia del punto, mai il testo dell'avviso.
  // «Avvisa i condòmini» dal seguito di una delibera: `cosa_da_fare_id` torna con il salvataggio, e la comunicazione nasce come bozza da rileggere.
  precompilata?: { subject: string; description: string; condomini_ids: number[]; assemblea_id?: number; cosa_da_fare_id?: number; priority?: string; manca_la_frase?: string | null } | null;
  // Aperta da un'assemblea o da una cosa da fare (decisione 646): «Torna all'assemblea», che il server dice dove porta; «Salva» e «Annulla» riportano lì.
  ritorno?: { url: string; testo: string } | null;
}>();  

const anagraficheOptions = ref<Anagrafica[]>([]);

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
  {
      title: trans('comunicazioni.breadcrumbs.list'), 
      href: route(generateRoute('comunicazioni.index'))
  },
  {
      title: trans('comunicazioni.breadcrumbs.new'),
      href: '#',
  }
]);

const pageGuides = computed(() => [
  {
    title: trans('comunicazioni.guides.message_title'),
    description: trans('comunicazioni.guides.message_desc'),
    icon: Megaphone,
    colorVariant: 'blue' as const
  },
  {
    title: trans('comunicazioni.guides.audience_title'),
    description: trans('comunicazioni.guides.audience_desc'),
    icon: Users,
    colorVariant: 'amber' as const
  },
  {
    title: trans('comunicazioni.guides.priority_title'),
    description: trans('comunicazioni.guides.priority_desc'),
    icon: BellRing,
    colorVariant: 'emerald' as const
  }
]);

const form = useForm({
    subject: props.precompilata?.subject ?? '',
    description: props.precompilata?.description ?? '',
    priority: props.precompilata?.priority ?? '',
    stato: '',
    condomini_ids: (props.precompilata?.condomini_ids ?? []) as number[],
    assemblea_id: props.precompilata?.assemblea_id ?? null,
    cosa_da_fare_id: props.precompilata?.cosa_da_fare_id ?? null,
    can_comment: false as boolean,
    commenti_moderati: (props.commenti_moderati_di_serie ?? true) as boolean,
    chiedi_presa_visione: false as boolean,
    is_featured: false as boolean,
    is_published: !props.precompilata?.cosa_da_fare_id,
    data_programmata: null as string | null,
    anagrafiche: [],
    allegati: [] as File[],
});

/** Col portale dei condòmini spento la comunicazione nasce bozza: niente «Pubblicata» né programmazione, e la riga dice perché. */
const portaleSpento = computed(() => props.portale?.acceso === false);

const statoSelezionato = ref<boolean | 'scheduled'>(props.portale?.acceso === false ? false : !props.precompilata?.cosa_da_fare_id);
if (props.portale?.acceso === false) {
    form.is_published = false;
}

const optionsStato = computed(() => {
    const options = [...publishedConstants];
    if (props.programmazione?.puo_programmare && !portaleSpento.value) {
        options.push({
            value: 'scheduled' as unknown as boolean,
            label: 'comunicazioni.publication.scheduled',
            icon: Clock,
            colorClass: 'text-sky-500 bg-transparent',
        });
    }
    return options;
});

/**
 * 1.12.0-beta.12 (H2, decisione 504): la tendina della visibilità si chiude da sé dopo la scelta. `vue-select` la chiude con un interruttore
 * (`open = !open`): se un secondo evento di scelta arriva mentre il campo dell'ora compare sotto e la pagina si ridisegna, l'interruttore la riapre
 * sopra il campo. Qui `close-on-select` è spento e la tendina si chiude sempre, a ogni scelta e dopo il ridisegno: una chiusura, non un interruttore.
 */
const menuVisibilita = ref<{ open: boolean; searchEl?: HTMLInputElement } | null>(null);
const chiudiMenuVisibilita = () => {
    const chiudi = () => {
        const menu = menuVisibilita.value;
        if (menu) {
            menu.open = false;
            menu.searchEl?.blur();
        }
    };
    chiudi();
    nextTick(chiudi);
};

const onStatoChange = (val: boolean | 'scheduled') => {
    form.clearErrors('is_published');
    form.clearErrors('data_programmata');
    if (val === 'scheduled') {
        form.is_published = false;
    } else {
        form.is_published = val === true;
        form.data_programmata = null;
    }
};

const erroreAllegati = computed(() => {
    const errs = form.errors as Record<string, string>;
    for (const [k, v] of Object.entries(errs)) {
        if (k === 'allegati' || k.startsWith('allegati.')) return v;
    }
    return undefined;
});

const fetchAnagrafiche = async (condomini_ids: number[]) => {
  try {
    const response = await axios.get(generatePath('fetch-anagrafiche'), {
      params: { condomini_ids },
    });

    form.anagrafiche = []; 
    anagraficheOptions.value = response.data.map((item: { id: number, nome: string }) => ({
      id: item.id,
      nome: item.nome,
    }));
  } catch (error) {
    console.error('Error fetching anagrafiche:', error);
  }
};

watch(() => form.condomini_ids, fetchAnagrafiche);

const submit = () => {
    if (statoSelezionato.value === 'scheduled') {
        if (!form.data_programmata) {
            form.setError('data_programmata', trans('comunicazioni.scheduling.date_required'));
            return;
        }
        form.clearErrors('data_programmata');
        form.is_published = false;
    } else {
        form.is_published = statoSelezionato.value === true;
        form.data_programmata = null;
    }
    form.post(route(generateRoute('comunicazioni.store')), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            statoSelezionato.value = true;
        }
    });
};

</script>

<template>
    <Head :title="trans('comunicazioni.header.new_communication_head')" />
  
    <AppLayout>
      <div class="px-6 py-8 space-y-6">
        
        <PageHeaderGuide
            :page-title="trans('comunicazioni.header.new_communication_title')"
            :page-subtitle="trans('comunicazioni.header.new_communication_description')"
            :guides="pageGuides"
            :breadcrumbs="breadcrumbs"
            :video-url="null"
            :back-url="ritorno?.url ?? route(generateRoute('comunicazioni.index'))"
            :back-text="ritorno?.testo ?? trans('comunicazioni.actions.back')"
        />

        <form @submit.prevent="submit" class="space-y-6">

            <p v-if="precompilata?.cosa_da_fare_id" class="rounded-lg border border-sky-200 bg-sky-50 px-3 py-2.5 text-sm text-sky-900 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-200"
                data-testid="dalla-delibera">
                Preparata dal seguito della delibera: la rileggi e la pubblichi tu. Pubblicata, la cosa da fare è fatta.
            </p>
            <p v-if="precompilata?.manca_la_frase" class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
                data-testid="manca-la-frase">
                {{ precompilata.manca_la_frase }} La frase si scrive nel punto, nella scheda dell'assemblea.
            </p>

            <Card class="border-dashed shadow-sm bg-slate-50/50 dark:bg-slate-900/20">
                <CardHeader class="pb-3 border-b border-dashed mb-4">
                    <CardTitle class="text-base font-semibold">{{ trans('comunicazioni.section.content_title') }}</CardTitle>
                    <CardDescription>{{ trans('comunicazioni.section.content_desc') }}</CardDescription>
                </CardHeader>
                <CardContent class="space-y-6">
                    <div class="grid grid-cols-1 gap-x-4 gap-y-4 sm:grid-cols-6">
                        
                        <div class="sm:col-span-6">
                            <Label for="subject">{{ trans('comunicazioni.label.subject') }}</Label>
                            <Input 
                                id="subject" 
                                class="mt-1 block w-full bg-white dark:bg-slate-950"
                                v-model="form.subject" 
                                v-on:focus="form.clearErrors('subject')"
                                :placeholder="trans('comunicazioni.placeholder.subject')" 
                            />
                            <InputError :message="form.errors.subject" />
                        </div>                           

                        <div class="sm:col-span-6">
                            <Label for="description">{{ trans('comunicazioni.label.description') }}</Label>
                            <Textarea 
                                id="description" 
                                class="mt-1 block w-full min-h-[200px] bg-white dark:bg-slate-950"
                                v-model="form.description" 
                                v-on:focus="form.clearErrors('description')"
                                :placeholder="trans('comunicazioni.placeholder.description')" 
                            />
                            <InputError :message="form.errors.description" />
                        </div>

                        <div v-if="puoCaricareAllegati" class="sm:col-span-6 border-t border-dashed pt-4">
                            <AllegatiCampoModuli
                                v-model="form.allegati"
                                :massimo="props.allegati_massimo ?? 5"
                                :rimasti="props.allegati_massimo ?? 5"
                                :limite-file="props.allegati_limite_file"
                                :formati="props.allegati_formati"
                                :error="erroreAllegati"
                            />
                        </div>
                    </div> 
                </CardContent>
            </Card>

            <Card class="border-dashed shadow-sm bg-slate-50/50 dark:bg-slate-900/20">
                <CardHeader class="pb-3 border-b border-dashed mb-4">
                    <CardTitle class="text-base font-semibold">{{ trans('comunicazioni.section.recipients_title') }}</CardTitle>
                    <CardDescription>{{ trans('comunicazioni.section.recipients_desc') }}</CardDescription>
                </CardHeader>
                <CardContent class="space-y-6">
                    <div class="grid grid-cols-1 gap-x-4 gap-y-4 sm:grid-cols-6">
                        
                        <div class="sm:col-span-3">
                            <Label for="condomini">{{ trans('comunicazioni.label.buildings') }}</Label>
                            <v-select 
                                multiple
                                class="w-full premium-select bg-white dark:bg-slate-950 mt-1"
                                :options="condomini" 
                                label="nome" 
                                v-model="form.condomini_ids"
                                :placeholder="trans('comunicazioni.placeholder.buildings')"
                                @update:modelValue="form.clearErrors('condomini_ids')" 
                                :reduce="(condomini: Building) => condomini.id"
                            >
                                <template #no-options>{{ trans('comunicazioni.table.no_results') }}</template>
                            </v-select>
                            <InputError :message="form.errors.condomini_ids" />
                        </div>

                        <div class="sm:col-span-3">
                            <Label for="anagrafiche">{{ trans('comunicazioni.label.residents') }}</Label>
                            <v-select
                                multiple
                                id="anagrafiche"
                                class="w-full premium-select bg-white dark:bg-slate-950 mt-1"
                                :options="anagraficheOptions"
                                label="nome"
                                v-model="form.anagrafiche"
                                :placeholder="trans('comunicazioni.placeholder.residents')"
                                @update:modelValue="form.clearErrors('anagrafiche')"
                                :reduce="(anagrafica: Anagrafica) => anagrafica.id"
                                :disabled="form.condomini_ids.length === 0"
                            >
                                <template #no-options>{{ trans('comunicazioni.table.no_results') }}</template>
                            </v-select>
                            <InputError :message="form.errors.anagrafiche" />
                        </div>

                    </div>
                </CardContent>
            </Card>

            <Card class="border-dashed shadow-sm bg-slate-50/50 dark:bg-slate-900/20">
                <CardHeader class="pb-3 border-b border-dashed mb-4">
                    <CardTitle class="text-base font-semibold">{{ trans('comunicazioni.section.settings_title') }}</CardTitle>
                    <CardDescription>{{ trans('comunicazioni.section.settings_desc') }}</CardDescription>
                </CardHeader>
                <CardContent class="space-y-6">
                    <RigaDelPortaleSpento v-if="portaleSpento && props.portale" :portale="props.portale" />
                    <div class="grid grid-cols-1 gap-x-4 gap-y-4 sm:grid-cols-6">

                        <div v-if="!portaleSpento" class="sm:col-span-3">
                            <div class="flex items-center gap-2 min-h-[24px]">
                                <Label for="stato">{{ trans('comunicazioni.label.visibility') }}</Label>
                                <HoverCard>
                                    <HoverCardTrigger as-child>
                                        <button type="button" class="text-slate-400 hover:text-primary outline-none">
                                            <Info class="w-4 h-4" />
                                        </button>
                                    </HoverCardTrigger>
                                    <HoverCardContent class="w-80 p-4 bg-white dark:bg-slate-900 border-slate-200 shadow-xl">
                                        <h4 class="text-sm font-bold mb-2">{{ trans('comunicazioni.label.visibility') }}</h4>
                                        <p class="text-xs text-slate-500 leading-relaxed">{{ trans('comunicazioni.tooltip.visibility') }}</p>
                                    </HoverCardContent>
                                </HoverCard>
                            </div>
                            <v-select 
                                id="stato" 
                                class="w-full premium-select bg-white dark:bg-slate-950 mt-1"
                                :options="optionsStato" 
                                label="label" 
                                v-model="statoSelezionato"
                                ref="menuVisibilita"
                                :close-on-select="false"
                                :placeholder="trans('comunicazioni.placeholder.visibility')" 
                                @update:modelValue="onStatoChange" 
                                @option:selected="chiudiMenuVisibilita"
                                @option:selecting="chiudiMenuVisibilita"
                                :reduce="(opt: any) => opt.value"
                            >
                                <template #no-options>{{ trans('comunicazioni.table.no_results') }}</template>
                                <template #option="{ label, icon }">
                                    <div class="flex items-center gap-2">
                                        <component :is="icon" class="w-4 h-4 text-muted-foreground" />
                                        <span>{{ trans(label) }}</span> 
                                    </div>
                                </template>
                                <template #selected-option="{ label, icon }">
                                    <div class="flex items-center gap-2">
                                        <component :is="icon" class="w-4 h-4 text-muted-foreground" />
                                        <span>{{ trans(label) }}</span>
                                    </div>
                                </template>
                            </v-select>
                            <InputError :message="form.errors.is_published" />

                            <div v-if="statoSelezionato === 'scheduled'" class="mt-4 space-y-2">
                                <Label for="data_programmata">{{ trans('comunicazioni.scheduling.field_label') }}</Label>
                                <input 
                                    id="data_programmata"
                                    type="datetime-local" 
                                    data-campo="data-programmata" 
                                    v-model="form.data_programmata" 
                                    :min="props.programmazione?.adesso"
                                    @input="form.clearErrors('data_programmata')"
                                    class="flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background file:border-0 file:bg-transparent file:text-sm file:font-medium placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                                />
                                <!-- Decisione 504: la riga sotto la data c'è solo con un fuso diverso da quello italiano, e dice solo il fuso. -->
                                <p v-if="props.programmazione?.fuso && props.programmazione.fuso !== 'Europe/Rome'" data-nota="fuso" class="text-xs text-muted-foreground">
                                    {{ trans('comunicazioni.scheduling.timezone_hint', { timezone: props.programmazione?.fuso }) }}
                                </p>
                                <p v-if="props.programmazione && !props.programmazione.pianificatore_attivo" data-avviso="pianificatore-fermo" class="text-xs text-amber-600 dark:text-amber-400 font-medium">
                                    {{ trans('comunicazioni.scheduling.scheduler_down') }}
                                </p>
                                <InputError :message="form.errors.data_programmata" />
                            </div>
                        </div>

                        <div class="sm:col-span-3">
                            <div class="flex items-center gap-2 min-h-[24px]">
                                <Label for="priority">{{ trans('comunicazioni.label.priority') }}</Label>
                                <HoverCard>
                                    <HoverCardTrigger as-child>
                                        <button type="button" class="text-slate-400 hover:text-primary outline-none">
                                            <Info class="w-4 h-4" />
                                        </button>
                                    </HoverCardTrigger>
                                    <HoverCardContent class="w-80 p-4 bg-white dark:bg-slate-900 border-slate-200 shadow-xl">
                                        <h4 class="text-sm font-bold mb-2">{{ trans('comunicazioni.label.priority') }}</h4>
                                        <p class="text-xs text-slate-500 leading-relaxed">{{ trans('comunicazioni.tooltip.priority') }}</p>
                                    </HoverCardContent>
                                </HoverCard>
                            </div>
                            <v-select 
                                id="priority" 
                                class="w-full premium-select bg-white dark:bg-slate-950 mt-1"
                                :options="priorityConstants" 
                                label="label" 
                                v-model="form.priority"
                                :placeholder="trans('comunicazioni.placeholder.priority')" 
                                @update:modelValue="form.clearErrors('priority')" 
                                :reduce="(priority: PriorityType) => priority.value"
                            >
                                <template #no-options>{{ trans('comunicazioni.table.no_results') }}</template>
                                <template #option="{ label, icon }">
                                    <div class="flex items-center gap-2">
                                        <component :is="icon" class="w-4 h-4 text-muted-foreground" />
                                        <span>{{ trans(label) }}</span>
                                    </div>
                                </template>
                                <template #selected-option="{ label, icon }">
                                    <div class="flex items-center gap-2">
                                        <component :is="icon" class="w-4 h-4 text-muted-foreground" />
                                        <span>{{ trans(label) }}</span>
                                    </div>
                                </template>
                            </v-select>
                            <InputError :message="form.errors.priority" />
                        </div>

                        <div class="sm:col-span-6 mt-2 mb-2 border-t border-dashed"></div>

                        <div class="sm:col-span-3">
                            <div class="flex items-center justify-between p-3 bg-white dark:bg-slate-950 border border-slate-200 dark:border-slate-800 rounded-lg shadow-sm">
                                <div class="flex items-center space-x-3">
                                    <Checkbox 
                                        id="can_comment" 
                                        :checked="form.can_comment"
                                        v-model="form.can_comment" 
                                        @update:checked="(val: boolean) => form.can_comment = val" 
                                    />
                                    <Label for="can_comment" class="cursor-pointer font-medium text-sm text-slate-700 dark:text-slate-300">
                                        {{ trans('comunicazioni.label.comments') }}
                                    </Label>
                                </div>
                                <HoverCard>
                                    <HoverCardTrigger as-child>
                                        <button type="button" class="text-slate-400 hover:text-primary outline-none">
                                            <Info class="w-4 h-4" />
                                        </button>
                                    </HoverCardTrigger>
                                    <HoverCardContent class="w-80 p-4 bg-white dark:bg-slate-900 border-slate-200 shadow-xl">
                                        <h4 class="text-sm font-bold mb-2">{{ trans('comunicazioni.label.comments') }}</h4>
                                        <p class="text-xs text-slate-500 leading-relaxed">{{ trans('comunicazioni.tooltip.comments') }}</p>
                                    </HoverCardContent>
                                </HoverCard>
                            </div>
                        </div>

                        <div v-if="props.puo_scegliere_moderazione !== false" class="sm:col-span-3" data-testid="scelta-moderazione">
                            <div class="flex items-center justify-between p-3 bg-white dark:bg-slate-950 border border-slate-200 dark:border-slate-800 rounded-lg shadow-sm">
                                <div class="flex items-center space-x-3">
                                    <Checkbox 
                                        id="commenti_moderati" 
                                        :checked="form.commenti_moderati"
                                        v-model="form.commenti_moderati" 
                                        @update:checked="(val: boolean) => form.commenti_moderati = val" 
                                    />
                                    <Label for="commenti_moderati" class="cursor-pointer font-medium text-sm text-slate-700 dark:text-slate-300">
                                        {{ trans('comunicazioni.label.commenti_moderati') }}
                                    </Label>
                                </div>
                                <HoverCard>
                                    <HoverCardTrigger as-child>
                                        <button type="button" class="text-slate-400 hover:text-primary outline-none">
                                            <Info class="w-4 h-4" />
                                        </button>
                                    </HoverCardTrigger>
                                    <HoverCardContent class="w-80 p-4 bg-white dark:bg-slate-900 border-slate-200 shadow-xl">
                                        <h4 class="text-sm font-bold mb-2">{{ trans('comunicazioni.label.commenti_moderati') }}</h4>
                                        <p class="text-xs text-slate-500 leading-relaxed">{{ trans('comunicazioni.tooltip.commenti_moderati') }}</p>
                                    </HoverCardContent>
                                </HoverCard>
                            </div>
                        </div>

                        <div class="sm:col-span-3">
                            <div class="flex items-center justify-between p-3 bg-white dark:bg-slate-950 border border-slate-200 dark:border-slate-800 rounded-lg shadow-sm">
                                <div class="flex items-center space-x-3">
                                    <Checkbox 
                                        id="chiedi_presa_visione" 
                                        :checked="form.chiedi_presa_visione"
                                        v-model="form.chiedi_presa_visione" 
                                        @update:checked="(val: boolean) => form.chiedi_presa_visione = val" 
                                    />
                                    <Label for="chiedi_presa_visione" class="cursor-pointer font-medium text-sm text-slate-700 dark:text-slate-300">
                                        {{ trans('comunicazioni.label.ask_acknowledgement') }}
                                    </Label>
                                </div>
                                <HoverCard>
                                    <HoverCardTrigger as-child>
                                        <button type="button" class="text-slate-400 hover:text-primary outline-none">
                                            <Info class="w-4 h-4" />
                                        </button>
                                    </HoverCardTrigger>
                                    <HoverCardContent class="w-80 p-4 bg-white dark:bg-slate-900 border-slate-200 shadow-xl">
                                        <h4 class="text-sm font-bold mb-2">{{ trans('comunicazioni.label.ask_acknowledgement') }}</h4>
                                        <p class="text-xs text-slate-500 leading-relaxed">{{ trans('comunicazioni.tooltip.ask_acknowledgement') }}</p>
                                    </HoverCardContent>
                                </HoverCard>
                            </div>
                        </div>

                        <div class="sm:col-span-3">
                            <div class="flex items-center justify-between p-3 bg-white dark:bg-slate-950 border border-slate-200 dark:border-slate-800 rounded-lg shadow-sm">
                                <div class="flex items-center space-x-3">
                                    <Checkbox 
                                        id="is_featured" 
                                        v-model="form.is_featured"
                                        @update:checked="(val: boolean) => form.is_featured = val"
                                    />
                                    <Label for="is_featured" class="cursor-pointer font-medium text-sm text-slate-700 dark:text-slate-300">
                                        {{ trans('comunicazioni.label.featured') }}
                                    </Label>
                                </div>
                                <HoverCard>
                                    <HoverCardTrigger as-child>
                                        <button type="button" class="text-slate-400 hover:text-primary outline-none">
                                            <Info class="w-4 h-4" />
                                        </button>
                                    </HoverCardTrigger>
                                    <HoverCardContent class="w-80 p-4 bg-white dark:bg-slate-900 border-slate-200 shadow-xl">
                                        <h4 class="text-sm font-bold mb-2">{{ trans('comunicazioni.label.featured') }}</h4>
                                        <p class="text-xs text-slate-500 leading-relaxed">{{ trans('comunicazioni.tooltip.featured') }}</p>
                                    </HoverCardContent>
                                </HoverCard>
                            </div>
                        </div>

                    </div>
                </CardContent>
            </Card>

            <div class="flex items-center justify-end gap-3">
                <Link
                    :href="ritorno?.url ?? route(generateRoute('comunicazioni.index'))"
                    data-testid="annulla"
                    class="inline-flex items-center justify-center h-9 px-6 rounded-md border border-input bg-background text-sm font-semibold hover:bg-accent hover:text-accent-foreground transition-all shadow-sm"
                >
                    {{ trans('comunicazioni.actions.cancel') }}
                </Link>

                <Button 
                    type="submit"
                    :disabled="form.processing" 
                    class="h-9 px-8 text-sm font-semibold shadow-md gap-2"
                >
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                    <Plus v-else class="h-4 w-4" />
                    {{ trans('comunicazioni.actions.save_communication') }}
                </Button>
            </div>

        </form>

      </div>
    </AppLayout> 
</template>

<style src="vue-select/dist/vue-select.css"></style>