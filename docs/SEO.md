# SEO, GEO y AEO del tema

Todo lo que buscadores y asistentes de IA leen del sitio lo genera el tema a partir del contenido cargado. No hace falta plugin de SEO. Este documento explica qué sale solo, qué completa el cliente y cómo verificar.

## Qué genera el tema

| Qué | Dónde | Fuente |
|-----|-------|--------|
| `<title>` por tipo de página | `inc/seo.php` → `sm_document_title_parts()` | Título + álbum + "Letra y acordes de Santiago Moraes" |
| Meta description | `inc/seo.php` → `sm_get_meta_description()` | Canción: tonalidad, capo, disco, año. Álbum: descripción del término o resumen con cantidad de temas |
| Canonical (única) | `inc/seo.php` | Se quita la de core para no duplicar |
| Robots `noindex,follow` | `inc/seo.php` → `sm_wp_robots()` | Búsqueda, 404, fechas, adjuntos, archivos de `genero`, canciones **sin** letra, páginas que redirigen (`/shows/`, `/musica/`, `/acordes/`) |
| Open Graph + Twitter Cards | `inc/seo.php` → `sm_seo_meta_tags()` | Imagen: portada del disco → "Imagen para redes" (Hero) → icono del sitio → `assets/images/og-default.png` |
| JSON-LD (`@graph`) | `inc/schema.php` | `MusicGroup` + `WebSite` en todas; `MusicAlbum` con tracklist; `MusicRecording` + `MusicComposition` con la letra limpia; `MusicEvent` (home, desde Bandsintown); `ItemList` (Cancionero); `BreadcrumbList` |
| Sitemap XML | `inc/seo.php` | Solo URLs indexables: canciones con letra, páginas que no redirigen, álbumes. Sin `genero` ni usuarios |
| `robots.txt` | `inc/seo.php` | Bloquea búsqueda interna, apunta a `llms.txt`; core agrega el `Sitemap:` |
| `/llms.txt` y `/llms-full.txt` | `inc/llms.php` | Resumen en Markdown para asistentes de IA; la versión full incluye las letras |
| HSTS y anti-enumeración de usuarios | `inc/security.php` | `?author=N` → home antes de que core revele el usuario |

## Qué completa el cliente

Apariencia → Santiago Moraes → **SEO**:

- **Bio corta del artista**: dos o tres oraciones. Aparece en el pie de página y es lo que Google y los asistentes usan para describir al artista (`MusicGroup.description`, `llms.txt`).
- **Ciudad de origen** y **Géneros**.
- **Otros perfiles oficiales**: Apple Music, Deezer, Wikipedia, MusicBrainz, Genius… Una URL por línea. Cuantos más perfiles verificables, más fuerte la entidad.
- **Título y descripción de la home** si se quiere algo distinto al automático.

Y por contenido:

- Cada **álbum** debería tener descripción, año y portada (la portada es la imagen al compartir cualquier canción del disco).
- Una **canción sin letra cargada** queda `noindex` y fuera del sitemap hasta que se cargue la letra. Es a propósito: la página solo tiene título y links.
- El **extracto** de una canción, si se completa, reemplaza la descripción automática.

## Cómo verificar

- Rich Results: <https://search.google.com/test/rich-results> con una canción y un álbum.
- Schema validator: <https://validator.schema.org/>.
- `curl -s https://santiagomoraes.com.ar/llms.txt`
- `curl -s https://santiagomoraes.com.ar/wp-sitemap-posts-cancion-1.xml | grep -c "<loc>"` debe coincidir con la cantidad de canciones con acordes.
- Después de cada deploy: **purgar LiteSpeed Cache** (los `<head>` quedan cacheados).

## Pendientes fuera del tema

- Borrar o despublicar las páginas `/shows/`, `/musica/` y la canción de prueba `prueba-de-acordes` en producción (hoy redirigen o están noindex, pero siguen existiendo).
- Reclamar el Knowledge Panel de Google y cargar los mismos perfiles en Spotify for Artists / Apple Music for Artists.
