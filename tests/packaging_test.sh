#!/bin/bash
# Comprobaciones estáticas de empaquetado de tlania-my_extension en EL10 (AlmaLinux 10, dnf,
# PHP 8.5, Asterisk 24).
# Uso: bash tests/packaging_test.sh   (desde cualquier lugar; termina con 1 ante cualquier FAIL)
set -u

REPO=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
SPEC=$REPO/tlania-my_extension.spec
INSTALLER=$REPO/setup/installer.php
MODULE=$REPO/modules/myex_config
JS=$MODULE/themes/default/js/javascript.js

fails=0
pass() { echo "PASS: $*"; }
fail() { echo "FAIL: $*"; fails=$((fails + 1)); }
# check "description" command...: PASS cuando el comando tiene éxito
check() { local d=$1; shift; if "$@" >/dev/null 2>&1; then pass "$d"; else fail "$d"; fi; }
# refute "description" command...: PASS cuando el comando falla (patrón ausente)
refute() { local d=$1; shift; if "$@" >/dev/null 2>&1; then fail "$d"; else pass "$d"; fi; }

# Spec sin %changelog (el historial puede mencionar cosas eliminadas).
BODY=$(sed '/^%changelog/,$d' "$SPEC")
# Solo scriptlets (%post, %preun, ...), hasta %files.
SCRIPTS=$(sed -n '/^%\(pre\|post\|preun\|postun\)\b/,/^%files/p' "$SPEC")
# Solo la sección %files.
FILES=$(sed -n '/^%files/,/^%changelog/p' "$SPEC")

# --- spec: dependencias ---
refute "spec: no yum dependency" grep -Eq '^Requires(\([a-z,]+\))?:.*\byum\b' <<<"$BODY"
refute "spec: no file requires on /bin or /sbin paths" \
    grep -Eq '^(Requires|Requires\([a-z,]+\)):[[:space:]]*/(s?bin)/' <<<"$BODY"
check "spec: requires tlania-framework" grep -Eq '^Requires:[[:space:]]*tlania-framework[[:space:]]*>=' <<<"$BODY"
check "spec: requires tlaniaPBX (AGI_AsteriskManager)" grep -Eq '^Requires:[[:space:]]*tlaniaPBX' <<<"$BODY"
check "spec: %post requires php-cli" grep -Eq '^Requires\(post\):[[:space:]]*php-cli' <<<"$BODY"
check "spec: %post requires util-linux (runuser, setsid)" grep -Eq '^Requires\(post\):[[:space:]]*util-linux' <<<"$BODY"
check "spec: php-soap is only recommended (SOAP endpoint)" grep -Eq '^Recommends:[[:space:]]*php-soap' <<<"$BODY"
refute "spec: no hard Requires on php-soap" grep -Eq '^Requires(\([a-z,]+\))?:[[:space:]]*php-soap' <<<"$BODY"
refute "spec: no sqlite CLI dependency (installer uses PDO)" grep -Eq '^Requires(\([a-z,]+\))?:[[:space:]]*sqlite([[:space:]]|$)' <<<"$BODY"

# D5: the renamed package replaces the package of the old name on upgrade
check "spec: Release 6" grep -Eq '^Release:[[:space:]]*6$' <<<"$BODY"
check "spec: Obsoletes issabel-my_extension < %{version}-%{release}" grep -Eqx 'Obsoletes:[[:space:]]*issabel-my_extension < %\{version\}-%\{release\}' <<<"$BODY"
check "spec: Provides issabel-my_extension = %{version}-%{release}" grep -Eqx 'Provides:[[:space:]]*issabel-my_extension = %\{version\}-%\{release\}' <<<"$BODY"
check "spec: changelog entry for 5.0.0-6" grep -Eq '^\* Sat Nov 21 2026 .* - 5\.0\.0-6$' "$SPEC"
check "spec: changelog rename entry text" \
    grep -Fqx -- "- Renamed from $(sed -n 's/^Obsoletes:[[:space:]]*\([^ ]*\) <.*/\1/p' <<<"$BODY"); part of Tlania 0.1.0 alpha." "$SPEC"
