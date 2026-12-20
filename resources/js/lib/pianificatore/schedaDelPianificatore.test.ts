// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le frasi, la mappa e l'anello della scheda «Pianificatore» della dashboard (decisione 1053). Le date si costruiscono nel fuso della macchina che fa
 * girare le prove, come le legge chi guarda la pagina. Il server: `tests/Feature/Pianificatore/RegistroDeiGiriTest.php`.
 */
import { describe, expect, test } from 'vitest';
import {
    allaData,
    anelloDegliEsiti,
    cifreDellaScheda,
    daQuandoFermo,
    fraseDellAnello,
    fraseDellaMappa,
    giraAlleRichieste,
    ilGiorno,
    mappaDeiGiri,
    notaDeiLavori,
    quandoGira,
    righeDeiLavori,
    sottotitoloDellAnello,
    type DatiSchedaPianificatore,
    type LavoroDellaScheda,
} from './schedaDelPianificatore';

/** Domenica 6 dicembre 2026 alle 00:41, nel fuso locale. */
const ADESSO = new Date(2026, 11, 6, 0, 41);
const locale = (giorno: number, ore: number, minuti = 0) => new Date(2026, 11 - (giorno > 20 ? 1 : 0), giorno, ore, minuti);
const iso = (d: Date) => d.toISOString();

function dati(d: Partial<DatiSchedaPianificatore> = {}, stato: Partial<DatiSchedaPianificatore['stato']> = {}): DatiSchedaPianificatore {
    return {
        stato: {
            vivo: true,
            fermo: false,
            sorgente: 'system',
            ultimo_battito: iso(locale(6, 0, 40)),
            ultima_sorgente: 'system',
            pianificatore_interno: false,
            arretrato: false,
            lavori_in_attesa: 0,
            lavoro_piu_vecchio: null,
            email_ferme: 0,
            email_ferme_dal: null,
            ...stato,
        },
        adesso: iso(ADESSO),
        registro_dal: iso(locale(30, 0)),
        esiti_dal: iso(locale(30, 0)),
        ore: [],
        esiti: { fatti: 0, recuperati: 0, saltati: 0, non_riusciti: 0 },
        ultimo_non_riuscito: null,
        recuperi: [],
        lavori: [],
        puo_cambiare: true,
        link_automazione: '/impostazioni/cron',
        link_registri: '/impostazioni/logs',
        ...d,
    };
}

/** Tutte le ore dal 30/11 a quella in corso con 60 giri, tranne quelle dette. */
function ore(eccezioni: Record<string, number> = {}): DatiSchedaPianificatore['ore'] {
    const righe: DatiSchedaPianificatore['ore'] = [];
    for (let t = locale(30, 0).getTime(); t <= ADESSO.getTime(); t += 3_600_000) {
        const d = new Date(t);
        const chiave = `${d.getDate()}-${d.getHours()}`;
        const giri = chiave in eccezioni ? eccezioni[chiave] : t + 3_600_000 > ADESSO.getTime() ? 41 : 60;
        if (giri > 0) righe.push({ ora: iso(d), giri });
    }

    return righe;
}

