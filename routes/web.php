<?php

use App\Http\Controllers\NarracionController;
use App\Http\Controllers\SubscriberController;
use App\Models\Narracion;
use App\Models\Subscriber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

// ─── Rutas públicas ─────────────────────────────────────────────────────────

Route::get('/', [NarracionController::class, 'index'])->name('home');
Route::get('/narraciones', [NarracionController::class, 'index'])->name('narraciones.index');
Route::get('/narracion/{slug}', [NarracionController::class, 'show'])->name('narraciones.show');
Route::get('/series', [NarracionController::class, 'series'])->name('series.index');
Route::get('/serie/{slug}', [NarracionController::class, 'serie'])->name('narraciones.serie');
Route::get('/serie/{slug}/qr', [NarracionController::class, 'serieQr'])->name('narraciones.serie.qr');
Route::get('/serie/{slug}/epub', [NarracionController::class, 'downloadSerieEpub'])->name('narraciones.serie.epub');
Route::get('/narracion/{slug}/descargar', [NarracionController::class, 'downloadPdf'])->name('narraciones.pdf');
Route::post('/narracion/{slug}/reaccion', [NarracionController::class, 'react'])->name('narraciones.react');
Route::post('/narracion/{slug}/comentario', [NarracionController::class, 'comment'])->name('narraciones.comment');
Route::post('/narracion/{slug}/nota-beta', [App\Http\Controllers\NotaBetaController::class, 'store'])->middleware('throttle:20,1')->name('narraciones.nota.store');
Route::put('/nota-beta/{nota}', [App\Http\Controllers\NotaBetaController::class, 'update'])->whereNumber('nota')->name('nota-beta.update');
Route::delete('/nota-beta/{nota}', [App\Http\Controllers\NotaBetaController::class, 'destroy'])->whereNumber('nota')->name('nota-beta.destroy');
Route::put('/narracion/{slug}/comentario/{comment}', [NarracionController::class, 'updateComment'])->name('narraciones.comment.update');
Route::delete('/narracion/{slug}/comentario/{comment}', [NarracionController::class, 'deleteComment'])->name('narraciones.comment.delete');
Route::get('/ayuda/libro-electronico', fn () => view('ayuda-libro'))->name('ayuda.libro');
Route::get('/releases', fn() => view('releases'))->name('releases');

// ─── Suscripción por email (reemplaza el sistema de follow) ─────────────────

Route::get('/suscribirse', [SubscriberController::class, 'showForm'])->name('suscripcion.form');
Route::post('/suscribirse', [SubscriberController::class, 'subscribe'])->name('suscripcion.store');
Route::get('/suscripcion/acceder/{token}', [SubscriberController::class, 'acceder'])->name('suscripcion.acceder');
Route::get('/suscripcion/baja/{token}', [SubscriberController::class, 'showBaja'])->name('suscripcion.baja');
Route::delete('/suscripcion/baja/{token}', [SubscriberController::class, 'baja'])->name('suscripcion.baja.confirmar');

// ─── Autenticación ──────────────────────────────────────────────────────────

Auth::routes();

// ─── Área de usuario autenticado ────────────────────────────────────────────

Route::get('/dashboard', [App\Http\Controllers\DashboardController::class, 'index'])
    ->middleware('auth')
    ->name('dashboard');

// Solicitud de rol de editor (lectors)
Route::post('/dashboard/solicitar-editor', function (Request $request) {
    $user = auth()->user();

    // Guardar en sesión para no permitir múltiples envíos
    if (session('editor_solicitado')) {
        return back()->with('info', 'Ya enviaste una solicitud. El administrador la revisará pronto.');
    }

    Mail::raw(
        "El usuario \"{$user->name}\" ({$user->email}) solicita el rol de editor en Memorias sin orden.\n\n" .
        "Motivo: " . $request->input('motivo', 'Sin indicar') . "\n\n" .
        "Miembro desde: " . $user->created_at->format('d/m/Y'),
        fn ($m) => $m->to('hola@artacho.org')->subject('Solicitud de rol de editor')
    );

    session(['editor_solicitado' => true]);

    return back()->with('success', 'Solicitud enviada. El administrador te responderá por email.');
})->middleware('auth')->name('dashboard.solicitar-editor');

Route::get('/profile', [App\Http\Controllers\ProfileController::class, 'edit'])->middleware('auth')->name('profile.edit');
Route::put('/profile', [App\Http\Controllers\ProfileController::class, 'update'])->middleware('auth')->name('profile.update');
Route::get('/profile/password', [App\Http\Controllers\ProfileController::class, 'editPassword'])->middleware('auth')->name('profile.password.edit');
Route::put('/profile/password', [App\Http\Controllers\ProfileController::class, 'updatePassword'])->middleware('auth')->name('profile.password.update');

