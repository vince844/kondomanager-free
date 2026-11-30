<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup>
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, useForm, Link, router } from '@inertiajs/vue3';
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Copy, RefreshCw, AlertTriangle, CheckCircle, Clock, Mail } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { Card, CardContent } from '@/components/ui/card';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { trans } from 'laravel-vue-i18n';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import CronSetupGuide from '@/components/guides/CronSetupGuide.vue';
import { conCheCosaGira, daQuando, quantoFa } from '@/lib/pianificatore/avvisoDelPianificatore';

const props = defineProps({
    enabled: Boolean,
    webhookUrl: String,
    allowedIps: Array,
    lastHeartbeat: Number,
    lastHeartbeatSource: String,
    // Lo stato dal lettore unico (`StatoDelPianificatore::perLaPagina()`): la stessa misura della dashboard.
    stato: { type: Object, default: () => ({}) },
});

const form = useForm({
    enabled: props.enabled,
});

const breadcrumbs = computed(() => [
  {
    title: trans('impostazioni.label.settings'),
    href: '/impostazioni',
  },
  {
    title: trans('impostazioni.header.cron_settings_title'),
    href: '/impostazioni/cron',
  },
]);

/** Niente card che descrivono: in testa una fila sola, quella dello stato. Le spiegazioni sono nella guida che si apre di lato. */
const pageGuides = [];

const copied = ref(false);
const isRegenerateDialogOpen = ref(false);
const mostraGuida = ref(false);

const toggleEnabled = () => {
    form.post(route('impostazioni.cron.update'), {
        preserveScroll: true,
    });
};

const openRegenerateDialog = () => {
    isRegenerateDialogOpen.value = true;
};

const regenerateToken = () => {
    useForm({}).post(route('impostazioni.cron.regenerate'));
    isRegenerateDialogOpen.value = false;
};

const copyToClipboard = () => {
    navigator.clipboard.writeText(props.webhookUrl);
    copied.value = true;
    setTimeout(() => copied.value = false, 2000);
};

const currentTime = ref(Math.floor(Date.now() / 1000));
let timeInterval = null;
let pollInterval = null;

onMounted(() => {
    timeInterval = setInterval(() => {
        currentTime.value = Math.floor(Date.now() / 1000);
    }, 1000);

    pollInterval = setInterval(() => {
        router.reload({
            only: ['lastHeartbeat', 'lastHeartbeatSource', 'stato'],
            preserveScroll: true,
            preserveState: true,
        });
    }, 15000);
});

onUnmounted(() => {
    if (timeInterval) clearInterval(timeInterval);
    if (pollInterval) clearInterval(pollInterval);
});

// Le tre card dello stato, con la misura unica del server: vivo sotto i 10 minuti, arretrato oltre i 15.
const adesso = computed(() => new Date(currentTime.value * 1000));
const daData = (iso) => (iso ? new Date(iso) : null);

const cardDelPianificatore = computed(() => {
    if (props.stato.vivo) {
        const conChe = conCheCosaGira(props.stato.sorgente ?? null);
        const giro = quantoFa(daData(props.stato.battito) ?? adesso.value, adesso.value);

        return { valore: 'Attivo', nota: `ultimo giro ${giro}${conChe ? `, ${conChe}` : ''}` };
    }
    // Con il pianificatore interno acceso il server non lo dice fermo: gira a ogni pagina di chi lavora.
    if (props.stato.pianificatore_interno) return { valore: 'Attivo', nota: 'parte alla prossima pagina che apri (pianificatore interno)' };

    const ultimo = daData(props.stato.ultimo_battito ?? props.stato.battito);

    return { valore: 'Fermo', nota: ultimo ? `ultimo giro ${quantoFa(ultimo, adesso.value)}` : 'non ha mai girato' };
});

