```
  ___               _          _ 
 |_ _|___ ___  __ _| |__   ___| |
  | |/ __/ __|/ _` | '_ \ / _ \ |
  | |\__ \__ \ (_| | |_) |  __/ |
 |___|___/___/\__,_|_.__/ \___|_|
```

Tlania es una distribución y una interfaz gráfica de código abierto para sistemas de comunicaciones unificadas, basada en [Issabel](https://www.issabel.org/ "Sitio de Issabel").

Usa como núcleo el software de PBX de código abierto [Asterisk©](http://www.asterisk.org/ "Página de Asterisk").

My Extension
----

Autoservicio del usuario de una extensión: llamada en espera, No Molestar, desvíos (siempre,
si no contesta, si está ocupado), opciones de grabación, nombre del llamante y código QR de
aprovisionamiento. Incluye una API SOAP con las mismas operaciones.

Modernización (rama `modernization`)
----

Este fork porta el módulo a **AlmaLinux 10 + PHP 8.5 (Remi) + MariaDB 11.8 + Asterisk 24**,
junto con los forks `framework`, `firstboot`, `config_helpers`, `tlaniaPBX`, `pbx` y `system`.

- **Empaquetado:** paquete Debian `tlania-my-extension` (rama `debian13`, `debian/`; Debian no
  admite guion bajo en el nombre del paquete, el repositorio conserva el suyo). Instala
  `/var/www/html/modules/myex_config` y `/usr/share/tlania/module_installer/tlania-my-extension/`
  (`menu.xml`, `module.conf`, `setup/installer.php`). El paquete no ejecuta nada por su cuenta: el
  activador de `tlania-framework` lee `module.conf`, agrega el menú, borra el id antiguo
  `myextension` y ejecuta `setup/installer.php` como `asterisk` en cada aplicación, que da acceso
  al módulo a todos los grupos que no son administradores. Depende de
  `tlania-framework (>= 5.0.0.31)` y `tlaniapbx (>= 2.12.0.27)`; recomienda `php8.4-soap`.
- **PHP 8.5:** la API SOAP vuelve a cargar (constructores y métodos incompatibles con PHP 8
  corregidos); sin errores fatales si falta `qr_batch`, si falla la conexión a AMI o si faltan
  parámetros.
- **Asterisk 24 e tlaniaPBX:** No Molestar y el desvío actualizan también los estados de
  dispositivo (`Custom:DND`, `Custom:DEVDND`, `Custom:CF`, `Custom:DEVCF`), igual que
  tlaniaPBX, para que las luces BLF de los teléfonos queden bien.
- **Seguridad:** la extensión siempre sale de la sesión (no se puede cambiar otra), el guardado
  lleva un token CSRF, los números se validan estrictamente antes de llegar a AMI y el nombre
  del llamante se muestra escapado.

**Pruebas:** `php tests/myext_test.php`, `TLANIA_DEB_DIR=<directorio con el .deb> bash
tests/packaging_test.sh` y, como root con `tlaniapbx` instalado, `bash tests/deb_lifecycle_test.sh`
(la CI aún no instala `tlaniapbx`, por eso esa prueba está en `.github/ci/skip` y el paquete en
`.github/ci/noinstall`).

Construcción e instalación en Debian 13
----

```sh
sudo apt-get build-dep ./
dpkg-buildpackage -us -uc -b
sudo apt-get install ../tlania-my-extension_*_all.deb
```

License
----

GPLv2 or Later

>This program is free software; you can redistribute it and/or
>modify it under the terms of the GNU General Public License
>as published by the Free Software Foundation; either version 2
>of the License, or (at your option) any later version.

>This program is distributed in the hope that it will be useful,
>but WITHOUT ANY WARRANTY; without even the implied warranty of
>MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
>GNU General Public License for more details.

>You should have received a copy of the GNU General Public License
>along with this program; if not, write to the Free Software
>Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA.

### jQuery 3 (noviembre 2026)

Requiere `tlania-framework >= 5.0.0-11` (jQuery 3.7.1, jQuery UI 1.14.2). bootstrap-select actualizado a 1.13.18 para jQuery 3 y Bootstrap 3.4.
- No molestar y desvío: si falla la actualización del estado del dispositivo (luz BLF), se deshace el cambio; antes se informaba error aunque el cambio quedaba activo.

Créditos y licencia
----

Tlania está basada en [Issabel](https://www.issabel.org/) y es software de código abierto. Este repositorio conserva las licencias y los avisos de copyright del software original (ver la etiqueta `License` del paquete y las cabeceras de cada archivo).

La modernización de esta versión (AlmaLinux 10, PHP 8.5, Asterisk 24 y MariaDB 11.8) fue realizada por **Evert Daniel Romero Garrido** ([taniapbx@gmail.com](mailto:taniapbx@gmail.com)).
