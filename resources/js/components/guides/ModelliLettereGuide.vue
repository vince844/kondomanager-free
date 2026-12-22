<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida di «Modelli delle lettere», nella finestra che si apre di lato. Nella grafica nuova (decisione 1049) in bianco e nero, a schema: «Usare la
 * pagina» in cima, poi il testo del programma, come li usa la finestra della lettera, come si scrive un modello, il verbale dell'assemblea. Quello che
 * la pagina diceva in testa (la lettera copia il testo) sta qui.
 * Accanto a ogni frase, nel sorgente, la riga di codice che la prova (`prova: file:riga «testo»`): la prova della guida controlla che ci sia.
 */
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { ChevronRight, FileText, Mail, MousePointerClick, Pencil, ScrollText } from 'lucide-vue-next';

defineProps<{ open: boolean }>();
defineEmits(['update:open']);
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <!-- Si apre dall'inizio: senza `.prevent` il cassetto mette il cursore sul primo pulsante e scende fin lì. -->
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" data-testid="guida-modelli-lettere" @open-auto-focus.prevent>
            <div class="px-6 py-8">
                <SheetHeader class="mb-7">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950"><FileText class="size-5" aria-hidden="true" /></div>
                        <SheetTitle class="text-xl font-bold tracking-tight">Guida: modelli delle lettere</SheetTitle>
                    </div>
                    <SheetDescription class="text-sm text-muted-foreground">I testi da cui partono le lettere, l'email dei fogli del conguaglio e il verbale.</SheetDescription>
                </SheetHeader>

                <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">
                    <section data-testid="guida-usare-la-pagina">
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><MousePointerClick class="h-4 w-4" /> Usare la pagina</h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: resources/js/pages/impostazioni/ModelliLettere.vue:66 «[...props.modelli, ...(props.verbale?.modelli ?? [])]» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Le card:</strong> «Modelli dello studio», lettere e verbale insieme; «Per un condominio», con quanti condomini; «L'ultimo cambiato», con il nome.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/impostazioni/ModelliLettere.vue:79 «quanti: props.modelli.filter((m) => m.tipo === t.tipo).length» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Le schede:</strong> una per tipo di lettera, poi «Email del foglio del conguaglio» e «Il verbale dell'assemblea». Il numero è quello dei modelli dello studio.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/impostazioni/ModelliLettere.vue:97 «: m.condominio === null || m.condominio.id === Number(filtroCondominio.value));» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Il filtro:</strong> con un condominio, i suoi modelli e quelli per tutti. «Solo quelli per tutti i condomini» toglie quelli di un condominio.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/impostazioni/ModelliLettere.vue:120 «apri({ id: null, tipo: scheda.value,» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Nuovo modello»</strong> apre la finestra con il tipo della scheda.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/impostazioni/ModelliLettere.vue:295 «@click="daEliminare = m"» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Su ogni modello:</strong> «Modifica», «Duplica» ed «Elimina». Eliminare chiede la conferma.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Impostazioni/ModelliLettereController.php:118 «can(Permission::MANAGE_GENERAL_SETTINGS->value) === true» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>I modelli li crea e li cambia chi gestisce le impostazioni di stampa. Gli altri li vedono e basta, senza «Stampe» in alto.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section data-testid="guida-testo-del-programma">
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><FileText class="h-4 w-4" /> Il testo del programma</h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/lettere/modelli.ts:43 «Il testo da cui parte la finestra quando non scegli un modello.» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Che cos'è:</strong> il testo da cui parte la finestra della lettera quando non scegli un modello.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Lettere/TestiLettere.php:48 «public const DI_SERIE = [» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>Non si modifica: è scritto nel programma, uguale per tutti gli studi.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/lettere/modelli.ts:95 «(copia)`;» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Duplica»</strong> ne fa un modello tuo, con lo stesso testo e «(copia)» nel nome. Poi lo cambi come vuoi.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/InvioDeiFogli.php:94 «public const FRASE_PROPOSTA =» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>L'email del foglio del conguaglio dice sempre che è una proposta da approvare, fuori dal modello: nel modello non va ripetuto.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section data-testid="guida-nella-lettera">
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Mail class="h-4 w-4" /> Nella finestra della lettera</h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Lettere/ModelliLettere.php:74 «$a->condominio_id === null ? 1 : 0» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Il menu:</strong> il testo del programma, poi i modelli del condominio, poi quelli per tutti, per nome.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Models/ModelloTesto.php:71 «whereNull('condominio_id')->orWhere('condominio_id', $condominioId)» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>Un modello di un altro condominio lì non si vede.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/lettere/LettereDialog.vue:221 «Scegliere un modello riempie il testo, che resta modificabile per questo invio.» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>Il modello riempie il testo, che resta modificabile per quell'invio.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Lettere/ModelliLettere.php:88 «public function ricordati(Condominio $condominio» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Si ricorda:</strong> per ogni tipo, il modello scelto l'ultima volta in quel condominio.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/lettere/modelli.ts:49 «return `${quale} non c'è più o non vale più per questo condominio» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>Se quel modello non c'è più, o non vale più lì, la finestra parte dal testo del programma e lo dice.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/lettere/modelli.ts:40 «Le lettere già scritte con questo modello non cambiano» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>La lettera copia il testo:</strong> cambiare o eliminare un modello dopo non cambia le lettere già scritte.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section data-testid="guida-scrivere-un-modello">
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Pencil class="h-4 w-4" /> Scrivere un modello</h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Impostazioni/ModelliLettereController.php:102 «['present', 'nullable', 'integer', 'exists:condomini,id']» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Vale per»:</strong> «Tutti i condomini», o uno solo. Nessuna scelta già fatta: si sceglie ogni volta.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Lettere/ModelliLettere.php:205 «mb_strtolower(trim((string) preg_replace(» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Il nome</strong> è unico per tipo e per «Vale per», senza badare alle maiuscole e agli spazi.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/impostazioni/ModelliLettere.vue:325 «<p v-if="modulo.id !== null" id="form-tipo"» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Il tipo</strong> di un modello salvato non cambia: duplicalo, e nella copia scegli l'altro tipo.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/impostazioni/ModelliLettere.vue:361 «@click="inserisciCampo(String(campo))"» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>I campi</strong> si riempiono per ogni persona. Un clic su un campo lo mette nel testo, dove c'è il cursore.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Lettere/ModelliLettere.php:195 «EmissioneLettere::PROMEMORIA_SENZA_TERMINE» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>Il promemoria non ha un termine: un suo modello con [termine] non si salva.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Lettere/ModelliLettere.php:198 «InvioDeiFogli::conCampiDelleLettere($testo)» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>L'email del foglio del conguaglio ha i suoi campi: [nome], [condominio] ed [esercizio]. Niente [totale] né [termine].</span></li>
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Impostazioni/ModelliLettereController.php:59 «'nome' => 'Maria Bianchi'» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>L'anteprima</strong> riempie i campi con valori d'esempio, per una persona di nome Maria Bianchi.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Lettere/TestiLettere.php:41 «public const LUNGHEZZA_MASSIMA = 5000;» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>Il testo arriva fino a 5000 caratteri.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section data-testid="guida-verbale">
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><ScrollText class="h-4 w-4" /> Il verbale dell'assemblea</h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: resources/js/components/assemblee/verbale/ModelliDelVerbale.vue:172 «<p :class="TITOLO_GRUPPO">Prima dei punti</p>» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Due testi:</strong> «Prima dei punti» e «Dopo i punti».</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/assemblee/verbale/ModelliDelVerbale.vue:175 «data-testid="dati-della-sala-del-modello"» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>In mezzo, nei «Dati della sala», il programma mette la costituzione, i punti con i voti, le dichiarazioni. Nel modello non si scrivono.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Assemblee/Verbale/ModelliDelVerbale.php:39 «'[presidente]' => 'chi presiede',» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>I campi</strong> si riempiono dall'assemblea: il giorno, l'ora, il luogo, chi presiede.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/impostazioni/ModelliLettere.vue:116 «verbaleRef.value?.nuovo();» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Nuovo modello»</strong>, nella scheda del verbale, apre la finestra del verbale.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/assemblee/verbale/ModelliDelVerbale.vue:197 «<span>Cambiare un modello non cambia i verbali già generati.</span>» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>«Vale per» e il nome come per le lettere. Cambiare un modello non cambia i verbali già generati.</span></li>
                            </ul>
                        </div>
                    </section>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
