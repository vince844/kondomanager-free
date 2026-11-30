<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup>
import NotaDiLicenza from '@/components/NotaDiLicenza.vue';
import { ref, computed } from 'vue';
import { useForm, Link } from '@inertiajs/vue3';
import axios from 'axios';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { Checkbox } from '@/components/ui/checkbox';
import { AlertTriangle, Loader2, CheckCircle2, ArrowRight, Database, DatabaseBackup, Info, ShieldCheck } from 'lucide-vue-next';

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
</script>

<template>
    <div class="flex min-h-screen flex-col items-center justify-center gap-4 bg-muted/40 p-4">
        <div class="w-full max-w-[560px] overflow-hidden rounded-[14px] border bg-card text-card-foreground shadow-xl">
            <div class="flex items-start gap-3 border-b px-[22px] pt-[18px] pb-3.5">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-[9px] bg-foreground text-background">
                    <Database v-if="needsUpgrade" class="size-[18px]" />
                    <CheckCircle2 v-else class="size-[18px]" />
                </span>
                <div class="min-w-0">
                    <h1 class="text-[17px] font-semibold leading-snug">
                        {{ needsUpgrade ? 'I file sono nuovi: resta il database' : 'Sistema aggiornato' }}
                    </h1>
                    <p class="mt-0.5 text-[13px] text-muted-foreground">
                        {{ needsUpgrade ? 'Si aggiornano le tabelle e le impostazioni.' : 'Il database è già allineato ai file.' }}
                    </p>
                </div>
            </div>

            <div class="flex flex-col gap-3.5 px-[22px] py-4">
                <div class="flex flex-wrap items-center gap-2 text-[13px]">
                    <span>Installata</span>
                    <span class="inline-flex items-center rounded-md border bg-muted/40 px-2 py-px text-xs font-medium text-muted-foreground">{{ currentVersion }}</span>
                    <template v-if="needsUpgrade">
                        <ArrowRight class="size-3.5 text-muted-foreground" />
                        <span>Nuova</span>
                        <span class="inline-flex items-center rounded-md border border-foreground bg-muted/40 px-2 py-px text-xs font-medium text-foreground">{{ newVersion }}</span>
                    </template>
                </div>

                <template v-if="needsUpgrade">
                    <div v-if="errors.msg" class="flex items-start gap-2.5 rounded-[10px] border border-rose-200 bg-rose-50 px-3 py-2.5 text-[13px] text-rose-800 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-300">
                        <AlertTriangle class="mt-0.5 size-3.5 shrink-0" />
                        <div>
                            <div class="font-semibold">Errore</div>
                            <div>{{ errors.msg }}</div>
                            <span v-if="canBackup" class="mt-1.5 block text-xs">
                                Se hai fatto la copia del database e l'errore si ripete identico a ogni tentativo,
                                <strong>rimetti prima i file della versione precedente</strong> e solo dopo ripristina il
                                backup dalla pagina Gestione backups. Ripristinare il solo database mentre i file sono
                                già quelli nuovi riporta l'installazione nello stesso errore, perché al termine del
                                ripristino le migrazioni vengono rieseguite.
                            </span>
                        </div>
                    </div>

                    <!-- Backup di sicurezza pre-aggiornamento -->
                    <div v-if="canBackup" class="rounded-[10px] border px-3 py-2.5">
                        <label class="flex items-center gap-3" :class="phase === 'idle' ? 'cursor-pointer' : 'opacity-60'">
                            <Switch v-model="doBackup" :disabled="phase !== 'idle'" />
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center gap-1.5 text-[13px] font-medium">
                                    <DatabaseBackup class="size-3.5 shrink-0 text-muted-foreground" />
                                    Copia del database prima di aggiornare
                                </span>
                                <span class="mt-0.5 block text-xs text-muted-foreground">
                                    Una copia del database prima delle migrazioni, per poter tornare indietro se qualcosa va storto.
                                </span>
                            </span>
                        </label>

                        <!-- Avanzamento del backup -->
                        <div v-if="phase === 'backing_up'" class="mt-3">
                            <div class="h-2 w-full overflow-hidden rounded-full bg-muted">
                                <div class="h-full rounded-full bg-foreground transition-all duration-500" :style="{ width: `${backupPercent}%` }" />
                            </div>
                        </div>

                        <p v-if="backupError" class="mt-2 text-xs text-rose-700 dark:text-rose-300">{{ backupError }}</p>

                        <!-- Attrito sull'opt-out: conferma esplicita -->
                        <div v-if="!doBackup && phase === 'idle'" class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 dark:border-amber-900 dark:bg-amber-950/30">
                            <label class="flex cursor-pointer items-start gap-2">
                                <Checkbox :model-value="acknowledgeNoBackup" @update:model-value="acknowledgeNoBackup = $event" class="mt-0.5" />
                                <span class="text-xs leading-relaxed text-amber-800 dark:text-amber-300">
                                    Confermo di voler aggiornare <strong>senza</strong> una copia del database.
                                </span>
                            </label>
                        </div>
                    </div>

                    <!-- Se il backup automatico non è disponibile (versione troppo vecchia) -->
                    <div v-else class="flex items-start gap-2.5 rounded-[10px] border bg-muted/40 px-3 py-2.5 text-[13px]">
                        <ShieldCheck class="mt-0.5 size-3.5 shrink-0 text-muted-foreground" />
                        <div>
                            <div class="font-semibold">Prima di procedere, fai una copia del database</div>
                            <p class="mt-0.5 text-xs text-muted-foreground">
                                La copia automatica non è ancora disponibile per la versione da cui stai aggiornando:
                                esegui una copia del database dal pannello del tuo hosting. Dagli aggiornamenti successivi
                                a questo sarà Kondomanager a farla per te.
                            </p>
                        </div>
                    </div>

                    <div class="flex items-start gap-2.5 rounded-[10px] border border-sky-200 bg-sky-50 px-3 py-2.5 text-[13px] text-sky-800 dark:border-sky-900 dark:bg-sky-950/30 dark:text-sky-300">
                        <Info class="mt-0.5 size-3.5 shrink-0" />
                        <div>
                            <div class="font-semibold">Pronto per l'aggiornamento?</div>
                            <p class="mt-0.5 text-xs leading-relaxed">
                                L'operazione eseguirà le migrazioni del database e rigenererà la cache di sistema.
                                Se la pagina si blocca o va in errore, ricaricala e premi di nuovo: l'aggiornamento
                                riprende da dove si era interrotto. Se invece l'errore si ripresenta <strong>identico</strong>
                                anche al secondo e al terzo tentativo, non è un'interruzione: fermati e segui le istruzioni
                                di ripristino qui sopra, invece di riprovare.
                            </p>
                            <p v-if="paginaDiAttesa" class="mt-1.5 text-xs leading-relaxed">
                                Fino alla fine dell'aggiornamento condòmini e collaboratori vedono una pagina di attesa.
                            </p>
                        </div>
                    </div>
                </template>

                <div v-else class="py-6 text-center">
                    <div class="mx-auto mb-3 flex size-14 items-center justify-center rounded-full border border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-300">
                        <CheckCircle2 class="size-7" />
                    </div>
                    <p class="text-[13px] text-muted-foreground">Non ci sono aggiornamenti del database pendenti.</p>
                    <p class="mt-1 text-[13px] font-medium text-emerald-700 dark:text-emerald-300">Kondomanager è in esecuzione correttamente.</p>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t bg-muted/40 px-[22px] py-3">
                <template v-if="needsUpgrade">
                    <span class="text-xs text-muted-foreground">Ultimo passo.</span>
                    <Button size="sm" :disabled="!canProceed" @click="startUpgrade">
                        <Loader2 v-if="phase !== 'idle'" class="size-3.5 animate-spin" />
                        {{ buttonLabel }}
                    </Button>
                </template>

                <Button v-else as-child variant="outline" size="sm" class="ml-auto">
                    <Link :href="route('admin.dashboard')">
                        Torna alla dashboard
                    </Link>
                </Button>
            </div>
        </div>

        <NotaDiLicenza class="w-full max-w-[560px] px-2" />
    </div>
</template>