describe('i giorni e le ore', () => {
    test('oggi, ieri, domani, il giorno della settimana nei sette giorni, la data più in là', () => {
        expect(ilGiorno(locale(6, 0, 10), ADESSO)).toBe('oggi');
        expect(ilGiorno(locale(5, 18), ADESSO)).toBe('ieri');
        expect(ilGiorno(locale(7, 1), ADESSO)).toBe('domani');
        expect(ilGiorno(locale(2, 3), ADESSO)).toBe('mercoledì');
        expect(ilGiorno(locale(29, 4), ADESSO)).toBe('29/11');
        expect(allaData(locale(5, 18, 20), ADESSO)).toBe('ieri alle 18:20');
    });

    test('da quando è fermo: «da» con il giorno, «dal» con la data', () => {
        expect(daQuandoFermo(locale(4, 23, 10), ADESSO)).toBe('da venerdì alle 23:10');
        expect(daQuandoFermo(locale(6, 0, 5), ADESSO)).toBe('da oggi alle 00:05');
        expect(daQuandoFermo(locale(28, 9, 0), ADESSO)).toBe('dal 28/11 alle 09:00');
    });

    test('quanto spesso gira: ogni minuto, ogni 5 minuti, ogni giorno o ogni domenica all\'ora della prossima volta', () => {
        const lavoro = (l: Partial<LavoroDellaScheda>): LavoroDellaScheda => ({ nome: 'x', frequenza: 'minuti', ogni_minuti: 1, ultima: null, prossima: null, esito: null, ...l });

        expect(quandoGira(lavoro({}))).toBe('ogni minuto');
        expect(quandoGira(lavoro({ ogni_minuti: 5 }))).toBe('ogni 5 minuti');
        expect(quandoGira(lavoro({ frequenza: 'giorno', prossima: iso(locale(6, 5)) }))).toBe('ogni giorno alle 05:00');
        expect(quandoGira(lavoro({ frequenza: 'settimana', prossima: iso(locale(13, 4, 30)) }))).toBe('ogni domenica alle 04:30');
        expect(quandoGira(lavoro({ frequenza: 'altro' }))).toBe('—');
    });
});

describe('le quattro cifre', () => {
    test('quando gira: «Gira» con il cron del server, l\'ultimo giro di 60 secondi fa, zero lavori in grigio, le email ferme con la data', () => {
        const c = cifreDellaScheda(dati({}, { email_ferme: 2, email_ferme_dal: iso(locale(3, 10)) }), ADESSO);

        expect(c.stato).toEqual({ valore: 'Gira', tono: 'verde', sotto: 'lo fa girare il cron del server' });
        expect(c.ultimoGiro).toEqual({ valore: '1 minuto fa', tono: 'normale', sotto: 'oggi alle 00:40' });
        expect(c.lavori).toEqual({ valore: '0', tono: 'grigio', sotto: 'niente è rimasto indietro' });
        expect(c.email).toEqual({ valore: '2', tono: 'normale', sotto: 'dal 03/12, da decidere' });
    });

    test('quando è fermo: «Fermo» in rosso da quando, l\'ultimo giro con la sua sorgente, i lavori in attesa da tanto in rosso', () => {
        const c = cifreDellaScheda(
            dati({}, {
                vivo: false,
                fermo: true,
                sorgente: null,
                ultimo_battito: iso(locale(5, 18, 20)),
                ultima_sorgente: 'richiesta',
                arretrato: true,
                lavori_in_attesa: 12,
                lavoro_piu_vecchio: iso(locale(5, 18, 30)),
            }),
            ADESSO,
        );

        expect(c.stato).toEqual({ valore: 'Fermo', tono: 'rosso', sotto: 'da ieri alle 18:20' });
        expect(c.ultimoGiro).toEqual({ valore: '6 ore fa', tono: 'normale', sotto: 'ieri alle 18:20, dal pianificatore interno' });
        expect(c.lavori).toEqual({ valore: '12', tono: 'rosso', sotto: 'il più vecchio aspetta da 6 ore' });
        expect(c.email.sotto).toBe('nessuna da decidere');
    });

    test('lavori in attesa da poco: il numero senza rosso', () => {
        const c = cifreDellaScheda(dati({}, { lavori_in_attesa: 3, lavoro_piu_vecchio: iso(locale(6, 0, 38)) }), ADESSO);

        expect(c.lavori).toEqual({ valore: '3', tono: 'normale', sotto: 'il più vecchio aspetta da 3 minuti' });
    });

    test('il pianificatore interno acceso senza battito: gira con il pianificatore interno; mai girato: «non ha ancora girato»', () => {
        expect(cifreDellaScheda(dati({}, { sorgente: null, pianificatore_interno: true }), ADESSO).stato.sotto).toBe('lo fa girare il pianificatore interno');
        expect(cifreDellaScheda(dati({}, { sorgente: 'webhook' }), ADESSO).stato.sotto).toBe('lo fa girare cron-job.org');
        const mai = cifreDellaScheda(dati({}, { fermo: true, vivo: false, ultimo_battito: null }), ADESSO);
        expect(mai.stato.sotto).toBe('non ha ancora girato');
        expect(mai.ultimoGiro).toEqual({ valore: '—', tono: 'grigio', sotto: 'non ha ancora girato' });
    });
});

