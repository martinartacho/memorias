@extends('layouts.literario')

@section('title', 'Cómo abrir el libro (EPUB) · ' . __('site.name'))

@section('content')
@php
    $h = 'font-family:var(--serif); font-weight:400; font-style:italic; font-size:1.3rem; color:var(--ink); margin:2rem 0 0.5rem;';
    $p = 'font-family:var(--body); color:var(--ink-soft); font-size:0.95rem; line-height:1.75; margin:0 0 0.6rem;';
@endphp
<main class="container" style="max-width:680px; margin:0 auto; padding:2.5rem 1.5rem 3rem;">

  <p class="featured-author" style="margin-bottom:0.6rem;">
    <a href="{{ route('series.index') }}" style="color:inherit; text-decoration:none;">Series</a> · Ayuda
  </p>

  <h1 style="font-family:var(--serif); font-weight:400; font-style:italic; font-size:2rem; line-height:1.25; color:var(--ink); margin:0 0 1rem;">
    Cómo abrir el libro (EPUB)
  </h1>

  <p style="{{ $p }}">
    El libro de una serie es un archivo con la terminación <strong>.epub</strong>, el formato de los libros electrónicos.
    Se descarga desde esta web (solo para suscriptores) y se lee con una aplicación de lectura.
    Elige tu aparato:
  </p>

  <h2 style="{{ $h }}"><i class="bi bi-phone"></i> Móvil o tableta Android</h2>
  <p style="{{ $p }}">1. Pulsa el botón de descargar. El archivo se guarda en «Descargas».</p>
  <p style="{{ $p }}">2. Toca el archivo descargado (o la notificación de descarga) y elige <strong>Google Play Libros</strong>, que suele venir ya instalada.</p>
  <p style="{{ $p }}">3. Si tu móvil no la tiene, instala gratis «Google Play Libros» o «Librera» desde la tienda Play Store y repite el paso 2.</p>

  <h2 style="{{ $h }}"><i class="bi bi-apple"></i> iPhone o iPad</h2>
  <p style="{{ $p }}">1. Abre la web con <strong>Safari</strong> y pulsa descargar. Confirma «Descargar».</p>
  <p style="{{ $p }}">2. Toca el icono de descargas de Safari, abre el archivo y elige <strong>Libros</strong> (la aplicación de Apple, ya instalada).</p>
  <p style="{{ $p }}">3. El libro queda guardado en tu biblioteca de Libros.</p>

  <h2 style="{{ $h }}"><i class="bi bi-tablet-landscape"></i> Kindle</h2>
  <p style="{{ $p }}">Los Kindle no abren el archivo directamente. Usa el servicio gratuito de Amazon «Enviar a Kindle»: entra en <strong>amazon.es/sendtokindle</strong> con tu cuenta, sube el archivo .epub y elige tu Kindle. Aparecerá en tu biblioteca en unos minutos.</p>

  <h2 style="{{ $h }}"><i class="bi bi-book-half"></i> Kobo y otros lectores de tinta electrónica</h2>
  <p style="{{ $p }}">Descarga el archivo en el ordenador, conecta el lector con su cable USB y copia el archivo dentro de la unidad que aparece. Al desconectarlo, el libro estará en tu biblioteca. Con otros lectores (Tagus, PocketBook, Onyx…) el proceso es el mismo.</p>

  <h2 style="{{ $h }}"><i class="bi bi-laptop"></i> Ordenador (Windows, Mac o Linux)</h2>
  <p style="{{ $p }}">Descarga el archivo y ábrelo con un programa gratuito de lectura: <strong>Thorium Reader</strong> o <strong>Calibre</strong>. Instálalo, abre el programa y arrastra el archivo .epub dentro.</p>

  <h2 style="{{ $h }}">Si algo no funciona</h2>
  <p style="{{ $p }}">· Si no encuentras el archivo, búscalo en la carpeta «Descargas» de tu aparato.</p>
  <p style="{{ $p }}">· Si te pide el correo, es porque el libro es solo para suscriptores: escríbelo y confirma el mensaje que te llegue.</p>
  <p style="{{ $p }}">· Si ya habías descargado el libro y han salido capítulos nuevos, vuelve a descargarlo para tenerlos.</p>

  <p style="margin-top:2rem;"><a href="{{ route('series.index') }}" style="font-family:var(--sans); font-size:0.65rem; letter-spacing:0.2em; text-transform:uppercase; color:var(--accent); text-decoration:none;">← Volver a las series</a></p>
</main>
@endsection
