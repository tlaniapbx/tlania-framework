%define modname framework
Summary: Tlania, a web based software to administrate a PBX based in open source programs, based on Issabel
Name:    issabel-framework
Version: 5.0.0
Release: 27.1
License: GPL-2.0-only AND GPL-3.0-or-later
Vendor: Issabel Foundation
Group: Applications/System
Source0: issabel-%{modname}-%{version}.tar.gz
#Patch0:  baserepo-40.patch
BuildRoot: %{_tmppath}/%{name}-%{version}-root
BuildArch: noarch
%if 0%{?rhel} >= 9
# /sbin/chkconfig y /sbin/service (usados mediante sudo por la GUI) están en
# estos paquetes; usrmerge hace poco fiable requerir archivos de /sbin.
Requires(pre): chkconfig, initscripts-service
%else
Requires(pre): /sbin/chkconfig
%endif
Requires(pre): /etc/sudoers, sudo >= 1.9.10
# php-imap no lo usa el framework (los módulos que lo necesitan lo requieren).
# php-mbstring: requerido por el Smarty 5 incluido (vendored).
# php >= 8.0: el php-jwt 7.x incluido (pbxapi) usa sintaxis de PHP 8.
Requires(pre): php >= 8.0, php-fpm, php-gd, php-pear, php-xml, php-mysqlnd, php-pdo, php-soap, php-mbstring
# ntp eliminado: la sincronización horaria es chrony en EL8+. mariadb-server-any lo
# proveen los streams de MariaDB 11.x (p. ej. mariadb11.8-server en EL10).
Requires(pre): httpd, mod_ssl, (mariadb-server or mariadb-server-any)
Requires(pre): perl
Requires: issabel-firstboot >= 5.0.0-2

#Requires: issabelPBX
Requires(pre): procps-ng
# Soporte de SELinux en %post (semodule, semanage, restorecon)
Requires(post): policycoreutils, policycoreutils-python-utils
Requires: liberation-sans-fonts
Obsoletes: elastix-additionals
Conflicts: elastix-system <= 4.0.0-8
Conflicts: elastix-callcenter <= 2.0.0-16
Conflicts: elastix-pbx <= 2.2.0-16
Conflicts: elastix-fax <= 2.2.0-5
Conflicts: elastix-email_admin <= 2.3.0-8
Conflicts: elastix-developer <= 2.3.0-4
Conflicts: elastix-addons <= 2.5.0-3
Conflicts: elastix-monitoring_services <= 5.4.1-8
Conflicts: kernel-module-dahdi
Conflicts: kernel-module-rhino
Conflicts: kernel-module-wanpipe
Conflicts: kernel-module-dahdi-xen
Conflicts: kernel-module-rhino-xen
Conflicts: kernel-module-wanpipe-xen
Obsoletes: elastix <= 2.2.0-17
# Smarty 5 va incluido en libs/smarty. El framework no usa PHPMailer.
# Los gráficos se dibujan en el navegador con Chart.js 4.6.1 (MIT, incluido en
# libs/js/chart.js); paloSantoGraphImage es un stub que nunca carga JpGraph,
# por lo que no hace falta php-jpgraph (no empaquetado para EL10).
# TCPDF 6.11.4 va incluido en libs/tcpdf y paloSantoPDF lo carga por ruta, así
# que un php-tcpdf del sistema nunca se usaría: sin Recommends para él.
Obsoletes: elastix-framework
Provides: elastix-framework

# commands: uname df rm cat
Requires: coreutils

# commands: uptime
Requires: procps

# commands: rpm
Requires: rpm

# commands: /usr/bin/mysql /usr/bin/mysqldump
Requires: /usr/bin/mysql, /usr/bin/mysqldump

# commands: /usr/bin/sqlite3
Requires: sqlite

# FIXME: /usr/local/issabel/sampler.php requiere /usr/sbin/asterisk pero
# issabel-framework debería ser autosuficiente, sin depender de asterisk.

%description
Issabel is a Web based software to administrate a PBX based in open source programs

%package themes-extra
Summary: Issabel GUI themes from 2.4 and earlier
Group: Applications/System
BuildArch: noarch
Requires: issabel-framework = %{version}-%{release}

%description themes-extra
This package provides the Issabel GUI themes from earlier versions.

%prep
%setup -n %{name}-%{version}
#%patch0 -p1

%install
## ** Paso 1: Creación de rutas para la instalación ** ##
rm -rf   $RPM_BUILD_ROOT
mkdir -p $RPM_BUILD_ROOT

# ** Ruta /var ** #
mkdir -p $RPM_BUILD_ROOT/var/www/db
mkdir -p $RPM_BUILD_ROOT/var/www/html
mkdir -p $RPM_BUILD_ROOT/var/www/backup
mkdir -p $RPM_BUILD_ROOT/var/lib/php/session-asterisk

