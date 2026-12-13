# MediaDownloader · Pruebas aisladas

Base prevista tras el despliegue: https://ambiental-lct01.ecosensor.com.mx/md-test/

Se requiere PHP 7.1 o posterior con index.php como índice y servicio de archivos estáticos. No se necesita instalación adicional. Todas las rutas son relativas a esta carpeta.

## Archivos y casos

index.php genera el catálogo y las vistas individuales. estilo.css adapta las tarjetas al ancho disponible. pruebas.js registra cargas y errores, inserta imágenes y controla la reproducción. recurso.php sirve dos archivos fijos, redireccion.php responde con un destino fijo y lenta.php espera cuatro segundos antes de generar su página. media/ contiene los patrones originales y un clip H.264 sin audio de 640 × 360, 20 fps y 5 s.

| Vista individual | Resultado esperado |
| --- | --- |
| [?caso=fija](./?caso=fija) | img en el HTML original con media/fija.png |
| [?caso=dinamica](./?caso=dinamica) | JS inserta media/dinamica.png al ejecutarse |
| [?caso=tardia](./?caso=tardia) | JS inserta media/tardia.png tras al menos 1500 ms |
| [?caso=directo](./?caso=directo) | video con media/clip.mp4 y precarga de metadatos |
| [?caso=interactivo](./?caso=interactivo) | Sin src hasta pulsar Reproducir. Después solicita media/clip.mp4?modo=click |
| [?caso=poster](./?caso=poster) | media/poster.png como póster de media/clip.mp4?modo=poster. JS comprueba también el PNG mediante Image |
| [?caso=mime](./?caso=mime) | recurso.php?tipo=png sirve media/mime.png y recurso.php?tipo=mp4 sirve media/clip.mp4 |
| [?caso=salto](./?caso=salto) | redireccion.php devuelve 302 a ./media/destino.png |
| [lenta.php](./lenta.php) | Tras 4 s llega el HTML con media/lenta.png. El catálogo solo enlaza esta página |
| [?caso=duplicados](./?caso=duplicados) | Dos img con la misma URL media/duplicada.png |

Los parámetros modo distinguen solicitudes al mismo archivo. La caché puede agrupar referencias idénticas. Para comprobar detección por evento, usar las vistas individuales. Los navegadores pueden ignorar las sugerencias de precarga.

## Comprobación después del despliegue

1. Abrir la URL base y confirmar que aparecen diez tarjetas. En las herramientas de desarrollo activar el registro de red y desactivar la caché. Abrir cada enlace individual en MediaDownloader y comparar con la tabla.
2. Comparar el código fuente con el DOM después de ejecutar JS. Revisar el tiempo de inserción, la ausencia inicial de src en el vídeo interactivo y la reproducción tras pulsar el botón. Comprobar el póster por separado del MP4.
3. Cancelar la navegación a lenta.php durante el primer segundo y comprobar que el cliente descarta el resultado. Repetir sin cancelar y confirmar la imagen. Cancelar en el cliente puede dejar PHP esperando hasta completar los cuatro segundos.
4. Ejecutar en PowerShell contra el despliegue público.

~~~powershell
$base = 'https://ambiental-lct01.ecosensor.com.mx/md-test'
curl.exe -I "$base/recurso.php?tipo=png"
curl.exe -I "$base/recurso.php?tipo=mp4"
curl.exe -sS -D - -o NUL -r 0-99 "$base/recurso.php?tipo=mp4"
curl.exe -sS -D - -o NUL -r 95840- "$base/recurso.php?tipo=mp4"
curl.exe -IL "$base/redireccion.php"
curl.exe -sS -D - -o NUL -r 0-99 "$base/media/clip.mp4"
~~~

GET completo y HEAD deben devolver 200, image/png o video/mp4 y Content-Length según la tabla. HEAD omite el cuerpo e ignora Range. Para el MP4 por PHP se anuncia Accept-Ranges: bytes. GET admite un rango cerrado, abierto o de sufijo. El primero del ejemplo devuelve 206, Content-Range: bytes 0-99/95840 y longitud 100. El segundo devuelve 416, Content-Range: bytes */95840 y longitud 0. Los rangos múltiples o mal formados también reciben 416. Un tipo desconocido devuelve 404. La redirección debe producir 302 seguido de 200. Verificar el 206 del MP4 estático por separado porque depende del alojamiento.

## Integridad de media/

Comparar los archivos descargados con Get-FileHash -Algorithm SHA256 y el tamaño en bytes.

| Archivo | Bytes | SHA-256 |
| --- | ---: | --- |
| clip.mp4 | 95840 | 1E6E59ABAE78730E3DABCC821AFE62E3747EA1F9D492854F652362C7ED852F2A |
| destino.png | 13260 | F5B9E30BD7906858F30F4868CE9C6B4E70316E1B945F6416C48B5319DBF7C261 |
| dinamica.png | 13263 | 029649C17295769766F9CBAC6C1DD8B92E703645A10E833FC04B28DA9312642E |
| duplicada.png | 13319 | 331E8CB726AD227E98EB3AE7D80486A52AC378416D452F4342670CBBE6D79F27 |
| fija.png | 11585 | 8BD323EDC3765E27E7899B3DEA8B6C0378C22262604EE0342BE238020D747E87 |
| lenta.png | 11671 | B865F812C4669FD2BE5860EDABDA30581F7DCC2BE0581FB52142A92F61F0FFAD |
| mime.png | 11056 | 1324B4F0D836D466B3BC71BB0459A2872C83CE9468AAD9AA454115339FA23C15 |
| poster.png | 13354 | A549F1EA163C4369A9BEBB31A8E0182CB122CCC1E04F96F3F721D69D56471302 |
| tardia.png | 12344 | 6F691F7A690DC7F81A635140F71C69F81EBCB1A3B28B15B8A718CEC544E522E1 |
