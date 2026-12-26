<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Narracion;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/** Genera un libro EPUB 3 con los capítulos de una serie. */
class EpubSerie
{
    private array $imagenes = [];

    /**
     * @param  Collection<int, Narracion>  $capitulos  en orden de lectura
     * @return string ruta de un archivo temporal con el EPUB
     */
    public function generar(string $titulo, ?string $sinopsis, Collection $capitulos, string $autor, string $editorial, string $ejemplarPara, string $url = '', ?array $proximo = null, array $enlaces = []): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'epub');
        $zip = new ZipArchive;
        if ($zip->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el EPUB.');
        }

        $zip->addFromString('mimetype', 'application/epub+zip');
        $zip->setCompressionName('mimetype', ZipArchive::CM_STORE);
        $zip->addFromString('META-INF/container.xml', $this->container());

        $this->imagenes = [];
        $paginas = [];
        foreach ($capitulos->values() as $i => $cap) {
            $id = 'cap'.($i + 1);
            $paginas[] = ['id' => $id, 'file' => "text/$id.xhtml", 'titulo' => $cap->titulo];
            $zip->addFromString("OEBPS/text/$id.xhtml", $this->capitulo($cap->titulo, $this->aXhtml((string) $cap->contenido)));
        }

        $conFin = $proximo !== null || $enlaces !== [];
        if ($conFin) {
            $zip->addFromString('OEBPS/text/fin.xhtml', $this->fin($titulo, $proximo, $enlaces));
        }
        $zip->addFromString('OEBPS/text/portada.xhtml', $this->portada($titulo, $sinopsis, $autor, $editorial, $ejemplarPara, $url));
        $zip->addFromString('OEBPS/nav.xhtml', $this->nav($titulo, $paginas));
        $zip->addFromString('OEBPS/toc.ncx', $this->ncx($titulo, $paginas));
        $zip->addFromString('OEBPS/styles.css', $this->css());
        foreach ($this->imagenes as $img) {
            $zip->addFromString('OEBPS/images/'.$img['nombre'], file_get_contents($img['ruta']));
        }
        $zip->addFromString('OEBPS/content.opf', $this->opf($titulo, $autor, $editorial, $paginas, $conFin));

        $zip->close();

        return $ruta;
    }

    private function e(string $texto): string
    {
        return htmlspecialchars($texto, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function container(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles>'
            .'<rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml"/></rootfiles></container>';
    }

    private function opf(string $titulo, string $autor, string $editorial, array $paginas, bool $conFin = false): string
    {
        $manifest = '<item id="nav" href="nav.xhtml" media-type="application/xhtml+xml" properties="nav"/>'
            .'<item id="ncx" href="toc.ncx" media-type="application/x-dtbncx+xml"/>'
            .'<item id="css" href="styles.css" media-type="text/css"/>'
            .'<item id="portada" href="text/portada.xhtml" media-type="application/xhtml+xml"/>';
        $spine = '<itemref idref="portada"/>';

        foreach ($paginas as $p) {
            $manifest .= '<item id="'.$p['id'].'" href="'.$p['file'].'" media-type="application/xhtml+xml"/>';
            $spine .= '<itemref idref="'.$p['id'].'"/>';
        }
        if ($conFin) {
            $manifest .= '<item id="fin" href="text/fin.xhtml" media-type="application/xhtml+xml"/>';
            $spine .= '<itemref idref="fin"/>';
        }
        foreach ($this->imagenes as $i => $img) {
            $manifest .= '<item id="img'.$i.'" href="images/'.$img['nombre'].'" media-type="'.$img['mime'].'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="bookid" xml:lang="es">'
            .'<metadata xmlns:dc="http://purl.org/dc/elements/1.1/">'
            .'<dc:identifier id="bookid">urn:uuid:'.Str::uuid().'</dc:identifier>'
            .'<dc:title>'.$this->e($titulo).'</dc:title>'
            .'<dc:creator>'.$this->e($autor).'</dc:creator>'
            .'<dc:publisher>'.$this->e($editorial).'</dc:publisher>'
            .'<dc:language>es</dc:language>'
            .'<meta property="dcterms:modified">'.gmdate('Y-m-d\TH:i:s\Z').'</meta>'
            .'</metadata><manifest>'.$manifest.'</manifest><spine toc="ncx">'.$spine.'</spine></package>';
    }

    private function pagina(string $titulo, string $cuerpo): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<!DOCTYPE html>'
            .'<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops" xml:lang="es" lang="es">'
            .'<head><meta charset="utf-8"/><title>'.$this->e($titulo).'</title>'
            .'<link rel="stylesheet" type="text/css" href="../styles.css"/></head>'
            .'<body>'.$cuerpo.'</body></html>';
    }

    private function portada(string $titulo, ?string $sinopsis, string $autor, string $editorial, string $ejemplarPara, string $url): string
    {
        $centro = ' style="text-align:center;"';
        $cuerpo = '<section class="portada"'.$centro.'><h1'.$centro.'>'.$this->e($titulo).'</h1>'
            .'<p class="autor"'.$centro.'>'.$this->e($autor).'</p>';
        if (filled($sinopsis)) {
            $cuerpo .= '<p class="sinopsis">'.nl2br($this->e(trim((string) $sinopsis)), true).'</p>';
        }
        $sitio = $url !== '' ? (parse_url($url, PHP_URL_HOST) ?: $url) : '';
        $cuerpo .= '<p class="pie"'.$centro.'>'.$this->e($editorial);
        if ($sitio !== '') {
            $cuerpo .= '<br/><a href="'.$this->e($url).'">'.$this->e($sitio).'</a>';
        }
        $cuerpo .= '<br/>Ejemplar para: '.$this->e($ejemplarPara).'</p>'
            .'<p class="pie"'.$centro.'>Pasa la página para empezar a leer.</p></section>';

        return $this->pagina($titulo, $cuerpo);
    }

    private function capitulo(string $titulo, string $contenido): string
    {
        return $this->pagina($titulo, '<section><h1>'.$this->e($titulo).'</h1>'.$this->sinTituloRepetido($titulo, $contenido).'</section>');
    }

    /** Si el texto ya empieza con el título del capítulo (como en los pegados desde Google Docs), se quita para no repetirlo. */
    private function sinTituloRepetido(string $titulo, string $contenido): string
    {
        $limpio = fn (string $t) => mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', html_entity_decode(strip_tags($t), ENT_QUOTES, 'UTF-8')));

        if (preg_match('/^(\s*(?:<span[^>]*>\s*)*)<h[1-3][^>]*>(.*?)<\/h[1-3]>/is', $contenido, $m) && $limpio($m[2]) === $limpio($titulo)) {
            return $m[1].ltrim(substr($contenido, strlen($m[0])));
        }

        return $contenido;
    }

    /** Última página: el siguiente capítulo pendiente (si lo hay) y dónde mirar si hay novedades. */
    private function fin(string $titulo, ?array $proximo, array $enlaces): string
    {
        $centro = ' style="text-align:center;"';
        $cuerpo = '<section class="portada"'.$centro.'>';

        if ($proximo) {
            $cuerpo .= '<p class="pie"'.$centro.'>Siguiente capítulo</p>'
                .'<h1'.$centro.'>'.$this->e(mb_strtoupper($titulo)).' — '.$this->e($proximo['titulo']).'</h1>'
                .'<p class="autor"'.$centro.'>'.$this->e($proximo['fecha']).'</p>';
        } else {
            $cuerpo .= '<h1'.$centro.'>'.$this->e(mb_strtoupper($titulo)).'</h1>';
        }

        if (! empty($enlaces['serie'])) {
            $cuerpo .= '<p'.$centro.'>¿Hay capítulos nuevos? <a href="'.$this->e($enlaces['serie']).'">Mira la serie aquí</a>.</p>';
        }
        if (! empty($enlaces['suscripcion'])) {
            $cuerpo .= '<p'.$centro.'>¿Quieres que te avisemos? <a href="'.$this->e($enlaces['suscripcion']).'">Suscríbete por correo</a>.</p>';
        }

        return $this->pagina($titulo, $cuerpo.'</section>');
    }

    private function nav(string $titulo, array $paginas): string
    {
        $lista = '<li><a href="text/portada.xhtml">Portada</a></li>';
        foreach ($paginas as $p) {
            $lista .= '<li><a href="'.$p['file'].'">'.$this->e($p['titulo']).'</a></li>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE html>'
            .'<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops" xml:lang="es" lang="es">'
            .'<head><meta charset="utf-8"/><title>'.$this->e($titulo).'</title></head>'
            .'<body><nav epub:type="toc" id="toc"><h1>Índice</h1><ol>'.$lista.'</ol></nav></body></html>';
    }

    private function ncx(string $titulo, array $paginas): string
    {
        $puntos = '<navPoint id="n0" playOrder="1"><navLabel><text>Portada</text></navLabel><content src="text/portada.xhtml"/></navPoint>';
        foreach ($paginas as $i => $p) {
            $puntos .= '<navPoint id="n'.($i + 1).'" playOrder="'.($i + 2).'"><navLabel><text>'.$this->e($p['titulo']).'</text></navLabel><content src="'.$p['file'].'"/></navPoint>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<ncx xmlns="http://www.daisy.org/z3986/2005/ncx/" version="2005-1"><head></head>'
            .'<docTitle><text>'.$this->e($titulo).'</text></docTitle><navMap>'.$puntos.'</navMap></ncx>';
    }

    private function css(): string
    {
        return "body { font-family: Georgia, serif; line-height: 1.6; margin: 1em; }\n"
            ."h1 { font-size: 1.6em; margin: 1em 0 0.3em; }\n"
            .""
            .".portada { text-align: center; margin-top: 20%; }\n"
            .".portada h1 { font-size: 2em; }\n"
            .".autor { font-style: italic; }\n"
            .".sinopsis { margin: 2em 0; text-align: left; }\n"
            .".pie { font-size: 0.75em; color: #777; margin-top: 3em; }\n"
            ."img { max-width: 100%; height: auto; }\n";
    }

    /** HTML del editor → XHTML válido: sin scripts, imágenes locales incluidas y las remotas fuera. */
    private function aXhtml(string $html): string
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?><div id="raiz">'.$html.'</div>', LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        $xpath = new DOMXPath($dom);

        foreach ($xpath->query('//script|//style|//iframe|//object|//embed|//video|//audio|//form|//input|//button') as $nodo) {
            $nodo->parentNode?->removeChild($nodo);
        }
        $raiz = $xpath->query('//div[@id="raiz"]')->item(0);

        foreach ($xpath->query('//*[@*]') as $nodo) {
            if ($nodo === $raiz) {
                continue;
            }
            foreach (iterator_to_array($nodo->attributes) as $atributo) {
                if (str_starts_with(strtolower($atributo->name), 'on') || in_array($atributo->name, ['class', 'id', 'style'], true)) {
                    $nodo->removeAttribute($atributo->name);
                }
            }
        }
        foreach ($xpath->query('//img') as $img) {
            $nombre = $this->incluirImagen((string) $img->getAttribute('src'));
            if ($nombre === null) {
                $img->parentNode?->removeChild($img);

                continue;
            }
            $img->setAttribute('src', '../images/'.$nombre);
            if (! $img->hasAttribute('alt')) {
                $img->setAttribute('alt', '');
            }
            foreach (['width', 'height', 'srcset'] as $a) {
                $img->removeAttribute($a);
            }
        }

        $salida = '';
        foreach ($raiz?->childNodes ?? [] as $hijo) {
            $salida .= $dom->saveXML($hijo);
        }

        return $salida;
    }

    /** Copia al libro una imagen subida desde el editor (storage público); null si no es local. */
    private function incluirImagen(string $src): ?string
    {
        $ruta = parse_url($src, PHP_URL_PATH) ?: '';
        if (! str_starts_with($ruta, '/storage/') || str_contains($ruta, '..')) {
            return null;
        }

        $archivo = storage_path('app/public/'.substr($ruta, strlen('/storage/')));
        $ext = strtolower(pathinfo($archivo, PATHINFO_EXTENSION));
        $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif'][$ext] ?? null;
        if (! $mime || ! is_file($archivo)) {
            return null;
        }

        foreach ($this->imagenes as $img) {
            if ($img['ruta'] === $archivo) {
                return $img['nombre'];
            }
        }

        $nombre = 'img'.(count($this->imagenes) + 1).'.'.$ext;
        $this->imagenes[] = ['ruta' => $archivo, 'nombre' => $nombre, 'mime' => $mime];

        return $nombre;
    }
}