# ** Ruta /usr ** #
mkdir -p $RPM_BUILD_ROOT/usr/local/bin
mkdir -p $RPM_BUILD_ROOT/usr/local/issabel
mkdir -p $RPM_BUILD_ROOT/usr/local/sbin
mkdir -p $RPM_BUILD_ROOT/usr/sbin
mkdir -p $RPM_BUILD_ROOT/usr/bin
mkdir -p $RPM_BUILD_ROOT/usr/share/issabel
mkdir -p $RPM_BUILD_ROOT/usr/share/pear/DB
mkdir -p $RPM_BUILD_ROOT/usr/share/issabel/privileged
mkdir -p $RPM_BUILD_ROOT/usr/share/issabel/module_installer/%{name}-%{version}-%{release}/

# ** Ruta /etc ** #
mkdir -p $RPM_BUILD_ROOT/etc/cron.d
mkdir -p $RPM_BUILD_ROOT/etc/httpd/conf.d
mkdir -p $RPM_BUILD_ROOT/etc/php.d
mkdir -p $RPM_BUILD_ROOT/etc/profile.d
mkdir -p $RPM_BUILD_ROOT/etc/init.d


## ** Paso 2: Instalación de archivos y carpetas ** ##
# ** Instalación de la interfaz web de issabel ** #
mv $RPM_BUILD_DIR/%{name}-%{version}/framework/html/*                              $RPM_BUILD_ROOT/var/www/html/

# ** Instalación de los módulos web de issabel ** #

# /var/www/db: 0755 (en %files); nunca escribible por todos (acl.db, settings.db, email.db)
chmod 755 $RPM_BUILD_ROOT/usr/share/issabel/privileged

# ** Configuración de Httpd y Php ** #
mv $RPM_BUILD_DIR/%{name}-%{version}/additionals/etc/httpd/conf.d/issabel.conf        $RPM_BUILD_ROOT/etc/httpd/conf.d/
mv $RPM_BUILD_DIR/%{name}-%{version}/additionals/etc/httpd/conf.d/issabel-htaccess.conf  $RPM_BUILD_ROOT/etc/httpd/conf.d/
mv $RPM_BUILD_DIR/%{name}-%{version}/additionals/etc/php.d/issabel.ini                $RPM_BUILD_ROOT/etc/php.d/

# ** Configuración de crons ** #
mv $RPM_BUILD_DIR/%{name}-%{version}/additionals/etc/cron.d/issabel.cron              $RPM_BUILD_ROOT/etc/cron.d/
chmod 644 $RPM_BUILD_ROOT/etc/cron.d/*

# ** Configuración de repos ** #

# ** Configuración de sudoers ** #
# Archivo empaquetado (rpm -qf lo atribuye al paquete y rpm -V lo verifica): root:root 0440
install -D -m 0440 $RPM_BUILD_DIR/%{name}-%{version}/additionals/etc/sudoers          $RPM_BUILD_ROOT/etc/sudoers.d/issabel
# timezone.ini lo escribe %post (y luego el módulo de fecha/hora): %ghost para que tenga dueño
touch $RPM_BUILD_ROOT/etc/php.d/timezone.ini

# ** Información del servidor en el login de profile ** #
mv $RPM_BUILD_DIR/%{name}-%{version}/additionals/etc/profile.d/login-info.sh          $RPM_BUILD_ROOT/etc/profile.d/

# ** Archivos de /usr/local/ ** #
mv $RPM_BUILD_DIR/%{name}-%{version}/additionals/usr/local/issabel/sampler.php        $RPM_BUILD_ROOT/usr/local/issabel/
mv $RPM_BUILD_DIR/%{name}-%{version}/additionals/usr/local/sbin/motd.sh               $RPM_BUILD_ROOT/usr/local/sbin/
chmod 755 $RPM_BUILD_ROOT/usr/local/sbin/motd.sh

# ** Archivos de /usr/share/ ** #
# mv $RPM_BUILD_DIR/%{name}-%{version}/additionals/usr/share/pear/DB/sqlite3.php                    $RPM_BUILD_ROOT/usr/share/pear/DB/

# ** setup ** #
mv $RPM_BUILD_DIR/%{name}-%{version}/framework/setup/usr/share/issabel/privileged/*   $RPM_BUILD_ROOT/usr/share/issabel/privileged/
rmdir framework/setup/usr/share/issabel/privileged/ framework/setup/usr/share/issabel
rmdir framework/setup/usr/share framework/setup/usr
mv $RPM_BUILD_DIR/%{name}-%{version}/framework/setup/                                 $RPM_BUILD_ROOT/usr/share/issabel/module_installer/%{name}-%{version}-%{release}/
mv $RPM_BUILD_DIR/%{name}-%{version}/framework/menu.xml                               $RPM_BUILD_ROOT/usr/share/issabel/module_installer/%{name}-%{version}-%{release}/

# ** Archivos issabel -* ** #
mv $RPM_BUILD_DIR/%{name}-%{version}/additionals/usr/bin/issabel-menumerge            $RPM_BUILD_ROOT/usr/bin/
mv $RPM_BUILD_DIR/%{name}-%{version}/additionals/usr/bin/issabel-menuremove           $RPM_BUILD_ROOT/usr/bin/
mv $RPM_BUILD_DIR/%{name}-%{version}/additionals/usr/bin/issabel-dbprocess            $RPM_BUILD_ROOT/usr/bin/
mv $RPM_BUILD_DIR/%{name}-%{version}/additionals/usr/bin/compareVersion		   $RPM_BUILD_ROOT/usr/bin/
mv $RPM_BUILD_DIR/%{name}-%{version}/additionals/usr/bin/search_ami_admin_pwd             $RPM_BUILD_ROOT/usr/bin/
mv $RPM_BUILD_DIR/%{name}-%{version}/additionals/usr/bin/issabel-add-yum-exclude             $RPM_BUILD_ROOT/usr/bin/
mv $RPM_BUILD_DIR/%{name}-%{version}/additionals/usr/bin/issabel-notification             $RPM_BUILD_ROOT/usr/bin/
install -m 0755 $RPM_BUILD_DIR/%{name}-%{version}/additionals/usr/bin/tlania-migrate-from-issabel $RPM_BUILD_ROOT/usr/bin/
chmod 755 $RPM_BUILD_ROOT/usr/bin/compareVersion
mkdir -p $RPM_BUILD_ROOT/usr/share/issabel/selinux
install -m 0644 $RPM_BUILD_DIR/%{name}-%{version}/additionals/usr/share/issabel/selinux/issabel.cil $RPM_BUILD_ROOT/usr/share/issabel/selinux/issabel.cil
chmod 755 $RPM_BUILD_ROOT/usr/bin/search_ami_admin_pwd

# ** Moviendo issabel_helper
mv $RPM_BUILD_DIR/%{name}-%{version}/additionals/usr/bin/issabel-helper               $RPM_BUILD_ROOT/usr/bin/
mv $RPM_BUILD_DIR/%{name}-%{version}/additionals/usr/sbin/issabel-helper              $RPM_BUILD_ROOT/usr/sbin/

chmod 755 $RPM_BUILD_ROOT/usr/sbin/issabel-helper
chmod 755 $RPM_BUILD_ROOT/usr/bin/issabel-helper


# Archivos generic-cloexec y close-on-exec.pl
mv $RPM_BUILD_DIR/%{name}-%{version}/additionals/usr/sbin/close-on-exec.pl            $RPM_BUILD_ROOT/usr/sbin/
mv $RPM_BUILD_DIR/%{name}-%{version}/additionals/etc/init.d/generic-cloexec           $RPM_BUILD_ROOT/etc/init.d/

#Logrotate
mkdir -p    $RPM_BUILD_ROOT/etc/logrotate.d/
mv          $RPM_BUILD_DIR/%{name}-%{version}/additionals/etc/logrotate.d/*           $RPM_BUILD_ROOT/etc/logrotate.d/
# Los archivos de logrotate TIENEN que ser 0644 (http://bugs.elastix.org/view.php?id=2608)
chmod 644 $RPM_BUILD_ROOT/etc/logrotate.d/*

# Archivo de log de auditoría de acceso de Issabel
mkdir -p    $RPM_BUILD_ROOT/var/log/issabel
touch       $RPM_BUILD_ROOT/var/log/issabel/audit.log
touch	    $RPM_BUILD_ROOT/var/log/issabel/postfix_stats.log

%pre
#Para conocer la version de issabel antes de actualizar o instalar
mkdir -p /usr/share/issabel/module_installer/%{name}-%{version}-%{release}/
touch /usr/share/issabel/module_installer/%{name}-%{version}-%{release}/preversion_framework.info
if [ $1 -eq 2 ]; then
    rpm -q --queryformat='%{VERSION}-%{RELEASE}' %{name} > /usr/share/issabel/module_installer/%{name}-%{version}-%{release}/preversion_framework.info
fi

# si no existe, agregar el grupo asterisk
grep -c "^asterisk:" %{_sysconfdir}/group &> /dev/null
if [ $? = 1 ]; then
    echo "   0:adding group asterisk..."
    /usr/sbin/groupadd -r -f asterisk
else
    echo "   0:group asterisk already present"
fi

# En este punto el grupo asterisk ya debe existir
if ! grep -q asterisk: /etc/passwd ; then
    echo -e "Adding new user asterisk..."
    /usr/sbin/useradd -r -g asterisk -c "Asterisk PBX" -s /bin/bash -d %{_localstatedir}/lib/asterisk asterisk
fi

# No modificamos nada, el usuario lo crean los paquetes asterisk
# /usr/sbin/usermod -c "Asterisk VoIP PBX" -g asterisk -s /bin/bash -d /var/lib/asterisk asterisk

# TODO: TAREA DE POST-INSTALACIÓN
#useradd -d /var/ftp -M -s /sbin/nologin ftpuser
#(echo asterisk2007; sleep 2; echo asterisk2007) | passwd ftpuser

%post

# TODO: tarea de post-instalación.
# Habilito inicio automático de servicios necesarios
#chkconfig --level 345 ntpd on
#chkconfig --level 345 mysqld on
#chkconfig --level 345 mariadb on
#chkconfig --level 345 httpd on
#chkconfig --del cups  &> /dev/null
#chkconfig --del gpm   &> /dev/null
systemctl enable mariadb || :
systemctl enable httpd || :

mkdir -p /usr/share/fonts/truetype

rm -f /etc/yum.repos.d/elastix.repo

# ** Cambiar el contenido de CentOS-Base.repo ** #
if [ -e /etc/yum.repos.d/CentOS-Base.repo ] ; then
    /usr/bin/issabel-add-yum-exclude /etc/yum.repos.d/CentOS-Base.repo 'redhat-logos' 'php53*' 'kernel*'
fi

# Parchear httpd.conf para que las directivas User y Group de issabel.conf surtan efecto
sed --in-place "s,User\sapache,#User apache,g" /etc/httpd/conf/httpd.conf
sed --in-place "s,Group\sapache,#Group apache,g" /etc/httpd/conf/httpd.conf

# Parchear php.conf para quitar la asignación de session.save_path en CentOS 7
sed --in-place "s,php_value session.save_path,#php_value session.save_path,g" /etc/httpd/conf.d/php.conf

# ** Uso de issabel-dbprocess ** #
pathModule="/usr/share/issabel/module_installer/%{name}-%{version}-%{release}"
preversion=`cat $pathModule/preversion_framework.info`
rm -f $pathModule/preversion_framework.info

# Generar una clave pbxapi aleatoria
RANDKEY=%(date +%s | sha256sum | base64 | head -c 64 ; echo)
sed --in-place "s,da893kasdfam43k29akdkfaFFlsdfhj23rasdf,$RANDKEY,g" /var/www/html/pbxapi/index.php

if [ $1 -eq 1 ]; then #install
    # La base de datos del instalador
    issabelversion=`rpm -q --queryformat='%{VERSION}-%{RELEASE}' issabel`
    verifyVersion=`echo $issabelversion | grep -oE "^[0-9]+(\.[0-9]+){1,2}-[0-9]+$"`
    if [ "$verifyVersion" == "" ]; then
	issabel-dbprocess "install" "$pathModule/setup/db"
    else
	issabel-dbprocess "update"  "$pathModule/setup/db" "$verifyVersion"
    fi
    systemctl is-active --quiet httpd
    if [ "$?" == "0" ]; then
    	echo "Restarting apache..."
    	systemctl restart httpd > /dev/null 2>&1
    fi
elif [ $1 -eq 2 ]; then #update
    issabel-dbprocess "update"  "$pathModule/setup/db" "$preversion"
    systemctl is-active --quiet httpd
    if [ "$?" == "0" ]; then
    	# Para versiones menores a 2.2.0-15 se debe reiniciar el apache debido a cambios en issabel.conf
    	compareVersion "$preversion" "2.2.0-15"
    	if [ "$?" == "9" ]; then
        	echo "Restarting apache..."
        	systemctl restart httpd > /dev/null 2>&1
    	fi
    fi
fi

chown -R asterisk:asterisk /var/www/html

# Se revisa la clave de ami si esta en /etc/issabel.conf
search_ami_admin_pwd
if [ "$?" == "1" ]; then
	echo "Restarting amportal..."
        /usr/sbin/amportal restart > /dev/null 2>&1
fi

# Actualizacion About Version Release
# Verificar si en la base ya existe algo
if [ "`sqlite3 /var/www/db/settings.db "select count(key) from settings where key='issabel_version_release';"`" = "0" ]; then
    `sqlite3 /var/www/db/settings.db "insert into settings (key, value) values('issabel_version_release','%{version}-%{release}');"`
else
    #Actualizar
    `sqlite3 /var/www/db/settings.db "update settings set value='%{version}-%{release}' where key='issabel_version_release';"`
fi

# Para q se actualice smarty (tpl updates)
rm -rf /var/www/html/var/templates_c/*

# Parchear issabel.ini para sortear %config(noreplace) en versiones anteriores
sed --in-place "s,/tmp,/var/lib/php/session-asterisk,g" /etc/php.d/issabel.ini

# SELinux (enforcing en EL10): el código PHP de Issabel ejecuta helpers de root mediante
# sudo y Asterisk ejecuta scripts AGI, sox, sendmail y ODBC; confinarlos
# (httpd_t, asterisk_t) rompe la GUI (Smarty no puede escribir templates_c, las bases
# SQLite quedan de solo lectura). Ambos se ejecutan como servicios sin confinar (binarios bin_t;
# /usr/sbin y /usr/bin son rutas equivalentes, por eso las reglas usan /usr/bin) y
# el módulo issabel permite a Apache, aún confinado en httpd_t, llegar a PHP-FPM.
if command -v selinuxenabled > /dev/null 2>&1 && selinuxenabled ; then
    semodule -i /usr/share/issabel/selinux/issabel.cil || :
    for b in /usr/bin/php-fpm /usr/bin/asterisk ; do
        semanage fcontext -a -t bin_t "$b" 2> /dev/null || semanage fcontext -m -t bin_t "$b" 2> /dev/null || :
    done
    restorecon -F /usr/sbin/php-fpm /usr/sbin/asterisk 2> /dev/null || :
    # el helper de ban de fail2ban de Issabel (issabel-security) se ejecuta sin confinar (ver issabel.cil)
    semanage fcontext -a -t issabel_f2b_exec_t /usr/libexec/issabel-f2b-nft 2> /dev/null \
        || semanage fcontext -m -t issabel_f2b_exec_t /usr/libexec/issabel-f2b-nft 2> /dev/null || :
    [ -e /usr/libexec/issabel-f2b-nft ] && restorecon -F /usr/libexec/issabel-f2b-nft 2> /dev/null || :
fi

# Zona horaria de PHP para todo proceso PHP (install_amp, crons, AGI, helpers): PHP de EL10
# no tiene date.timezone y usaba UTC; solo index.php/rest.php la
# derivaban de /etc/localtime. Mismo archivo que mantiene el módulo de fecha/hora.
PHP_TZ_INI=${PHP_TZ_INI:-/etc/php.d/timezone.ini}; ZONEINFO=${ZONEINFO:-/usr/share/zoneinfo}
if [ ! -e "$PHP_TZ_INI" ] && [ -d "$(dirname "$PHP_TZ_INI")" ]; then
    tz=$(timedatectl show -p Timezone --value 2> /dev/null)
    [ -n "$tz" ] || tz=$(readlink -f /etc/localtime 2> /dev/null | sed -n 's|.*/zoneinfo/||p')
    if printf '%s' "$tz" | grep -qE '^[A-Za-z][A-Za-z0-9_+-]*(/[A-Za-z0-9_+-]+)*$' && [ -e "$ZONEINFO/$tz" ]; then
        printf "date.timezone='%s'\n" "$tz" > "$PHP_TZ_INI"
        chmod 644 "$PHP_TZ_INI"
        systemctl try-restart php-fpm > /dev/null 2>&1 || :
    fi
