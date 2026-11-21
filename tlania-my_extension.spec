%define modname my_extension

Summary: Tlania My Extension 
Name: tlania-my_extension
Version: 5.0.0
Release: 6
License: GPL-2.0-only
Group:   Applications/System
Source0: tlania-%{modname}-%{version}.tar.gz
#Source0: %{modname}_%{version}-4.tgz
BuildArch: noarch
# %%post: tlania-menumerge, tlania-menuremove; setup/installer.php se ejecuta como
# asterisk mediante runuser/setsid (util-linux) con php-cli + PDO SQLite
Requires(post): tlania-framework >= 5.0.0-11
Requires(post): util-linux
Requires(post): php-cli
Requires(post): php-pdo
Requires(preun): tlania-framework >= 5.0.0-11
# generarDSNSistema() aplica rawurlencode a las credenciales del DSN, paloACL, SOAPhandler
Requires: tlania-framework >= 5.0.0-11
# AGI_AsteriskManager: /var/lib/asterisk/agi-bin/phpagi-asmanager.php
Requires: tlaniaPBX >= 2.12.0
Requires: php-cli
Requires: php-pdo
# Solo el endpoint SOAP (scenarios/soap.php) lo necesita
Recommends: php-soap

Obsoletes: elastix-my_extension
Provides: elastix-my_extension
# D5: upgrade path from the package of the old name (same version line)
Obsoletes: issabel-my_extension < %{version}-%{release}
Provides: issabel-my_extension = %{version}-%{release}

%description
Tlania My Extension

%prep
%setup -n %{name}-%{version}

%install
rm -rf %{buildroot}

# Módulo web
mkdir -p    %{buildroot}/var/www/html/modules/
mv modules/myex_config %{buildroot}/var/www/html/modules/

# Datos que necesita el scriptlet %%post (menu.xml, setup/installer.php)
mkdir -p    %{buildroot}/usr/share/tlania/module_installer/%{name}-%{version}-%{release}/
mv setup/   %{buildroot}/usr/share/tlania/module_installer/%{name}-%{version}-%{release}/
mv menu.xml %{buildroot}/usr/share/tlania/module_installer/%{name}-%{version}-%{release}/

%post
pathModule="/usr/share/tlania/module_installer/%{name}-%{version}-%{release}"

# Agregar el módulo a los menús de Tlania.
tlania-menumerge "$pathModule/menu.xml"

# Las builds antiguas registraban el módulo con el id de menú "myextension";
# eliminar un id que no existe no hace nada.
tlania-menuremove "myextension"

# Otorgar la página de configuración a todo grupo no administrador (acl.db pertenece
# a asterisk, por lo que se ejecuta como asterisk, sin shell, en su propia sesión).
if ! setsid -w runuser -u asterisk -- /usr/bin/php "$pathModule/setup/installer.php" ; then
    echo "WARNING: $pathModule/setup/installer.php reported errors" >&2
fi

%clean
rm -rf %{buildroot}

%preun
if [ $1 -eq 0 ] ; then # Validation for desinstall this rpm
  echo "Delete My Extension menus"
  tlania-menuremove "%{modname}"
fi

%files
%defattr(-, root, root, -)
/var/www/html/modules/myex_config
/usr/share/tlania/module_installer/%{name}-%{version}-%{release}

%changelog
* Sat Nov 21 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-6
- Renamed from issabel-my_extension; part of Tlania 0.1.0 alpha.

* Sat Nov 21 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-5
- License tag in SPDX form (GPL-2.0-only), matching the license texts and source headers (license text file added).

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-4
- DND and call forward: when the device state update fails, the astdb change
  is undone (an error was reported while the change stayed active).

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-3
- jQuery 3: bootstrap-select 1.13.18 (jQuery 3 / Bootstrap 3.4); event
  shorthands ported to .on().
- Requires issabel-framework >= 5.0.0-11 (jQuery 3.7.1, jQuery UI 1.14.2).

* Mon Nov 16 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-2
- Port to AlmaLinux 10, PHP 8.5 and Asterisk 24: no yum, no /tmp copy,
  installer runs as asterisk, %files owns only the module; SOAP class
  loads on PHP 8; CSRF token on save; DND/CF update device states like
  issabelPBX; strict number validation; requires issabel-framework
  >= 5.0.0-6.