const cardDeiLavori = computed(() => {
    const quanti = Number(props.stato.lavori_in_attesa ?? 0);
    if (quanti === 0) return { quanti, nota: 'niente è rimasto indietro' };

    const uno = quanti === 1;
    const vecchio = daData(props.stato.lavoro_piu_vecchio);
    const piuVecchio = vecchio ? `; il più vecchio ${daQuando(vecchio, adesso.value)}` : '';
    if (!props.stato.vivo && !props.stato.pianificatore_interno) {
        return { quanti, nota: `${uno ? 'aspetta' : 'aspettano'} il pianificatore, che non gira${piuVecchio}` };
    }
    if (props.stato.arretrato) return { quanti, nota: `${uno ? 'aspetta da tempo: non parte' : 'aspettano da tempo: non partono'}${piuVecchio}` };

    return { quanti, nota: uno ? 'parte fra poco' : 'partono fra poco' };
});

const cardDelleEmailFerme = computed(() => {
    const quanti = Number(props.stato.email_ferme ?? 0);
    if (quanti === 0) return { quanti, nota: 'nessuna email ferma' };
    const dal = daData(props.stato.email_ferme_dal);

    return { quanti, nota: `da decidere nell'Action inbox${dal ? `, ${daQuando(dal, adesso.value)}` : ''}` };
});

/** Lo zero in grigio: non c'è niente da fare. */
const coloreDelNumero = (quanti) => (quanti === 0 ? 'text-slate-400 dark:text-slate-500' : 'text-slate-900 dark:text-white');
</script>