fi

# PHP-FPM (por defecto en EL8+): ejecutar el pool como asterisk igual que Apache
# (issabel.conf) y mantener las sesiones donde las pone issabel.ini; el pool
# de fábrica fuerza /var/lib/php/session (root:apache) y sobrescribe issabel.ini.
if [ -f /etc/php-fpm.d/www.conf ] ; then
    sed --in-place -e 's/^user = apache/user = asterisk/' -e 's/^group = apache/group = asterisk/' \
        -e 's/^listen.acl_users = .*/listen.acl_users = asterisk,apache/' \
        -e 's|^php_value\[session.save_path\].*|php_value[session.save_path]    = /var/lib/php/session-asterisk|' \
        /etc/php-fpm.d/www.conf
    systemctl enable php-fpm > /dev/null 2>&1 || :
    systemctl try-restart php-fpm > /dev/null 2>&1 || :
fi
if [ $1 -eq 1 ]; then #install
    systemctl is-active --quiet httpd
    if [ "$?" == "0" ]; then
        echo "Restarting apache..."
        systemctl restart httpd > /dev/null 2>&1
    fi
elif [ $1 -eq 2 ]; then #update
    systemctl is-active --quiet httpd
    if [ "$?" == "0" ]; then
        # Para versiones menores a 2.4.0-11 se debe reiniciar el apache debido a cambios en issabel.ini
        # respecto a los archivos de sessiones, por ello tambien hay que reubicarlos
        compareVersion "$preversion" "2.4.0-11"
        if [ "$?" == "9" ]; then
             # Parchear issabel.ini, reubicar los archivos de sesión a la nueva ruta.
            echo "Session files in the old directory. Starting relocation process..."
            for file_sess in `ls /tmp/sess_*`
            do
              file_name=`basename $file_sess`
              if [ -f /var/lib/php/session-asterisk/$file_name ]; then
                rm -rf /var/lib/php/session-asterisk/$file_name
              fi

              echo "Copying file /tmp/$file_name to /var/lib/php/session-asterisk/$file_name."
              cp -p /tmp/$file_name /var/lib/php/session-asterisk/
            done

            echo "Restarting apache..."
            systemctl restart httpd > /dev/null 2>&1
        fi
    fi