# --- spec: scriptlets ---
refute "spec: no /tmp/ paths" grep -q '/tmp/' <<<"$BODY"
refute "spec: no /tmp/new_module" grep -q 'new_module' <<<"$BODY"
refute "spec: no backtick command substitution in scriptlets" grep -q '`' <<<"$SCRIPTS"
refute "spec: no \$( ) command substitution in scriptlets" grep -q '\$(' <<<"$SCRIPTS"
refute "spec: no sqlite3 CLI in scriptlets" grep -Eq '^[^#]*sqlite3' <<<"$SCRIPTS"
refute "spec: no chown in scriptlets" grep -Eq '(^|[[:space:]])chown[[:space:]]' <<<"$SCRIPTS"
check "spec: %post runs tlania-menumerge on menu.xml" grep -Eq 'tlania-menumerge "\$pathModule/menu.xml"' <<<"$SCRIPTS"
check "spec: %post removes the old myextension menu id" grep -Eq '^tlania-menuremove "myextension"' <<<"$SCRIPTS"
check "spec: installer.php runs as asterisk without a shell" \
    grep -Eq 'setsid -w runuser -u asterisk -- /usr/bin/php "\$pathModule/setup/installer\.php"' <<<"$SCRIPTS"
check "spec: %preun removes the module menu only on erase" grep -Eq 'tlania-menuremove "%\{modname\}"' <<<"$SCRIPTS"
refute "spec: no unescaped rpm query tags in scriptlets" grep -Eq '%\{(VERSION|RELEASE|NAME)\}' <<<"$SCRIPTS"

# --- spec: %files ---
refute "%files: does not claim /var/www/html/*" grep -Eq '^(%\{_localstatedir\}|/var)/www/html/\*' <<<"$FILES"
refute "%files: does not claim /var/www/html/modules/*" grep -Eq '^/var/www/html/modules/\*' <<<"$FILES"
check "%files: owns only the myex_config module" grep -Eq '^/var/www/html/modules/myex_config$' <<<"$FILES"
check "%files: root-owned by default" grep -Eq '^%defattr\(-, *root, *root' <<<"$FILES"
check "%files: owns its module_installer directory only" \
    grep -Eq '^/usr/share/tlania/module_installer/%\{name\}-%\{version\}-%\{release\}$' <<<"$FILES"
refute "%files: no module_installer/* glob" grep -Eq '^/usr/share/tlania/module_installer/\*' <<<"$FILES"
check "%install: moves only modules/myex_config" grep -Eq '^mv modules/myex_config ' <<<"$BODY"

# --- menu.xml ---
check "menu.xml: well-formed" php -r 'exit(simplexml_load_file($argv[1]) === false ? 1 : 0);' "$REPO/menu.xml"
check "menu.xml: declares myex_config under my_extension" \
    grep -Eq 'menuid="myex_config"[^>]*parent="my_extension"' "$REPO/menu.xml"

# --- installer.php ---
check "installer: php -l" php -l "$INSTALLER"
refute "installer: no shell execution functions" \
    grep -Eq '(^|[^a-zA-Z_>:])(exec|system|passthru|shell_exec|popen|proc_open)[[:space:]]*\(|`' "$INSTALLER"
refute "installer: no /tmp paths" grep -q '/tmp' "$INSTALLER"
check "installer: refuses to run as root" grep -q 'posix_geteuid() === 0' "$INSTALLER"
check "installer: uses PDO" grep -q 'new PDO(' "$INSTALLER"

# --- módulos fuente ---
refute "module: no PHP4-style constructors in the SOAP classes" \
    grep -Eq 'function[[:space:]]+(core_MyExtension|SOAP_MyExtension)[[:space:]]*\(' \
    "$MODULE/libs/core.class.php" "$MODULE/scenarios/SOAP_MyExtension.class.php"
refute "module: no global \$pDB in index.php" grep -Eq 'global[[:space:]]+\$pDB\b' "$MODULE/index.php"
check "js: QR request parameters are URL-encoded" grep -q "encodeURIComponent(template)" "$JS"
check "js: asteriskip is URL-encoded" grep -q "encodeURIComponent(asteriskip)" "$JS"
refute "js: no hand-made HTML escaping in the QR URL" grep -q 'replace("<","&lt;")' "$JS"
for f in $(find "$REPO/modules" "$REPO/setup" -name '*.php' -o -name '*.lang'); do
    check "php -l ${f#"$REPO"/}" php -l "$f"
done

if [ "$fails" -eq 0 ]; then echo "ALL PASS"; else echo "$fails FAILED"; fi
[ "$fails" -eq 0 ]
