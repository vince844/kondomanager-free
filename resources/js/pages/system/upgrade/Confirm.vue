<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup>
/**
 * La pagina che aggiorna il database dopo i file. Resta a sé, senza la cornice del programma: qui i file sono già nuovi e il database no.
 * Nella forma della pagina «Esito del ripristino»: il logo sopra, la card stretta con l'icona e il titolo, la copia del database come una riga
 * delle impostazioni con l'interruttore a destra, i riquadri grigi da leggere e il pulsante nero in fondo.
 */
import NotaDiLicenza from '@/components/NotaDiLicenza.vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { ref, computed } from 'vue';
import { useForm, Link } from '@inertiajs/vue3';
import axios from 'axios';
import { Switch } from '@/components/ui/switch';
import { Checkbox } from '@/components/ui/checkbox';
import { AlertTriangle, Loader2, CheckCircle2, Database, Info, ShieldCheck } from 'lucide-vue-next';
import { PULSANTE_NERO } from '@/components/impostazioni/caselle/classi';

const props = defineProps({
    currentVersion: String,
    newVersion: String,
    needsUpgrade: Boolean,
    canBackup: Boolean,
    paginaDiAttesa: Boolean,
    errors: Object,
});

const form = useForm({});

// Backup di sicurezza pre-aggiornamento: attivo di default (se possibile).
const doBackup = ref(props.canBackup);
const acknowledgeNoBackup = ref(false);

// Fasi locali: idle → backing_up (backup a step) → migrating (form.post run)
const phase = ref('idle');
const backupPercent = ref(0);
const backupError = ref(null);

const BACKUP_RUNNING = ['pending', 'dumping_database', 'archiving_files', 'finalizing'];
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

// Si può procedere se: il backup automatico non è disponibile (non c'è nulla a
// cui rinunciare — la pagina chiede una copia dal pannello hosting), oppure lo
// si sta facendo, oppure si è confermato esplicitamente di procedere senza
// (attrito voluto per l'amministratore distratto).
//
// Il primo ramo NON è ridondante: la conferma esplicita vive dentro il blocco
// v-if="canBackup", quindi quando il backup non è disponibile non è nemmeno
// renderizzata e non potrebbe mai diventare true. Senza quel ramo il pulsante
// resterebbe disabilitato per sempre, murando ogni aggiornamento che parte da
// una versione priva dell'infrastruttura backup.
const canProceed = computed(() =>
    phase.value === 'idle' && (!props.canBackup || doBackup.value || acknowledgeNoBackup.value)
);

const buttonLabel = computed(() => {
    if (phase.value === 'backing_up') return `Copia del database… ${backupPercent.value}%`;
    if (phase.value === 'migrating') return 'Aggiornamento in corso…';
    return 'Aggiorna il database';
});

async function runSafetyBackup() {
    backupError.value = null;
    backupPercent.value = 0;

    const { data } = await axios.post(route('system.upgrade.backup'));
    let backup = data.backup;

    while (BACKUP_RUNNING.includes(backup.status)) {
        const res = await axios.post(route('system.upgrade.backup.step', backup.uuid));
        backup = res.data.backup;
        backupPercent.value = backup.percent ?? 0;
        if (backup.status === 'failed') {
            throw new Error(backup.error || 'La copia del database non è riuscita.');
        }
        if (BACKUP_RUNNING.includes(backup.status)) await sleep(600);
    }
}

async function startUpgrade() {
    // Ramo senza backup (confermato): vai diritto alle migrazioni.
    if (!doBackup.value || !props.canBackup) {
        phase.value = 'migrating';
        form.post(route('system.upgrade.run'), { onError: () => (phase.value = 'idle') });
        return;
    }

    // Ramo con backup: prima il backup di sicurezza, poi le migrazioni.
    phase.value = 'backing_up';
    try {
        await runSafetyBackup();
    } catch (e) {
        phase.value = 'idle';
        backupError.value = e?.response?.data?.message || e?.message || 'La copia del database non è riuscita.';
        return;
    }

    phase.value = 'migrating';
    form.post(route('system.upgrade.run'), { onError: () => (phase.value = 'idle') });
}

