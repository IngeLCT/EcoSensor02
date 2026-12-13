'use strict';

for (const card of document.querySelectorAll('article')) {
  const box = card.querySelector('.preview');
  const output = card.querySelector('output');
  const results = new Map();
  function report(key, message) {
    results.set(key, message);
    output.textContent = [...results].map(([k, v]) => k + ' · ' + v).join('\n');
  }

  function observeImage(img, key) {
    function update() {
      report(key, img.naturalWidth ? 'Cargada' : 'Error de carga');
    }
    report(key, 'Cargando…');
    img.onload = img.onerror = update;
    if (img.complete && img.src) update();
  }

  box.querySelectorAll('img').forEach((img, i) => observeImage(img, 'PNG ' + (i + 1)));
  if (['dinamica', 'tardia'].includes(card.id)) {
    const start = performance.now();
    function insert() {
      const img = new Image();
      img.alt = card.querySelector('h2').textContent;
      observeImage(img, 'PNG');
      img.src = 'media/' + card.id + '.png';
      box.append(img);
      report('JS', 'Imagen insertada en ' + Math.round(performance.now() - start) + ' ms');
    }
    if (card.id === 'tardia') {
      report('JS', 'Esperando 1500 ms…');
      setTimeout(insert, 1500);
    } else insert();
  }
  if (box.querySelector('a')) report('Página', 'Esperando apertura manual');

  const video = box.querySelector('video');
  if (!video) continue;
  function updateVideo() {
    let state = 'Cargando metadatos…';
    if (video.error) state = 'Error ' + video.error.code;
    else if (!video.hasAttribute('src')) state = 'Sin src · Esperando clic';
    else if (video.ended) state = 'Finalizado';
    else if (!video.paused) state = 'Reproducción solicitada';
    else if (video.readyState >= 1) state = 'Metadatos disponibles · ' + video.duration + ' s';
    else if (video.poster) state = 'Esperando reproducción';
    report('MP4', state);
  }
  for (const event of ['loadedmetadata', 'pause', 'ended', 'error']) {
    video.addEventListener(event, updateVideo);
  }
  video.onplaying = () => report('MP4', 'Reproduciendo');
  updateVideo();
  if (video.poster) {
    // El elemento video no emite un evento de carga para su póster.
    const probe = new Image();
    observeImage(probe, 'Póster');
    probe.src = video.poster;
  }
  const button = box.querySelector('button');
  if (button) button.onclick = async () => {
    if (!video.hasAttribute('src')) {
      video.src = 'media/clip.mp4?modo=click';
      video.controls = true;
    }
    report('JS', 'src asignado');
    try {
      await video.play();
      button.hidden = true;
      report('JS', 'play() completado');
    } catch (error) {
      report('JS', 'play() falló · ' + error.name);
    }
  };
}
