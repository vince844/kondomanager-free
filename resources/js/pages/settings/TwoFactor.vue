<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, Check, Copy, Download, Loader2, Lock, RefreshCw, ShieldAlert, X } from 'lucide-vue-next';
import { PinInputInput, PinInputRoot } from 'reka-ui';
import { trans } from 'laravel-vue-i18n';
import { Badge } from '@/components/ui/badge';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import TelaioSecondoIlRuolo from '@/layouts/TelaioSecondoIlRuolo.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { chiaveIntera } from '@/lib/portale/duePassaggi';
import { scaricaCodiciRecupero } from '@/lib/settings/profilo';
import { PULSANTE_CHIARO, PULSANTE_ROSSO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';

const props = withDefaults(
    defineProps<{
        confirmed?: boolean;
        // Quanti codici di recupero restano, mai i codici: si vedono solo nella risposta della conferma e di «Nuovi codici di recupero».
        codiciRimasti?: number;
        // Lo studio rende la verifica obbligatoria per chi entra nel pannello: la pagina lo dice e non offre di toglierla.
        obbligatoria?: boolean;
    }>(),
    {
        confirmed: false,
        codiciRimasti: 0,
        obbligatoria: false,
    },
);

const breadcrumbs = [
    {
        title: 'Verifica 2FA',
        href: '/settings/two-factor',
    },
];

const {
    confirmed,
    qrCodeSvg,
    secretKey,
    recoveryCodesList,
    codiciRimasti,
    copied,
    passcode,
    error,
    verifyStep,
    showModal,
    dimentica,
    rigenerazioneInCorso,
    rigenerazioneFallita,
    confirm,
    regenerateRecoveryCodes,
    disable,
    copyToClipboard,
} = useTwoFactorAuth(props.confirmed, props.codiciRimasti);

const pinValue = ref<string[]>([]);
const pinInputContainerRef = ref<HTMLElement | null>(null);
const disattivaAperta = ref(false);
const codiciCopiati = ref(false);
// Se il browser non dà gli appunti, la pagina lo dice sotto il pulsante invece di scrivere «Copiata».
const chiaveNonCopiata = ref(false);
const codiciNonCopiati = ref(false);

// Chi lascia la pagina, o ci torna con il tasto «indietro» del browser (che può rimetterla com'era, con i codici a video), non li ritrova. Si cancella solo
// la pagina che entra nella memoria del browser (`pagehide` con `persisted`) o che ne torna (`pageshow` con `persisted`): al telefono `pagehide` arriva
// anche quando si passa all'app dell'autenticatore per scrivere la chiave, e la finestra deve restare com'era; una pagina che si scarica davvero non torna,
// perché la risposta è `no-store`. Come nel portale (`FinestraDuePassaggi.vue`).
const allaPaginaInMemoria = (evento: Event) => {
    if ((evento as PageTransitionEvent).persisted) dimentica();
};
onMounted(() => {
    window.addEventListener('pagehide', allaPaginaInMemoria);
    window.addEventListener('pageshow', allaPaginaInMemoria);
});
onBeforeUnmount(() => {
    window.removeEventListener('pagehide', allaPaginaInMemoria);
    window.removeEventListener('pageshow', allaPaginaInMemoria);
});

// La chiave da scrivere a mano, intera, come nel portale: a pezzi sembrava più chiavi.
const chiaveDaScrivere = computed(() => chiaveIntera(secretKey.value));

// Quanti codici restano, con le parole giuste anche per 1 e per 0.
const fraseCodiciRimasti = computed(() => {
    if (codiciRimasti.value === 0) return 'Non ti resta nessun codice di recupero.';
    if (codiciRimasti.value === 1) return 'Ti resta 1 codice di recupero.';
    return `Ti restano ${codiciRimasti.value} codici di recupero.`;
});

const fattoCodici = computed(() => {
    if (codiciRimasti.value === 0) return 'Nessuno disponibile';
    if (codiciRimasti.value === 1) return '1 disponibile';
    return `${codiciRimasti.value} disponibili · uno per volta`;
});

const passiAttivazione = [
    {
        chiave: 'app',
        numero: 1,
        titolo: 'Installa un’app di autenticazione',
        testo: 'Google Authenticator, Microsoft Authenticator o un gestore di password con codici temporanei.',
    },
    {
        chiave: 'inquadra',
        numero: 2,
        titolo: 'Inquadra il codice QR',
        testo: 'Lo generiamo quando premi «Attiva», con la chiave manuale disponibile in alternativa.',
    },
    {
        chiave: 'conferma',
        numero: 3,
        titolo: 'Conferma con le 6 cifre e conserva i codici di recupero',
        testo: 'Da quel momento, dopo la password, servirà il codice temporaneo dell’app.',
    },
];

const pinComplete = (value: string[]) => {
    passcode.value = value.join('');
    confirm();
};

watch(
    () => passcode.value,
    (newValue: string) => {
        if (!newValue) {
            pinValue.value = [];
        }
    },
);

const vaiAlCodice = () => {
    verifyStep.value = true;
    nextTick(() => {
        const primoCampo = pinInputContainerRef.value?.querySelector('input');
        if (primoCampo) {
            primoCampo.focus();
        }
    });
};

const copiaTuttiCodici = async () => {
    if (recoveryCodesList.value.length === 0) {
        return;
    }
    const riuscita = await copyToClipboard(recoveryCodesList.value.join('\n'));
    codiciNonCopiati.value = !riuscita;
    if (!riuscita) {
        return;
    }
    codiciCopiati.value = true;
    setTimeout(() => {
        codiciCopiati.value = false;
    }, 1500);
};

const copiaLaChiave = async () => {
    chiaveNonCopiata.value = !(await copyToClipboard(chiaveDaScrivere.value));
};

const confermaDisattivazione = async () => {
    disattivaAperta.value = false;
    await disable();
};
</script>

<template>
    <TelaioSecondoIlRuolo :breadcrumbs="breadcrumbs" sfondo="grigio">
        <Head :title="trans('settings.two_factor.title')" />

        <SettingsLayout>
            <!-- Stato 2FA NON ATTIVA -->
            <div v-if="!confirmed" class="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] lg:items-start">
                <section data-riquadro="due-passaggi" class="min-w-0 rounded-xl border border-border bg-card">
                    <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-[18px] py-3.5 dark:border-slate-800">
                        <div class="min-w-0">
                            <h2 class="text-[15px] font-semibold text-foreground">
                                {{ trans('settings.two_factor.heading') }}
                            </h2>
                            <p class="mt-0.5 text-[13px] text-muted-foreground">
                                {{ trans('settings.two_factor.description') }}
                            </p>
                        </div>

                        <Badge
                            variant="outline"
                            data-campo="stato-2fa"
                            class="shrink-0 rounded-md border-amber-200 bg-amber-50 px-2 py-0.5 text-xs font-medium whitespace-nowrap text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-300"
                        >
                            {{ trans('settings.two_factor.disabled') }}
                        </Badge>
                    </div>

                    <div class="px-[18px] py-3.5">
                        <!-- Lo studio chiede la verifica a chi entra nel pannello (Coda 384): finché non è attiva, il pannello non si apre. -->
                        <div
                            v-if="props.obbligatoria"
                            data-test="due-fattori-obbligatoria"
                            class="mb-3 flex items-start gap-2.5 rounded-[10px] border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-[13px] text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200"
                        >
                            <ShieldAlert class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                            <p>{{ trans('settings.two_factor.obbligatoria_per_il_pannello') }}</p>
                        </div>
                        <div class="flex flex-col">
                            <div
                                v-for="passo in passiAttivazione"
                                :key="passo.chiave"
                                :data-passo="passo.chiave"
                                class="flex items-start gap-3 py-2.5 first:pt-0 last:pb-0"
                            >
                                <span
                                    aria-hidden="true"
                                    class="flex size-6 shrink-0 items-center justify-center rounded-full border-2 border-border text-xs font-bold text-muted-foreground tabular-nums"
                                >
                                    {{ passo.numero }}
                                </span>
                                <div class="min-w-0">
                                    <p class="text-[13.5px] font-semibold text-foreground">
                                        {{ passo.titolo }}
                                    </p>
                                    <p class="mt-0.5 text-[13px] text-muted-foreground">
                                        {{ passo.testo }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-[18px] py-2.5 dark:border-slate-800">
                        <span class="text-xs text-muted-foreground">
                            Se la conferma della password scade dopo 15 minuti, te la chiediamo sul posto.
                        </span>
                        <button type="button" :class="PULSANTE_SCURO" data-azione="attiva-2fa" @click="showModal = true">
                            {{ trans('settings.two_factor.enable') }}
                        </button>
                    </div>
                </section>

                <section class="min-w-0 rounded-xl border border-border bg-card">
                    <div class="border-b border-slate-100 px-[18px] py-3.5 dark:border-slate-800">
                        <h2 class="text-[15px] font-semibold text-foreground">
                            Protezione dello studio
                        </h2>
                        <p class="mt-0.5 text-[13px] text-muted-foreground">
                            Perché conviene attivarla su questo account.
                        </p>
                    </div>

                    <div class="space-y-3 px-[18px] py-3.5 text-[13px] text-slate-700 dark:text-slate-300">
                        <p>{{ trans('settings.two_factor.intro') }}</p>

                        <div class="flex items-start gap-2.5 rounded-[10px] border border-border bg-muted/40 px-3.5 py-2.5 text-xs text-muted-foreground">
                            <Lock class="mt-0.5 size-4 shrink-0 text-foreground" aria-hidden="true" />
                            <p>
                                Questa pagina è protetta dalla conferma password recente (15 minuti) perché gestisce il segreto e i codici di recupero.
                            </p>
                        </div>

                        <div class="space-y-1 pt-1 text-xs">
                            <p class="font-medium text-foreground">{{ trans('settings.two_factor.download_app') }}</p>
                            <div class="flex flex-wrap gap-x-4 gap-y-1">
                                <a
                                    href="https://play.google.com/store/apps/details?id=com.google.android.apps.authenticator2"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="font-medium text-foreground underline underline-offset-3 hover:opacity-80"
                                >
                                    {{ trans('settings.two_factor.store_android') }}
                                </a>
                                <a
                                    href="https://apps.apple.com/app/google-authenticator/id388497605"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="font-medium text-foreground underline underline-offset-3 hover:opacity-80"
                                >
                                    {{ trans('settings.two_factor.store_ios') }}
                                </a>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Modale attivazione 2FA (standard decisione 608) -->
                <Dialog :open="showModal" @update:open="showModal = $event">
                    <DialogContent
                        data-finestra="attiva-2fa"
                        class="top-[8vh] flex max-h-[85vh] translate-y-0 flex-col gap-0 overflow-hidden p-0 sm:max-w-[580px]"
                    >
                        <DialogHeader class="border-b border-slate-100 px-5 pt-4 pr-12 pb-3 text-left dark:border-slate-800">
                            <DialogTitle>
                                {{
                                    !verifyStep
                                        ? trans('settings.two_factor.dialog_title_enable')
                                        : trans('settings.two_factor.dialog_title_verify')
                                }}
                            </DialogTitle>
                            <DialogDescription class="text-[13px] text-muted-foreground">
                                {{
                                    !verifyStep
                                        ? trans('settings.two_factor.dialog_desc_enable')
                                        : trans('settings.two_factor.dialog_desc_verify')
                                }}
                            </DialogDescription>
                        </DialogHeader>

                        <!-- Passo 1: QR + chiave manuale -->
                        <template v-if="!verifyStep">
                            <div class="min-h-0 flex-1 space-y-5 overflow-y-auto px-5 py-4">
                                <div class="grid items-start gap-4 sm:grid-cols-[auto_minmax(0,1fr)]">
                                    <div class="mx-auto flex size-44 items-center justify-center rounded-xl border border-border bg-white p-2.5 sm:mx-0">
                                        <div v-if="!qrCodeSvg" class="flex items-center justify-center text-muted-foreground">
                                            <Loader2 class="size-6 animate-spin" aria-hidden="true" />
                                        </div>
                                        <img
                                            v-else
                                            :src="'data:image/svg+xml;base64,' + qrCodeSvg"
                                            alt="Codice QR per la verifica in due passaggi"
                                            class="size-full"
                                        />
                                    </div>

                                    <div class="flex flex-col text-[13px]">
                                        <div class="flex items-start gap-2.5 py-1.5">
                                            <span class="flex size-5 shrink-0 items-center justify-center rounded-full border border-border text-xs font-bold text-muted-foreground tabular-nums">1</span>
                                            <p class="text-slate-700 dark:text-slate-300">Apri Google Authenticator, Microsoft Authenticator o il tuo gestore password.</p>
                                        </div>
                                        <div class="flex items-start gap-2.5 py-1.5">
                                            <span class="flex size-5 shrink-0 items-center justify-center rounded-full border border-border text-xs font-bold text-muted-foreground tabular-nums">2</span>
                                            <p class="text-slate-700 dark:text-slate-300">Scegli «Scansiona un codice QR» e inquadra il riquadro a fianco.</p>
                                        </div>
                                        <div class="flex items-start gap-2.5 py-1.5">
                                            <span class="flex size-5 shrink-0 items-center justify-center rounded-full border border-border text-xs font-bold text-muted-foreground tabular-nums">3</span>
                                            <p class="text-slate-700 dark:text-slate-300">Premi «{{ trans('settings.two_factor.continue') }}» per inserire il codice a 6 cifre.</p>
                                        </div>
                                    </div>
                                </div>

                                <div class="border-t border-slate-100 pt-4 dark:border-slate-800">
                                    <p class="mb-2 text-xs font-semibold text-muted-foreground">
                                        {{ trans('settings.two_factor.manual_code') }}
                                    </p>

                                    <div v-if="!secretKey" class="flex items-center gap-2 text-xs text-muted-foreground">
                                        <Loader2 class="size-4 animate-spin" aria-hidden="true" />
                                        <span>Preparazione chiave in corso...</span>
                                    </div>
                                    <div v-else class="flex flex-col items-start gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                                        <!-- La chiave in un riquadro solo, come nel portale e come la si scrive nell'app. Un clic la seleziona
                                             tutta; se non sta su una riga va a capo dove serve. -->
                                        <div
                                            data-chiave
                                            class="max-w-full rounded-md border border-border bg-muted/50 px-2.5 py-1 text-sm font-semibold tracking-wider break-all text-foreground tabular-nums select-all"
                                        >{{ chiaveDaScrivere }}</div>
                                        <button type="button" :class="PULSANTE_CHIARO" data-azione="copia-chiave" @click="copiaLaChiave">
                                            <Check v-if="copied" class="size-3.5 text-emerald-600" aria-hidden="true" />
                                            <Copy v-else class="size-3.5" aria-hidden="true" />
                                            <span>{{ copied ? 'Copiata' : 'Copia chiave' }}</span>
                                        </button>
                                    </div>
                                    <p v-if="chiaveNonCopiata" data-campo="copia-chiave-fallita" class="mt-1.5 text-xs text-muted-foreground">
                                        Copia non riuscita: seleziona la chiave e copiala a mano.
                                    </p>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-slate-50/70 px-5 py-3 dark:bg-slate-900/60">
                                <span class="text-xs text-muted-foreground">
                                    Passo 1 di 2 · <b class="font-semibold text-foreground">Inquadra il codice</b>
                                </span>
                                <div class="flex items-center gap-2">
                                    <button type="button" :class="PULSANTE_SCURO" :disabled="!qrCodeSvg" @click="vaiAlCodice">
                                        <span>{{ trans('settings.two_factor.continue') }}</span>
                                        <ArrowRight class="size-3.5 shrink-0" aria-hidden="true" />
                                    </button>
                                    <button type="button" :class="PULSANTE_CHIARO" @click="showModal = false">
                                        <X class="size-3.5 shrink-0" aria-hidden="true" />
                                        <span>Annulla</span>
                                    </button>
                                </div>
                            </div>
                        </template>

                        <!-- Passo 2: codice 6 cifre -->
                        <template v-else>
                            <div ref="pinInputContainerRef" class="min-h-0 flex-1 overflow-y-auto px-5 py-6 text-center">
                                <p class="mx-auto max-w-sm text-[13px] text-muted-foreground">
                                    Scrivi le 6 cifre che l’app mostra accanto a KondoManager. Cambiano ogni 30 secondi.
                                </p>

                                <div class="mt-4 flex flex-col items-center gap-3">
                                    <PinInputRoot
                                        id="otp"
                                        v-model="pinValue"
                                        placeholder="·"
                                        class="flex items-center gap-2"
                                        @complete="pinComplete"
                                    >
                                        <PinInputInput
                                            v-for="(id, index) in 6"
                                            :key="id"
                                            :index="index"
                                            class="h-12 w-10 rounded-lg border border-border bg-card text-center text-xl font-bold text-foreground tabular-nums shadow-2xs outline-none focus:border-foreground focus:ring-2 focus:ring-ring/20 sm:w-11"
                                        />
                                    </PinInputRoot>

                                    <p v-if="error" class="text-xs font-medium text-destructive">
                                        {{ error }}
                                    </p>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-slate-50/70 px-5 py-3 dark:bg-slate-900/60">
                                <span class="text-xs text-muted-foreground">
                                    Passo 2 di 2 · <b class="font-semibold text-foreground">Codice dell’app</b>
                                </span>
                                <div class="flex items-center gap-2">
                                    <button type="button" :class="PULSANTE_SCURO" :disabled="!pinValue || pinValue.length < 6" @click="confirm">
                                        <Check class="size-3.5 shrink-0" aria-hidden="true" />
                                        <span>{{ trans('settings.two_factor.confirm') }}</span>
                                    </button>
                                    <button type="button" :class="PULSANTE_CHIARO" @click="verifyStep = false">
                                        <ArrowLeft class="size-3.5 shrink-0" aria-hidden="true" />
                                        <span>{{ trans('settings.two_factor.back') }}</span>
                                    </button>
                                </div>
                            </div>
                        </template>
                    </DialogContent>
                </Dialog>
            </div>

            <!-- Stato 2FA ATTIVA -->
            <div v-else class="flex flex-col gap-4">
                <section data-riquadro="due-passaggi" class="min-w-0 rounded-xl border border-border bg-card">
                    <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-[18px] py-3.5 dark:border-slate-800">
                        <div class="min-w-0">
                            <h2 class="text-[15px] font-semibold text-foreground">
                                {{ trans('settings.two_factor.heading') }}
                            </h2>
                            <p class="mt-0.5 text-[13px] text-muted-foreground">
                                {{ trans('settings.two_factor.enabled_description') }}
                            </p>
                        </div>

                        <Badge
                            variant="outline"
                            data-campo="stato-2fa"
                            class="shrink-0 rounded-md border-emerald-200 bg-emerald-50 px-2 py-0.5 text-xs font-medium whitespace-nowrap text-emerald-700 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-300"
                        >
                            {{ trans('settings.two_factor.enabled') }}
                        </Badge>
                    </div>

                    <div class="px-[18px] py-3.5">
                        <div data-fatti class="grid grid-cols-1 gap-y-3 sm:grid-cols-3 sm:gap-y-0">
                            <div data-fatto="stato" class="min-w-0 sm:py-0.5 sm:pr-4">
                                <div class="text-xs text-muted-foreground">Stato</div>
                                <div class="mt-[3px] text-sm font-semibold text-foreground">
                                    {{ trans('settings.two_factor.enabled') }}
                                </div>
                            </div>

                            <div data-fatto="accesso" class="min-w-0 sm:border-l sm:border-slate-100 sm:px-4 sm:py-0.5 dark:sm:border-slate-800">
                                <div class="text-xs text-muted-foreground">A ogni accesso</div>
                                <div class="mt-[3px] text-sm font-semibold text-foreground">
                                    Password e codice dall’app
                                </div>
                            </div>

                            <div data-fatto="codici" class="min-w-0 sm:border-l sm:border-slate-100 sm:pl-4 sm:py-0.5 dark:sm:border-slate-800">
                                <div class="text-xs text-muted-foreground">Codici di recupero</div>
                                <div class="mt-[3px] text-sm font-semibold text-foreground tabular-nums">
                                    {{ fattoCodici }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-[18px] py-2.5 dark:border-slate-800">
                        <!-- Obbligatoria per lo studio: la verifica non si toglie, e la pagina non offre di farlo. -->
                        <span v-if="props.obbligatoria" data-test="due-fattori-non-disattivabile" class="text-xs text-muted-foreground">
                            {{ trans('settings.two_factor.disattivazione_bloccata') }}
                        </span>
                        <template v-else>
                            <span class="text-xs text-muted-foreground">
                                Se disattivi la verifica in due passaggi ricevi un’email di conferma e i codici di recupero smettono di valere.
                            </span>
                            <button
                                type="button"
                                data-azione="apri-disattiva-2fa"
                                class="inline-flex min-h-8 cursor-pointer items-center rounded-lg border border-destructive/40 px-3 text-[13px] font-medium whitespace-nowrap text-destructive transition-colors hover:bg-destructive/10"
                                @click="disattivaAperta = true"
                            >
                                {{ trans('settings.two_factor.disable') }}
                            </button>
                        </template>
                    </div>
                </section>

                <!-- Card codici di recupero. I codici sono in pagina solo dopo la conferma o «Nuovi codici di recupero», finché non si lascia la
                     pagina; prima, il riquadro dice quanti ne restano. -->
                <section data-riquadro="codici-recupero" class="min-w-0 rounded-xl border border-border bg-card">
                    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-[18px] py-3.5 dark:border-slate-800">
                        <div class="min-w-0">
                            <h2 class="text-[15px] font-semibold text-foreground">
                                {{ trans('settings.two_factor.recovery_codes_title') }}
                            </h2>
                            <p class="mt-0.5 text-[13px] text-muted-foreground">
                                {{ trans('settings.two_factor.recovery_codes_desc') }}
                            </p>
                        </div>

                        <div class="flex flex-col items-end gap-1.5">
                            <button
                                type="button"
                                :class="PULSANTE_CHIARO"
                                data-azione="rigenera-codici"
                                :disabled="rigenerazioneInCorso"
                                :aria-busy="rigenerazioneInCorso"
                                @click="regenerateRecoveryCodes()"
                            >
                                <Loader2 v-if="rigenerazioneInCorso" class="size-3.5 animate-spin" aria-hidden="true" />
                                <RefreshCw v-else class="size-3.5" aria-hidden="true" />
                                <span>{{ trans('settings.two_factor.regenerate_codes') }}</span>
                            </button>
                            <p v-if="rigenerazioneFallita" data-campo="rigenerazione-fallita" role="alert" class="text-xs text-destructive">
                                Non sono arrivati i codici nuovi: riprova tra poco.
                            </p>
                        </div>
                    </div>

                    <div class="px-[18px] py-4">
                        <div
                            v-if="recoveryCodesList.length === 0"
                            data-campo="codici-rimasti"
                            :class="[
                                'flex items-start gap-2.5 rounded-[10px] border px-3.5 py-2.5 text-[13px]',
                                codiciRimasti === 0
                                    ? 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200'
                                    : 'border-border bg-muted/40 text-muted-foreground',
                            ]"
                        >
                            <ShieldAlert v-if="codiciRimasti === 0" class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                            <Lock v-else class="mt-0.5 size-4 shrink-0 text-foreground" aria-hidden="true" />
                            <div class="space-y-1">
                                <p>
                                    <b class="font-semibold tabular-nums" :class="codiciRimasti === 0 ? '' : 'text-foreground'">{{ fraseCodiciRimasti }}</b>
                                    <template v-if="codiciRimasti > 0"> Non li mostriamo più: li hai visti quando li hai fatti.</template>
                                    <template v-else> Se perdi il telefono, non hai un altro modo per entrare.</template>
                                </p>
                                <!-- Prima del clic: i codici nuovi annullano quelli di prima, e arriva un'email. -->
                                <p v-if="codiciRimasti > 0">
                                    Se non li trovi, premi «{{ trans('settings.two_factor.regenerate_codes') }}»: ne ricevi otto, quelli di prima smettono di valere e ti mandiamo un’email.
                                </p>
                                <p v-else>
                                    Con «{{ trans('settings.two_factor.regenerate_codes') }}» ne ricevi otto e ti mandiamo un’email.
                                </p>
                            </div>
                        </div>

                        <div v-else data-codici-recupero class="space-y-3">
                            <div
                                role="status"
                                class="flex items-start gap-2.5 rounded-[10px] border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-[13px] text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200"
                            >
                                <ShieldAlert class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                                <p>
                                    <b class="font-semibold">Si vedono solo adesso:</b> quando lasci la pagina non li mostriamo più. Copiali o scaricali, e tienili fuori dal telefono: stampati, o nel gestore delle password.
                                </p>
                            </div>

                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                <div
                                    v-for="(code, index) in recoveryCodesList"
                                    :key="index"
                                    class="rounded-lg border border-border bg-muted/40 px-3 py-2 text-center text-sm font-semibold tracking-wider text-foreground tabular-nums"
                                >
                                    {{ code }}
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                                <span data-campo="avviso-nuovi-codici" class="text-xs text-muted-foreground">
                                    Ognuno vale una volta. Se premi di nuovo «{{ trans('settings.two_factor.regenerate_codes') }}», questi {{ recoveryCodesList.length }} smettono di valere e ti mandiamo un’altra email.
                                </span>
                                <div class="flex items-center gap-2">
                                    <button type="button" :class="PULSANTE_CHIARO" data-azione="copia-codici" @click="copiaTuttiCodici">
                                        <Check v-if="codiciCopiati" class="size-3.5 text-emerald-600" aria-hidden="true" />
                                        <Copy v-else class="size-3.5" aria-hidden="true" />
                                        <span>{{ codiciCopiati ? 'Copiati' : 'Copia tutti' }}</span>
                                    </button>
                                    <button type="button" :class="PULSANTE_CHIARO" data-azione="scarica-codici" @click="scaricaCodiciRecupero(recoveryCodesList)">
                                        <Download class="size-3.5" aria-hidden="true" />
                                        <span>Scarica .txt</span>
                                    </button>
                                </div>
                            </div>
                            <p v-if="codiciNonCopiati" data-campo="copia-codici-fallita" class="text-xs text-muted-foreground">
                                Copia non riuscita: usa «Scarica .txt», o selezionali e copiali a mano.
                            </p>
                        </div>
                    </div>
                </section>

                <!-- Modale di conferma disattivazione 2FA -->
                <Dialog :open="disattivaAperta" @update:open="disattivaAperta = $event">
                    <DialogContent
                        data-finestra="disattiva-2fa"
                        class="top-[8vh] flex max-h-[85vh] translate-y-0 flex-col gap-0 overflow-hidden p-0 sm:max-w-[480px]"
                    >
                        <DialogHeader class="border-b border-slate-100 px-5 pt-4 pr-12 pb-3 text-left dark:border-slate-800">
                            <DialogTitle>
                                {{ trans('settings.two_factor.disable') }}
                            </DialogTitle>
                            <DialogDescription class="text-[13px] text-muted-foreground">
                                Da questo momento accederai solo con email e password, e i codici di recupero non varranno più.
                            </DialogDescription>
                        </DialogHeader>

                        <div class="px-5 py-4">
                            <div class="flex items-start gap-2.5 rounded-[10px] border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-[13px] text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200">
                                <ShieldAlert class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                                <p>
                                    Il tuo account dello studio sarà meno protetto. Se la conferma password è scaduta, verrà richiesta prima di completare l’operazione.
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-slate-50/70 px-5 py-3 dark:bg-slate-900/60">
                            <span class="text-xs text-muted-foreground">Ti invieremo un’email di conferma.</span>
                            <div class="flex items-center gap-2">
                                <button type="button" :class="PULSANTE_ROSSO" data-azione="conferma-disattiva-2fa" @click="confermaDisattivazione">
                                    <span>{{ trans('settings.two_factor.disable') }}</span>
                                </button>
                                <button type="button" :class="PULSANTE_CHIARO" @click="disattivaAperta = false">
                                    <X class="size-3.5 shrink-0" aria-hidden="true" />
                                    <span>Annulla</span>
                                </button>
                            </div>
                        </div>
                    </DialogContent>
                </Dialog>
            </div>
        </SettingsLayout>
    </TelaioSecondoIlRuolo>
</template>
