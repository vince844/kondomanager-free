// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { h, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import type { ModoSerie } from '@/components/eventi/FinestraSerieEvento.vue';
import { toast, ToastAction } from '@/components/ui/toast';
import { usePermission } from '@/composables/permissions';
import { dataDellaRipetizione } from '@/composables/useAzioniEvento';
import { chiaveDellaRiga, momentoDellaRiga, quandoInFrase, rigaSpostata, type Momento, type RigaDelCalendario } from '@/lib/eventi/calendario';
import type { Flash } from '@/types/flash';

/** Un evento lasciato altrove nella griglia. `annulla` lo rimette dov'era, finché la richiesta non è partita. */
export interface SpostamentoChiesto {
    riga: RigaDelCalendario;
    momento: Momento;
    /** Ha cambiato solo la fine. */
    durata: boolean;
    annulla: () => void;
}

const QUANTO_RESTA_L_AVVISO = 8000;

/**
 * Trascinare e allungare un evento nel calendario dell'agenda (Coda 1055).
 *
 * - Un evento singolo si sposta subito, e l'avviso dice dove con «Annulla»: rimanda al server il giorno e le ore di prima.
 * - Uno che si ripete chiede prima quale data (`serieDaSpostare`, con `FinestraSerieEvento`); chi lascia la domanda lo ritrova dov'era.
 * - La riga cambia posto prima della risposta (`optimistic` di Inertia): intanto si può fare altro. Se il server dice di no Inertia rimette le righe di
 *   prima e la griglia le segue; il perché lo dice l'avviso in testa alla pagina.
 * - ⚠️ Partita la richiesta, `annulla` non si chiama più: la griglia ha già riletto le righe, e rimetterebbe una seconda copia dell'evento.
 *
 * @param ricarico le prop da rileggere. ⚠️ Con `flash`: il rifiuto di una serie arriva di lì.
 * @param tag la cache dei precaricamenti del calendario, che dopo uno spostamento non vale più.
 */
export function useSpostaEvento(ricarico: string[], tag: string, oggi: string) {
    const { generateRoute } = usePermission();
    const page = usePage<{ flash?: { message?: Flash } }>();

    const inViaggio = new Set<number>();
    const serieDaSpostare = ref<SpostamentoChiesto | null>(null);
    const domandaAperta = ref(false);

    function manda({ riga, momento, durata, annulla }: SpostamentoChiesto, modo: ModoSerie | null, conAnnulla: boolean): void {
        const id = Number(riga.id);
        // Lo stesso evento due volte di seguito: le due richieste potrebbero arrivare al contrario.
        if (inViaggio.has(id)) {
            annulla();
            return;
        }
        inViaggio.add(id);
        const prima = momentoDellaRiga(riga);
        const spostata = rigaSpostata(riga, momento);

        router.put(
            route(generateRoute('eventi.sposta'), { evento: riga.id }),
            {
                start_time: momento.inizio,
                end_time: momento.fine,
                ...(modo ? { mode: modo, occurrence_date: dataDellaRipetizione(riga) } : {}),
            },
            {
                preserveScroll: true,
                preserveState: true,
                preserveUrl: true,
                showProgress: false,
                only: ricarico,
                invalidateCacheTags: [tag],
                optimistic: (pagina: Record<string, unknown>) => ({
                    eventi: ((pagina.eventi as RigaDelCalendario[] | undefined) ?? []).map((r) => (chiaveDellaRiga(r) === chiaveDellaRiga(riga) ? spostata : r)),
                }),
                onSuccess: () => {
                    if (page.props.flash?.message?.type === 'error') return;
                    const avviso = toast({
                        title: durata ? 'Durata cambiata' : modo === 'all' ? 'Serie spostata' : 'Evento spostato',
                        description: quandoInFrase(momento, oggi),
                        duration: QUANTO_RESTA_L_AVVISO,
                        ...(conAnnulla
                            ? {
                                  action: h(
                                      ToastAction,
                                      {
                                          altText: 'Annulla lo spostamento',
                                          onClick: () => {
                                              avviso.dismiss();
                                              manda({ riga: spostata, momento: prima, durata, annulla: () => undefined }, null, false);
                                          },
                                      },
                                      { default: () => 'Annulla' },
                                  ),
                              }
                            : {}),
                    });
                },
                onError: (errori: Record<string, string>) => {
                    toast({ title: 'Evento non spostato', description: Object.values(errori)[0], variant: 'destructive' });
                },
                onFinish: () => {
                    inViaggio.delete(id);
                },
            },
        );
    }

    function sposta(richiesta: SpostamentoChiesto): void {
        const prima = momentoDellaRiga(richiesta.riga);
        if (prima.inizio === richiesta.momento.inizio && prima.fine === richiesta.momento.fine) {
            richiesta.annulla();
            return;
        }
        if (richiesta.riga.recurrence_id) {
            serieDaSpostare.value = richiesta;
            domandaAperta.value = true;
            return;
        }
        manda(richiesta, null, true);
    }

    function confermaSpostamento(modo: ModoSerie): void {
        const richiesta = serieDaSpostare.value;
        if (!richiesta || !domandaAperta.value) return;
        domandaAperta.value = false;
        manda(richiesta, modo, false);
    }

    /** La domanda della serie chiusa senza scegliere: l'evento torna dov'era. Dopo una scelta è già chiusa. */
    function suCambioDomanda(aperta: boolean): void {
        if (aperta || !domandaAperta.value) return;
        domandaAperta.value = false;
        serieDaSpostare.value?.annulla();
    }

    return { sposta, serieDaSpostare, domandaAperta, confermaSpostamento, suCambioDomanda };
}