describe('la mappa dei giri', () => {
    test('sette righe, da lunedì 30/11 a domenica 6/12, con 24 quadretti; l\'ora in corso piena in proporzione, quelle dopo da venire', () => {
        const m = mappaDeiGiri(dati({ ore: ore() }), ADESSO);

        expect(m.giorni.map((g) => g.etichetta)).toEqual(['lun 30/11', 'mar 1/12', 'mer 2/12', 'gio 3/12', 'ven 4/12', 'sab 5/12', 'dom 6/12']);
        expect(m.giorni.every((g) => g.celle.length === 24)).toBe(true);
        expect(m.giorni[6].celle[0].stato).toBe('pieno');
        expect(m.giorni[6].celle.slice(1).every((c) => c.stato === 'futuro')).toBe(true);
        expect(m.oreContate).toBe(6 * 24 + 1);
        expect(m.oreConGiri).toBe(6 * 24 + 1);
    });

    test('un\'ora senza giri è ferma, una con meno di 50 giri è «solo una parte», le ore prima del registro non contano', () => {
        const m = mappaDeiGiri(dati({ ore: ore({ '2-2': 0, '2-3': 0, '2-4': 0, '2-5': 20, '2-6': 49 }) }), ADESSO);
        const mercoledi = m.giorni[2].celle;

        expect(mercoledi.slice(1, 7).map((c) => c.stato)).toEqual(['pieno', 'fermo', 'fermo', 'fermo', 'parte', 'parte']);
        expect(m.oreConGiri).toBe(m.oreContate - 3);

        const giovane = mappaDeiGiri(dati({ registro_dal: iso(locale(1, 10, 30)), ore: ore() }), ADESSO);
        expect(giovane.giorni[0].celle.every((c) => c.stato === 'prima')).toBe(true);
        expect(giovane.giorni[1].celle[9].stato).toBe('prima');
        // La prima ora del registro conta i suoi 30 minuti: 60 giri sono pieni.
        expect(giovane.giorni[1].celle[10].stato).toBe('pieno');
    });

    test('senza registro tutto è «prima»; l\'ora in corso al primo minuto senza giri è ancora da venire', () => {
        expect(mappaDeiGiri(dati({ registro_dal: null }), ADESSO).oreContate).toBe(0);

        const alPrimoMinuto = new Date(2026, 11, 6, 0, 1);
        const m = mappaDeiGiri(dati({ ore: [] }), alPrimoMinuto);
        expect(m.giorni[6].celle[0].stato).toBe('futuro');
        expect(m.giorni[5].celle[23].stato).toBe('fermo');
    });

    test('con il pianificatore interno (decisione 1208): pieno ogni ora con almeno un giro, «chiuso» le ore senza, mai «fermo» né «parte»', () => {
        const interno = { pianificatore_interno: true, sorgente: 'richiesta', ultima_sorgente: 'richiesta' };
        const m = mappaDeiGiri(dati({ ore: ore({ '2-2': 0, '2-3': 0, '2-4': 0, '2-5': 1, '2-6': 49 }) }, interno), ADESSO);
        const mercoledi = m.giorni[2].celle;

        expect(m.allaRichieste).toBe(true);
        expect(mercoledi.slice(1, 7).map((c) => c.stato)).toEqual(['pieno', 'chiuso', 'chiuso', 'chiuso', 'pieno', 'pieno']);
        expect(m.oreConGiri).toBe(m.oreContate - 3);
        expect(m.giorni.flatMap((g) => g.celle).some((c) => c.stato === 'fermo' || c.stato === 'parte')).toBe(false);
    });

    test('alle pagine solo con l\'interruttore acceso e l\'ultimo giro da una pagina: con il cron, o con l\'interruttore spento, la mappa resta com\'è', () => {
        expect(giraAlleRichieste(dati({}, { pianificatore_interno: true, sorgente: 'richiesta' }))).toBe(true);
        // Il cron vero gira: il pianificatore alle pagine si fa da parte, e un'ora senza giri è un guasto.
        expect(giraAlleRichieste(dati({}, { pianificatore_interno: true, sorgente: 'system' }))).toBe(false);
        expect(giraAlleRichieste(dati({}, { pianificatore_interno: true, sorgente: 'webhook' }))).toBe(false);
        expect(giraAlleRichieste(dati({}, { pianificatore_interno: false, sorgente: 'system' }))).toBe(false);

        const conIlCron = mappaDeiGiri(dati({ ore: ore({ '2-2': 0 }) }, { pianificatore_interno: true, sorgente: 'system' }), ADESSO);
        expect(conIlCron.allaRichieste).toBe(false);
        expect(conIlCron.giorni[2].celle[2].stato).toBe('fermo');
    });
});

