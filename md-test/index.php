<?php
$cases = [
    'fija' => ['Imagen estática', 'El HTML inicial incluye la imagen.', 'media/fija.png'],
    'dinamica' => ['Imagen dinámica', 'JavaScript crea e inserta el elemento img.', 'media/dinamica.png'],
    'tardia' => ['Imagen retardada', 'JavaScript inserta la imagen tras 1500 ms.', 'media/tardia.png'],
    'directo' => ['Vídeo directo', 'El MP4 está en el HTML inicial.', 'media/clip.mp4'],
    'interactivo' => ['Vídeo interactivo', 'El botón asigna src e inicia la reproducción.', 'media/clip.mp4?modo=click'],
    'poster' => ['Miniatura de vídeo', 'El póster se carga antes de reproducir el vídeo.', 'media/poster.png + media/clip.mp4?modo=poster'],
    'mime' => ['Recursos sin extensión multimedia', 'El servidor indica el formato mediante Content-Type.', 'recurso.php?tipo=png + recurso.php?tipo=mp4'],
    'salto' => ['Redirección HTTP', 'Una respuesta 302 conduce al PNG local.', 'redireccion.php → media/destino.png'],
    'lenta' => ['Carga retardada', 'Abre la página y cancela antes de cuatro segundos.', 'lenta.php → media/lenta.png'],
    'duplicados' => ['Duplicados', 'Dos elementos comparten una URL idéntica.', 'media/duplicada.png × 2'],
];
$selected = $_GET['caso'] ?? '';
if ($selected === 'lenta' && basename($_SERVER['SCRIPT_FILENAME']) !== 'lenta.php') {
    header('Location: ./lenta.php', true, 302);
    exit;
}
if ($selected !== '' && (!is_string($selected) || !isset($cases[$selected]))) {
    http_response_code(404);
    exit;
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>MediaDownloader · Pruebas multimedia</title>
<link rel="icon" href="data:,">
<link rel="stylesheet" href="estilo.css">
<script defer src="pruebas.js"></script>
</head>
<body>
<header><a href="./">MediaDownloader / Todas las pruebas</a>
<h1><?= $selected ? $cases[$selected][0] : 'Pruebas multimedia' ?></h1>
<p>PNG y MP4 locales · Vídeo de 5 s · 640 × 360 px</p></header>
<main>
<?php foreach ($cases as $id => [$title, $description, $expected]):
    if ($selected && $selected !== $id) continue;
    $url = $id === 'lenta' ? 'lenta.php' : '?caso=' . $id;
?>
<article id="<?= $id ?>">
<h2><a href="<?= $url ?>"><?= $title ?></a></h2>
<p><?= $description ?></p>
<code><?= $expected ?></code>
<div class="preview">
<?php if ($id === 'fija'): ?>
<img src="media/fija.png" alt="Patrón fijo">
<?php elseif ($id === 'directo'): ?>
<video controls playsinline preload="metadata" src="media/clip.mp4"></video>
<?php elseif ($id === 'interactivo'): ?>
<video playsinline></video>
<button type="button">Reproducir</button>
<?php elseif ($id === 'poster'): ?>
<video controls playsinline preload="none" poster="media/poster.png" src="media/clip.mp4?modo=poster"></video>
<?php elseif ($id === 'mime'): ?>
<img src="recurso.php?tipo=png" alt="PNG servido por PHP">
<video controls playsinline preload="metadata" src="recurso.php?tipo=mp4"></video>
<?php elseif ($id === 'salto'): ?>
<img src="redireccion.php" alt="Destino de la redirección">
<?php elseif ($id === 'lenta'): ?>
<?php if ($selected): ?>
<img src="media/lenta.png" alt="Respuesta retardada">
<?php else: ?>
<a href="lenta.php">Abrir página lenta →</a>
<?php endif; ?>
<?php elseif ($id === 'duplicados'): ?>
<img src="media/duplicada.png" alt="Primera referencia">
<img src="media/duplicada.png" alt="Segunda referencia">
<?php endif; ?>
</div>
<output aria-live="polite">Pendiente</output>
</article>
<?php endforeach; ?>
</main>
</body>
</html>
