%define modname my_extension

Summary: Issabel My Extension 
Name: issabel-my_extension
Version: 5.0.0
Release: 4
License: GPL
Group:   Applications/System
Source0: issabel-%{modname}-%{version}.tar.gz
#Source0: %{modname}_%{version}-4.tgz
BuildArch: noarch
# %%post: issabel-menumerge, issabel-menuremove; setup/installer.php runs as
# asterisk through runuser/setsid (util-linux) with php-cli + PDO SQLite
Requires(post): issabel-framework >= 5.0.0-11
Requires(post): util-linux
Requires(post): php-cli
Requires(post): php-pdo
Requires(preun): issabel-framework >= 5.0.0-11
# generarDSNSistema() rawurlencodes the DSN credentials, paloACL, SOAPhandler
Requires: issabel-framework >= 5.0.0-11
# AGI_AsteriskManager: /var/lib/asterisk/agi-bin/phpagi-asmanager.php
Requires: issabelPBX >= 2.12.0
Requires: php-cli
Requires: php-pdo
# Only the SOAP endpoint (scenarios/soap.php) needs it
Recommends: php-soap

Obsoletes: elastix-my_extension
Provides: elastix-my_extension

%description
Issabel My Extension

%prep
%setup -n %{name}-%{version}

%install
rm -rf %{buildroot}

# Web module
mkdir -p    %{buildroot}/var/www/html/modules/
mv modules/myex_config %{buildroot}/var/www/html/modules/

# Data the %%post scriptlet needs (menu.xml, setup/installer.php)
mkdir -p    %{buildroot}/usr/share/issabel/module_installer/%{name}-%{version}-%{release}/
mv setup/   %{buildroot}/usr/share/issabel/module_installer/%{name}-%{version}-%{release}/
mv menu.xml %{buildroot}/usr/share/issabel/module_installer/%{name}-%{version}-%{release}/

%post
pathModule="/usr/share/issabel/module_installer/%{name}-%{version}-%{release}"

# Add module to Issabel menus.
issabel-menumerge "$pathModule/menu.xml"

# Old builds registered the module under the menu id "myextension";
# removing an id that does not exist is a no-op.
issabel-menuremove "myextension"

# Grant the settings page to every non-administrator group (acl.db belongs
# to asterisk, so it runs as asterisk, without a shell, in its own session).
if ! setsid -w runuser -u asterisk -- /usr/bin/php "$pathModule/setup/installer.php" ; then
    echo "WARNING: $pathModule/setup/installer.php reported errors" >&2
fi

%clean
rm -rf %{buildroot}

%preun
if [ $1 -eq 0 ] ; then # Validation for desinstall this rpm
  echo "Delete My Extension menus"
  issabel-menuremove "%{modname}"
fi

%files
%defattr(-, root, root, -)
/var/www/html/modules/myex_config
/usr/share/issabel/module_installer/%{name}-%{version}-%{release}

%changelog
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

