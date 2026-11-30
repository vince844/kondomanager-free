<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Support\Facades\Route;

/**
 * # Nessuna rotta registrata porta a un metodo vuoto
 *
 * Una `Route::resource()` registra sette azioni anche quando il controller ne scrive sei: il metodo che resta vuoto
 * risponde **200 con il corpo vuoto**, cioè una pagina bianca. Chi ci arriva da un collegamento dell'interfaccia non
 * capisce che cosa è successo, e nessun'altra guardia se ne accorge: `RotteSenzaMetodoTest` guarda solo che il metodo
 * esista. Da qui la regola: una rotta che nessuno ha scritto non si registra (`->only([...])` o `->except([...])`).
 *
 * Un metodo è vuoto se, tolti i commenti e gli spazi, tra le parentesi graffe non resta niente.
 */
function corpoDellAzioneVuoto(ReflectionMethod $metodo): bool
{
    $righe = array_slice(file($metodo->getFileName()), $metodo->getStartLine() - 1, $metodo->getEndLine() - $metodo->getStartLine() + 1);
    $codice = '';

    foreach (token_get_all('<?php '.implode('', $righe)) as $token) {
        if (is_array($token) && in_array($token[0], [T_OPEN_TAG, T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }

        $codice .= is_array($token) ? $token[1] : $token;
    }

    return trim(substr($codice, strpos($codice, '{') + 1)) === '}';
}

/** @return list<string> `nome | verbo uri → Classe@metodo`, in ordine */
function rotteDietroUnMetodoVuoto(): array
{
    $vuote = [];

    foreach (Route::getRoutes() as $rotta) {
        $azione = $rotta->getActionName();

        if ($azione === 'Closure') {
            continue;
        }

        [$classe, $metodo] = str_contains($azione, '@') ? explode('@', $azione, 2) : [$azione, '__invoke'];

        // Solo i controller del programma: le librerie registrano le loro rotte e le scrivono come credono.
        if (! str_starts_with($classe, 'App\\') && ! str_starts_with($classe, 'Sonda')) {
            continue;
        }

        if (! method_exists($classe, $metodo) || ! corpoDellAzioneVuoto(new ReflectionMethod($classe, $metodo))) {
            continue;
        }

        $vuote[] = sprintf('%s | %s %s → %s', $rotta->getName() ?: '(senza nome)', implode('|', $rotta->methods()), $rotta->uri(), $azione);
    }

    sort($vuote);

    return $vuote;
}

it('nessuna rotta registrata porta a un metodo vuoto', function () {
    $vuote = rotteDietroUnMetodoVuoto();

    expect($vuote)->toBe([], sprintf(
        "%d rotte rispondono con una pagina bianca: il metodo è vuoto. Si potano con `->only([...])` o `->except([...])` sulla resource.\n\n%s\n",
        count($vuote),
        implode("\n", $vuote),
    ));
});

class SondaControllerConMetodiVuoti extends \App\Http\Controllers\Controller
{
    public function show(string $id)
    {
        // un commento non è codice
    }

    public function edit(string $id) {}

    public function index(): string
    {
        return 'ci sono';
    }
}

it('la guardia morde: un metodo vuoto, anche con un commento dentro, si trova; uno scritto no', function () {
    Route::get('sonda-vuota/{id}', [SondaControllerConMetodiVuoti::class, 'show'])->name('sonda.vuota');
    Route::get('sonda-vuota/{id}/edit', [SondaControllerConMetodiVuoti::class, 'edit'])->name('sonda.vuota.edit');
    Route::get('sonda-scritta', [SondaControllerConMetodiVuoti::class, 'index'])->name('sonda.scritta');

    $trovate = implode("\n", rotteDietroUnMetodoVuoto());

    expect($trovate)->toContain('sonda.vuota |')
        ->and($trovate)->toContain('sonda.vuota.edit |')
        ->and($trovate)->not->toContain('sonda.scritta');
});
