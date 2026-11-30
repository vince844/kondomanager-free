<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed } from 'vue';
import { Head, useForm, Link } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';
import { Checkbox } from '@/components/ui/checkbox';
import InputError from '@/components/InputError.vue';
import { Textarea } from '@/components/ui/textarea';
import { LoaderCircle, Plus, Info, AlertTriangle, Building2, Lock } from 'lucide-vue-next';
import vSelect from "vue-select";
import { Card, CardHeader, CardTitle, CardDescription, CardContent } from '@/components/ui/card';
import { priorityConstants, statoConstants } from '@/lib/segnalazioni/constants';
import { HoverCard, HoverCardContent, HoverCardTrigger } from '@/components/ui/hover-card';
import { usePermission } from "@/composables/permissions";
import { Permission } from '@/enums/Permission';
import AllegatiCampoModuli from '@/components/allegati/AllegatiCampoModuli.vue';
import { trans } from 'laravel-vue-i18n';
import type { BreadcrumbItem } from '@/types';
import type { Building } from '@/types/buildings';
import type { PriorityType, StatoType } from '@/types/segnalazioni';
import '@vuepic/vue-datepicker/dist/main.css';

const props = defineProps<{
  condomini: Building[];
  allegati_massimo?: number;
  // Coda 683 (1): il limite vero di un file e i formati, dal server.
  allegati_limite_file?: string;
  allegati_formati?: string[];
}>();  

const { generateRoute, hasPermission } = usePermission();
const puoCaricareAllegati = computed(() => hasPermission([Permission.CREATE_ATTACHMENTS_SEGNALAZIONI]));

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
  {
      title: trans('segnalazioni.breadcrumbs.list'), 
      href: route(generateRoute('segnalazioni.index'))
  },
  {
      title: trans('segnalazioni.breadcrumbs.new'),
      href: '#',
  }
]);

const pageGuides = computed(() => [
  {
    title: 'Descrizione Problema',
    description: 'Fornisci tutti i dettagli necessari per farci comprendere al meglio la situazione.',
    icon: AlertTriangle,
    colorVariant: 'blue' as const
  },
  {
    title: 'Luogo',
    description: 'Indica a quale condominio si riferisce questa segnalazione.',
    icon: Building2,
    colorVariant: 'amber' as const
  },
  {
    title: 'Privacy e Dettagli',
    description: 'Imposta la priorità ed eventuale livello di privacy del tuo messaggio.',
    icon: Lock,
    colorVariant: 'emerald' as const
  }
]);

const form = useForm({
    subject: '',
    description: '',
    priority: '',
    stato: '',
    condominio_id: '',
    is_private: false as boolean,
    allegati: [] as File[],
});

const erroreAllegati = computed(() => {
    const errs = form.errors as Record<string, string>;
    for (const [k, v] of Object.entries(errs)) {
        if (k === 'allegati' || k.startsWith('allegati.')) return v;
    }
    return undefined;
});

const submit = () => {
    form.post(route('user.segnalazioni.store'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset()
        }
    });
};
</script>