fi

# Fusionar el menu.xml actual para los privilegios personalizados de userlist
issabel-menumerge $pathModule/menu.xml

# Los archivos de logrotate TIENEN que ser 0644 (http://bugs.elastix.org/view.php?id=2608)
chmod 644 /etc/logrotate.d/issabelAudit.logrotate
chmod 644 /etc/logrotate.d/issabelEmailStats.logrotate

if [ "$1" -ge 1 ]; then
    /usr/bin/issabel-admin-passwords --ensure-jwt-secret >/dev/null 2>&1 || :
fi

%preun
# Tlania bridge (T7.2): skip the uninstall actions while tlania-migrate-from-issabel --prepare
# marks the move to the tlania-* package that obsoletes this one (it keeps this state)
[ -e /var/lib/tlania/migrating ] && exit 0
if [ $1 -eq 0 ] && command -v selinuxenabled > /dev/null 2>&1 && selinuxenabled ; then
    # primero los contextos de archivo: uno nombra issabel_f2b_exec_t, un tipo del módulo,
    # y libsemanage se niega a quitar un módulo cuyos tipos aún están en uso
    for b in /usr/bin/php-fpm /usr/bin/asterisk /usr/libexec/issabel-f2b-nft ; do
        semanage fcontext -d "$b" 2> /dev/null || :
    done
    semodule -r issabel > /dev/null 2>&1 || :
    restorecon -F /usr/sbin/php-fpm /usr/sbin/asterisk 2> /dev/null || :
    [ -e /usr/libexec/issabel-f2b-nft ] && restorecon -F /usr/libexec/issabel-f2b-nft 2> /dev/null || :