// ─── Administración (solo admin/editor) ─────────────────────────────────────

Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin'])->group(function () {
    // Dictado por voz
    Route::get('/dictar', [App\Http\Controllers\DictadoController::class, 'index'])->name('dictar');
    Route::post('/dictar/guardar', [App\Http\Controllers\DictadoController::class, 'guardar'])->name('dictar.guardar');

    // Narraciones
    Route::get('/narraciones', [NarracionController::class, 'adminIndex'])->name('narraciones.index');
    Route::get('/narraciones/create', [NarracionController::class, 'create'])->name('narraciones.create');
    Route::post('/narraciones', [NarracionController::class, 'store'])->name('narraciones.store');
    Route::get('/narraciones/{slug}/edit', [NarracionController::class, 'edit'])->name('narraciones.edit');
    Route::put('/narraciones/{slug}', [NarracionController::class, 'update'])->name('narraciones.update');
    Route::delete('/narraciones/{slug}', [NarracionController::class, 'destroy'])->name('narraciones.destroy');
    Route::patch('/narraciones/{slug}/toggle-destacada', [NarracionController::class, 'toggleDestacada'])->name('narraciones.toggleDestacada');
    Route::post('/narraciones/bulk', [NarracionController::class, 'bulkAction'])->name('narraciones.bulk');
    Route::post('/narraciones/autosave', [NarracionController::class, 'autosave'])->name('narraciones.autosave');
    Route::post('/narraciones/upload-image', [NarracionController::class, 'uploadImage'])->name('narraciones.uploadImage');

    Route::patch('/notas-beta/{nota}/resuelta', [App\Http\Controllers\NotaBetaController::class, 'resolver'])->whereNumber('nota')->name('notas-beta.resolver');

    // Series
    Route::get('/series', [App\Http\Controllers\SerieController::class, 'index'])->name('series.index');
    Route::get('/series/{serie}', [App\Http\Controllers\SerieController::class, 'show'])->name('series.show');
    Route::post('/narraciones/{narracion}/lectores-beta', [App\Http\Controllers\NarracionBetaController::class, 'store'])->whereNumber('narracion')->name('narraciones.beta.add');
    Route::post('/narraciones/{narracion}/lectores-beta/{subscriber}/enviar', [App\Http\Controllers\NarracionBetaController::class, 'send'])->whereNumber('narracion')->name('narraciones.beta.send');
    Route::delete('/narraciones/{narracion}/lectores-beta/{subscriber}', [App\Http\Controllers\NarracionBetaController::class, 'destroy'])->whereNumber('narracion')->name('narraciones.beta.remove');
    Route::post('/series/{serie}/lectores-beta/invitar', [App\Http\Controllers\SerieController::class, 'invitarLectorBeta'])->name('series.beta.invite');
    Route::delete('/lectores-beta/{subscriber}', [App\Http\Controllers\SerieController::class, 'borrarLectorBeta'])->whereNumber('subscriber')->name('lectores-beta.borrar');
    Route::post('/series/{serie}/lectores-beta', [App\Http\Controllers\SerieController::class, 'addLectorBeta'])->name('series.beta.add');
    Route::post('/series/{serie}/lectores-beta/{subscriber}/enviar', [App\Http\Controllers\SerieController::class, 'enviarLectorBeta'])->name('series.beta.send');
    Route::delete('/series/{serie}/lectores-beta/{subscriber}', [App\Http\Controllers\SerieController::class, 'removeLectorBeta'])->name('series.beta.remove');
    Route::post('/series/{serie}/reordenar', [App\Http\Controllers\SerieController::class, 'reordenar'])->name('series.reordenar');
    Route::put('/series/{serie}', [App\Http\Controllers\SerieController::class, 'update'])->name('series.update');
    Route::delete('/series/{serie}', [App\Http\Controllers\SerieController::class, 'destroy'])->name('series.destroy');

    // Usuarios (solo admin)
    Route::get('/users', [App\Http\Controllers\UserController::class, 'index'])->name('users.index');
    Route::patch('/users/{user}/role', [App\Http\Controllers\UserController::class, 'updateRole'])->name('users.role');

    // Líneas argumentales (admin + editor sobre las propias)
    Route::get('/lineas', [App\Http\Controllers\LineaController::class, 'index'])->name('lineas.index');
    Route::get('/lineas/create', [App\Http\Controllers\LineaController::class, 'create'])->name('lineas.create');
    Route::post('/lineas', [App\Http\Controllers\LineaController::class, 'store'])->name('lineas.store');
    Route::get('/lineas/{linea}/edit', [App\Http\Controllers\LineaController::class, 'edit'])->name('lineas.edit');
    Route::put('/lineas/{linea}', [App\Http\Controllers\LineaController::class, 'update'])->name('lineas.update');
    Route::delete('/lineas/{linea}', [App\Http\Controllers\LineaController::class, 'destroy'])->name('lineas.destroy');
    // Nodos
    Route::post('/lineas/{linea}/nodos', [App\Http\Controllers\LineaController::class, 'addNodo'])->name('lineas.nodos.add');
    Route::delete('/lineas/{linea}/nodos/{nodo}', [App\Http\Controllers\LineaController::class, 'removeNodo'])->name('lineas.nodos.remove');
    // Reordenar (lineal) — drag & drop
    Route::post('/lineas/{linea}/reordenar', [App\Http\Controllers\LineaController::class, 'reordenar'])->name('lineas.reordenar');
    // Conexiones (ramificada)
    Route::post('/lineas/{linea}/conexiones', [App\Http\Controllers\LineaController::class, 'addConexion'])->name('lineas.conexiones.add');
    Route::delete('/lineas/{linea}/conexiones/{conexion}', [App\Http\Controllers\LineaController::class, 'removeConexion'])->name('lineas.conexiones.remove');
});

// Índice público de líneas argumentales
Route::get('/lineas', [App\Http\Controllers\LineaController::class, 'publicIndex'])->name('lineas.public');