describe('la frase sotto la mappa', () => {
    test('con il pianificatore interno: gira solo a programma aperto, ed è normale; con l\'ultimo lavoro recuperato quando c\'è (decisione 1208)', () => {
        const interno = { pianificatore_interno: true, sorgente: 'richiesta', ultima_sorgente: 'richiesta' };
        const senza = dati({ ore: ore({ '5-22': 0, '5-23': 0 }) }, interno);
        expect(fraseDellaMappa(senza, mappaDeiGiri(senza, ADESSO), ADESSO)).toBe(
            'Con il pianificatore interno gira solo a programma aperto, ed è normale. Ciò che salta a programma chiuso parte alla prima pagina che apri.',
        );

        const conRecuperi = dati(
            {
                ore: ore({ '5-22': 0, '5-23': 0 }),
                recuperi: [
                    { nome: 'system-prune', dovuto_il: iso(locale(4, 1)), partito_il: iso(locale(4, 9, 3)) },
                    { nome: 'check-updates', dovuto_il: iso(locale(5, 23)), partito_il: iso(locale(6, 0, 2)) },
                ],
            },
            interno,
        );
        expect(fraseDellaMappa(conRecuperi, mappaDeiGiri(conRecuperi, ADESSO), ADESSO)).toBe(
            'Con il pianificatore interno gira solo a programma aperto, ed è normale. Ciò che salta a programma chiuso parte alla prima pagina: oggi il controllo degli aggiornamenti delle 23:00 è partito alle 00:02.',
        );
    });

    test('fermo: da quando e di quanto è l\'ultimo giro', () => {
        const d = dati({}, { fermo: true, vivo: false, ultimo_battito: iso(locale(5, 18, 20)) });

        expect(fraseDellaMappa(d, mappaDeiGiri(d, ADESSO), ADESSO)).toBe("Fermo da ieri alle 18:20: l'ultimo giro è di 6 ore fa.");
    });

    test('l\'ultima volta che si è fermato, con il lavoro recuperato dopo', () => {
        const d = dati({
            ore: ore({ '2-2': 0, '2-3': 0, '2-4': 0, '2-5': 20 }),
            recuperi: [{ nome: 'check-updates', dovuto_il: iso(locale(2, 5)), partito_il: iso(locale(2, 5, 40)) }],
        });

        expect(fraseDellaMappa(d, mappaDeiGiri(d, ADESSO), ADESSO)).toBe(
            'Mercoledì dalle 02:00 alle 05:00 è stato fermo: il controllo degli aggiornamenti delle 05:00 è partito alle 05:40, recuperato.',
        );
    });

    test('un recupero di prima della fermata non è suo', () => {
        const d = dati({
            ore: ore({ '2-2': 0 }),
            recuperi: [{ nome: 'check-updates', dovuto_il: iso(locale(30, 5)), partito_il: iso(locale(30, 9)) }],
        });

        expect(fraseDellaMappa(d, mappaDeiGiri(d, ADESSO), ADESSO)).toBe('Mercoledì dalle 02:00 alle 03:00 è stato fermo.');
    });

    test('a cavallo di due giorni, senza recupero; l\'accordo del lavoro recuperato', () => {
        const d = dati({ ore: ore({ '1-22': 0, '1-23': 0, '2-0': 0, '2-1': 0 }) });
        expect(fraseDellaMappa(d, mappaDeiGiri(d, ADESSO), ADESSO)).toBe('Da martedì alle 22:00 a mercoledì alle 02:00 è stato fermo.');

        const pulizia = dati({ ore: ore({ '2-0': 0 }), recuperi: [{ nome: 'system-prune', dovuto_il: iso(locale(2, 0)), partito_il: iso(locale(2, 1, 0)) }] });
        expect(fraseDellaMappa(pulizia, mappaDeiGiri(pulizia, ADESSO), ADESSO)).toBe(
            'Mercoledì dalle 00:00 alle 01:00 è stato fermo: la pulizia dei file temporanei delle 00:00 è partita alle 01:00, recuperata.',
        );
    });

    test('mai fermo: negli ultimi 7 giorni, o da quando c\'è il registro; senza registro, che comincia', () => {
        const sempre = dati({ ore: ore() });
        expect(fraseDellaMappa(sempre, mappaDeiGiri(sempre, ADESSO), ADESSO)).toBe('Negli ultimi 7 giorni non si è mai fermato.');

        const giovane = dati({ registro_dal: iso(locale(5, 10, 30)), ore: ore() });
        expect(fraseDellaMappa(giovane, mappaDeiGiri(giovane, ADESSO), ADESSO)).toBe('Da ieri alle 10:30, quando è cominciato il registro, non si è mai fermato.');

        const vuoto = dati({ registro_dal: null });
        expect(fraseDellaMappa(vuoto, mappaDeiGiri(vuoto, ADESSO), ADESSO)).toBe('Il registro comincia con il primo giro del pianificatore.');
    });
});

