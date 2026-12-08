# Módulo de Soporte (tickets por correo + tablero Kanban)

Área de soporte para `https://factura.theexperts.com.co/alejo/admin/soporte/`.

- Cada correo que llega al buzón de soporte **abre un ticket** con número consecutivo (#000123).
- Los tickets se ven en un **tablero Kanban** (Nuevo → Abierto → En progreso → Esperando cliente → Cerrado). Las tarjetas se mueven arrastrándolas.
- Desde el ticket se **responde al cliente desde la interfaz**: la respuesta sale por correo y, cuando el cliente contesta, su mensaje vuelve al mismo ticket. El correo solo es el medio de comunicación.
- **Notas internas** (el cliente no las ve), adjuntos, prioridad, agente asignado y búsqueda.
- **Respuestas automáticas configurables** (menú *Respuestas automáticas*):
  1. *Ticket abierto*: acuse de recibo con el número del ticket.
  2. *Formato de respuesta del agente*: saludo y firma que envuelven cada respuesta.
  3. *Cierre por inactividad*: si el ticket lleva **N días** en “Esperando cliente” sin respuesta, se cierra solo y se le avisa al cliente.
  4. *Cierre por un agente*: aviso cuando un agente cierra el ticket.
- Si el cliente responde a un ticket cerrado, este se reabre (es configurable).
- Se ignoran las respuestas automáticas, como “fuera de oficina” o los rebotes, para evitar bucles.

Requisitos: PHP 7.4 o superior (funciona con 8.x) y MySQL o MariaDB. No necesita Composer ni la extensión `php-imap`.

## Instalación en cPanel (unos 10 minutos)

1. **Crear el buzón**: cPanel → *Cuentas de correo* → crear, por ejemplo, `soporte@theexperts.com.co`.
2. **Base de datos**: cPanel → *Bases de datos MySQL* → crear una base y un usuario con todos los privilegios. También puede usar la base de la facturación, porque todas las tablas de este módulo empiezan por `sp_`.
3. **Subir archivos**: *Administrador de archivos* → `public_html/alejo/admin/` → *Cargar* `soporte.zip` → *Extraer*. Debe quedar la carpeta `public_html/alejo/admin/soporte/`.
4. **Instalar**: abrir `https://factura.theexperts.com.co/alejo/admin/soporte/install.php`, escribir los datos de la base y crear el administrador.
5. **Borrar `install.php`** desde el Administrador de archivos.
6. **Configurar el correo**: entrar al módulo → *Configuración*:
   - Recepción (IMAP): servidor `mail.theexperts.com.co`, puerto 993, SSL, usuario y contraseña del buzón.
   - Envío (SMTP): servidor `mail.theexperts.com.co`, puerto 465, SSL, el mismo usuario y contraseña.
   - Pulsar **Probar envío** y **Probar recepción**.
   
   Los datos exactos aparecen en cPanel → *Cuentas de correo* → *Connect Devices*.
7. **Cron** (recomendado): cPanel → *Trabajos de cron* → *Cada 5 minutos*, con el comando que aparece en *Configuración*, por ejemplo:
   ```
   /usr/local/bin/php /home/USUARIO/public_html/alejo/admin/soporte/cron.php
   ```
   Sin cron, el correo se revisa cuando alguien abre el tablero o pulsa *Revisar correo*. Pero el **cierre por inactividad** necesita el cron, o que alguien entre al tablero.
8. **Enlace en el admin**: agregar en el menú del panel de facturación un enlace a `soporte/`.

### Opcional: recepción instantánea
cPanel → *Reenviadores* → *Agregar reenviador* → dirección `soporte` → *Avanzado* → *Canalizar a un programa*: `public_html/alejo/admin/soporte/pipe.php`. El archivo debe tener permisos 755. Con esto no hace falta esperar al cron.

## Estructura

| Archivo | Función |
|---|---|
| `index.php` | Tablero Kanban, filtros y búsqueda |
| `ticket.php` | Conversación, responder, nota interna y propiedades |
| `nuevo.php` | Crear ticket manual (teléfono, WhatsApp…) |
| `plantillas.php` | Respuestas automáticas y regla de cierre por inactividad |
| `ajustes.php` | Correo IMAP/SMTP, agentes y cron |
| `cron.php` / `pipe.php` | Lectura del buzón y cierres automáticos |
| `includes/` | Lógica: tickets, analizador MIME, clientes SMTP e IMAP |
| `adjuntos/` | Archivos adjuntos (sin acceso directo desde la web) |

## Seguridad
- Las contraseñas de los agentes se guardan con `password_hash`. Las del correo se guardan cifradas con la clave `app_key` de `config.php`.
- Todos los formularios tienen protección CSRF. Las consultas a la base usan parámetros preparados.
- `.htaccess` bloquea el acceso a `config.php`, `includes/` y `adjuntos/`. Los adjuntos solo se descargan con sesión iniciada.