<template>
    <AppLayout :breadcrumbs="[]">
        <Head :title="trans('impostazioni.header.cron_settings_title')" />

        <div class="px-4 py-6 space-y-6">
            <PageHeaderGuide
                :page-title="trans('impostazioni.header.cron_settings_title')"
                :page-subtitle="trans('impostazioni.header.cron_settings_description')"
                :guides="pageGuides"
                :breadcrumbs="breadcrumbs"
                back-url="/impostazioni"
                :back-text="trans('impostazioni.label.settings')"
                has-text-guide
                text-guide-title="Guida"
                @open-text-guide="mostraGuida = true"
            />

            <!-- Le card in alto: lo stato di adesso, riletto ogni 15 secondi. -->
            <div class="grid gap-3 sm:grid-cols-3" data-testid="stato-del-pianificatore">
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 dark:border-slate-800 dark:bg-slate-950" data-card="pianificatore">
                    <p class="flex items-center gap-1.5 text-xs font-semibold text-slate-500 dark:text-slate-400"><RefreshCw class="h-3.5 w-3.5" aria-hidden="true" /> Pianificatore</p>
                    <p class="mt-1 text-lg font-bold" :class="cardDelPianificatore.valore === 'Fermo' ? 'text-amber-700 dark:text-amber-400' : 'text-slate-900 dark:text-white'" data-valore>{{ cardDelPianificatore.valore }}</p>
                    <p class="text-xs text-slate-600 dark:text-slate-400">{{ cardDelPianificatore.nota }}</p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 dark:border-slate-800 dark:bg-slate-950" data-card="lavori">
                    <p class="flex items-center gap-1.5 text-xs font-semibold text-slate-500 dark:text-slate-400"><Clock class="h-3.5 w-3.5" aria-hidden="true" /> Lavori in attesa</p>
                    <p class="mt-1 text-lg font-bold tabular-nums" :class="coloreDelNumero(cardDeiLavori.quanti)" data-valore>{{ cardDeiLavori.quanti }}</p>
                    <p class="text-xs text-slate-600 dark:text-slate-400">{{ cardDeiLavori.nota }}</p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 dark:border-slate-800 dark:bg-slate-950" data-card="email">
                    <p class="flex items-center gap-1.5 text-xs font-semibold text-slate-500 dark:text-slate-400"><Mail class="h-3.5 w-3.5" aria-hidden="true" /> Email ferme</p>
                    <p class="mt-1 text-lg font-bold tabular-nums" :class="coloreDelNumero(cardDelleEmailFerme.quanti)" data-valore>{{ cardDelleEmailFerme.quanti }}</p>
                    <p class="text-xs text-slate-600 dark:text-slate-400">{{ cardDelleEmailFerme.nota }}</p>
                </div>
            </div>

            <Card class="border shadow-none p-4">
                <CardContent class="space-y-4 p-0">
                    
                    <!-- TOGGLE SCHEDULER -->
                    <div class="flex flex-row items-center justify-between gap-4 border rounded-lg p-4">
                        <div class="flex-1">
                            <label class="block text-sm font-medium leading-none mb-1">
                                {{ trans('impostazioni.dialogs.enable_external_scheduler_title') }}
                            </label>
                            <p class="text-sm text-muted-foreground">
                                {{ trans('impostazioni.dialogs.enable_external_scheduler_description') }}
                            </p>
                        </div>
                        
                        <Switch 
                            v-model="form.enabled" 
                            @update:model-value="toggleEnabled"
                        />
                    </div>

                    <!-- WEBHOOK URL -->
                    <div v-if="props.enabled" class="flex flex-col gap-4 border rounded-lg p-4">
                        <div class="flex-1">
                            <div class="flex items-center justify-between mb-2">
                                <label class="block text-sm font-medium leading-none">
                                    {{ trans('impostazioni.dialogs.webhook_url_title') }}
                                </label>
                                <span class="text-xs text-orange-700 bg-orange-50 border border-orange-200 dark:border-orange-900 dark:text-orange-300 dark:bg-orange-900/30 px-2 py-px rounded-md">
                                    {{ trans('impostazioni.dialogs.webhook_url_badge') }}
                                </span>
                            </div>
                            <p class="text-sm text-muted-foreground mb-3">
                                {{ trans('impostazioni.dialogs.webhook_url_description') }}
                            </p>
                        </div>
                        
                        <div class="flex gap-2">
                            <input 
                                readonly 
                                :value="props.webhookUrl" 
                                class="flex-1 text-sm bg-background border border-input rounded-md px-3 py-2 text-muted-foreground focus:outline-none focus:ring-2 focus:ring-ring"
                            />
                            <Button 
                                variant="outline" 
                                @click="copyToClipboard"
                                :title="trans('impostazioni.actions.copy_url')"
                            >
                                <CheckCircle v-if="copied" class="h-4 w-4 text-green-500" />
                                <Copy v-else class="h-4 w-4" />
                            </Button>
                            <Button 
                                variant="destructive" 
                                size="icon" 
                                @click="openRegenerateDialog" 
                                :title="trans('impostazioni.actions.regenerate_token')"
                            >
                                <RefreshCw class="h-4 w-4" />
                            </Button>
                        </div>
                    </div>

                    <!-- SECURITY WARNING -->
                    <div class="flex items-start gap-3 p-4 bg-blue-50 dark:bg-blue-900/20 rounded-lg text-blue-800 dark:text-blue-200 text-sm border border-blue-200 dark:border-blue-800">
                        <AlertTriangle class="h-5 w-5 shrink-0 mt-0.5" />
                        <div>
                            <p class="font-semibold mb-1">
                                {{ trans('impostazioni.dialogs.security_warning_title') }}
                            </p>
                            <p class="text-blue-700 dark:text-blue-300">
                                {{ trans('impostazioni.dialogs.security_warning_description') }}
                            </p>
                        </div>
                    </div>

                </CardContent>
            </Card>
        </div>

        <ConfirmDialog
            v-model:modelValue="isRegenerateDialogOpen"
            :title="trans('impostazioni.actions.regenerate_token')"
            :description="trans('impostazioni.confirmations.regenerate_token')"
            @confirm="regenerateToken"
        />
    </AppLayout>

    <CronSetupGuide v-model:open="mostraGuida" />
</template>