describe('l\'anello degli esiti', () => {
    test('le percentuali, gli archi in fila e «Saltati» nella legenda solo quando ce ne sono', () => {
        const a = anelloDegliEsiti({ fatti: 176, recuperati: 4, saltati: 0, non_riusciti: 1 });
        const circonferenza = 2 * Math.PI * 64;

        expect(a.riusciti).toBe(99);
        expect(a.voci.map((v) => [v.etichetta, v.quanti, v.percentuale])).toEqual([
            ['Fatti', 176, 97],
            ['Recuperati', 4, 2],
            ['Non riusciti', 1, 1],
        ]);
        expect(a.archi.map((x) => x.chiave)).toEqual(['fatti', 'recuperati', 'non_riusciti']);
        expect(a.archi[1].spostamento).toBeCloseTo(a.archi[0].lunghezza);
        expect(a.archi.reduce((t, x) => t + x.lunghezza, 0)).toBeCloseTo(circonferenza);

        expect(anelloDegliEsiti({ fatti: 1, recuperati: 0, saltati: 3, non_riusciti: 0 }).voci.map((v) => v.etichetta)).toContain('Saltati');
    });

    test('senza orari da contare: nessun arco e «—» al centro', () => {
        const a = anelloDegliEsiti({ fatti: 0, recuperati: 0, saltati: 0, non_riusciti: 0 });

        expect(a.riusciti).toBeNull();
        expect(a.archi).toEqual([]);
    });

    test('il sottotitolo: «Ultimi 30 giorni», o «Dal …» quando il registro è più giovane', () => {
        expect(sottotitoloDellAnello(dati({ esiti_dal: iso(new Date(ADESSO.getTime() - 30 * 86_400_000)) }), ADESSO)).toBe(
            'Ultimi 30 giorni, i lavori di ogni giorno e di ogni settimana',
        );
        expect(sottotitoloDellAnello(dati({ esiti_dal: iso(locale(1, 10)) }), ADESSO)).toBe('Dal 01/12, i lavori di ogni giorno e di ogni settimana');
    });

    test('la frase: l\'ultimo non riuscito con il messaggio quando c\'è; nessuno; ancora niente da contare', () => {
        const nonRiuscito = { nome: 'check-updates', dovuto_il: iso(locale(28, 5)), messaggio: 'il server degli aggiornamenti non risponde' };

        expect(fraseDellAnello(dati({ ultimo_non_riuscito: nonRiuscito }))).toBe(
            "L'ultimo non riuscito: il controllo degli aggiornamenti del 28/11 alle 05:00, «il server degli aggiornamenti non risponde».",
        );
        expect(fraseDellAnello(dati({ ultimo_non_riuscito: { ...nonRiuscito, messaggio: null } }))).toBe(
            "L'ultimo non riuscito: il controllo degli aggiornamenti del 28/11 alle 05:00.",
        );
        expect(fraseDellAnello(dati({ esiti: { fatti: 3, recuperati: 0, saltati: 0, non_riusciti: 0 } }))).toBe('Nessun lavoro non riuscito.');
        expect(fraseDellAnello(dati())).toBe('Ancora nessun orario da contare.');
    });
});