// Le classi della pagina «Esito del ripristino» (`pages/impostazioni/RestoreResult.vue`).
const RIQUADRO_DA_FARE = 'rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-3 text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200';
const RIQUADRO_DA_LEGGERE = 'rounded-lg border border-border bg-muted/40 px-3.5 py-3 text-foreground';
const TITOLO_RIQUADRO = 'flex items-center gap-2 text-sm font-semibold';
const VERSIONE = 'inline-flex items-center rounded-md border px-1.5 py-px text-xs font-medium';
</script>

<template>
    <div data-pagina-conferma class="flex min-h-svh flex-col items-center justify-center bg-slate-50 px-4 py-10 dark:bg-zinc-950">
        <div class="flex w-full max-w-lg flex-col gap-5">
            <span class="flex size-9 items-center justify-center self-center rounded-lg bg-neutral-950 text-white dark:bg-white dark:text-neutral-950" aria-hidden="true">
                <AppLogoIcon class="size-5 fill-current" />
            </span>

            <div data-card-conferma class="rounded-xl border border-border bg-card px-5 py-6 shadow-2xs sm:px-7">
                <div class="flex items-center gap-3">
                    <span
                        class="flex size-11 shrink-0 items-center justify-center rounded-xl border"
                        :class="needsUpgrade ? 'border-border bg-muted/50 text-foreground' : 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300'"
                        aria-hidden="true"
                    >
                        <Database v-if="needsUpgrade" class="size-[22px]" />
                        <CheckCircle2 v-else class="size-[22px]" />
                    </span>
                    <h1 class="min-w-0 text-xl font-semibold tracking-tight text-foreground">
                        {{ needsUpgrade ? 'I file sono nuovi: resta il database' : 'Sistema aggiornato' }}
                    </h1>
                </div>

                <p v-if="needsUpgrade" class="mt-3 text-sm leading-relaxed text-muted-foreground" data-testid="versioni">
                    Si aggiornano le tabelle e le impostazioni, dalla
                    <span :class="[VERSIONE, 'border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300']">{{ currentVersion }}</span>
                    alla
                    <span :class="[VERSIONE, 'border-neutral-900 bg-card text-foreground dark:border-neutral-100']">{{ newVersion }}</span>.
                </p>
                <p v-else class="mt-3 text-sm leading-relaxed text-muted-foreground" data-testid="versioni">
                    Il database è già allineato ai file della
                    <span :class="[VERSIONE, 'border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300']">{{ currentVersion }}</span>.
                </p>

                <div class="mt-5 space-y-3">
                    <template v-if="needsUpgrade">
                        <div v-if="errors.msg" class="rounded-lg border border-rose-200 bg-rose-50 px-3.5 py-3 text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300" data-testid="errore">
                            <h2 :class="TITOLO_RIQUADRO"><AlertTriangle class="size-4 shrink-0" aria-hidden="true" />Errore</h2>
                            <p class="mt-1.5 text-[13px] leading-snug">{{ errors.msg }}</p>
                            <p v-if="canBackup" class="mt-1.5 text-xs leading-snug">
                                Se hai fatto la copia del database e l'errore si ripete identico a ogni tentativo,
                                <strong>rimetti prima i file della versione precedente</strong> e solo dopo ripristina il
                                backup dalla pagina «Backup e ripristino». Ripristinare il solo database mentre i file sono
                                già quelli nuovi riporta l'installazione nello stesso errore, perché al termine del
                                ripristino le migrazioni vengono rieseguite.
                            </p>
                        </div>

                        <!-- Backup di sicurezza pre-aggiornamento: una riga delle impostazioni, con l'interruttore a destra -->
                        <div v-if="canBackup" class="rounded-lg border border-border px-3.5 py-3" data-testid="copia-del-database">
                            <label class="flex items-start justify-between gap-4" :class="phase === 'idle' ? 'cursor-pointer' : 'opacity-60'">
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold text-foreground">Copia del database prima di aggiornare</span>
                                    <span class="block text-[13px] leading-snug text-muted-foreground">
                                        Una copia del database prima delle migrazioni, per poter tornare indietro se qualcosa va storto.
                                    </span>
                                </span>
                                <Switch v-model="doBackup" aria-label="Copia del database prima di aggiornare" size="sm" class="mt-0.5" :disabled="phase !== 'idle'" />
                            </label>

                            <!-- Avanzamento del backup -->
                            <div v-if="phase === 'backing_up'" class="mt-3">
                                <div class="h-1.5 w-full overflow-hidden rounded-sm bg-muted">
                                    <div class="h-full rounded-sm bg-neutral-900 transition-all duration-500 dark:bg-neutral-100" :style="{ width: `${backupPercent}%` }" />
                                </div>
                            </div>

                            <p v-if="backupError" class="mt-2 text-xs text-rose-700 dark:text-rose-300">{{ backupError }}</p>

                            <!-- Attrito sull'opt-out: conferma esplicita -->
                            <div v-if="!doBackup && phase === 'idle'" :class="['mt-3', RIQUADRO_DA_FARE, 'py-2.5']">
                                <label class="flex cursor-pointer items-start gap-2">
                                    <Checkbox :model-value="acknowledgeNoBackup" @update:model-value="acknowledgeNoBackup = $event" class="mt-0.5" />
                                    <span class="text-xs leading-relaxed">
                                        Confermo di voler aggiornare <strong>senza</strong> una copia del database.
                                    </span>
                                </label>
                            </div>
                        </div>

                        <!-- Se il backup automatico non è disponibile (versione troppo vecchia) -->
                        <div v-else :class="RIQUADRO_DA_LEGGERE" data-testid="copia-a-mano">
                            <h2 :class="TITOLO_RIQUADRO"><ShieldCheck class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />Prima di procedere, fai una copia del database</h2>
                            <p class="mt-1.5 text-[13px] leading-snug text-muted-foreground">
                                La copia automatica non è ancora disponibile per la versione da cui stai aggiornando:
                                esegui una copia del database dal pannello del tuo hosting. Dagli aggiornamenti successivi
                                a questo sarà Kondomanager a farla per te.
                            </p>
                        </div>

                        <div :class="RIQUADRO_DA_LEGGERE" data-testid="pronto">
                            <h2 :class="TITOLO_RIQUADRO"><Info class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />Pronto per l'aggiornamento?</h2>
                            <p class="mt-1.5 text-[13px] leading-snug text-muted-foreground">
                                L'operazione eseguirà le migrazioni del database e rigenererà la cache di sistema.
                                Se la pagina si blocca o va in errore, ricaricala e premi di nuovo: l'aggiornamento
                                riprende da dove si era interrotto. Se invece l'errore si ripresenta <strong class="text-foreground">identico</strong>
                                anche al secondo e al terzo tentativo, non è un'interruzione: fermati e segui le istruzioni
                                di ripristino qui sopra, invece di riprovare.
                            </p>
                            <p v-if="paginaDiAttesa" class="mt-1.5 text-[13px] leading-snug text-muted-foreground">
                                Fino alla fine dell'aggiornamento condòmini e collaboratori vedono una pagina di attesa.
                            </p>
                        </div>
                    </template>

                    <div v-else :class="RIQUADRO_DA_LEGGERE" data-testid="nulla-da-fare">
                        <p class="text-[13px] leading-snug text-muted-foreground">Non ci sono aggiornamenti del database pendenti.</p>
                        <p class="mt-1 text-[13px] font-medium text-emerald-700 dark:text-emerald-300">Kondomanager è in esecuzione correttamente.</p>
                    </div>
                </div>

                <div class="mt-6 flex items-center justify-between gap-3 border-t border-border pt-4">
                    <template v-if="needsUpgrade">
                        <span class="text-xs text-muted-foreground">Ultimo passo.</span>
                        <button type="button" :class="PULSANTE_NERO" :disabled="!canProceed" data-azione="aggiorna-il-database" @click="startUpgrade">
                            <Loader2 v-if="phase !== 'idle'" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
                            <Database v-else class="size-3.5 shrink-0" aria-hidden="true" />
                            {{ buttonLabel }}
                        </button>
                    </template>

                    <Link v-else :href="route('admin.dashboard')" :class="[PULSANTE_NERO, 'ml-auto']">
                        Torna alla dashboard
                    </Link>
                </div>
            </div>

            <NotaDiLicenza />
        </div>
    </div>
</template>