<template>
    <Head :title="trans('segnalazioni.header.new_ticket_head')" />
  
    <AppLayout>
      <div class="px-6 py-8 space-y-6">
        
        <PageHeaderGuide
            :page-title="trans('segnalazioni.header.new_ticket_title')"
            :page-subtitle="trans('segnalazioni.header.new_ticket_description')"
            :guides="pageGuides"
            :breadcrumbs="breadcrumbs"
            :video-url="null"
            :back-url="route(generateRoute('segnalazioni.index'))"
            :back-text="trans('segnalazioni.actions.back_to_list')"
        />

        <form @submit.prevent="submit" class="space-y-6">

            <Card class="border-dashed shadow-sm bg-slate-50/50 dark:bg-slate-900/20">
                <CardHeader class="pb-3 border-b border-dashed mb-4">
                    <CardTitle class="text-base font-semibold">{{ trans('segnalazioni.section.content_title') }}</CardTitle>
                    <CardDescription>{{ trans('segnalazioni.section.content_desc') }}</CardDescription>
                </CardHeader>
                <CardContent class="space-y-6">
                    <div class="grid grid-cols-1 gap-x-4 gap-y-4 sm:grid-cols-6">
                        
                        <div class="sm:col-span-6">
                            <Label for="subject">{{ trans('segnalazioni.label.object') }}</Label>
                            <Input 
                                id="subject" 
                                class="mt-1 block w-full bg-white dark:bg-slate-950"
                                v-model="form.subject" 
                                v-on:focus="form.clearErrors('subject')"
                                :placeholder="trans('segnalazioni.placeholder.object')" 
                            />
                            <InputError :message="form.errors.subject" />
                        </div>                           

                        <div class="sm:col-span-6">
                            <Label for="description">{{ trans('segnalazioni.label.description') }}</Label>
                            <Textarea 
                                id="description" 
                                class="mt-1 block w-full min-h-[200px] bg-white dark:bg-slate-950"
                                v-model="form.description" 
                                v-on:focus="form.clearErrors('description')"
                                :placeholder="trans('segnalazioni.placeholder.description')" 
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
                    <CardTitle class="text-base font-semibold">{{ trans('segnalazioni.section.location_title') }}</CardTitle>
                    <CardDescription>{{ 'Indica il condominio e decidi se nascondere questa segnalazione agli altri condomini.' }}</CardDescription>
                </CardHeader>
                <CardContent class="space-y-6">
                    <div class="grid grid-cols-1 gap-x-4 gap-y-4 sm:grid-cols-6 items-start">
                        
                        <div class="sm:col-span-3">
                            <Label for="condominio_id">{{ trans('segnalazioni.label.building') }}</Label>
                            <v-select 
                                id="condominio_id"
                                class="w-full premium-select bg-white dark:bg-slate-950 mt-1"
                                :options="condomini" 
                                label="label" 
                                v-model="form.condominio_id"
                                :placeholder="trans('segnalazioni.placeholder.building')"
                                @update:modelValue="form.clearErrors('condominio_id')" 
                                :reduce="(condominio: any) => condominio.value"
                            >
                              <template #no-options>{{ trans('segnalazioni.table.no_results') }}</template>
                            </v-select>
                            <InputError :message="form.errors.condominio_id" />
                        </div>

                        <div class="sm:col-span-3 pt-[2px]">
                            <Label class="invisible hidden sm:block">Privacy</Label>
                            <div class="flex items-center justify-between p-[11px] bg-white dark:bg-slate-950 border border-slate-200 dark:border-slate-800 rounded-lg shadow-sm mt-1">
                                <div class="flex items-center space-x-3">
                                    <Checkbox 
                                        id="is_private" 
                                        :checked="form.is_private"
                                        v-model="form.is_private" 
                                        @update:checked="(val: boolean) => form.is_private = val" 
                                    />
                                    <Label for="is_private" class="cursor-pointer font-medium text-sm text-slate-700 dark:text-slate-300">
                                        {{ trans('segnalazioni.label.private') }}
                                    </Label>
                                </div>
                                <HoverCard>
                                    <HoverCardTrigger as-child>
                                        <button type="button" class="text-slate-400 hover:text-primary outline-none">
                                            <Info class="w-4 h-4" />
                                        </button>
                                    </HoverCardTrigger>
                                    <HoverCardContent class="w-80 p-4 bg-white dark:bg-slate-900 border-slate-200 shadow-xl">
                                        <h4 class="text-sm font-bold mb-2">{{ trans('segnalazioni.label.private') }}</h4>
                                        <p class="text-xs text-slate-500 leading-relaxed">{{ trans('segnalazioni.tooltip.private') }}</p>
                                    </HoverCardContent>
                                </HoverCard>
                            </div>
                        </div>

                    </div>
                </CardContent>
            </Card>

            <Card class="border-dashed shadow-sm bg-slate-50/50 dark:bg-slate-900/20">
                <CardHeader class="pb-3 border-b border-dashed mb-4">
                    <CardTitle class="text-base font-semibold">{{ trans('segnalazioni.section.settings_title') }}</CardTitle>
                    <CardDescription>{{ trans('segnalazioni.section.settings_desc') }}</CardDescription>
                </CardHeader>
                <CardContent class="space-y-6">
                    <div class="grid grid-cols-1 gap-x-4 gap-y-4 sm:grid-cols-6">

                        <div class="sm:col-span-2">
                            <div class="flex items-center gap-2 min-h-[24px]">
                                <Label for="stato">{{ trans('segnalazioni.label.status') }}</Label>
                                <HoverCard>
                                    <HoverCardTrigger as-child>
                                        <button type="button" class="text-slate-400 hover:text-primary outline-none">
                                            <Info class="w-4 h-4" />
                                        </button>
                                    </HoverCardTrigger>
                                    <HoverCardContent class="w-80 p-4 bg-white dark:bg-slate-900 border-slate-200 shadow-xl">
                                        <h4 class="text-sm font-bold mb-2">{{ trans('segnalazioni.label.status') }}</h4>
                                        <p class="text-xs text-slate-500 leading-relaxed">{{ trans('segnalazioni.tooltip.status') }}</p>
                                    </HoverCardContent>
                                </HoverCard>
                            </div>
                            <v-select 
                                id="stato" 
                                class="w-full premium-select bg-white dark:bg-slate-950 mt-1"
                                :options="statoConstants" 
                                label="label" 
                                v-model="form.stato"
                                :placeholder="trans('segnalazioni.placeholder.status')"
                                @update:modelValue="form.clearErrors('stato')" 
                                :reduce="(stato: StatoType) => stato.value"
                            >
                              <template #no-options>{{ trans('segnalazioni.table.no_results') }}</template>
                                <template #option="{ label, icon }">
                                    <div class="flex items-center gap-2">
                                        <component :is="icon" class="w-4 h-4 text-muted-foreground" />
                                        <span>{{ trans(label) }}</span>
                                    </div>
                                </template>
                                <template #selected-option="{ label, icon }">
                                    <div v-if="label" class="flex items-center gap-2">
                                        <component :is="icon" class="w-4 h-4 text-muted-foreground" />
                                        <span>{{ trans(label) }}</span>
                                    </div>
                                </template>
                            </v-select>
                            <InputError :message="form.errors.stato" />
                        </div>

                        <div class="sm:col-span-2">
                            <div class="flex items-center gap-2 min-h-[24px]">
                                <Label for="priority">{{ trans('segnalazioni.label.priority') }}</Label>
                                <HoverCard>
                                    <HoverCardTrigger as-child>
                                        <button type="button" class="text-slate-400 hover:text-primary outline-none">
                                            <Info class="w-4 h-4" />
                                        </button>
                                    </HoverCardTrigger>
                                    <HoverCardContent class="w-80 p-4 bg-white dark:bg-slate-900 border-slate-200 shadow-xl">
                                        <h4 class="text-sm font-bold mb-2">{{ trans('segnalazioni.label.priority') }}</h4>
                                        <p class="text-xs text-slate-500 leading-relaxed">{{ trans('segnalazioni.tooltip.priority') }}</p>
                                    </HoverCardContent>
                                </HoverCard>
                            </div>
                            <v-select 
                                id="priority" 
                                class="w-full premium-select bg-white dark:bg-slate-950 mt-1"
                                :options="priorityConstants" 
                                label="label" 
                                v-model="form.priority"
                                :placeholder="trans('segnalazioni.placeholder.priority')"
                                @update:modelValue="form.clearErrors('priority')" 
                                :reduce="(priority: PriorityType) => priority.value"
                            >
                              <template #no-options>{{ trans('segnalazioni.table.no_results') }}</template>
                                <template #option="{ label, icon }">
                                    <div class="flex items-center gap-2">
                                        <component :is="icon" class="w-4 h-4 text-muted-foreground" />
                                        <span>{{ trans(label) }}</span>
                                    </div>
                                </template>
                                <template #selected-option="{ label, icon }">
                                    <div v-if="label" class="flex items-center gap-2">
                                        <component :is="icon" class="w-4 h-4 text-muted-foreground" />
                                        <span>{{ trans(label) }}</span>
                                    </div>
                                </template>
                            </v-select>
                            <InputError :message="form.errors.priority" />
                        </div>

                    </div>
                </CardContent>
            </Card>

            <div class="flex items-center justify-end gap-3">
                <Link
                    :href="route(generateRoute('segnalazioni.index'))"
                    class="inline-flex items-center justify-center h-9 px-6 rounded-md border border-input bg-background text-sm font-semibold hover:bg-accent hover:text-accent-foreground transition-all shadow-sm"
                >
                    {{ trans('segnalazioni.actions.cancel') }}
                </Link>

                <Button 
                    type="submit"
                    :disabled="form.processing" 
                    class="h-9 px-8 text-sm font-semibold shadow-md gap-2"
                >
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                    <Plus v-else class="h-4 w-4" />
                    {{ trans('segnalazioni.actions.save_ticket') }}
                </Button>
            </div>

        </form>

      </div>
    </AppLayout> 
</template>

<style src="vue-select/dist/vue-select.css"></style>