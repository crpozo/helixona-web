# Helixona website

Tema hijo de WordPress (Hello Elementor) de helixona.com. El código vive en
`wp-content/themes/hello-theme-child-master/`. Ver `README.md` para el detalle.

## Ramas y sitios

Cada rama se publica sola. El servidor revisa este repo cada minuto y copia el
tema al sitio de la rama que cambió (`deploy/sync.sh`).

| Rama | Sitio | Cuándo se usa |
|---|---|---|
| `development` | https://helixona.com/development/ | Trabajo nuevo, aún sin revisar |
| `staging` | https://helixona.com/staging/ | Lo que el cliente revisa |
| `main` | https://helixona.com/ (live) | Solo lo ya aprobado en staging |

## Cómo publicar

- **"Súbelo a staging" / un cambio normal:** el cambio debe terminar en la rama
  `staging`. Si la sesión no puede hacer push directo a `staging`, abre un pull
  request hacia `staging` y haz merge. En uno o dos minutos está en el sitio.
- **"Súbelo a development":** igual, con la rama `development`.
- **"Súbelo a live" / "a producción":** abre un pull request de `staging` hacia
  `main` con el resumen de lo que entra. Haz merge solo cuando la persona lo
  pida de forma explícita en el chat ("súbelo a live", "publícalo"). Nunca
  lleves a `main` algo que no pasó antes por `staging`, y nunca hagas push
  directo ni force-push a `main`.
- Después de publicar, abre la página del sitio y confirma que el cambio se ve.
  Si no aparece en unos minutos, el commit fue rechazado (por ejemplo, error de
  sintaxis PHP): revisa el código, no reintentes a ciegas.

## Reglas

- Antes de subir PHP, revisa la sintaxis (`php -l archivo.php`). El servidor
  rechaza un commit con errores de sintaxis y el sitio queda como estaba.
- Solo se despliega la carpeta del tema. El contenido editado dentro de
  WordPress (páginas, ajustes, la dirección del servicio de Soli) está en la
  base de datos de cada sitio y no viaja con git.
- El sitio responde 404 a clientes sin User-Agent de navegador, y en
  `/staging` y `/development` la API se usa con `?rest_route=` en vez de
  `/wp-json/`.
- No subas contraseñas, llaves ni archivos `.env`. El repo es público.
- `infra/soli-web/` es el servicio de AWS del asistente Soli. Cambiarlo aquí no
  lo despliega: lo ejecuta a mano quien tiene acceso a esa cuenta de AWS.
- Velocidad: `inc/performance.php` reescribe el HTML final de cada página pública
  (un solo CSS, scripts diferidos, imágenes WebP). Para descartar que un problema
  venga de ahí, abre la página con `?hx_perf=0`. Al medir con Lighthouse o
  PageSpeed, visita antes la página un par de veces: las copias WebP se generan
  en segundo plano.
- Copy del sitio en inglés. Conversación con el equipo en español.