fi
# Revertir el parcheo de php.conf (solo al desinstalar: en una actualización el %%preun del
# paquete viejo corre después del %%post del nuevo; ver %%posttrans)
if [ $1 -eq 0 ] ; then
    sed --in-place "s,#php_value session.save_path,php_value session.save_path,g" /etc/httpd/conf.d/php.conf
fi
if [ $1 -eq 0 ] && [ -f /etc/php-fpm.d/www.conf ] ; then
    sed --in-place -e 's/^user = asterisk/user = apache/' -e 's/^group = asterisk/group = apache/' \
        -e 's|^php_value\[session.save_path\].*|php_value[session.save_path]    = /var/lib/php/session|' \
        /etc/php-fpm.d/www.conf
fi

# Revertir el parcheo de httpd.conf (solo al desinstalar, igual que php.conf)
if [ $1 -eq 0 ] ; then
    sed --in-place "s,#User\sapache,User apache,g" /etc/httpd/conf/httpd.conf
    sed --in-place "s,#Group\sapache,Group apache,g" /etc/httpd/conf/httpd.conf
fi
pathModule="/usr/share/issabel/module_installer/%{name}-%{version}-%{release}"
if [ $1 -eq 0 ] ; then # Validation for desinstall this rpm
  echo "Dump and delete %{name} databases"
  issabel-dbprocess "delete" "$pathModule/setup/db"
