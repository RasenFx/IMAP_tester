# IMAP Tester

Herramienta web sencilla para **verificar credenciales de un servidor IMAP**. Ingresas los datos de conexión en un formulario y la aplicación intenta autenticar contra el servidor real, indicando si las credenciales son correctas o el motivo del fallo.

Construida en **PHP nativo** (sin frameworks ni dependencias externas): habla el protocolo IMAP directamente por socket sobre TLS usando la extensión `openssl`. No requiere la extensión `imap` de PHP ni levantar ningún servidor adicional.

---

## Tabla de contenido

- [Características](#características)
- [Requisitos](#requisitos)
- [Estructura del proyecto](#estructura-del-proyecto)
- [Manual de usuario](#manual-de-usuario)
- [Despliegue (Deploy)](#despliegue-deploy)
- [Configuración común de servidores IMAP](#configuración-común-de-servidores-imap)
- [Solución de problemas](#solución-de-problemas)
- [Notas de seguridad](#notas-de-seguridad)

---

## Características

- Formulario simple: host, puerto, usuario, contraseña y opción de conexión segura (TLS).
- Verificación **real** de credenciales mediante login IMAP.
- Mensajes de error claros en español (host no encontrado, puerto cerrado, fallo de autenticación, error de certificado, timeout).
- En caso de éxito muestra el número de mensajes en INBOX, no leídos y el tiempo de respuesta.
- Opción para **ignorar errores de certificado** (servidores con certificado autofirmado).
- No ofrece guardar las credenciales en el gestor de contraseñas del navegador.
- Sin dependencias: solo PHP con `openssl`.

---

## Requisitos

| Requisito | Detalle |
|-----------|---------|
| PHP | 8.0 o superior (probado en 8.3) |
| Extensión `openssl` | Habilitada (viene activa por defecto en Laragon/XAMPP/WAMP) |
| Servidor web | Apache o Nginx (o el servidor embebido de PHP para pruebas) |
| Navegador | Cualquiera moderno (usa `fetch` y `AbortController`) |

> **No** se necesita la extensión `imap` de PHP, ni Node.js, ni Composer.

Para comprobar que `openssl` está activo:

```bash
php -m | findstr openssl    # Windows
php -m | grep openssl       # Linux/Mac
```

---

## Estructura del proyecto

```
emailtester/
├── index.php        # Interfaz: formulario HTML + JavaScript del cliente
├── api.php          # Endpoint JSON: recibe el POST y valida los datos
├── imap_test.php    # Lógica IMAP: conexión por socket y login al servidor
└── README.md        # Este archivo
```

---

## Manual de usuario

### Acceso

Abre la aplicación en el navegador:

```
https://emailtester.test
```

### Campos del formulario

| Campo | Descripción | Ejemplo |
|-------|-------------|---------|
| **Servidor (host)** | Dirección del servidor IMAP. | `imap.gmail.com` |
| **Puerto** | Puerto de conexión. Si lo dejas vacío, usa 993 (TLS) o 143 (sin cifrar). | `993` |
| **Usuario / Email** | Cuenta a verificar. Suele ser el email completo. | `usuario@dominio.com` |
| **Contraseña** | Contraseña de la cuenta o contraseña de aplicación. | `••••••••` |
| **Conexión segura (TLS/SSL)** | Marcado = conexión cifrada directa (puerto 993). Recomendado. | ✅ |
| **Ignorar errores de certificado** | Márcalo solo si el servidor usa un certificado autofirmado. | ☐ |

### Cómo usarla

1. Completa **Servidor**, **Usuario** y **Contraseña** (obligatorios).
2. Ajusta el **puerto** y la casilla de **conexión segura** según tu servidor.
3. Pulsa **Probar conexión**.
4. Espera el resultado:

   - ✅ **Verde** — *"Conexión y autenticación correctas"*. Las credenciales son válidas. Se muestra info de la bandeja de entrada y el tiempo de respuesta.
   - ❌ **Rojo** — Las credenciales o la configuración fallan. El mensaje indica la causa (ver [Solución de problemas](#solución-de-problemas)).

> La prueba tiene un límite de 20 segundos. Si el servidor no responde en ese tiempo, verás un mensaje de timeout en lugar de quedarse esperando indefinidamente.

---

## Despliegue (Deploy)

### Opción A — Laragon (entorno recomendado / actual)

Laragon crea automáticamente un host virtual por cada carpeta dentro de `www`.

1. Copia la carpeta del proyecto en la raíz web de Laragon:

   ```
   D:\laragon\www\emailtester\
   ```

2. Asegúrate de que contiene `index.php`, `api.php` e `imap_test.php`.

3. (Si el dominio no existe aún) En la bandeja del sistema: **Laragon → Menú → Apache/Nginx → Reload**, o **Laragon → Tools → Auto virtual hosts** para regenerar los hosts.

4. Abre en el navegador:

   ```
   https://emailtester.test
   ```

   > El dominio `emailtester.test` lo genera Laragon a partir del nombre de la carpeta. Si usas otro nombre de carpeta, el dominio será `https://<nombre-carpeta>.test`.

No hay que instalar dependencias ni ejecutar comandos: el proyecto funciona tal cual.

### Opción B — Servidor embebido de PHP (pruebas rápidas)

Útil para probar sin un servidor web completo:

```bash
cd emailtester
php -S localhost:8000
```

Luego abre `http://localhost:8000`.

### Opción C — Apache / Nginx en producción

1. Sube los archivos al directorio público del servidor (por ejemplo `/var/www/emailtester`).
2. Apunta un *virtual host* / *server block* a esa carpeta con `index.php` como índice.
3. Verifica que PHP-FPM tenga la extensión `openssl` habilitada.
4. **Sirve siempre por HTTPS** (las credenciales viajan en el cuerpo del POST).

Ejemplo mínimo de bloque Nginx:

```nginx
server {
    listen 443 ssl;
    server_name emailtester.midominio.com;
    root /var/www/emailtester;
    index index.php;

    ssl_certificate     /ruta/fullchain.pem;
    ssl_certificate_key /ruta/privkey.pem;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }
}
```

### Verificación post-deploy

Comprueba que el endpoint responde correctamente:

```bash
curl -X POST https://emailtester.test/api.php \
  -H "Content-Type: application/json" \
  -d "{}"
```

Respuesta esperada:

```json
{"ok":false,"error":"Faltan datos: host, usuario y contraseña son obligatorios."}
```

---

## Configuración común de servidores IMAP

| Proveedor | Host | Puerto | Conexión segura | Notas |
|-----------|------|--------|-----------------|-------|
| Gmail | `imap.gmail.com` | 993 | ✅ TLS | Requiere **contraseña de aplicación** (con 2FA activado). |
| Outlook / Microsoft 365 | `outlook.office365.com` | 993 | ✅ TLS | Puede requerir OAuth en algunas cuentas. |
| Yahoo | `imap.mail.yahoo.com` | 993 | ✅ TLS | Requiere contraseña de aplicación. |
| iCloud | `imap.mail.me.com` | 993 | ✅ TLS | Requiere contraseña de aplicación. |
| cPanel / hosting genérico | `mail.tudominio.com` | 993 | ✅ TLS | Si usa cert. autofirmado, marca "Ignorar errores de certificado". |

> **Nota:** actualmente solo se admite **TLS directo** (puerto 993). Si tu servidor usa STARTTLS sobre el puerto 143, ese modo aún no está soportado.

---

## Solución de problemas

| Mensaje | Causa probable | Solución |
|---------|----------------|----------|
| *Autenticación fallida: usuario o contraseña incorrectos.* | Credenciales erróneas o se requiere contraseña de aplicación. | Verifica usuario/contraseña. En Gmail/Yahoo/iCloud usa una contraseña de aplicación. |
| *No se encontró el host.* | Nombre del servidor mal escrito o sin DNS. | Revisa el campo "Servidor". |
| *Conexión rechazada.* | Puerto incorrecto o servicio inactivo. | Revisa el puerto (993/143). |
| *Tiempo de espera agotado.* | Firewall, puerto bloqueado o STARTTLS no soportado. | Revisa firewall; prueba el puerto correcto. |
| *Error de TLS/certificado.* | Certificado autofirmado o no válido. | Marca "Ignorar errores de certificado". |
| *La prueba tardó demasiado y se canceló.* | El servidor no respondió en 20 s. | Revisa host/puerto/firewall. |
| *Respuesta inesperada del servidor.* | Error de PHP en el servidor. | Revisa que `openssl` esté habilitado y mira el log de PHP/Apache. |

---

## Notas de seguridad

- **Las credenciales no se almacenan**: solo se usan en memoria durante la prueba y se descartan al terminar la petición. No hay base de datos ni logs de contraseñas.
- Las credenciales viajan en el cuerpo del POST: **usa siempre HTTPS** (Laragon ya sirve `*.test` por HTTPS).
- La opción "Ignorar errores de certificado" desactiva la verificación TLS; úsala solo en servidores de confianza, ya que reduce la protección contra ataques *man-in-the-middle*.
- Esta herramienta está pensada para uso interno / administración. Si la expones públicamente, protégela con autenticación (por ejemplo, *basic auth* en el servidor web).