describe('i lavori, uno per uno', () => {
    test('i nomi per lo studio, quando girano, l\'ultima e la prossima volta; a pianificatore fermo «appena riparte»', () => {
        const righe = righeDeiLavori(
            dati({
                lavori: [
                    { nome: 'pubblica-comunicazioni-programmate', frequenza: 'minuti', ogni_minuti: 1, ultima: iso(locale(5, 18, 20)), prossima: null, esito: 'fermo' },
                    { nome: 'check-updates', frequenza: 'giorno', ogni_minuti: null, ultima: iso(locale(5, 5)), prossima: iso(locale(6, 5)), esito: 'recuperato' },
                    { nome: 'update-cron-ips', frequenza: 'giorno', ogni_minuti: null, ultima: null, prossima: iso(locale(6, 6)), esito: null },
                    { nome: 'sigilla-registro-modifiche', frequenza: 'minuti', ogni_minuti: 5, ultima: null, prossima: null, esito: null },
                ],
            }),
            ADESSO,
        );

        expect(righe.map((r) => [r.nome, r.quando, r.ultima, r.prossima, r.esito])).toEqual([
            ['Comunicazioni programmate', 'ogni minuto', 'ieri alle 18:20', 'appena riparte', 'fermo'],
            ['Controllo degli aggiornamenti', 'ogni giorno alle 05:00', 'ieri alle 05:00', 'oggi alle 05:00', 'recuperato'],
            ['Indirizzi di Automazione cloud', 'ogni giorno alle 06:00', '—', 'oggi alle 06:00', null],
            ['Sigillo del registro delle modifiche', 'ogni 5 minuti', '—', '—', null],
        ]);
    });

    test('la nota spiega «Recuperato» e «Saltato» solo quando ci sono', () => {
        const riga = (esito: LavoroDellaScheda['esito']) => ({ chiave: 'x', nome: 'x', quando: '', ultima: '', prossima: '', esito });

        expect(notaDeiLavori([riga('fatto'), riga('fermo')])).toBeNull();
        expect(notaDeiLavori([riga('recuperato')])).toContain('«Recuperato»');
        expect(notaDeiLavori([riga('saltato')])).toBe("«Saltato»: all'ora giusta il pianificatore non girava.");
        expect(notaDeiLavori([riga('recuperato'), riga('saltato')])).toContain('«Saltato»');
    });
});