fi

# Bridge (T7.2): the %%preun of the framework this one upgrades reverts the httpd.conf and
# php.conf patches on every upgrade, after %%post ran; end the transaction with them applied
# whatever that old %%preun did (anchored, so it is idempotent).
%posttrans
sed --in-place "s,^User\sapache,#User apache,g" /etc/httpd/conf/httpd.conf
sed --in-place "s,^Group\sapache,#Group apache,g" /etc/httpd/conf/httpd.conf
sed --in-place "s,^php_value session.save_path,#php_value session.save_path,g" /etc/httpd/conf.d/php.conf

# rpmbuild ajusta los mtime de los archivos a la fecha del changelog (SOURCE_DATE_EPOCH): un
# archivo PHP actualizado puede conservar el mtime antiguo y el opcache de PHP-FPM mantendría
# el código viejo. Cualquier paquete que instale archivos web lo reinicia una vez por transacción.
%transfiletriggerin -- /var/www/html
systemctl try-reload-or-restart php-fpm > /dev/null 2>&1 || :

%clean
rm -rf $RPM_BUILD_ROOT

# basic contiene algunos tiles básicos razonables
%files
%defattr(-, asterisk, asterisk)
%dir %attr(0755, asterisk, asterisk) /var/www/db
/var/www/backup
# root:root 0755 (not asterisk): logrotate (root) rotates these logs without "su". The only
# writer is writeLOG() of the web code (asterisk), which only appends to audit.log, a file
# owned by asterisk (this %%defattr) and recreated by logrotate "create 0640 asterisk asterisk",
# so asterisk never needs to create files here. A directory writable by asterisk would make
# logrotate refuse it without "su" and let the web account swap files root rotates.
%dir %attr(0755, root, root) /var/log/issabel
/var/log/issabel/audit.log
/var/log/issabel/postfix_stats.log
# %config(noreplace) /var/www/db/
%defattr(-, root, root)
/var/www/html/configs
/var/www/html/favicon.ico
/var/www/html/help
/var/www/html/images
/var/www/html/lang
/var/www/html/libs
/var/www/html/modules
/var/www/html/themes/tania
/var/www/html/themes/tania2
/var/www/html/themes/tania3
/var/www/html/*.php
/var/www/html/robots.txt
/usr/share/issabel/selinux/issabel.cil
/var/www/html/panels/README.en
/var/www/html/panels/README.es
/var/www/html/panels/README.uk
/var/www/html/var
/var/www/html/pbxapi
/var/www/html/var/.htaccess
/usr/share/issabel/*
#/usr/share/pear/DB/sqlite3.php
/usr/local/issabel/sampler.php
/usr/local/sbin/motd.sh
/usr/sbin/close-on-exec.pl
/usr/bin/issabel-menumerge
/usr/bin/issabel-menuremove
/usr/bin/issabel-dbprocess
/usr/bin/issabel-helper
/usr/bin/issabel-add-yum-exclude
/usr/bin/issabel-notification
%attr(0755, root, root) /usr/bin/tlania-migrate-from-issabel
/usr/bin/compareVersion
/usr/bin/search_ami_admin_pwd
/usr/sbin/issabel-helper
%config(noreplace) /etc/profile.d/login-info.sh
%config(noreplace) /etc/cron.d/issabel.cron
%config(noreplace) /etc/httpd/conf.d/issabel.conf
%config(noreplace) /etc/php.d/issabel.ini
%ghost %config(noreplace) %attr(0644, root, root) /etc/php.d/timezone.ini
%config %attr(0440, root, root) /etc/sudoers.d/issabel
%config(noreplace) /etc/logrotate.d/issabelAudit.logrotate
%config(noreplace) /etc/logrotate.d/issabelEmailStats.logrotate
%config /etc/httpd/conf.d/issabel-htaccess.conf
/etc/init.d/generic-cloexec
%defattr(755, root, root)
/usr/share/issabel/privileged/*
%defattr(770, root, asterisk, 770)
/var/lib/php/session-asterisk
%defattr(-, asterisk, asterisk)
/var/www/html/cache/.dummy
/var/www/html/templates_c/.dummy

%files themes-extra
%defattr(-, root, root)
/var/www/html/themes/*
%exclude /var/www/html/themes/tania
%exclude /var/www/html/themes/tania2
%exclude /var/www/html/themes/tania3

%changelog
* Sat Nov 21 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-27.1
- Bridge release before the move to Tlania 0.1.0 alpha: while
  /var/lib/tlania/migrating exists (tlania-migrate-from-issabel --prepare)
  %%preun skips the SELinux module removal, the httpd/php-fpm reverts and the database cleanup
  when the tlania-* package obsoletes this one. A plain erase still cleans up.
- The php.conf and httpd.conf reverts of %%preun only run on erase ($1 = 0),
  not on every upgrade; %%posttrans leaves both patches applied after the
  %%preun of the package being upgraded.
- New /usr/bin/tlania-migrate-from-issabel (--prepare, --status): backs up
  the configuration and databases and creates the migration marker.

* Sat Nov 21 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-27
- /var/www/db is packaged 0755 asterisk:asterisk instead of 0777: any local
  account could replace acl.db (web users), settings.db or email.db.
  prosody keeps reading acl.db (read-only, world-readable file).
- pbxapi no longer runs Fat-Free with DEBUG 255 (stack traces with paths to
  the client): DEBUG is 0 unless /etc/issabel.conf sets pbxapidebug=1..3.
- Remove the registration module (Issabel cloud registration against
  cloud.issabel.org/my.issabel.com, Patreon button), its header link and the
  issabelkey/renamekey root helpers. register.db and /etc/issabel.key stay on
  upgraded systems as data and are no longer read or deleted.
- BREAKING (SOAP): the WSDL target namespace of the SOAP web services is
  urn:tlania:webservices instead of http://cloud.issabel.org/webservices
  (also the soapAction prefix); clients that pin the namespace must update.
- Header links: the website entry opens PRODUCT_URL and a new Documentation
  entry opens PRODUCT_DOCS_URL (configs/default.conf.php, set for the
  release); the About dialog links the project and keeps the credits
  sentence. Removed the dead help.issabel.org link, the unused enlacer.js
  (Issabel manual PDF) and issabel_warning_authentication.php, and the
  Patreon line of the console MOTD.
- The TOTP issuer of the two-factor login comes from PRODUCT_NAME
  (configs/default.conf.php); label only, enrolled codes keep validating.
- License tag in SPDX form (GPL-2.0-only AND GPL-3.0-or-later), matching the license texts and source headers.
- The package owns /var/log/issabel (root:root 0755), so audit.log and
  postfix_stats.log keep rotating without "su" (pinned by
  tests/logrotate_test.sh).
- /etc/sudoers.d/issabel is a packaged file (root:root 0440, %%config) instead
  of being written by %%post from /usr/share/issabel/sudoers: rpm -qf names
  its owner and rpm -V checks it; an upgrade replaces a hand edit (kept as
  .rpmsave), as the old overwrite did.
- /etc/php.d/timezone.ini is owned by the package as %%ghost
  %%config(noreplace): %%post (and later the date/time module) still writes
  it, rpm -qf now names its owner.
- /var/log/issabel stays root:root 0755 after checking every writer: only
  writeLOG() of the web code writes there (as asterisk), appending to
  audit.log, which the package owns as asterisk and logrotate recreates as
  asterisk; nothing creates other files there. postfix_stats.log has no
  writer left (rotated only). tests/logrotate_test.sh pins both facts.
- Erasing issabel-framework (rpm -e) now also removes /etc/sudoers.d/issabel
  and /etc/php.d/timezone.ini (packaged and %%ghost files); intended, since
  removing the framework removes the product.
- tests/logrotate_test.sh fails in CI (CI set) instead of skipping when
  logrotate is missing.
- SECURITY: pbxapi authentication compared the user and password with PHP's
  loose ==, so a JSON body {"user":true,"password":true} returned an admin
  token without any password. Only strings, exact user "admin" and
  hash_equals() on the AMI admin password are accepted now.

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-26
- paloConfig gave the DIRECTORY the owner of the FILE when it finished writing: the
  %post (search_ami_admin_pwd rewriting /etc/amportal.conf, owned by asterisk) left /etc
  owned by asterisk:asterisk, so that user could replace any file in /etc (passwd,
  sudoers). The directory now gets its own original owner back.

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-25
- The original tenant GUI theme is removed: tania3 is now the default and
  fallback theme (login, two-factor page, first boot wizard, dashboard
  spinner); the CSS of the tania themes and farsi_rtl load their own images.
- Tlania is described as based on Issabel (package Summary).

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-24
- New GUI themes tania, tania2 and tania3 (based on tenant, with local
  Inter, Space Grotesk and IBM Plex Mono fonts under the SIL OFL 1.1),
  shipped in the main package like tenant.

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-23
- generic-cloexec: only the services the GUI manages may be started, stopped,
  enabled or disabled (the GUI user could stop issabel-firewall, nftables,
  fail2ban); any unit may still be queried.

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-22
- Two-factor login: the pbxapi JWT is acquired with the password, kept
  pending and handed over after the right code (2FA users had none).

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-21
- Reload php-fpm once per RPM transaction that installs files under
  /var/www/html: rpmbuild clamps mtimes to the changelog date, so after an
  upgrade the opcache kept running the previous code of a changed file.

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-20
- SELinux: the issabel module lets prosody (issabel-prosody-auth) read the web
  user database read-only (XMPP logins with Issabel credentials were
  refused under enforcing), and fail2ban runs the Issabel ban helper
  (issabel_f2b_exec_t) as an unconfined service: confined in fail2ban_t it
  could not keep its /run state nor record attacks as asterisk.

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-19
- PHP outside the web interface (install_amp, crons, AGI, helpers, the
  issabelPBX log) used UTC: %post writes /etc/php.d/timezone.ini from the
  system timezone when it does not exist (the file the date/time module
  maintains).

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-18
- Two-factor login: the code is compared as a string in constant time and
  5 wrong codes drop the pending login (the password must be entered again).

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-17
- SELinux enforcing: PHP-FPM and Asterisk run as unconfined services (bin_t)
  and the "issabel" CIL module lets Apache (httpd_t) reach the PHP-FPM
  socket; verified on AlmaLinux 10 with every menu page.

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-16
- No longer installs the Issabel EL8 yum repositories (Issabel.repo,
  Issabel5.repo): their packages are built for EL8 and their SHA1-signed key
  is rejected by EL10; dnf tried to pull issabel-portknock 4.0 from them.

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-15
- Login: an unknown user name costs the same PBKDF2 work as a known one (no
  user name oracle by response time); a stored hash with a trailing newline
  is refused.

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-14
- Web passwords: store a salted PBKDF2-HMAC-SHA256 hash in the new
  acl_user.password_hash (pbkdf2_sha256$600000$<salt>$<derived>) instead of
  unsalted MD5. Legacy MD5 rows still log in and are upgraded on first login;
  md5_password is kept only for portknock users. The MD5 is no longer
  accepted as a credential: paloACL::authenticateUser() is removed, the
  session keeps a token derived from the stored credential (a password
  change invalidates other sessions), REST/SOAP use paloACL::checkPassword().
  createUser()/changePassword() take the plaintext password.

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-13
- Remove jQuery Migrate 3.6.0 from libs/js/jquery: the browser crawl of every
  GUI page (framework and all module packages) logs no JQMIGRATE warning.

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-12
- sudoers: pin the arguments of the generic-cloexec and issabeldialer
  service rules (anchored regex / literal list). "service NAME *" still let
  the web user run any file as root through a trailing "X --full-restart".
  Requires sudo >= 1.9.10 for regex arguments.

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-11
- Update the bundled GUI JavaScript: jQuery 3.7.1 (jQuery Migrate 3.6.0,
  transitional), jQuery UI 1.14.2 with its 24 themes, Bootstrap 3.4.1 JS,
  jQuery Validation 1.22.1, Timepicker Addon 1.6.3, BlockUI 2.70,
  colResizable 1.6, jQuery Easing 1.4.1; port first-party JS off removed and
  deprecated jQuery APIs; drop the unused blockUI 2.33/sexyalertbox copies in
  registration.

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-10
- sudoers (SECURITY): asterisk could run any file as root with
  "sudo service ../../../path --full-restart" and had unrestricted chkconfig.
  Services now go only through "service generic-cloexec" (validated unit
  names and verbs) plus the fixed issabeldialer name; chkconfig removed.
- Grid CSV export: quote every cell with doubled quotes (RFC 4180) and
  prefix ' to text starting with = + - @ TAB CR (CSV injection); plain
  numbers unchanged.
- obtenerClaveCyrusAdmin returns NULL instead of the default "palosanto"
  when cyrususerpwd is not configured.
- httpd: deny direct requests to modules/*/libs/ and modules/*/configs/.

* Tue Nov 17 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-9
- TCPDF 6.11.4 (LGPL-3.0-or-later) vendored in libs/tcpdf: grid PDF exports
  work on EL10 again (DejaVu Sans for non-Latin-1 text).
- Chart.js 4.6.1 (MIT) vendored in libs/js/chart.js; paloSantoGraphImage is a
  stub without JpGraph; drop Recommends: php-jpgraph.
- jscalendar helper: each() replaced by foreach (removed in PHP 8).

* Mon Nov 16 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-8
- httpd: flushpackets=auto on the php-fpm fcgi proxy so Server-Sent Events
  reach the browser as they happen (mod_proxy_fcgi buffered whole streams).

* Mon Nov 16 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-7
- paloSantoGraphImage loads without JpGraph (php-jpgraph is el8 only):
  graph entry points answer a placeholder PNG instead of a fatal.

* Mon Nov 16 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-6
- generarDSNSistema() rawurlencodes DSN credentials; issabelSession cookie
  flags; close-on-exec.pl runs argv without a shell; generic-cloexec
  allowlists verbs and unit names; obtenerClaveAMIAdmin() never returns
  an undefined value; SOAPhandler builds the WSDL locally instead of
  fetching its own URL (failed on the self-signed certificate). Modules
  can require >= 5.0.0-6 for these.

